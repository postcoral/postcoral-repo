<?php
/* ---------- API keys and webhooks ---------- */
const PC_SCOPES = ['directory', 'manage', 'mail_read', 'mail_draft'];

route('automation', 'GET', true, function () {
    return [
        'keys' => q('SELECT id, name, prefix, scopes, mailboxes, last_used FROM panel_api_keys ORDER BY id DESC')->fetchAll(),
        'webhooks' => q('SELECT id, platform, url, events, watch, secret, last_status FROM panel_webhooks ORDER BY id DESC')->fetchAll(),
        'outbox' => q("SELECT id, mailbox, recipient, subject, body, created_by, created_at FROM panel_outbox WHERE status = 'pending' ORDER BY id DESC LIMIT 50")->fetchAll(),
    ];
});

route('create_api_key', 'POST', true, function (array $in) {
    $name = mb_substr(trim((string)($in['name'] ?? '')), 0, 80);
    $scopes = array_values(array_intersect(PC_SCOPES, (array)($in['scopes'] ?? [])));
    $boxes = array_values(array_filter(array_map('clean_email', preg_split('/[\s,]+/', (string)($in['mailboxes'] ?? '')))));
    if ($name === '' || !$scopes) fail(t('Enter a name and choose at least one permission.'));
    if (array_intersect($scopes, ['mail_read', 'mail_draft']) && !$boxes) fail(t('Choose which mailboxes this key may use.'));
    $key = 'pc_' . bin2hex(random_bytes(24));
    q('INSERT INTO panel_api_keys (name, prefix, key_hash, scopes, mailboxes) VALUES (?, ?, ?, ?, ?)',
        [$name, substr($key, 0, 9), hash('sha256', $key), implode(',', $scopes), implode(',', $boxes)]);
    audit_log('create_api_key', $name);
    return ['ok' => true, 'key' => $key];
});
route('revoke_api_key', 'POST', true, function (array $in) {
    q('DELETE FROM panel_api_keys WHERE id = ?', [(int)($in['id'] ?? 0)]);
    audit_log('revoke_api_key', (string)($in['id'] ?? ''));
    return ['ok' => true];
});

route('add_webhook', 'POST', true, function (array $in) {
    $platform = in_array($in['platform'] ?? '', ['n8n', 'activepieces', 'zapier', 'make', 'custom'], true) ? $in['platform'] : 'custom';
    $url = trim((string)($in['url'] ?? ''));
    $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
    $host = (string)parse_url($url, PHP_URL_HOST);
    if (!filter_var($url, FILTER_VALIDATE_URL) || !in_array($scheme, ['http', 'https'], true) || str_starts_with($host, '169.254.')) fail(t('Enter a valid webhook URL.'));
    $events = array_values(array_intersect(PC_WEBHOOK_EVENTS, (array)($in['events'] ?? [])));
    $watch = array_values(array_filter(array_map('clean_email', preg_split('/[\s,]+/', (string)($in['watch'] ?? '')))));
    if (!$events) fail(t('Choose at least one event.'));
    if (in_array('email.received', $events, true) && !$watch) fail(t('Choose which mailboxes to watch for new email.'));
    q('INSERT INTO panel_webhooks (platform, url, events, watch, secret) VALUES (?, ?, ?, ?, ?)',
        [$platform, $url, implode(',', $events), implode(',', $watch), bin2hex(random_bytes(24))]);
    audit_log('add_webhook', $host, $platform);
    return ['ok' => true];
});
route('delete_webhook', 'POST', true, function (array $in) {
    q('DELETE FROM panel_webhooks WHERE id = ?', [(int)($in['id'] ?? 0)]);
    return ['ok' => true];
});
route('test_webhook', 'POST', true, function (array $in) {
    $w = q('SELECT * FROM panel_webhooks WHERE id = ?', [(int)($in['id'] ?? 0)])->fetch();
    if (!$w) fail(t('Not found.'), 404);
    $payload = json_encode(['event' => 'test.ping', 'time' => gmdate('c'), 'server' => MAIL_HOST, 'data' => ['message' => 'Hello from Postcoral']]);
    [$ok, $status] = deliver_webhook($w['url'], $w['secret'], $payload);
    q('UPDATE panel_webhooks SET last_status = ? WHERE id = ?', [$status, (int)$w['id']]);
    if (!$ok) fail(t('Test failed:') . ' ' . $status);
    return ['ok' => true, 'status' => $status];
});

