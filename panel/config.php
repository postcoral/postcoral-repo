<?php
require_once __DIR__ . '/.env.php';
require_once __DIR__ . '/i18n.php';

const PC_VERSION = '2.2.0';
const PC_WEBHOOK_EVENTS = ['email.received', 'mailbox.created', 'mailbox.password_changed', 'mailbox.deleted', 'domain.added', 'security.login_blocked'];
if (!defined('PC_SCRIPTS')) define('PC_SCRIPTS', '/opt/postcoral/scripts');
if (!defined('PC_CLI')) define('PC_CLI', '/opt/postcoral/cli');

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf('pgsql:host=%s;port=%s;dbname=%s', DB_HOST, DB_PORT, DB_NAME);
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement {
    $st = db()->prepare($sql);
    foreach (array_values($params) as $i => $v) {
        $st->bindValue($i + 1, $v, is_bool($v) ? PDO::PARAM_BOOL : (is_int($v) ? PDO::PARAM_INT : ($v === null ? PDO::PARAM_NULL : PDO::PARAM_STR)));
    }
    $st->execute();
    return $st;
}

function setting_defaults(): array {
    return [
        'app_name' => 'Postcoral', 'app_tagline' => 'Native Mail Suite', 'accent_color' => '',
        'logo_type' => 'default', 'logo_value' => '', 'default_theme' => 'light', 'default_lang' => 'en',
        'sea_background' => '1', 'require_2fa' => '0', 'lock_attempts' => '5', 'idle_minutes' => '30',
        'ip_allowlist' => '', 'send_limit_hour' => '200', 'default_quota' => '2048', 'password_min' => '10',
        'nextcloud_url' => '', 'backup_keep' => '14',
    ];
}

function settings(bool $reload = false): array {
    static $cache = null;
    if ($cache === null || $reload) {
        $cache = setting_defaults();
        try {
            foreach (db()->query('SELECT key, value FROM panel_settings')->fetchAll() as $r) {
                if (array_key_exists($r['key'], $cache)) $cache[$r['key']] = $r['value'];
            }
        } catch (Throwable $e) {
            // database not ready yet
        }
        if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $cache['accent_color'])) $cache['accent_color'] = '';
    }
    return $cache;
}

function setting(string $key): string { return settings()[$key] ?? ''; }

function save_setting(string $key, string $value): void {
    q('INSERT INTO panel_settings (key, value, updated_at) VALUES (?, ?, NOW())
       ON CONFLICT (key) DO UPDATE SET value = EXCLUDED.value, updated_at = NOW()', [$key, $value]);
}

function h(mixed $v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }

function logo_url(): string {
    $s = settings();
    if ($s['logo_type'] === 'upload' && preg_match('#^uploads/brand_logo_\d+\.(png|jpg|jpeg|webp)$#', $s['logo_value'])
        && is_file(__DIR__ . '/' . $s['logo_value'])) return '/' . $s['logo_value'];
    return '/assets/postcoral-logo.svg';
}

function webmail_url(): string { return 'https://' . WEBMAIL_HOST . '/SOGo/'; }

function dovecot_hash(string $password): string {
    $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789./';
    $salt = '';
    for ($i = 0; $i < 16; $i++) $salt .= $chars[random_int(0, 63)];
    return '{SHA512-CRYPT}' . crypt($password, '$6$rounds=5000$' . $salt . '$');
}

/** Returns an error message, or null when the password is acceptable. */
function password_problem(string $pw, string $account = ''): ?string {
    $min = max(8, (int)setting('password_min'));
    if (strlen($pw) < $min) return t('Password is too short. Minimum characters:') . ' ' . $min;
    if (strlen($pw) > 200) return t('Password is too long.');
    $classes = preg_match('/[a-z]/', $pw) + preg_match('/[A-Z]/', $pw) + preg_match('/\d/', $pw) + preg_match('/[^a-zA-Z\d]/', $pw);
    if ($classes < 3) return t('Use at least 3 of: small letters, capital letters, numbers, symbols.');
    $low = strtolower($pw);
    $local = strtolower(explode('@', $account)[0]);
    if (strlen($local) >= 4 && str_contains($low, $local)) return t('Password must not contain the username.');
    foreach (['password', 'passw0rd', '12345678', 'qwerty', 'postcoral', 'welcome1', 'admin123', 'letmein', 'iloveyou'] as $weak) {
        if (str_contains($low, $weak)) return t('This password is too easy to guess.');
    }
    return null;
}

function secret_key(): string { return hash('sha256', 'pc-secret|' . PANEL_SECRET, true); }

function encrypt_secret(string $plain): string {
    $iv = random_bytes(12);
    $tag = '';
    $ct = openssl_encrypt($plain, 'aes-256-gcm', secret_key(), OPENSSL_RAW_DATA, $iv, $tag);
    return base64_encode($iv . $tag . $ct);
}

function decrypt_secret(string $blob): string {
    $raw = base64_decode($blob, true);
    if ($raw === false || strlen($raw) < 29) return '';
    $out = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', secret_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    return $out === false ? '' : $out;
}

/** Runs a command without a shell. Returns [exit code, output]. */
function run_cmd(array $cmd, string $stdin = ''): array {
    $proc = @proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes);
    if (!is_resource($proc)) return [127, 'cannot start command'];
    fwrite($pipes[0], $stdin);
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    return [proc_close($proc), trim((string)$out)];
}

