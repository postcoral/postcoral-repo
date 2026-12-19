<?php
/* ---------- IP management: sending IPs, shared or dedicated to a user/reseller ---------- */

route('list_ips', 'GET', true, function () {
    ensure_ip_seeded();
    $rows = q("SELECT i.id, i.address, i.version, i.kind, i.owner_id, i.active::int AS active, i.auto_detected::int AS auto_detected, o.username AS owner
        FROM mail_ips i LEFT JOIN panel_users o ON o.id = i.owner_id ORDER BY i.version, i.id")->fetchAll();
    $owners = q("SELECT id, username, role FROM panel_users WHERE role <> 'superadmin' ORDER BY username")->fetchAll();
    return ['ips' => $rows, 'owners' => $owners, 'detected_ipv6' => server_ipv6()];
});

route('add_ip', 'POST', true, function (array $in) {
    $addr = trim((string)($in['address'] ?? ''));
    if (filter_var($addr, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) $version = 4;
    elseif (filter_var($addr, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) $version = 6;
    else fail(t('Enter a valid IPv4 or IPv6 address.'));
    $new = q('INSERT INTO mail_ips (address, version, kind) VALUES (?, ?, ?) ON CONFLICT (address) DO NOTHING RETURNING id', [$addr, $version, 'shared'])->fetchColumn();
    if (!$new) fail(t('This IP address is already in the list.'), 409);
    audit_log('add_ip', $addr);
    return ['ok' => true];
});

route('save_ip', 'POST', true, function (array $in) {
    $id = (int)($in['id'] ?? 0);
    $row = q('SELECT id FROM mail_ips WHERE id = ?', [$id])->fetch();
    if (!$row) fail(t('IP not found.'), 404);
    $kind = ($in['kind'] ?? '') === 'dedicated' ? 'dedicated' : 'shared';
    $ownerId = $kind === 'dedicated' ? (int)($in['owner_id'] ?? 0) : null;
    if ($kind === 'dedicated') {
        if (!$ownerId || !q("SELECT 1 FROM panel_users WHERE id = ? AND role <> 'superadmin'", [$ownerId])->fetchColumn()) {
            fail(t('Choose who this IP is dedicated to.'));
        }
    }
    $active = !empty($in['active']) ? 1 : 0;
    q('UPDATE mail_ips SET kind = ?, owner_id = ?, active = ? WHERE id = ?', [$kind, $ownerId, $active, $id]);
    root_script('sync-mail.sh');
    audit_log('save_ip', (string)$id);
    return ['ok' => true];
});

route('delete_ip', 'POST', true, function (array $in) {
    $id = (int)($in['id'] ?? 0);
    $row = q('SELECT address, auto_detected::int AS auto_detected FROM mail_ips WHERE id = ?', [$id])->fetch();
    if (!$row) fail(t('IP not found.'), 404);
    if ((int)$row['auto_detected'] === 1 && $row['address'] === SERVER_IP) {
        fail(t('This is the server\u2019s own primary IP and cannot be removed.'));
    }
    q('DELETE FROM mail_ips WHERE id = ?', [$id]);
    root_script('sync-mail.sh');
    audit_log('delete_ip', $row['address']);
    return ['ok' => true];
});

route('detect_ipv6', 'POST', true, function () {
    $v6 = server_ipv6();
    if (!$v6) return ['ok' => true, 'found' => false];
    ensure_ip_seeded();
    return ['ok' => true, 'found' => true, 'address' => $v6];
});
