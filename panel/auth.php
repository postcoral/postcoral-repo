<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/totp.php';
require_once __DIR__ . '/lib/accounts.php';

if (PHP_SAPI !== 'cli') {
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
}

function is_https(): bool { return !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'; }

if (defined('PC_NO_SESSION')) {
    $_SESSION = [];   // API keys: no browser session or cookie
} elseif (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    session_name('pc_session');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Strict']);
    session_start();
}
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));

function csrf_token(): string { return $_SESSION['csrf']; }

function csrf_ok(): bool {
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf_token'] ?? '';
    return is_string($token) && hash_equals($_SESSION['csrf'] ?? '', $token);
}

function theme(): string {
    $v = $_COOKIE['pc_theme'] ?? setting('default_theme');
    return $v === 'dark' ? 'dark' : 'light';
}

/* ---------- IP allow list ---------- */
function ip_in_range(string $ip, string $range): bool {
    [$net, $bits] = array_pad(explode('/', $range, 2), 2, null);
    $a = @inet_pton($ip);
    $b = @inet_pton($net);
    if ($a === false || $b === false || strlen($a) !== strlen($b)) return false;
    $max = strlen($a) * 8;
    $bits = $bits === null ? $max : max(0, min($max, (int)$bits));
    $full = intdiv($bits, 8);
    if (substr($a, 0, $full) !== substr($b, 0, $full)) return false;
    if ($bits % 8 === 0) return true;
    $mask = (0xFF << (8 - $bits % 8)) & 0xFF;
    return (ord($a[$full]) & $mask) === (ord($b[$full]) & $mask);
}

function ip_list(string $raw): array { return array_values(array_filter(preg_split('/[\s,]+/', $raw))); }

function ip_allowed(string $ip, string $raw): bool {
    $list = ip_list($raw);
    if (!$list) return true;
    foreach ($list as $range) if (ip_in_range($ip, $range)) return true;
    return false;
}

function enforce_ip_allowlist(): void {
    if (PHP_SAPI !== 'cli' && !ip_allowed(client_ip(), setting('ip_allowlist'))) {
        http_response_code(403);
        exit('403 Forbidden');
    }
}

/* ---------- brute force protection ---------- */
function failed_count(string $where, array $params): int {
    return (int)q("SELECT COUNT(*) FROM panel_login_attempts WHERE result = 'failed' AND created_at > NOW() - INTERVAL '1 hour' AND $where", $params)->fetchColumn();
}

function login_locked(string $username): bool {
    $max = max(3, (int)setting('lock_attempts'));
    $ip = client_ip();
    return failed_count('ip = ? AND LOWER(username) = LOWER(?)', [$ip, $username]) >= $max
        || failed_count('ip = ?', [$ip]) >= $max * 4;
}

function record_attempt(string $username, string $result): void {
    q('INSERT INTO panel_login_attempts (username, ip, result) VALUES (?, ?, ?)', [mb_substr($username, 0, 190), client_ip(), $result]);
    if ($result === 'failed' && login_locked($username)) {
        emit_event('security.login_blocked', ['username' => $username, 'ip' => client_ip()]);
    }
}

/* ---------- trusted devices ---------- */
function device_is_trusted(int $userId): bool {
    $tok = (string)($_COOKIE['pc_device'] ?? '');
    if ($tok === '') return false;
    return (bool)q('SELECT 1 FROM panel_trusted_devices WHERE token_hash = ? AND user_id = ? AND expires_at > NOW()', [hash('sha256', $tok), $userId])->fetchColumn();
}

function trust_device(int $userId): void {
    $tok = bin2hex(random_bytes(32));
    q("INSERT INTO panel_trusted_devices (token_hash, user_id, expires_at) VALUES (?, ?, NOW() + INTERVAL '30 days')", [hash('sha256', $tok), $userId]);
    setcookie('pc_device', $tok, ['expires' => time() + 30 * 86400, 'path' => '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Strict']);
}

/* ---------- sessions ---------- */
function complete_login(array $user): void {
    session_regenerate_id(true);
    unset($_SESSION['pending']);
    $_SESSION['uid'] = (int)$user['id'];
    $_SESSION['sv'] = (int)$user['session_version'];
    $_SESSION['last'] = time();
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    q('UPDATE panel_users SET last_login = NOW() WHERE id = ?', [(int)$user['id']]);
    q("DELETE FROM panel_login_attempts WHERE result = 'failed' AND ip = ? AND LOWER(username) = LOWER(?)", [client_ip(), $user['username']]);
    record_attempt($user['username'], 'success');
    audit_log('login', $user['username']);
}

/** Re-reads the account on every request so disabling or password changes apply at once. */
function current_user(): ?array {
    static $user = false;
    if ($user !== false) return $user;
    $user = null;
    if (empty($_SESSION['uid'])) return null;
    $idle = max(5, (int)setting('idle_minutes')) * 60;
    if (time() - (int)($_SESSION['last'] ?? 0) > $idle) { $_SESSION = []; return null; }
    // A user of a suspended reseller is signed out too
    $row = q('SELECT u.id, u.username, u.email, u.role, u.session_version, u.totp_enabled FROM panel_users u LEFT JOIN panel_users p ON p.id = u.parent_id
        WHERE u.id = ? AND u.active = TRUE AND (p.id IS NULL OR p.active = TRUE)', [(int)$_SESSION['uid']])->fetch();
    if (!$row || (int)$row['session_version'] !== (int)($_SESSION['sv'] ?? 0)) { $_SESSION = []; return null; }
    $_SESSION['last'] = time();
    $row['id'] = (int)$row['id'];
    $row['totp_enabled'] = (bool)$row['totp_enabled'];
    return $user = $row;
}

function must_setup_2fa(array $user): bool { return setting('require_2fa') === '1' && !$user['totp_enabled']; }

function allowed_domains(array $user): ?array {
    if ($user['role'] === 'superadmin') return null;
    $in = id_list(tree_ids((int)$user['id']));
    return q("SELECT name FROM mail_domains WHERE owner_id IN ($in)
        UNION SELECT domain FROM panel_domain_admins WHERE user_id = ? ORDER BY 1", [$user['id']])->fetchAll(PDO::FETCH_COLUMN);
}

function assert_domain_access(array $user, string $domain): string {
    $domain = clean_domain($domain);
    if ($domain === '') fail(t('Choose a valid domain.'));
    if ($user['role'] !== 'superadmin' && !in_array($domain, allowed_domains($user), true)) fail(t('You do not manage this domain.'), 403);
    return $domain;
}

function audit_log(string $action, string $target = '', string $details = ''): void {
    $name = current_user()['username'] ?? ($_SESSION['audit_name'] ?? 'system');
    q('INSERT INTO panel_audit_logs (username, action, target, details, ip_address) VALUES (?, ?, ?, ?, ?)',
        [mb_substr($name, 0, 64), mb_substr($action, 0, 64), mb_substr($target, 0, 255), $details, client_ip()]);
}
