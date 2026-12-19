<?php
// Accounts (admin, reseller, user) and packages.

function require_manager(array $user): void {
    if (!in_array($user['role'], ['superadmin', 'reseller'], true)) fail(t('You cannot do this.'), 403);
}

/** The account, when this manager may change it. */
function managed_account(array $user, int $id): array {
    $a = account($id);
    if (!$a || ($user['role'] !== 'superadmin' && (int)$a['parent_id'] !== $user['id'])) fail(t('Account not found.'), 404);
    return $a;
}

function other_superadmins(int $id): int {
    return (int)q("SELECT COUNT(*) FROM panel_users WHERE role = 'superadmin' AND active = TRUE AND id <> ?", [$id])->fetchColumn();
}

route('accounts', 'GET', false, function (array $in, array $user) {
    require_manager($user);
    $super = $user['role'] === 'superadmin';
    $sql = 'SELECT u.id, u.username, u.email, u.role, u.parent_id, u.package_id, u.active::int AS active, u.totp_enabled::int AS totp,
        u.last_login, p.username AS parent, k.name AS package, k.max_users, k.max_domains, k.max_mailboxes, k.max_aliases, k.storage_mb, k.send_per_day
        FROM panel_users u LEFT JOIN panel_users p ON p.id = u.parent_id LEFT JOIN panel_packages k ON k.id = u.package_id';
    $rows = ($super ? q($sql . ' ORDER BY u.id') : q($sql . ' WHERE u.parent_id = ? ORDER BY u.id', [$user['id']]))->fetchAll();
    foreach ($rows as &$u) {
        $u['limits'] = [];
        foreach (PC_LIMITS as $key) { $u['limits'][$key] = $u[$key]; unset($u[$key]); }
        $u['used'] = $u['role'] === 'superadmin' ? null : account_usage((int)$u['id']);
        $u['domains'] = q('SELECT name FROM mail_domains WHERE owner_id = ? UNION SELECT domain FROM panel_domain_admins WHERE user_id = ? ORDER BY 1',
            [(int)$u['id'], (int)$u['id']])->fetchAll(PDO::FETCH_COLUMN);
    }
    unset($u);
    $domains = $super ? q('SELECT name FROM mail_domains ORDER BY name')->fetchAll(PDO::FETCH_COLUMN) : allowed_domains($user);
    $packages = ($super ? q('SELECT id, name, kind, owner_id FROM panel_packages ORDER BY name')
        : q('SELECT id, name, kind, owner_id FROM panel_packages WHERE owner_id = ? ORDER BY name', [$user['id']]))->fetchAll();
    return ['accounts' => $rows, 'domains' => $domains, 'packages' => $packages, 'me' => $user['id']];
});