/* ---------- drafts written by the AI agent wait here ---------- */
route('outbox_decide', 'POST', true, function (array $in) {
    $approve = !empty($in['approve']);
    $m = q("UPDATE panel_outbox SET status = ? WHERE id = ? AND status = 'pending' RETURNING *", [$approve ? 'sent' : 'rejected', (int)($in['id'] ?? 0)])->fetch();
    if (!$m) fail(t('Not found.'), 404);
    if ($approve) {
        $subject = '=?UTF-8?B?' . base64_encode($m['subject']) . '?=';
        $mime = "From: {$m['mailbox']}\r\nTo: {$m['recipient']}\r\nSubject: {$subject}\r\nDate: " . date('r')
            . "\r\nMessage-ID: <" . bin2hex(random_bytes(16)) . '@' . MAIL_HOST . ">\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($m['body']));
        [$code] = run_cmd(['/usr/sbin/sendmail', '-i', '-f', $m['mailbox'], '--', $m['recipient']], $mime);
        if ($code !== 0) {
            q("UPDATE panel_outbox SET status = 'pending' WHERE id = ?", [(int)$m['id']]);
            fail(t('The message could not be sent.'), 500);
        }
    }
    audit_log($approve ? 'approve_send' : 'reject_send', $m['mailbox'], $m['recipient']);
    return ['ok' => true];
});

/* ---------- deliverability ---------- */
function txt_records(string $name): array {
    $out = [];
    foreach (@dns_get_record($name, DNS_TXT) ?: [] as $r) $out[] = isset($r['entries']) ? implode('', $r['entries']) : ($r['txt'] ?? '');
    return $out;
}
function first_with(array $list, string $prefix): string {
    foreach ($list as $v) if (stripos($v, $prefix) === 0) return $v;
    return '';
}

/** The four DNS records every domain needs for mail to work: MX, SPF, DKIM, DMARC.
 *  Shared by the Deliverability check, the "Verify domain" gate and the Domains page. */
function core_dns_checks(string $d): array {
    $checks = [];
    $add = function (string $name, string $state, string $found, string $fix = '') use (&$checks) {
        $checks[] = compact('name', 'state', 'found', 'fix');
    };
    $mx = array_map(fn($r) => rtrim(strtolower($r['target']), '.'), @dns_get_record($d, DNS_MX) ?: []);
    $add('MX', in_array(MAIL_HOST, $mx, true) ? 'pass' : 'fail', implode(', ', $mx), "$d. MX 10 " . MAIL_HOST . '.');
    $spf = first_with(txt_records($d), 'v=spf1');
    $add('SPF', $spf !== '' ? 'pass' : 'fail', $spf, "$d. TXT \"v=spf1 mx ip4:" . SERVER_IP . ' ~all"');
    $dkim = first_with(txt_records('mail._domainkey.' . $d), 'v=DKIM1');
    $add('DKIM', $dkim !== '' ? 'pass' : 'fail', mb_strimwidth($dkim, 0, 60, '…'), t('Open DKIM and create a key, then publish it at your DNS provider.'));
    $dmarc = first_with(txt_records('_dmarc.' . $d), 'v=DMARC1');
    $add('DMARC', $dmarc !== '' ? 'pass' : 'fail', $dmarc, "_dmarc.$d. TXT \"v=DMARC1; p=quarantine; rua=mailto:postmaster@$d\"");
    return $checks;
}

/** True once every one of the four core records above resolves correctly on the public internet. */
function domain_dns_ready(array $checks): bool {
    foreach ($checks as $c) if ($c['state'] !== 'pass') return false;
    return count($checks) > 0;
}

route('verify_domain', 'POST', false, function (array $in, array $user) {
    $d = assert_domain_access($user, $in['domain'] ?? '');
    set_time_limit(30);
    $checks = core_dns_checks($d);
    $ready = domain_dns_ready($checks);
    if ($ready) {
        q('UPDATE mail_domains SET verified_at = NOW() WHERE name = ? AND verified_at IS NULL', [$d]);
        audit_log('verify_domain', $d);
    }
    // Once verified, a domain stays verified even if a later check has a transient problem
    // (a slow resolver, a brief outage): never take mailbox creation away once it was granted.
    $verified = q('SELECT 1 FROM mail_domains WHERE name = ? AND verified_at IS NOT NULL', [$d])->fetchColumn() !== false;
    return ['ok' => true, 'ready' => $ready, 'verified' => $verified, 'checks' => $checks];
});

