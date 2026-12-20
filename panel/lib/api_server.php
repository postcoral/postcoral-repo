<?php
function cert_days(string $host): ?int {
    $file = '/etc/letsencrypt/live/' . $host . '/fullchain.pem';
    $custom = CUSTOM_SSL_DIR . '/' . $host . '.fullchain.pem';
    foreach ([$custom, $file] as $f) {
        if (is_readable($f) && ($info = @openssl_x509_parse((string)file_get_contents($f)))) return (int)floor(($info['validTo_time_t'] - time()) / 86400);
    }
    // Let's Encrypt folders are often root-only: ask the live web server instead
    $ctx = stream_context_create(['ssl' => ['capture_peer_cert' => true, 'verify_peer' => false, 'verify_peer_name' => false, 'peer_name' => $host]]);
    $sock = @stream_socket_client('ssl://127.0.0.1:443', $no, $msg, 3, STREAM_CLIENT_CONNECT, $ctx);
    if (!$sock) return null;
    $cert = stream_context_get_params($sock)['options']['ssl']['peer_certificate'] ?? null;
    $info = $cert ? openssl_x509_parse($cert) : null;
    fclose($sock);
    if (!$info || ($info['issuer']['CN'] ?? '') === ($info['subject']['CN'] ?? '')) return null; // self-signed
    return (int)floor(($info['validTo_time_t'] - time()) / 86400);
}

route('stats', 'GET', false, function (array $in, array $user) {
    $allowed = allowed_domains($user);
    $count = function (string $table) use ($allowed): int {
        $sql = "SELECT COUNT(*) FROM $table t JOIN mail_domains d ON d.id = t.domain_id";
        if ($allowed === null) return (int)q($sql)->fetchColumn();
        if (!$allowed) return 0;
        return (int)q($sql . ' WHERE d.name IN (' . implode(',', array_fill(0, count($allowed), '?')) . ')', $allowed)->fetchColumn();
    };
    $out = [
        'domains' => $allowed === null ? (int)q('SELECT COUNT(*) FROM mail_domains')->fetchColumn() : count($allowed),
        'mailboxes' => $count('mail_users'),
        'aliases' => $count('mail_aliases'),
        'autoreplies' => count(array_filter(q('SELECT target FROM panel_autoreplies WHERE enabled = TRUE')->fetchAll(PDO::FETCH_COLUMN),
            fn($t) => $allowed === null || in_array(str_contains($t, '@') ? substr((string)strrchr($t, '@'), 1) : $t, $allowed, true))),
        'load' => round((sys_getloadavg() ?: [0])[0], 2),
        'disk_used' => round((1 - disk_free_space('/') / max(1, disk_total_space('/'))) * 100),
        'ssl_days' => cert_days(MAIL_HOST),
        'services' => [], 'logs' => [],
    ];
    if ($user['role'] === 'superadmin') {
        [, $svc] = root_script('service-ctl.sh', 'status-json');
        $out['services'] = json_decode($svc, true) ?: [];
        $out['logs'] = q('SELECT username, action, target, ip_address, created_at FROM panel_audit_logs ORDER BY id DESC LIMIT 5')->fetchAll();
    }
    if ($user['role'] !== 'superadmin') {
        $a = account($user['id']);
        if ($a && $a['package_id']) $out['plan'] = ['name' => $a['package_name'], 'role' => $a['role'],
            'limits' => array_intersect_key($a, array_flip(PC_LIMITS)), 'used' => account_usage($user['id'])];
    }
    return $out;
});

route('restart_service', 'POST', true, function (array $in) {
    $svc = preg_replace('/[^a-z0-9-]/', '', (string)($in['service'] ?? ''));
    [$code, $out] = root_script('service-ctl.sh', 'restart', $svc);
    if ($code !== 0) fail($out ?: t('Command failed.'));
    audit_log('restart_service', $svc);
    return ['ok' => true];
});

