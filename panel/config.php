<?php
require_once __DIR__ . '/.env.php';
require_once __DIR__ . '/i18n.php';

const PC_VERSION = '2.2.1';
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
        'dns_ns1' => '', 'dns_ns2' => '', 'dns_hostmaster' => '',
        'dkim_selector' => 'mail', 'spf_extra' => '', 'spf_override' => '', 'dmarc_template' => 'v=DMARC1; p=quarantine; rua=mailto:postmaster@{domain}',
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

/**
 * The server's own global-scope IPv6 address, if it has one THAT ACTUALLY WORKS.
 * Null if the box is IPv4-only, or if it has an address assigned but no real
 * route to the internet over it - some hosting providers hand out an IPv6
 * block without fully enabling it. Treating that as working IPv6 would
 * publish an AAAA record that looks fine in DNS but cannot actually be
 * reached, which makes Let's Encrypt (and anyone emailing this server) try
 * IPv6 first and fail, even though IPv4 is completely fine. So an address is
 * only reported here once outbound IPv6 connectivity is confirmed, not
 * merely assigned.
 */
function server_ipv6(): ?string {
    static $ip = false;
    if ($ip === false) {
        $ip = null;
        [$code, $out] = run_cmd(['ip', '-6', '-o', 'addr', 'show', 'scope', 'global']);
        if ($code === 0 && preg_match('/inet6\s+([0-9a-fA-F:]+)\/\d+/', $out, $m)) {
            $sock = @fsockopen('[2001:4860:4860::8888]', 53, $errno, $errstr, 3);
            if ($sock) { fclose($sock); $ip = $m[1]; }
        }
    }
    return $ip;
}

/** Makes sure the server's own detected IP(s) exist as rows in mail_ips, so IP Management always shows them. */
function ensure_ip_seeded(): void {
    $rows = [[SERVER_IP, 4]];
    $v6 = server_ipv6();
    if ($v6) $rows[] = [$v6, 6];
    foreach ($rows as [$addr, $ver]) {
        q('INSERT INTO mail_ips (address, version, kind, auto_detected) VALUES (?, ?, ?, TRUE) ON CONFLICT (address) DO NOTHING', [$addr, $ver, 'shared']);
    }
}

/**
 * The IP addresses a domain's mail is actually allowed to go out from: the
 * owner's own dedicated IPs if they have any, else their reseller's dedicated
 * IPs, else the shared pool (which always has at least this server's own IP).
 */
function effective_ips(?int $ownerId): array {
    ensure_ip_seeded();
    if ($ownerId) {
        $rows = q("SELECT address, version FROM mail_ips WHERE kind = 'dedicated' AND active = TRUE AND owner_id = ?", [$ownerId])->fetchAll();
        if ($rows) return $rows;
        $parent = q('SELECT parent_id FROM panel_users WHERE id = ?', [$ownerId])->fetchColumn();
        if ($parent) {
            $rows = q("SELECT address, version FROM mail_ips WHERE kind = 'dedicated' AND active = TRUE AND owner_id = ?", [$parent])->fetchAll();
            if ($rows) return $rows;
        }
    }
    $rows = q("SELECT address, version FROM mail_ips WHERE kind = 'shared' AND active = TRUE")->fetchAll();
    return $rows ?: [['address' => SERVER_IP, 'version' => 4]];
}

/** The SPF record content for a domain: every IP it may actually send from (ip4 and ip6). */
/** True if a value is safe to drop into the SPF record as-is (not a full record, not quoted). */
function spf_extra_is_valid(string $extra): bool {
    return $extra === '' || (!preg_match('/["\']/', $extra) && !preg_match('/\bv=spf1\b/i', $extra) && !preg_match('/(?:^|\s)[+\-~?]?all\b/i', $extra));
}

function spf_content(?int $ownerId = null): string {
    // An admin who needs full control (a custom provider setup, a specific mechanism
    // order, etc.) can replace the whole record instead of only adding one mechanism.
    // When set, this is used exactly as typed and nothing below is auto-added.
    $override = trim((string)setting('spf_override'));
    if ($override !== '' && preg_match('/^v=spf1\b/i', $override)) return $override;

    $parts = ['v=spf1', 'mx'];
    foreach (effective_ips($ownerId) as $ip) $parts[] = ($ip['version'] == 6 ? 'ip6:' : 'ip4:') . $ip['address'];
    $extra = trim((string)setting('spf_extra'));
    // Defensive: if an older/unvalidated save left a full record (or anything
    // with quotes) in here, drop it instead of nesting a broken double SPF
    // record - save_dns validates new input, but this protects what is
    // already stored until the admin re-saves a clean value.
    if ($extra !== '' && spf_extra_is_valid($extra)) {
        $parts[] = $extra;
    }
    $parts[] = '~all';
    return implode(' ', $parts);
}

/** The DMARC record for a domain, from the admin's global template (Settings > Global DNS Record). */
function dmarc_content(string $domain): string {
    $tpl = trim((string)setting('dmarc_template')) ?: 'v=DMARC1; p=quarantine; rua=mailto:postmaster@{domain}';
    return str_replace('{domain}', $domain, $tpl);
}

