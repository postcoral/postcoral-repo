<?php
require_once __DIR__ . '/../qr.php';

/* ---------- own account: two-factor ---------- */
route('totp_start', 'POST', false, function (array $in, array $user) {
    if ($user['totp_enabled']) fail(t('2FA is already on.'));
    $secret = $_SESSION['totp_new'] = totp_new_secret();
    $issuer = rawurlencode(mb_substr(setting('app_name'), 0, 24));
    $uri = 'otpauth://totp/' . $issuer . ':' . rawurlencode($user['username']) . '?secret=' . $secret . '&issuer=' . $issuer;
    return ['secret' => trim(chunk_split($secret, 4, ' ')), 'qr' => qr_svg($uri, 180)];
});

route('totp_confirm', 'POST', false, function (array $in, array $user) {
    $secret = (string)($_SESSION['totp_new'] ?? '');
    $step = $secret !== '' ? totp_verify($secret, (string)($in['code'] ?? '')) : null;
    if ($step === null) fail(t('Wrong code. Please try again.'));
    [$plain, $hashed] = backup_codes();
    q('UPDATE panel_users SET totp_secret = ?, totp_enabled = TRUE, totp_backup = ?, totp_last_step = ? WHERE id = ?',
        [encrypt_secret($secret), json_encode($hashed), $step, $user['id']]);
    unset($_SESSION['totp_new']);
    audit_log('2fa_enabled', $user['username']);
    return ['ok' => true, 'backup_codes' => $plain];
});

route('totp_disable', 'POST', false, function (array $in, array $user) {
    if (setting('require_2fa') === '1') fail(t('2FA is required for all admins and cannot be turned off.'));
    $hash = q('SELECT password_hash FROM panel_users WHERE id = ?', [$user['id']])->fetchColumn();
    if (!password_verify((string)($in['password'] ?? ''), $hash)) fail(t('Wrong password.'));
    q("UPDATE panel_users SET totp_enabled = FALSE, totp_secret = '', totp_backup = '[]' WHERE id = ?", [$user['id']]);
    q('DELETE FROM panel_trusted_devices WHERE user_id = ?', [$user['id']]);
    audit_log('2fa_disabled', $user['username']);
    return ['ok' => true];
});

route('change_own_password', 'POST', false, function (array $in, array $user) {
    $hash = q('SELECT password_hash FROM panel_users WHERE id = ?', [$user['id']])->fetchColumn();
    if (!password_verify((string)($in['current'] ?? ''), $hash)) fail(t('Wrong password.'));
    $pw = (string)($in['password'] ?? '');
    if ($problem = password_problem($pw, $user['username'])) fail($problem);
    $sv = (int)q('UPDATE panel_users SET password_hash = ?, session_version = session_version + 1 WHERE id = ? RETURNING session_version',
        [password_hash($pw, PASSWORD_DEFAULT), $user['id']])->fetchColumn();
    q('DELETE FROM panel_trusted_devices WHERE user_id = ?', [$user['id']]);
    $_SESSION['sv'] = $sv;
    audit_log('change_own_password', $user['username']);
    return ['ok' => true];
});

/* ---------- security center ---------- */
route('security', 'GET', true, function (array $in, array $user) {
    $s = settings();
    return [
        'require_2fa' => $s['require_2fa'] === '1', 'lock_attempts' => (int)$s['lock_attempts'], 'idle_minutes' => (int)$s['idle_minutes'],
        'ip_allowlist' => $s['ip_allowlist'], 'your_ip' => client_ip(),
        'password_min' => (int)$s['password_min'], 'send_limit_hour' => (int)$s['send_limit_hour'],
        'admins' => (int)q('SELECT COUNT(*) FROM panel_users WHERE active = TRUE')->fetchColumn(),
        'admins_2fa' => (int)q('SELECT COUNT(*) FROM panel_users WHERE active = TRUE AND totp_enabled = TRUE')->fetchColumn(),
        'blocked_today' => (int)q("SELECT COUNT(*) FROM panel_login_attempts WHERE result <> 'success' AND created_at > NOW() - INTERVAL '24 hours'")->fetchColumn(),
        'signins' => q('SELECT username, ip, result, created_at FROM panel_login_attempts ORDER BY id DESC LIMIT 15')->fetchAll(),
    ];
});