/* ---------- DNS ---------- */
route('dns_records', 'GET', false, function (array $in, array $user) {
    $zone = assert_domain_access($user, $_GET['zone'] ?? '');
    $data = pdns_api('/zones/' . $zone . '.');
    if (isset($data['error'])) return ['rrsets' => [], 'warning' => $data['error']];
    return ['rrsets' => $data['rrsets'] ?? []];
});

function dns_fqdn(string $name, string $zone): string {
    $name = rtrim(strtolower(trim($name)), '.');
    if ($name === '' || $name === '@' || $name === $zone) return $zone . '.';
    if (!str_ends_with($name, '.' . $zone)) $name .= '.' . $zone;
    if (!preg_match('/^[a-z0-9_*.-]+$/', $name)) fail(t('Invalid record name.'));
    return $name . '.';
}

route('dns_save', 'POST', false, function (array $in, array $user) {
    $zone = assert_domain_access($user, $in['zone'] ?? '');
    $type = strtoupper((string)($in['type'] ?? 'A'));
    if (!in_array($type, ['A', 'AAAA', 'CNAME', 'MX', 'TXT', 'SRV', 'CAA', 'TLSA'], true)) fail(t('Unsupported record type.'));
    $content = trim((string)($in['content'] ?? ''));
    if ($content === '') fail(t('Record value is required.'));
    if ($type === 'TXT' && !(str_starts_with($content, '"') && str_ends_with($content, '"'))) $content = '"' . addcslashes($content, '"\\') . '"';
    $fqdn = dns_fqdn((string)($in['name'] ?? ''), $zone);
    $res = pdns_api('/zones/' . $zone . '.', 'PATCH', ['rrsets' => [['name' => $fqdn, 'type' => $type,
        'ttl' => max(60, (int)($in['ttl'] ?? 300)), 'changetype' => 'REPLACE', 'records' => [['content' => $content, 'disabled' => false]]]]]);
    if (isset($res['error'])) fail($res['error']);
    audit_log('dns_save', "$fqdn $type");
    return ['ok' => true];
});

route('dns_delete', 'POST', false, function (array $in, array $user) {
    $zone = assert_domain_access($user, $in['zone'] ?? '');
    $type = strtoupper((string)($in['type'] ?? ''));
    if (in_array($type, ['SOA', ''], true)) fail(t('This record cannot be deleted.'));
    $fqdn = dns_fqdn((string)($in['name'] ?? ''), $zone);
    $res = pdns_api('/zones/' . $zone . '.', 'PATCH', ['rrsets' => [['name' => $fqdn, 'type' => $type, 'changetype' => 'DELETE']]]);
    if (isset($res['error'])) fail($res['error']);
    audit_log('dns_delete', "$fqdn $type");
    return ['ok' => true];
});

/* ---------- antispam (server-wide, so SuperAdmin only) ---------- */
route('list_antispam', 'GET', true, fn() => ['rules' => q('SELECT id, rule_type, entry FROM panel_antispam_rules ORDER BY id DESC')->fetchAll()]);

route('add_antispam', 'POST', true, function (array $in) {
    $type = ($in['rule_type'] ?? '') === 'allow' ? 'allow' : 'block';
    $entry = strtolower(trim((string)($in['entry'] ?? '')));
    if (!clean_email($entry) && !clean_domain($entry)) fail(t('Enter a valid email or domain.'));
    q('INSERT INTO panel_antispam_rules (domain, rule_type, entry) VALUES (?, ?, ?)', ['*', $type, $entry]);
    root_script('sync-antispam.sh');
    audit_log('antispam_rule', $entry, $type);
    return ['ok' => true];
});

route('delete_antispam', 'POST', true, function (array $in) {
    q('DELETE FROM panel_antispam_rules WHERE id = ?', [(int)($in['id'] ?? 0)]);
    root_script('sync-antispam.sh');
    return ['ok' => true];
});