/** The DKIM selector used for new domains (Settings > Global DNS Record). Existing domains keep
 *  whatever selector they already have stored in mail_domains.dkim_selector. */
function dkim_selector_default(): string {
    $s = trim((string)setting('dkim_selector'));
    return preg_match('/^[a-z0-9]{1,32}$/i', $s) ? $s : 'mail';
}

/**
 * Regenerates the Postfix transport for every active dedicated IP and reloads
 * Postfix if anything changed. Safe no-op when nothing is dedicated yet, and
 * rolls back automatically if the new master.cf fails "postfix check".
 */
function sync_ip_transports(): void {
    $path = '/etc/postfix/master.cf';
    if (!is_file($path)) return;
    $ips = q("SELECT id, address, version FROM mail_ips WHERE kind = 'dedicated' AND active = TRUE ORDER BY id")->fetchAll();
    $block = "# >>> postcoral-ip-transports (generated by Postcoral, do not edit by hand)\n";
    foreach ($ips as $ip) {
        $opt = (int)$ip['version'] === 6 ? 'smtp_bind_address6' : 'smtp_bind_address';
        $block .= "smtp-ip{$ip['id']} unix  -       -       n       -       -       smtp\n  -o {$opt}={$ip['address']}\n";
    }
    $block .= "# <<< postcoral-ip-transports\n";
    $current = (string)file_get_contents($path);
    $pattern = '/# >>> postcoral-ip-transports.*?# <<< postcoral-ip-transports\n?/s';
    $new = preg_match($pattern, $current) ? preg_replace($pattern, $block, $current) : rtrim($current) . "\n\n" . $block;
    if ($new === $current) return;
    $bak = $path . '.postcoral-bak';
    copy($path, $bak);
    file_put_contents($path, $new);
    [$code, $log] = run_cmd(['postfix', 'check']);
    if ($code !== 0) {
        copy($bak, $path);
        error_log('Postcoral: master.cf IP transport sync failed "postfix check", rolled back. ' . $log);
        return;
    }
    run_cmd(['postfix', 'reload']);
}

/** The two nameservers shown to customers and used for every new domain's zone. Admin-configurable in Settings. */
function dns_nameservers(): array {
    $ns1 = trim(setting('dns_ns1'), ". \t\n\r\0\x0B") ?: ('ns1.' . MAIL_HOST);
    $ns2 = trim(setting('dns_ns2'), ". \t\n\r\0\x0B") ?: ('ns2.' . MAIL_HOST);
    return [$ns1, $ns2];
}

function dns_hostmaster_email(): string {
    $hm = trim(setting('dns_hostmaster'));
    return $hm !== '' ? $hm : ('hostmaster@' . MAIL_HOST);
}

/** Builds a valid SOA content line (not PowerDNS's "misconfigured.dns.server.invalid" placeholder). */
function dns_soa_content(?int $serial = null): string {
    [$ns1] = dns_nameservers();
    $hm = rtrim(str_replace('@', '.', dns_hostmaster_email()), '.') . '.';
    $serial = $serial ?? (int)(date('Ymd') . '01');
    return "$ns1. $hm $serial 10800 3600 604800 3600";
}

/** Re-applies the current global nameservers + a valid SOA to one zone. Used for new domains and to repair old ones. */
function dns_repair_zone(string $domain): void {
    [$ns1, $ns2] = dns_nameservers();
    $ipv6 = server_ipv6();
    $owner = q('SELECT owner_id FROM mail_domains WHERE name = ?', [$domain])->fetchColumn() ?: null;
    $rrsets = [
        [
            'name' => $domain . '.', 'type' => 'NS', 'ttl' => 3600, 'changetype' => 'REPLACE',
            'records' => [['content' => $ns1 . '.', 'disabled' => false], ['content' => $ns2 . '.', 'disabled' => false]],
        ],
        [
            'name' => $domain . '.', 'type' => 'SOA', 'ttl' => 3600, 'changetype' => 'REPLACE',
            'records' => [['content' => dns_soa_content(), 'disabled' => false]],
        ],
        [
            'name' => $domain . '.', 'type' => 'TXT', 'ttl' => 300, 'changetype' => 'REPLACE',
            'records' => [['content' => '"' . spf_content($owner ? (int)$owner : null) . '"', 'disabled' => false]],
        ],
        [
            'name' => '_dmarc.' . $domain . '.', 'type' => 'TXT', 'ttl' => 300, 'changetype' => 'REPLACE',
            'records' => [['content' => '"' . dmarc_content($domain) . '"', 'disabled' => false]],
        ],
    ];
    if ($ipv6) $rrsets[] = [
        'name' => 'mail.' . $domain . '.', 'type' => 'AAAA', 'ttl' => 300, 'changetype' => 'REPLACE',
        'records' => [['content' => $ipv6, 'disabled' => false]],
    ];
    pdns_api('/zones/' . $domain . '.', 'PATCH', ['rrsets' => $rrsets]);
}

function json_response(array $data, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode($data);
    exit;
}

function fail(string $message, int $status = 400): never { json_response(['error' => $message], $status); }
