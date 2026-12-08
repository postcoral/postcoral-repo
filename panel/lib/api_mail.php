<?php
route('list_domains', 'GET', false, function (array $in, array $user) {
    $rows = db()->query('SELECT d.id, d.name, d.dkim_selector,
        (SELECT COUNT(*) FROM mail_users u WHERE u.domain_id = d.id) AS mailbox_count,
        (SELECT COUNT(*) FROM mail_aliases a WHERE a.domain_id = d.id) AS alias_count
        FROM mail_domains d ORDER BY d.name')->fetchAll();
    $allowed = allowed_domains($user);
    if ($allowed !== null) $rows = array_values(array_filter($rows, fn($d) => in_array($d['name'], $allowed, true)));
    return ['domains' => $rows];
});

route('add_domain', 'POST', true, function (array $in) {
    $domain = clean_domain($in['domain'] ?? '');
    if (!$domain) fail(t('Choose a valid domain.'));
    $new = q('INSERT INTO mail_domains (name, dkim_selector) VALUES (?, ?) ON CONFLICT (name) DO NOTHING RETURNING id', [$domain, 'mail'])->fetchColumn();
    if (!$new) fail(t('This domain already exists.'), 409);

    pdns_api('/zones', 'POST', ['name' => $domain . '.', 'kind' => 'Native', 'nameservers' => ['ns1.' . $domain . '.', 'ns2.' . $domain . '.']]);
    $rr = fn($name, $type, $content) => ['name' => $name, 'type' => $type, 'ttl' => 300, 'changetype' => 'REPLACE', 'records' => [['content' => $content, 'disabled' => false]]];
    pdns_api('/zones/' . $domain . '.', 'PATCH', ['rrsets' => [
        $rr($domain . '.', 'MX', '10 ' . MAIL_HOST . '.'),
        $rr($domain . '.', 'TXT', '"v=spf1 mx ip4:' . SERVER_IP . ' ~all"'),
        $rr('_dmarc.' . $domain . '.', 'TXT', '"v=DMARC1; p=quarantine; rua=mailto:postmaster@' . $domain . '"'),
        $rr('mail.' . $domain . '.', 'A', SERVER_IP),
    ]]);
    [$code, $dkim] = root_script('dkim-manager.sh', 'generate', $domain, 'mail');
    if ($code === 0 && str_starts_with($dkim, 'v=DKIM1')) pdns_publish_dkim($domain, 'mail', $dkim);
    audit_log('add_domain', $domain);
    emit_event('domain.added', ['domain' => $domain]);
    return ['ok' => true];
});

route('delete_domain', 'POST', true, function (array $in) {
    $domain = clean_domain($in['domain'] ?? '');
    if (!$domain || !q('DELETE FROM mail_domains WHERE name = ?', [$domain])->rowCount()) fail(t('Domain not found.'), 404);
    q("DELETE FROM panel_autoreplies WHERE (scope = 'domain' AND target = ?) OR (scope = 'mailbox' AND target LIKE ?)", [$domain, '%@' . $domain]);
    q('DELETE FROM panel_domain_admins WHERE domain = ?', [$domain]);
    root_script('dkim-manager.sh', 'delete', $domain);
    pdns_api('/zones/' . $domain . '.', 'DELETE');
    root_script('sync-mail.sh');
    audit_log('delete_domain', $domain);
    return ['ok' => true];
});

route('rotate_dkim', 'POST', false, function (array $in, array $user) {
    $domain = assert_domain_access($user, $in['domain'] ?? '');
    domain_id($domain);
    [$code, $dkim] = root_script('dkim-manager.sh', 'generate', $domain, 'mail');
    if ($code !== 0 || !str_starts_with($dkim, 'v=DKIM1')) fail(t('DKIM key could not be created.'), 500);
    pdns_publish_dkim($domain, 'mail', $dkim);
    audit_log('rotate_dkim', $domain);
    return ['ok' => true];
});

route('list_mailboxes', 'GET', false, function (array $in, array $user) {
    $domain = assert_domain_access($user, $_GET['domain'] ?? '');
    $boxes = q("SELECT u.id, u.email, u.full_name, u.quota_mb, u.active::int AS active, u.app_only::int AS app_only,
        (SELECT COUNT(*) FROM mail_app_passwords p WHERE p.email = u.email) AS app_passwords,
        (SELECT enabled::int FROM panel_autoreplies r WHERE r.scope = 'mailbox' AND r.target = u.email) AS autoreply
        FROM mail_users u JOIN mail_domains d ON d.id = u.domain_id WHERE d.name = ? ORDER BY u.email", [$domain])->fetchAll();
    $aliases = q('SELECT a.id, a.source, a.destination FROM mail_aliases a JOIN mail_domains d ON d.id = a.domain_id WHERE d.name = ? ORDER BY a.source', [$domain])->fetchAll();
    return ['mailboxes' => $boxes, 'aliases' => $aliases];
});

route('create_mailbox', 'POST', false, function (array $in, array $user) {
    $domain = assert_domain_access($user, $in['domain'] ?? '');
    $email = svc_create_mailbox((string)($in['local_part'] ?? ''), $domain, (string)($in['full_name'] ?? ''),
        (string)($in['password'] ?? ''), (int)($in['quota_mb'] ?? setting('default_quota')));
    audit_log('create_mailbox', $email);
    return ['ok' => true, 'email' => $email];
});

/** Loads a mailbox and checks that this admin may change it. */
function own_mailbox(array $user, array $in): array {
    $box = mailbox_row((string)($in['email'] ?? ''));
    assert_domain_access($user, $box['domain']);
    return $box;
}

route('set_password', 'POST', false, function (array $in, array $user) {
    $box = own_mailbox($user, $in);
    $pw = (string)($in['password'] ?? '');
    if ($problem = password_problem($pw, $box['email'])) fail($problem);
    q('UPDATE mail_users SET password_hash = ? WHERE id = ?', [dovecot_hash($pw), (int)$box['id']]);
    root_script('service-ctl.sh', 'kick', $box['email']);
    audit_log('change_password', $box['email']);
    emit_event('mailbox.password_changed', ['mailbox' => $box['email']]);
    return ['ok' => true];
});

route('update_mailbox', 'POST', false, function (array $in, array $user) {
    $box = own_mailbox($user, $in);
    $name = mb_substr(trim((string)($in['full_name'] ?? $box['full_name'])), 0, 190);
    $quota = max(64, min(1048576, (int)($in['quota_mb'] ?? $box['quota_mb'])));
    $active = array_key_exists('active', $in) ? !empty($in['active']) : (bool)$box['active'];
    $appOnly = array_key_exists('app_only', $in) ? !empty($in['app_only']) : (bool)$box['app_only'];
    q('UPDATE mail_users SET full_name = ?, quota_mb = ?, active = ?, app_only = ? WHERE id = ?', [$name, $quota, $active, $appOnly, (int)$box['id']]);
    if (!$active || $appOnly) root_script('service-ctl.sh', 'kick', $box['email']);
    audit_log('update_mailbox', $box['email']);
    return ['ok' => true];
});

route('delete_mailbox', 'POST', false, function (array $in, array $user) {
    $box = own_mailbox($user, $in);
    q("DELETE FROM panel_autoreplies WHERE scope = 'mailbox' AND target = ?", [$box['email']]);
    q('DELETE FROM mail_users WHERE id = ?', [(int)$box['id']]);
    [$local, $domain] = explode('@', $box['email']);
    root_script('service-ctl.sh', 'del-maildir', $domain, $local);
    root_script('sync-mail.sh');
    audit_log('delete_mailbox', $box['email']);
    emit_event('mailbox.deleted', ['mailbox' => $box['email']]);
    return ['ok' => true];
});

route('reset_webmail_2fa', 'POST', false, function (array $in, array $user) {
    $box = own_mailbox($user, $in);
    [$code] = root_script('service-ctl.sh', 'sogo-reset-2fa', $box['email']);
    if ($code !== 0) fail(t('Webmail 2FA could not be reset.'), 500);
    audit_log('reset_webmail_2fa', $box['email']);
    return ['ok' => true];
});

route('list_app_passwords', 'GET', false, function (array $in, array $user) {
    $box = own_mailbox($user, $_GET);
    return ['items' => q('SELECT id, label, created_at FROM mail_app_passwords WHERE email = ? ORDER BY id', [$box['email']])->fetchAll()];
});

route('create_app_password', 'POST', false, function (array $in, array $user) {
    $box = own_mailbox($user, $in);
    $label = mb_substr(trim((string)($in['label'] ?? '')), 0, 80);
    if ($label === '') fail(t('Give the device a name.'));
    if ((int)q('SELECT COUNT(*) FROM mail_app_passwords WHERE email = ?', [$box['email']])->fetchColumn() >= 5) fail(t('Maximum 5 app passwords per mailbox.'));
    $plain = implode('-', str_split(strtolower(substr(base32_encode(random_bytes(13)), 0, 20)), 5));
    q('INSERT INTO mail_app_passwords (email, label, password_hash) VALUES (?, ?, ?)', [$box['email'], $label, dovecot_hash($plain)]);
    audit_log('create_app_password', $box['email'], $label);
    return ['ok' => true, 'password' => $plain];
});

route('delete_app_password', 'POST', false, function (array $in, array $user) {
    $box = own_mailbox($user, $in);
    q('DELETE FROM mail_app_passwords WHERE id = ? AND email = ?', [(int)($in['id'] ?? 0), $box['email']]);
    root_script('service-ctl.sh', 'kick', $box['email']);
    audit_log('delete_app_password', $box['email']);
    return ['ok' => true];
});

route('create_alias', 'POST', false, function (array $in, array $user) {
    $domain = assert_domain_access($user, $in['domain'] ?? '');
    $source = svc_create_alias((string)($in['local_part'] ?? ''), $domain, (array)($in['targets'] ?? []));
    root_script('sync-mail.sh');
    audit_log('create_alias', $source);
    return ['ok' => true];
});

route('delete_alias', 'POST', false, function (array $in, array $user) {
    $row = q('SELECT a.id, a.source, d.name AS domain FROM mail_aliases a JOIN mail_domains d ON d.id = a.domain_id WHERE a.id = ?', [(int)($in['id'] ?? 0)])->fetch();
    if (!$row) fail(t('Alias not found.'), 404);
    assert_domain_access($user, $row['domain']);
    q('DELETE FROM mail_aliases WHERE id = ?', [(int)$row['id']]);
    root_script('sync-mail.sh');
    audit_log('delete_alias', $row['source']);
    return ['ok' => true];
});

route('list_autoreplies', 'GET', false, function (array $in, array $user) {
    $domain = assert_domain_access($user, $_GET['domain'] ?? '');
    $rows = q("SELECT scope, target, enabled::int AS enabled, subject, message, start_date, end_date, office_only::int AS office_only, work_days, work_start, work_end
        FROM panel_autoreplies WHERE (scope = 'domain' AND target = ?) OR (scope = 'mailbox' AND target LIKE ?) ORDER BY scope, target",
        [$domain, '%@' . $domain])->fetchAll();
    return ['items' => $rows];
});

function check_autoreply_access(array $user, array $in): string {
    $target = (string)($in['target'] ?? '');
    $domain = ($in['scope'] ?? '') === 'mailbox' ? (string)substr((string)strrchr($target, '@'), 1) : $target;
    return assert_domain_access($user, $domain);
}

route('save_autoreply', 'POST', false, function (array $in, array $user) {
    check_autoreply_access($user, $in);
    svc_save_autoreply($in);
    audit_log('save_autoreply', (string)$in['target']);
    return ['ok' => true];
});

route('delete_autoreply', 'POST', false, function (array $in, array $user) {
    check_autoreply_access($user, $in);
    q('DELETE FROM panel_autoreplies WHERE scope = ? AND target = ?', [($in['scope'] ?? '') === 'mailbox' ? 'mailbox' : 'domain', (string)$in['target']]);
    root_script('sync-mail.sh');
    audit_log('delete_autoreply', (string)$in['target']);
    return ['ok' => true];
});