/* ---------- queue and Fail2Ban ---------- */
route('queue_list', 'GET', true, function () {
    [, $raw] = root_script('service-ctl.sh', 'queue-list');
    $items = [];
    foreach (explode("\n", $raw) as $line) {
        $j = json_decode(trim($line), true);
        if (is_array($j) && isset($j['queue_id'])) $items[] = $j;
    }
    return ['queue' => array_slice($items, 0, 200)];
});
route('queue_flush', 'POST', true, function () { root_script('service-ctl.sh', 'queue-flush'); audit_log('queue_flush'); return ['ok' => true]; });
route('queue_delete', 'POST', true, function (array $in) {
    $id = preg_replace('/[^A-Za-z0-9]/', '', (string)($in['queue_id'] ?? ''));
    if ($id === '' || $id === 'ALL') fail(t('Command failed.'));
    root_script('service-ctl.sh', 'queue-delete', $id);
    audit_log('queue_delete', $id);
    return ['ok' => true];
});
route('f2b_list', 'GET', true, function () {
    [$code, $raw] = root_script('service-ctl.sh', 'f2b-list');
    $bans = [];
    foreach ($code === 0 ? explode("\n", $raw) : [] as $line) {
        if (!str_contains($line, '|')) continue;
        [$jail, $ip] = explode('|', trim($line), 2);
        $bans[] = ['jail' => $jail, 'ip' => $ip];
    }
    return ['bans' => $bans];
});
route('f2b_unban', 'POST', true, function (array $in) {
    [$code, $out] = root_script('service-ctl.sh', 'f2b-unban', (string)($in['jail'] ?? ''), (string)($in['ip'] ?? ''));
    if ($code !== 0) fail($out ?: t('Command failed.'));
    audit_log('f2b_unban', (string)$in['ip']);
    return ['ok' => true];
});

/* ---------- SSL ---------- */
route('ssl_status', 'GET', true, function () {
    $out = [];
    foreach ([MAIL_HOST, WEBMAIL_HOST] as $host) $out[] = ['domain' => $host, 'days_left' => cert_days($host)];
    return ['certificates' => $out];
});
route('ssl_issue', 'POST', true, function () {
    // Each host can now retry for a few minutes if DNS was only just pointed
    // here (see web-config.sh issue_missing), and both hosts are checked in
    // one call, so this must not be cut off partway through. nginx's own
    // fastcgi_read_timeout for the panel is already generous enough.
    set_time_limit(0);
    [, $log] = root_script('web-config.sh', 'issue');
    audit_log('ssl_issue', MAIL_HOST);
    return ['ok' => true, 'log' => $log];
});
route('ssl_upload', 'POST', true, function (array $in) {
    $domain = clean_domain($in['domain'] ?? '');
    $cert = trim((string)($in['certificate'] ?? ''));
    $key = trim((string)($in['private_key'] ?? ''));
    $chain = trim((string)($in['ca_bundle'] ?? ''));
    if (!$domain) fail(t('Choose a valid domain.'));
    $x = @openssl_x509_read($cert);
    $k = @openssl_pkey_get_private($key);
    if (!$x) fail(t('The certificate is not valid.'));
    if (!$k) fail(t('The private key is not valid.'));
    if (!openssl_x509_check_private_key($x, $k)) fail(t('The private key does not match the certificate.'));
    $dir = sys_get_temp_dir() . '/pcssl_' . bin2hex(random_bytes(8));
    mkdir($dir, 0700);
    file_put_contents("$dir/fullchain.pem", $cert . "\n" . ($chain !== '' ? $chain . "\n" : ''));
    file_put_contents("$dir/privkey.pem", $key . "\n");
    [$code, $out] = root_script('apply-ssl.sh', $domain, "$dir/fullchain.pem", "$dir/privkey.pem", !empty($in['apply_web']) ? '--nginx' : '--mail-only');
    @unlink("$dir/fullchain.pem");
    @unlink("$dir/privkey.pem");
    @rmdir($dir);
    if ($code !== 0) fail($out ?: t('Command failed.'));
    audit_log('ssl_upload', $domain);
    return ['ok' => true];
});