route('save_security', 'POST', true, function (array $in) {
    $list = ip_list((string)($in['ip_allowlist'] ?? ''));
    foreach ($list as $range) {
        [$ip, $bits] = array_pad(explode('/', $range, 2), 2, null);
        if (!filter_var($ip, FILTER_VALIDATE_IP) || ($bits !== null && (!ctype_digit($bits) || (int)$bits > 128 || (int)$bits < 8))) fail(t('Invalid IP address:') . ' ' . $range);
    }
    if ($list && !ip_allowed(client_ip(), implode(' ', $list))) fail(t('Add your own IP address first, or you would be locked out:') . ' ' . client_ip());
    save_setting('require_2fa', !empty($in['require_2fa']) ? '1' : '0');
    save_setting('lock_attempts', (string)max(3, min(20, (int)($in['lock_attempts'] ?? 5))));
    save_setting('idle_minutes', (string)max(5, min(1440, (int)($in['idle_minutes'] ?? 30))));
    save_setting('ip_allowlist', implode(' ', $list));
    save_setting('password_min', (string)max(8, min(64, (int)($in['password_min'] ?? 10))));
    save_setting('send_limit_hour', (string)max(10, min(100000, (int)($in['send_limit_hour'] ?? 200))));
    settings(true);
    root_script('sync-mail.sh');
    audit_log('save_security');
    return ['ok' => true];
});

route('unlock_ip', 'POST', true, function (array $in) {
    q("DELETE FROM panel_login_attempts WHERE ip = ? AND result <> 'success'", [(string)($in['ip'] ?? '')]);
    audit_log('unlock_ip', (string)($in['ip'] ?? ''));
    return ['ok' => true];
});

/* ---------- admins ---------- */
route('list_admins', 'GET', true, function () {
    $users = db()->query('SELECT id, username, email, role, active::int AS active, totp_enabled::int AS totp, last_login FROM panel_users ORDER BY id')->fetchAll();
    $map = [];
    foreach (db()->query('SELECT user_id, domain FROM panel_domain_admins')->fetchAll() as $r) $map[$r['user_id']][] = $r['domain'];
    foreach ($users as &$u) $u['domains'] = $map[$u['id']] ?? [];
    return ['admins' => $users];
});

function other_superadmins(int $id): int {
    return (int)q("SELECT COUNT(*) FROM panel_users WHERE role = 'superadmin' AND active = TRUE AND id <> ?", [$id])->fetchColumn();
}

