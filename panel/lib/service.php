<?php
// Mail actions shared by the panel, the REST API and the AI agent endpoint.
class PcError extends Exception {}

function domain_id(string $domain): int {
    $id = (int)q('SELECT id FROM mail_domains WHERE name = ?', [$domain])->fetchColumn();
    if (!$id) throw new PcError(t('Domain not found.'));
    return $id;
}

function mailbox_row(string $email): array {
    $row = q('SELECT u.id, u.email, u.full_name, u.quota_mb, u.active, u.app_only, d.name AS domain
              FROM mail_users u JOIN mail_domains d ON d.id = u.domain_id WHERE u.email = ?', [clean_email($email)])->fetch();
    if (!$row) throw new PcError(t('Mailbox not found.'));
    return $row;
}

function svc_create_mailbox(string $local, string $domain, string $name, string $password, int $quota): string {
    $local = clean_local($local);
    $domain = clean_domain($domain);
    if ($local === '') throw new PcError(t('Enter a valid username (letters, numbers, dot, dash).'));
    $domId = domain_id($domain);
    $email = $local . '@' . $domain;
    if ($problem = password_problem($password, $email)) throw new PcError($problem);
    if (q('SELECT 1 FROM mail_aliases WHERE source = ?', [$email])->fetchColumn()) throw new PcError(t('An alias already uses this address.'));
    if (q('SELECT 1 FROM mail_users WHERE email = ?', [$email])->fetchColumn()) throw new PcError(t('This mailbox already exists.'));
    $quota = max(64, min($quota, 1048576));
    $hash = dovecot_hash($password);
    with_limit_lock(function () use ($domain, $domId, $email, $hash, $name, $quota) {
        $owner = domain_owner($domain);
        check_limit($owner, 'max_mailboxes');
        check_limit($owner, 'storage_mb', $quota);
        q('INSERT INTO mail_users (domain_id, email, password_hash, full_name, quota_mb) VALUES (?, ?, ?, ?, ?)',
            [$domId, $email, $hash, mb_substr(trim($name), 0, 190), $quota]);
    });
    emit_event('mailbox.created', ['mailbox' => $email]);
    return $email;
}

function svc_create_alias(string $local, string $domain, array $targets, bool $catchAll = false): string {
    $domain = clean_domain($domain);
    $targets = array_values(array_filter(array_map('trim', $targets)));
    if (!$targets) throw new PcError(t('Enter the alias and at least one destination email.'));
    foreach ($targets as $target) {
        if (!filter_var($target, FILTER_VALIDATE_EMAIL)) throw new PcError(t('Invalid destination email:') . ' ' . $target);
    }
    if ($catchAll) {
        $source = '@' . $domain;
    } else {
        $local = clean_local($local);
        if ($local === '') throw new PcError(t('Enter the alias and at least one destination email.'));
        $source = $local . '@' . $domain;
    }
    $domId = domain_id($domain);
    with_limit_lock(function () use ($domain, $domId, $source, $targets) {
        // Replacing an existing alias does not use a new place
        if (!q('DELETE FROM mail_aliases WHERE source = ?', [$source])->rowCount()) check_limit(domain_owner($domain), 'max_aliases');
        q('INSERT INTO mail_aliases (domain_id, source, destination) VALUES (?, ?, ?)', [$domId, $source, implode(',', $targets)]);
    });
    return $source;
}

function svc_save_autoreply(array $in): void {
    $scope = ($in['scope'] ?? '') === 'mailbox' ? 'mailbox' : 'domain';
    $target = $scope === 'mailbox' ? clean_email((string)($in['target'] ?? '')) : clean_domain((string)($in['target'] ?? ''));
    if ($target === '') throw new PcError(t('Choose who the auto reply is for.'));
    $scope === 'mailbox' ? mailbox_row($target) : domain_id($target);
    $subject = trim(preg_replace('/[\r\n]+/', ' ', (string)($in['subject'] ?? '')));
    $message = trim(str_replace("\r", '', (string)($in['message'] ?? '')));
    if ($subject === '' || $message === '') throw new PcError(t('Subject and message are required.'));
    if (mb_strlen($subject) > 200 || mb_strlen($message) > 4000) throw new PcError(t('The text is too long.'));
    $date = fn($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$v) ? $v : null;
    $days = array_values(array_unique(array_filter(array_map('trim', explode(',', (string)($in['work_days'] ?? '1,2,3,4,5'))), fn($d) => preg_match('/^[0-6]$/', $d))));
    q('INSERT INTO panel_autoreplies (scope, target, enabled, subject, message, start_date, end_date, office_only, work_days, work_start, work_end)
       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
       ON CONFLICT (scope, target) DO UPDATE SET enabled = EXCLUDED.enabled, subject = EXCLUDED.subject, message = EXCLUDED.message,
         start_date = EXCLUDED.start_date, end_date = EXCLUDED.end_date, office_only = EXCLUDED.office_only,
         work_days = EXCLUDED.work_days, work_start = EXCLUDED.work_start, work_end = EXCLUDED.work_end', [
        $scope, $target, !empty($in['enabled']), $subject, $message, $date($in['start_date'] ?? ''), $date($in['end_date'] ?? ''),
        !empty($in['office_only']), implode(',', $days),
        max(0, min(23, (int)($in['work_start'] ?? 9))), max(1, min(24, (int)($in['work_end'] ?? 18))),
    ]);
    root_script('sync-mail.sh');
}

function svc_queue_draft(string $mailbox, string $to, string $subject, string $body, string $by): int {
    $mailbox = mailbox_row($mailbox)['email'];
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) throw new PcError(t('Invalid destination email:') . ' ' . $to);
    $subject = trim(preg_replace('/[\r\n]+/', ' ', $subject));
    if ($subject === '' || trim($body) === '') throw new PcError(t('Subject and message are required.'));
    return (int)q('INSERT INTO panel_outbox (mailbox, recipient, subject, body, created_by) VALUES (?, ?, ?, ?, ?) RETURNING id',
        [$mailbox, $to, mb_substr($subject, 0, 250), mb_substr($body, 0, 20000), mb_substr($by, 0, 80)])->fetchColumn();
}
