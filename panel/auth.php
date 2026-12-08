<?php
require_once __DIR__ . '/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function csrf_token(): string {
    return $_SESSION['csrf_token'];
}

function verify_csrf(): void {
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        json_response(['error' => 'Invalid CSRF token'], 403);
    }
}

function current_user(): ?array {
    return $_SESSION['user'] ?? null;
}

function require_web_auth(): array {
    $u = current_user();
    if (!$u) {
        header('Location: /login.php');
        exit;
    }
    return $u;
}

function require_api_auth(): array {
    $u = current_user();
    if (!$u) {
        json_response(['error' => 'Unauthorized'], 401);
    }
    return $u;
}

function require_superadmin(): array {
    $u = require_api_auth();
    if ($u['role'] !== 'superadmin') {
        json_response(['error' => 'Forbidden: SuperAdmin privileges required'], 403);
    }
    return $u;
}

function allowed_domains(array $user): ?array {
    if ($user['role'] === 'superadmin') {
        return null;
    }
    $stmt = db()->prepare('SELECT domain FROM panel_domain_admins WHERE user_id = ? ORDER BY domain');
    $stmt->execute([$user['id']]);
    return array_column($stmt->fetchAll(), 'domain');
}

function assert_domain_access(array $user, string $domain): void {
    $domain = clean_domain($domain);
    if ($domain === '') {
        json_response(['error' => 'Invalid domain format'], 400);
    }
    if ($user['role'] === 'superadmin') return;
    $allowed = allowed_domains($user);
    if (!in_array($domain, $allowed, true)) {
        json_response(['error' => 'Forbidden: You do not manage ' . $domain], 403);
    }
}

function audit_log(string $action, string $target = '', string $details = ''): void {
    $u  = current_user();
    $ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '';
    $stmt = db()->prepare(
        'INSERT INTO panel_audit_logs (username, action, target, details, ip_address) VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([$u['username'] ?? 'system', $action, $target, $details, $ip]);
}