route('save_account', 'POST', false, function (array $in, array $user) {
    require_manager($user);
    $super = $user['role'] === 'superadmin';
    $id = (int)($in['id'] ?? 0);
    $old = $id ? managed_account($user, $id) : null;
    $name = trim((string)($in['username'] ?? ''));
    $email = filter_var(trim((string)($in['email'] ?? '')), FILTER_VALIDATE_EMAIL);
    $role = $super && in_array($in['role'] ?? '', ['superadmin', 'reseller', 'user'], true) ? $in['role'] : 'user';
    $pw = (string)($in['password'] ?? '');
    $active = !empty($in['active']);
    $packageId = (int)($in['package_id'] ?? 0) ?: null;
    $parent = $super ? ((int)($in['parent_id'] ?? 0) ?: null) : $user['id'];
    if ($role !== 'user') $parent = null;
    if ($role === 'superadmin') $packageId = null;
    $domains = $role === 'superadmin' ? [] : array_values(array_unique(array_filter(array_map('clean_domain', (array)($in['domains'] ?? [])))));

    if (!preg_match('/^[a-zA-Z0-9._-]{3,64}$/', $name) || !$email) fail(t('Enter a valid username and email.'));
    if (($id === 0 || $pw !== '') && ($problem = password_problem($pw, $name))) fail($problem);
    if ($id === $user['id'] && ($role !== $user['role'] || !$active)) fail(t('You cannot change your own role or disable yourself.'));
    if ($old && $old['role'] === 'superadmin' && ($role !== 'superadmin' || !$active) && !other_superadmins($id)) fail(t('At least one active SuperAdmin is required.'));
    if ($old && $old['role'] === 'reseller' && $role !== 'reseller' && q('SELECT 1 FROM panel_users WHERE parent_id = ?', [$id])->fetchColumn()) {
        fail(t('This reseller still has user accounts.'));
    }
    if ($parent && !q("SELECT 1 FROM panel_users WHERE id = ? AND role = 'reseller'", [$parent])->fetchColumn()) fail(t('Account not found.'), 404);
    if ($packageId) {
        $pkg = q('SELECT kind, owner_id FROM panel_packages WHERE id = ?', [$packageId])->fetch();
        $ownerOk = $pkg && ($super ? ($pkg['owner_id'] === null || (int)$pkg['owner_id'] === $parent) : (int)$pkg['owner_id'] === $user['id']);
        if (!$ownerOk || $pkg['kind'] !== $role) fail(t('Choose a package that fits this account.'));
    }
    if (!$super && !$packageId) fail(t('Choose a package for this user.'));
    if (!$super) {
        $mine = allowed_domains($user);
        foreach ($domains as $d) if (!in_array($d, $mine, true)) fail(t('You do not manage this domain.'), 403);
    }
    if (q('SELECT 1 FROM panel_users WHERE (username = ? OR email = ?) AND id <> ?', [$name, $email, $id])->fetchColumn()) fail(t('Username or email is already used.'), 409);

    $id = with_limit_lock(function () use ($id, $name, $email, $role, $active, $pw, $packageId, $parent, $domains, $super, $user) {
        if (!$id && $parent) check_limit($parent, 'max_users');
        if ($id > 0) {
            q('UPDATE panel_users SET username = ?, email = ?, role = ?, active = ?, package_id = ?, parent_id = ?, session_version = session_version + 1 WHERE id = ?',
                [$name, $email, $role, $active, $packageId, $parent, $id]);
            if ($pw !== '') {
                q('UPDATE panel_users SET password_hash = ? WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), $id]);
                q('DELETE FROM panel_trusted_devices WHERE user_id = ?', [$id]);
            }
        } else {
            $id = (int)q('INSERT INTO panel_users (username, email, password_hash, role, active, package_id, parent_id) VALUES (?, ?, ?, ?, ?, ?, ?) RETURNING id',
                [$name, $email, password_hash($pw, PASSWORD_DEFAULT), $role, $active, $packageId, $parent])->fetchColumn();
        }
        q('DELETE FROM panel_domain_admins WHERE user_id = ?', [$id]);
        // Domains taken away from this account go back to its reseller (or to the administrator)
        $back = $super ? $parent : $user['id'];
        foreach (q('SELECT name FROM mail_domains WHERE owner_id = ?', [$id])->fetchAll(PDO::FETCH_COLUMN) as $d) {
            if (!in_array($d, $domains, true)) q('UPDATE mail_domains SET owner_id = ? WHERE name = ?', [$back, $d]);
        }
        foreach ($domains as $d) q('UPDATE mail_domains SET owner_id = ? WHERE name = ?', [$id, $d]);
        if ($domains) check_all_limits($id);
        return $id;
    });
    refresh_suspensions();
    if ($id === $user['id']) $_SESSION['sv'] = (int)q('SELECT session_version FROM panel_users WHERE id = ?', [$id])->fetchColumn();
    audit_log('save_account', $name, $role);
    return ['ok' => true];
});

route('delete_account', 'POST', false, function (array $in, array $user) {
    require_manager($user);
    $id = (int)($in['id'] ?? 0);
    if ($id === $user['id']) fail(t('You cannot delete your own account.'));
    $a = managed_account($user, $id);
    if ($a['role'] === 'superadmin' && !other_superadmins($id)) fail(t('At least one active SuperAdmin is required.'));
    if (q('SELECT 1 FROM panel_users WHERE parent_id = ?', [$id])->fetchColumn()) fail(t('This reseller still has user accounts.'));
    with_limit_lock(function () use ($id, $a) {
        q('UPDATE mail_domains SET owner_id = ? WHERE owner_id = ?', [$a['parent_id'] ? (int)$a['parent_id'] : null, $id]);
        q('DELETE FROM panel_users WHERE id = ?', [$id]);
    });
    refresh_suspensions();
    audit_log('delete_account', $a['username']);
    return ['ok' => true];
});

route('reset_account_2fa', 'POST', false, function (array $in, array $user) {
    require_manager($user);
    $a = managed_account($user, (int)($in['id'] ?? 0));
    q("UPDATE panel_users SET totp_enabled = FALSE, totp_secret = '', totp_backup = '[]', session_version = session_version + 1 WHERE id = ?", [(int)$a['id']]);
    q('DELETE FROM panel_trusted_devices WHERE user_id = ?', [(int)$a['id']]);
    audit_log('reset_account_2fa', $a['username']);
    return ['ok' => true];
});

route('packages', 'GET', false, function (array $in, array $user) {
    require_manager($user);
    $sql = 'SELECT k.*, o.username AS owner, (SELECT COUNT(*) FROM panel_users u WHERE u.package_id = k.id) AS accounts
        FROM panel_packages k LEFT JOIN panel_users o ON o.id = k.owner_id';
    $rows = ($user['role'] === 'superadmin' ? q($sql . ' ORDER BY k.kind, k.name') : q($sql . ' WHERE k.owner_id = ? ORDER BY k.name', [$user['id']]))->fetchAll();
    return ['packages' => $rows];
});

route('save_package', 'POST', false, function (array $in, array $user) {
    require_manager($user);
    $super = $user['role'] === 'superadmin';
    $id = (int)($in['id'] ?? 0);
    $name = mb_substr(trim((string)($in['name'] ?? '')), 0, 80);
    if ($name === '') fail(t('Give the package a name.'));
    $kind = $super && ($in['kind'] ?? '') === 'reseller' ? 'reseller' : 'user';
    $values = [];
    foreach (PC_LIMITS as $key) {
        $raw = trim((string)($in[$key] ?? ''));
        if ($raw !== '' && (!ctype_digit($raw) || strlen($raw) > 10)) fail(t('Limits must be whole numbers. Leave empty for unlimited.'));
        $values[$key] = $raw === '' ? null : (int)min((int)$raw, $key === 'storage_mb' ? 9999999999 : 2000000000);
    }
    if ($kind === 'user') $values['max_users'] = null;
    if ($id) {
        $old = q('SELECT owner_id, kind FROM panel_packages WHERE id = ?', [$id])->fetch();
        if (!$old || (!$super && (int)$old['owner_id'] !== $user['id'])) fail(t('Package not found.'), 404);
        if ($old['kind'] !== $kind && q('SELECT 1 FROM panel_users WHERE package_id = ?', [$id])->fetchColumn()) fail(t('This package is in use, so its type cannot change.'));
        q('UPDATE panel_packages SET name = ?, kind = ?, max_users = ?, max_domains = ?, max_mailboxes = ?, max_aliases = ?, storage_mb = ?, send_per_day = ? WHERE id = ?',
            [$name, $kind, ...array_values($values), $id]);
    } else {
        q('INSERT INTO panel_packages (name, kind, owner_id, max_users, max_domains, max_mailboxes, max_aliases, storage_mb, send_per_day) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$name, $kind, $super ? null : $user['id'], ...array_values($values)]);
    }
    audit_log('save_package', $name);
    return ['ok' => true];
});

route('delete_package', 'POST', false, function (array $in, array $user) {
    require_manager($user);
    $id = (int)($in['id'] ?? 0);
    $pkg = q('SELECT name, owner_id FROM panel_packages WHERE id = ?', [$id])->fetch();
    if (!$pkg || ($user['role'] !== 'superadmin' && (int)$pkg['owner_id'] !== $user['id'])) fail(t('Package not found.'), 404);
    if (q('SELECT 1 FROM panel_users WHERE package_id = ?', [$id])->fetchColumn()) fail(t('This package is in use. Move its accounts to another package first.'));
    q('DELETE FROM panel_packages WHERE id = ?', [$id]);
    audit_log('delete_package', $pkg['name']);
    return ['ok' => true];
});
