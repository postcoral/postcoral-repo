<?php
require_once __DIR__ . '/.env.php';

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf('pgsql:host=%s;port=%s;dbname=%s', PANEL_DB_HOST, PANEL_DB_PORT, PANEL_DB_NAME);
        $pdo = new PDO($dsn, PANEL_DB_USER, PANEL_DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
    return $pdo;
}

function get_branding(): array {
    $defaults = [
        'app_name'          => 'Postcoral',
        'app_tagline'       => 'Enterprise Mail Suite',
        'accent_color'      => '#4ADE80',
        'logo_type'         => 'default',
        'logo_value'        => '',
        'spam_mark_score'   => '5.0',
        'spam_reject_score' => '12.0',
    ];
    try {
        $rows = db()->query('SELECT key, value FROM panel_settings')->fetchAll();
        foreach ($rows as $r) {
            if (array_key_exists($r['key'], $defaults)) {
                $defaults[$r['key']] = $r['value'];
            }
        }
    } catch (Throwable $e) {
        // Fallback to defaults before DB initialization
    }
    if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $defaults['accent_color'])) {
        $defaults['accent_color'] = '#4ADE80';
    }
    return $defaults;
}

function render_brand_logo_html(array $brand, string $sizeClass = 'w-9 h-9'): string {
    $type = $brand['logo_type'] ?? 'default';
    $val  = trim($brand['logo_value'] ?? '');
    if ($type === 'upload' && $val !== '' && file_exists(__DIR__ . '/' . ltrim($val, '/'))) {
        $src = '/' . ltrim($val, '/');
        return '<img src="' . htmlspecialchars($src) . '" alt="' . htmlspecialchars($brand['app_name']) . '" class="' . $sizeClass . ' rounded-lg object-contain bg-[#181A1D] p-0.5 border border-white/10" />';
    }
    if ($type === 'url' && filter_var($val, FILTER_VALIDATE_URL)) {
        return '<img src="' . htmlspecialchars($val) . '" alt="' . htmlspecialchars($brand['app_name']) . '" class="' . $sizeClass . ' rounded-lg object-contain bg-[#181A1D] p-0.5 border border-white/10" />';
    }
    return '<img src="/assets/postcoral-logo.svg" alt="' . htmlspecialchars($brand['app_name']) . '" class="' . $sizeClass . ' rounded-lg" />';
}

function mailcore_jmap(array $methodCalls): array {
    $ch = curl_init(MAILCORE_URL . '/jmap');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_USERPWD        => MAILCORE_USER . ':' . MAILCORE_PASS,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS     => json_encode([
            'using'       => ['urn:ietf:params:jmap:core', 'urn:stalwart:jmap'],
            'methodCalls' => $methodCalls,
        ]),
    ]);
    $res  = curl_exec($ch);
    $err  = curl_error($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($err) return ['error' => 'Postcoral Mail Engine unreachable: ' . $err];
    if ($code === 401 || $code === 403) return ['error' => 'Engine auth failed — run /opt/postcoral/postcoral-ctl.sh set-engine-pass'];
    return json_decode($res ?: '{}', true) ?: ['error' => 'Invalid JSON from Mail Engine'];
}

function pdns_api(string $path, string $method = 'GET', ?array $body = null): array {
    $ch = curl_init(PDNS_URL . $path);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_HTTPHEADER     => ['X-API-Key: ' . PDNS_API_KEY, 'Content-Type: application/json'],
    ];
    if ($body !== null) {
        $opts[CURLOPT_POSTFIELDS] = json_encode($body);
    }
    curl_setopt_array($ch, $opts);
    $res  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code === 204) return ['ok' => true];
    $decoded = json_decode($res ?: '{}', true);
    if ($code >= 400) {
        return ['error' => $decoded['error'] ?? ('PowerDNS HTTP ' . $code)];
    }
    return is_array($decoded) ? $decoded : ['ok' => true];
}

function clean_domain(string $domain): string {
    $d = strtolower(trim(rtrim($domain, '.')));
    return preg_match('/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9-]+)+$/', $d) ? $d : '';
}

function json_response(array $data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}