route('deliverability', 'GET', false, function (array $in, array $user) {
    $d = assert_domain_access($user, $_GET['domain'] ?? '');
    set_time_limit(60);
    $checks = core_dns_checks($d);
    $add = function (string $name, string $state, string $found, string $fix = '') use (&$checks) {
        $checks[] = compact('name', 'state', 'found', 'fix');
    };
    $ipv4 = filter_var(SERVER_IP, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4);
    $ptr = $ipv4 ? (string)@gethostbyaddr(SERVER_IP) : '';
    $add(t('Reverse DNS (PTR)'), strtolower($ptr) === MAIL_HOST ? 'pass' : 'fail', $ptr === SERVER_IP ? '' : $ptr, t('Set it at your VPS provider:') . ' ' . SERVER_IP . ' → ' . MAIL_HOST);
    if ($ipv4) {
        $rev = implode('.', array_reverse(explode('.', SERVER_IP)));
        $listed = $unknown = [];
        foreach (['zen.spamhaus.org', 'bl.spamcop.net', 'b.barracudacentral.org'] as $bl) {
            foreach (@gethostbynamel("$rev.$bl.") ?: [] as $answer) {
                // 127.255.255.x means the list refused our resolver, not that we are listed
                str_starts_with($answer, '127.255.255.') ? $unknown[$bl] = $bl : $listed[$bl] = $bl;
            }
        }
        $add(t('Blocklists'), $listed ? 'fail' : ($unknown ? 'warn' : 'pass'), implode(', ', $listed ?: $unknown), t('Ask the blocklist to remove your IP.'));
    }
    $sock = @fsockopen('gmail-smtp-in.l.google.com', 25, $no, $msg, 5);
    $add(t('Outgoing port 25'), $sock ? 'pass' : 'fail', '', t('Ask your VPS provider to unblock outgoing port 25.'));
    if ($sock) fclose($sock);
    $sts = first_with(txt_records('_mta-sts.' . $d), 'v=STSv1');
    $add('MTA-STS', $sts !== '' ? 'pass' : 'warn', $sts, t('Optional. Not set up by Postcoral yet.'));
    $verifiedAt = q('SELECT verified_at FROM mail_domains WHERE name = ?', [$d])->fetchColumn();
    return ['checks' => $checks, 'ready' => domain_dns_ready(array_slice($checks, 0, 4)), 'verified' => $verifiedAt !== false && $verifiedAt !== null, 'verified_at' => $verifiedAt ?: null];
});

/* ---------- mail migration (copies old mail in, never deletes) ---------- */
route('list_migrations', 'GET', true, fn() => ['jobs' => q('SELECT id, mailbox, host, remote_user, status, log, created_at FROM panel_migrations ORDER BY id DESC LIMIT 50')->fetchAll()]);

route('add_migration', 'POST', true, function (array $in) {
    $box = mailbox_row((string)($in['mailbox'] ?? ''))['email'];
    $host = clean_domain($in['host'] ?? '');
    $security = ($in['security'] ?? '') === 'starttls' ? 'starttls' : 'ssl';
    $port = (int)($in['port'] ?? 993);
    $remote = trim((string)($in['remote_user'] ?? ''));
    $pw = (string)($in['password'] ?? '');
    if (!$host || !in_array($port, [143, 993], true)) fail(t('Enter a valid IMAP server and port (993 or 143).'));
    if ($remote === '' || $pw === '' || preg_match('/[\r\n]/', $remote . $pw)) fail(t('Enter the old username and password.'));
    q('INSERT INTO panel_migrations (mailbox, host, port, security, remote_user, secret) VALUES (?, ?, ?, ?, ?, ?)',
        [$box, $host, $port, $security, $remote, encrypt_secret($pw)]);
    audit_log('add_migration', $box, $host);
    return ['ok' => true];
});
