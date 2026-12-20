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

/* ---------- settings / system ---------- */
route('save_backup_keep', 'POST', true, function (array $in) {
    $keep = (int)($in['backup_keep'] ?? 14);
    if (!in_array($keep, [1, 3, 7, 14], true)) fail(t('Invalid value.'));
    save_setting('backup_keep', (string)$keep);
    audit_log('save_settings', 'backup_keep=' . $keep);
    return ['ok' => true];
});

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

route('save_dns', 'POST', true, function (array $in) {
    $ns1 = trim(strtolower((string)($in['dns_ns1'] ?? '')), '. ');
    $ns2 = trim(strtolower((string)($in['dns_ns2'] ?? '')), '. ');
    $hm = trim((string)($in['dns_hostmaster'] ?? ''));
    $selector = trim((string)($in['dkim_selector'] ?? ''));
    $spfExtra = trim((string)($in['spf_extra'] ?? ''));
    $spfOverride = trim((string)($in['spf_override'] ?? ''));
    $dmarcTpl = trim((string)($in['dmarc_template'] ?? ''));
    $hostRe = '/^(?!-)[a-z0-9-]{1,63}(?<!-)(\.(?!-)[a-z0-9-]{1,63}(?<!-))+$/';
    if ($ns1 !== '' && !preg_match($hostRe, $ns1)) fail(t('Nameserver 1 is not a valid hostname.'));
    if ($ns2 !== '' && !preg_match($hostRe, $ns2)) fail(t('Nameserver 2 is not a valid hostname.'));
    if ($hm !== '' && !filter_var($hm, FILTER_VALIDATE_EMAIL)) fail(t('Hostmaster email is not valid.'));
    if ($selector !== '' && !preg_match('/^[a-z0-9]{1,32}$/i', $selector)) fail(t('DKIM selector may only contain letters and numbers.'));
    if ($dmarcTpl !== '' && !str_contains($dmarcTpl, 'v=DMARC1')) fail(t('The DMARC record must start with v=DMARC1.'));
    if ($spfExtra !== '') {
        if (preg_match('/["\']/', $spfExtra)) fail(t('The extra SPF field should not contain quote marks.'));
        if (preg_match('/\bv=spf1\b/i', $spfExtra) || preg_match('/(?:^|\s)[+\-~?]?all\b/i', $spfExtra)) {
            fail(t('Paste only an extra mechanism here (like include:example.com), not a full SPF record - v=spf1 and ~all are added automatically.'));
        }
        $mechRe = '/^[+\-~?]?(?:a|mx|ptr)(?::[a-z0-9._-]+)?(?:\/[0-9]{1,3})?$|^[+\-~?]?(?:include|exists):[a-z0-9._-]+$|^[+\-~?]?ip4:[0-9.\/]+$|^[+\-~?]?ip6:[0-9a-f:\/]+$/i';
        foreach (preg_split('/\s+/', $spfExtra) as $tok) {
            if (!preg_match($mechRe, $tok)) fail(t('Not a valid SPF mechanism:') . ' ' . $tok);
        }
    }
    if ($spfOverride !== '') {
        if (!preg_match('/^v=spf1\b/i', $spfOverride)) fail(t('The full SPF record must start with v=spf1.'));
        if (preg_match('/["\']/', $spfOverride)) fail(t('The SPF record should not contain quote marks.'));
        if (mb_strlen($spfOverride) > 450) fail(t('That SPF record is too long.'));
    }
    save_setting('dns_ns1', $ns1);
    save_setting('dns_ns2', $ns2);
    save_setting('dns_hostmaster', $hm);
    save_setting('dkim_selector', $selector !== '' ? $selector : 'mail');
    save_setting('spf_extra', $spfExtra);
    save_setting('spf_override', $spfOverride);
    save_setting('dmarc_template', $dmarcTpl !== '' ? $dmarcTpl : 'v=DMARC1; p=quarantine; rua=mailto:postmaster@{domain}');
    settings(true);
    $domains = q('SELECT name FROM mail_domains')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($domains as $d) dns_repair_zone($d);
    audit_log('save_dns', count($domains) . ' domains');
    return ['ok' => true, 'repaired' => count($domains)];
});