function root_script(string $script, string ...$args): array {
    return run_cmd(array_merge(['sudo', '-n', PC_SCRIPTS . '/' . $script], $args));
}

/** Reads mail as the vmail user (never as root). */
function mailbox_tool(string ...$args): array {
    [$code, $out] = run_cmd(array_merge(['sudo', '-n', '-u', 'vmail', '/usr/bin/php', PC_CLI . '/mailbox.php'], $args));
    $data = json_decode($out, true);
    return ($code === 0 && is_array($data)) ? $data : ['error' => t('Mailbox could not be read.')];
}

function client_ip(): string { return $_SERVER['REMOTE_ADDR'] ?? 'cli'; }

function emit_event(string $event, array $data): void {
    try {
        $payload = json_encode(['event' => $event, 'time' => gmdate('c'), 'server' => MAIL_HOST, 'data' => $data]);
        foreach (q('SELECT id, events, watch FROM panel_webhooks')->fetchAll() as $w) {
            if (!in_array($event, explode(',', $w['events']), true)) continue;
            if ($event === 'email.received' && !in_array($data['mailbox'] ?? '', explode(',', $w['watch']), true)) continue;
            q('INSERT INTO panel_events (webhook_id, event, payload) VALUES (?, ?, ?)', [(int)$w['id'], $event, $payload]);
        }
    } catch (Throwable $e) {
        error_log('postcoral event: ' . $e->getMessage());
    }
}

/** Sends one signed webhook. Returns the HTTP status or an error text. */
function deliver_webhook(string $url, string $secret, string $payload): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'User-Agent: Postcoral/' . PC_VERSION,
            'X-Postcoral-Signature: sha256=' . hash_hmac('sha256', $payload, $secret)],
    ]);
    curl_exec($ch);
    $err = curl_error($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($err !== '') return [false, mb_substr($err, 0, 70)];
    return [$code >= 200 && $code < 300, 'HTTP ' . $code];
}

function clean_domain(string $domain): string {
    $d = strtolower(trim(rtrim(trim($domain), '.')));
    return preg_match('/^(?=.{3,253}$)[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)+$/', $d) ? $d : '';
}

function clean_local(string $local): string {
    $l = strtolower(trim($local));
    return preg_match('/^[a-z0-9]([a-z0-9._+-]{0,62}[a-z0-9_])?$/', $l) && !str_contains($l, '..') ? $l : '';
}

function clean_email(string $email): string {
    [$l, $d] = array_pad(explode('@', trim($email), 2), 2, '');
    $l = clean_local($l);
    $d = clean_domain($d);
    return ($l !== '' && $d !== '') ? $l . '@' . $d : '';
}

function pdns_api(string $path, string $method = 'GET', ?array $body = null): array {
    $ch = curl_init(PDNS_URL . $path);
    $opts = [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12, CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => ['X-API-Key: ' . PDNS_API_KEY, 'Content-Type: application/json'],
    ];
    if ($body !== null) $opts[CURLOPT_POSTFIELDS] = json_encode($body);
    curl_setopt_array($ch, $opts);
    $res  = curl_exec($ch);
    $err  = curl_error($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($err) return ['error' => t('DNS server is not reachable.')];
    if ($code === 204) return ['ok' => true];
    $decoded = json_decode($res ?: '{}', true);
    if ($code >= 400) return ['error' => $decoded['error'] ?? ('PowerDNS HTTP ' . $code)];
    return is_array($decoded) ? $decoded : ['ok' => true];
}

function pdns_publish_dkim(string $domain, string $selector, string $txt): void {
    if ($txt === '') return;
    $quoted = implode(' ', array_map(fn($c) => '"' . str_replace('"', '\\"', $c) . '"', str_split($txt, 250)));
    pdns_api('/zones/' . $domain . '.', 'PATCH', ['rrsets' => [[
        'name' => $selector . '._domainkey.' . $domain . '.', 'type' => 'TXT', 'ttl' => 300,
        'changetype' => 'REPLACE', 'records' => [['content' => $quoted, 'disabled' => false]],
    ]]]);
}

function json_response(array $data, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode($data);
    exit;
}

function fail(string $message, int $status = 400): never { json_response(['error' => $message], $status); }