route('save_admin', 'POST', true, function (array $in, array $user) {
    $id = (int)($in['id'] ?? 0);
    $name = trim((string)($in['username'] ?? ''));
    $email = filter_var(trim((string)($in['email'] ?? '')), FILTER_VALIDATE_EMAIL);
    $role = ($in['role'] ?? '') === 'superadmin' ? 'superadmin' : 'domainadmin';
    $pw = (string)($in['password'] ?? '');
    $active = !empty($in['active']);
    $domains = array_values(array_unique(array_filter(array_map('clean_domain', (array)($in['domains'] ?? [])))));
    if (!preg_match('/^[a-zA-Z0-9._-]{3,64}$/', $name) || !$email) fail(t('Enter a valid username and email.'));
    if (($id === 0 || $pw !== '') && ($problem = password_problem($pw, $name))) fail($problem);
    if ($id > 0 && ($role !== 'superadmin' || !$active) && !other_superadmins($id)) fail(t('At least one active SuperAdmin is required.'));
    if (q('SELECT 1 FROM panel_users WHERE (username = ? OR email = ?) AND id <> ?', [$name, $email, $id])->fetchColumn()) fail(t('Username or email is already used.'), 409);
    db()->beginTransaction();
    if ($id > 0) {
        q('UPDATE panel_users SET username = ?, email = ?, role = ?, active = ?, session_version = session_version + 1 WHERE id = ?', [$name, $email, $role, $active, $id]);
        if ($pw !== '') {
            q('UPDATE panel_users SET password_hash = ? WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), $id]);
            q('DELETE FROM panel_trusted_devices WHERE user_id = ?', [$id]);
        }
    } else {
        $id = (int)q('INSERT INTO panel_users (username, email, password_hash, role, active) VALUES (?, ?, ?, ?, ?) RETURNING id',
            [$name, $email, password_hash($pw, PASSWORD_DEFAULT), $role, $active])->fetchColumn();
    }
    q('DELETE FROM panel_domain_admins WHERE user_id = ?', [$id]);
    if ($role === 'domainadmin') foreach ($domains as $d) q('INSERT INTO panel_domain_admins (user_id, domain) VALUES (?, ?)', [$id, $d]);
    db()->commit();
    if ($id === $user['id']) $_SESSION['sv'] = (int)q('SELECT session_version FROM panel_users WHERE id = ?', [$id])->fetchColumn();
    audit_log('save_admin', $name, $role);
    return ['ok' => true];
});

route('delete_admin', 'POST', true, function (array $in, array $user) {
    $id = (int)($in['id'] ?? 0);
    if ($id === $user['id']) fail(t('You cannot delete your own account.'));
    if (!other_superadmins($id)) fail(t('At least one active SuperAdmin is required.'));
    q('DELETE FROM panel_users WHERE id = ?', [$id]);
    audit_log('delete_admin', (string)$id);
    return ['ok' => true];
});

route('reset_admin_2fa', 'POST', true, function (array $in) {
    $id = (int)($in['id'] ?? 0);
    q("UPDATE panel_users SET totp_enabled = FALSE, totp_secret = '', totp_backup = '[]', session_version = session_version + 1 WHERE id = ?", [$id]);
    q('DELETE FROM panel_trusted_devices WHERE user_id = ?', [$id]);
    audit_log('reset_admin_2fa', (string)$id);
    return ['ok' => true];
});

/* ---------- settings / system ---------- */
route('save_settings', 'POST', true, function () {
    $name = trim((string)($_POST['app_name'] ?? ''));
    $tagline = trim((string)($_POST['app_tagline'] ?? ''));
    $accent = trim((string)($_POST['accent_color'] ?? ''));
    if ($name === '' || mb_strlen($name) > 48) fail(t('App name must be 1 to 48 characters.'));
    if ($accent !== '' && !preg_match('/^#[0-9A-Fa-f]{6}$/', $accent)) fail(t('Invalid color.'));
    if (!empty($_FILES['logo_file']) && $_FILES['logo_file']['error'] !== UPLOAD_ERR_NO_FILE) {
        $f = $_FILES['logo_file'];
        $info = $f['error'] === UPLOAD_ERR_OK && $f['size'] <= 2 * 1024 * 1024 ? @getimagesize($f['tmp_name']) : false;
        $ext = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? '';
        if ($ext === '') fail(t('Logo must be a PNG, JPG or WebP image under 2 MB.'));
        $dest = 'uploads/brand_logo_' . time() . '.' . $ext;
        if (!move_uploaded_file($f['tmp_name'], __DIR__ . '/../' . $dest)) fail(t('The logo could not be saved.'), 500);
        chmod(__DIR__ . '/../' . $dest, 0644);
        save_setting('logo_type', 'upload');
        save_setting('logo_value', $dest);
    } elseif (!empty($_POST['reset_logo'])) {
        save_setting('logo_type', 'default');
        save_setting('logo_value', '');
    }
    save_setting('app_name', $name);
    save_setting('app_tagline', mb_substr($tagline, 0, 80));
    save_setting('accent_color', strtoupper($accent));
    save_setting('default_theme', ($_POST['default_theme'] ?? '') === 'dark' ? 'dark' : 'light');
    save_setting('default_lang', isset(PC_LANGS[$_POST['default_lang'] ?? '']) ? $_POST['default_lang'] : 'en');
    save_setting('sea_background', !empty($_POST['sea_background']) ? '1' : '0');
    save_setting('default_quota', (string)max(64, min(1048576, (int)($_POST['default_quota'] ?? 2048))));
    audit_log('save_settings', $name);
    return ['ok' => true];
});
