<?php
// Run by cron as root: worker.php events | watch | migrate
require __DIR__ . '/../panel/config.php';
require __DIR__ . '/maildir.php';

$job = $argv[1] ?? '';
$lock = fopen("/run/postcoral-$job.lock", 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) exit(0);

if ($job === 'events') {
    $rows = q('SELECT e.id, e.payload, e.webhook_id, w.url, w.secret FROM panel_events e JOIN panel_webhooks w ON w.id = e.webhook_id WHERE e.tries < 5 ORDER BY e.id LIMIT 40')->fetchAll();
    foreach ($rows as $e) {
        [$ok, $status] = deliver_webhook($e['url'], $e['secret'], $e['payload']);
        q($ok ? 'DELETE FROM panel_events WHERE id = ?' : 'UPDATE panel_events SET tries = tries + 1 WHERE id = ?', [(int)$e['id']]);
        q('UPDATE panel_webhooks SET last_status = ? WHERE id = ?', [$status, (int)$e['webhook_id']]);
    }
    q("DELETE FROM panel_events WHERE created_at < NOW() - INTERVAL '2 days'");
    q("DELETE FROM panel_login_attempts WHERE created_at < NOW() - INTERVAL '30 days'");
    q('DELETE FROM panel_trusted_devices WHERE expires_at < NOW()');
    q('DELETE FROM panel_send_counts WHERE day < CURRENT_DATE - 60');
}

if ($job === 'watch') {
    $boxes = [];
    foreach (q('SELECT events, watch FROM panel_webhooks')->fetchAll() as $w) {
        if (in_array('email.received', explode(',', $w['events']), true)) foreach (array_filter(explode(',', $w['watch'])) as $b) $boxes[$b] = true;
    }
    foreach (array_keys($boxes) as $box) {
        $first = !q("SELECT 1 FROM panel_seen_mail WHERE mailbox = ? AND msg_id = '__init__'", [$box])->fetchColumn();
        foreach (maildir_files($box) as $id => [$file, $mtime]) {
            if ($mtime < time() - 2 * 86400) break;
            $new = q('INSERT INTO panel_seen_mail (mailbox, msg_id) VALUES (?, ?) ON CONFLICT DO NOTHING', [$box, mb_substr((string)$id, 0, 190)])->rowCount();
            if ($new && !$first) {
                $m = maildir_summary((string)$id, $file);
                emit_event('email.received', ['mailbox' => $box, 'id' => $m['id'], 'from' => $m['from'], 'subject' => $m['subject'], 'date' => $m['date']]);
            }
        }
        if ($first) q("INSERT INTO panel_seen_mail (mailbox, msg_id) VALUES (?, '__init__') ON CONFLICT DO NOTHING", [$box]);
    }
    q("DELETE FROM panel_seen_mail WHERE msg_id <> '__init__' AND seen_at < NOW() - INTERVAL '7 days'");
}

if ($job === 'migrate') {
    // The lock guarantees no copy is running, so a 'running' row is left over from a restart
    q("UPDATE panel_migrations SET status = 'failed', secret = '', log = 'Interrupted' WHERE status = 'running'");
    $m = q("SELECT * FROM panel_migrations WHERE status = 'queued' ORDER BY id LIMIT 1")->fetch();
    if (!$m) exit(0);
    q("UPDATE panel_migrations SET status = 'running' WHERE id = ?", [(int)$m['id']]);
    $quote = fn(string $v) => '"' . addcslashes($v, '"\\') . '"';
    // Dovecot 2.4 renamed the certificate check; RHEL keeps its CA list in one file
    $is24 = (bool)preg_match('/^2\.([4-9]|\d\d)/', trim(run_cmd(['dovecot', '--version'])[1]));
    $ca = is_file('/etc/pki/tls/certs/ca-bundle.crt') ? 'ssl_client_ca_file = /etc/pki/tls/certs/ca-bundle.crt' : 'ssl_client_ca_dir = /etc/ssl/certs';
    $verify = ($is24 ? 'ssl_client_require_valid_cert = yes' : 'imapc_ssl_verify = yes') . "\n$ca\n";
    $conf = tempnam('/run', 'pcmig');
    chmod($conf, 0600);
    file_put_contents($conf, "!include /etc/dovecot/dovecot.conf\n"
        . "imapc_host = {$m['host']}\nimapc_port = {$m['port']}\n"
        . 'imapc_ssl = ' . ($m['security'] === 'starttls' ? 'starttls' : 'imaps') . "\n"
        . $verify
        . 'imapc_user = ' . $quote($m['remote_user']) . "\n"
        . 'imapc_password = ' . $quote(decrypt_secret($m['secret'])) . "\n"
        . ($is24 ? '' : "imapc_features = rfc822.size fetch-headers\n"));
    // -1 -R = one-way copy from the old server; nothing is deleted on either side
    [$code, $log] = run_cmd(['timeout', '43200', 'doveadm', '-c', $conf, 'sync', '-1', '-R', '-u', $m['mailbox'], 'imapc:']);
    @unlink($conf);
    q("UPDATE panel_migrations SET status = ?, secret = '', log = ?, finished_at = NOW() WHERE id = ?",
        [$code === 0 ? 'done' : 'failed', mb_substr($log, -1500), (int)$m['id']]);
}
