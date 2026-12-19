<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib/service.php';
enforce_ip_allowlist();

$ROUTES = [];
function route(string $name, string $method, bool $superOnly, callable $fn): void {
    global $ROUTES;
    $ROUTES[$name] = [$method, $superOnly, $fn];
}
foreach (['mail', 'server', 'system', 'tools', 'hosting', 'ips'] as $part) require __DIR__ . "/lib/api_$part.php";

$user = current_user();
if (!$user) fail(t('Please sign in again.'), 401);

$action = (string)($_GET['action'] ?? '');
if (!isset($ROUTES[$action])) fail('Unknown action', 404);
[$method, $superOnly, $fn] = $ROUTES[$action];
if (($_SERVER['REQUEST_METHOD'] ?? '') !== $method) fail('Method not allowed', 405);
if ($method === 'POST' && !csrf_ok()) fail(t('Session expired. Please try again.'), 403);
if (must_setup_2fa($user) && !in_array($action, ['totp_start', 'totp_confirm'], true)) fail(t('Turn on 2FA first.'), 403);
if ($superOnly && $user['role'] !== 'superadmin') fail(t('Only a SuperAdmin can do this.'), 403);

$in = [];
if ($method === 'POST') {
    $in = json_decode(file_get_contents('php://input') ?: '', true);
    if (!is_array($in)) $in = $_POST;
}
try {
    json_response($fn($in, $user));
} catch (PcError $e) {
    fail($e->getMessage());
} catch (Throwable $e) {
    error_log('postcoral api ' . $action . ': ' . $e->getMessage());
    if (db()->inTransaction()) db()->rollBack();
    fail(t('Something went wrong. See the server log.'), 500);
}