/* ---------- backups ---------- */
function backup_path(string $file): string {
    $file = basename($file);
    if (!preg_match('/^postcoral_[0-9_-]+\.tar$/', $file) || !is_file(BACKUP_DIR . '/' . $file)) fail(t('Backup not found.'), 404);
    return BACKUP_DIR . '/' . $file;
}
route('list_backups', 'GET', true, function () {
    $files = glob(BACKUP_DIR . '/postcoral_*.tar') ?: [];
    rsort($files);
    return ['backups' => array_map(fn($f) => ['name' => basename($f), 'size' => round(filesize($f) / 1048576, 1) . ' MB', 'date' => date('Y-m-d H:i', filemtime($f))], $files)];
});
route('run_backup', 'POST', true, function () {
    set_time_limit(0);
    [$code, $out] = root_script('backup.sh');
    if ($code !== 0) fail(t('Backup failed.'), 500);
    audit_log('backup_create', $out);
    return ['ok' => true];
});
route('run_restore', 'POST', true, function (array $in) {
    set_time_limit(0);
    $path = backup_path((string)($in['file'] ?? ''));
    [$code] = root_script('restore.sh', $path);
    if ($code !== 0) fail(t('Restore failed.'), 500);
    return ['ok' => true];
});
route('download_backup', 'GET', true, function () {
    $path = backup_path((string)($_GET['file'] ?? ''));
    audit_log('backup_download', basename($path));
    header('Content-Type: application/x-tar');
    header('Content-Disposition: attachment; filename="' . basename($path) . '"');
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
});

/* ---------- per-user / per-reseller backups ---------- */
const USER_BACKUP_DIR = '/opt/postcoral/backups/user';
function user_backup_path(string $file): string {
    $file = basename($file);
    if (!preg_match('/^user_[A-Za-z0-9._-]+_[0-9_-]+\.tar$/', $file) || !is_file(USER_BACKUP_DIR . '/' . $file)) fail(t('Backup not found.'), 404);
    return USER_BACKUP_DIR . '/' . $file;
}
route('list_user_backups', 'GET', true, function () {
    $files = glob(USER_BACKUP_DIR . '/user_*.tar') ?: [];
    rsort($files);
    $accounts = q("SELECT username FROM panel_users WHERE role <> 'superadmin' ORDER BY username")->fetchAll(PDO::FETCH_COLUMN);
    return [
        'accounts' => $accounts,
        'backups' => array_map(function ($f) {
            $name = basename($f);
            preg_match('/^user_(.+)_(\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2})\.tar$/', $name, $m);
            return ['name' => $name, 'username' => $m[1] ?? '', 'size' => round(filesize($f) / 1048576, 1) . ' MB', 'date' => date('Y-m-d H:i', filemtime($f))];
        }, $files),
    ];
});
route('run_user_backup', 'POST', true, function (array $in) {
    set_time_limit(0);
    $username = trim((string)($in['username'] ?? ''));
    if (!preg_match('/^[a-zA-Z0-9._-]{3,64}$/', $username) || !q('SELECT 1 FROM panel_users WHERE username = ?', [$username])->fetchColumn()) {
        fail(t('Account not found.'), 404);
    }
    [$code, $out] = root_script('backup-user.sh', $username);
    if ($code !== 0) fail($out ?: t('Backup failed.'), 500);
    audit_log('user_backup_create', $username);
    return ['ok' => true];
});
route('run_user_restore', 'POST', true, function (array $in) {
    set_time_limit(0);
    $path = user_backup_path((string)($in['file'] ?? ''));
    [$code, $out] = root_script('restore-user.sh', $path);
    if ($code !== 0) fail($out ?: t('Restore failed.'), 500);
    audit_log('user_restore', basename($path));
    return ['ok' => true];
});
route('download_user_backup', 'GET', true, function () {
    $path = user_backup_path((string)($_GET['file'] ?? ''));
    audit_log('user_backup_download', basename($path));
    header('Content-Type: application/x-tar');
    header('Content-Disposition: attachment; filename="' . basename($path) . '"');
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
});
