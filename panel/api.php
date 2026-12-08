<?php
require_once __DIR__ . '/auth.php';

$user   = require_api_auth();
$action = $_GET['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'POST') {
    verify_csrf();
}

$rawBody = file_get_contents('php://input');
$input   = json_decode($rawBody ?: '{}', true) ?: [];

switch ($action) {
    /* =====================================================
     * 1. SYSTEM STATS & BRANDING
     * ===================================================== */
    case 'system_stats':
        $load      = sys_getloadavg();
        $diskFree  = disk_free_space('/');
        $diskTotal = disk_total_space('/');
        $logs      = [];
        if ($user['role'] === 'superadmin') {
            $logs = db()->query('SELECT * FROM panel_audit_logs ORDER BY id DESC LIMIT 20')->fetchAll();
        }
        json_response([
            'load'       => round($load[0], 2),
            'disk_used'  => round((($diskTotal - $diskFree) / $diskTotal) * 100, 1),
            'mail_host'  => MAIL_HOST,
            'webmail'    => 'https://' . WEBMAIL_HOST,
            'role'       => $user['role'],
            'branding'   => get_branding(),
            'audit_logs' => $logs,
        ]);

    case 'get_branding':
        json_response(['branding' => get_branding()]);

    case 'save_branding':
        require_superadmin();
        $appName    = trim($_POST['app_name'] ?? $input['app_name'] ?? 'Postcoral');
        $appTagline = trim($_POST['app_tagline'] ?? $input['app_tagline'] ?? 'Enterprise Mail Suite');
        $accent     = trim($_POST['accent_color'] ?? $input['accent_color'] ?? '#4ADE80');
        $logoMode   = trim($_POST['logo_mode'] ?? $input['logo_mode'] ?? 'keep');
        $logoUrl    = trim($_POST['logo_url'] ?? $input['logo_url'] ?? '');

        if ($appName === '' || strlen($appName) > 48) {
            json_response(['error' => 'App name must be 1–48 characters'], 400);
        }
        if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $accent)) {
            json_response(['error' => 'Accent color must be a valid hex code (e.g. #4ADE80)'], 400);
        }

        $cur = get_branding();
        $logoType  = $cur['logo_type'];
        $logoValue = $cur['logo_value'];

        if ($logoMode === 'reset') {
            $logoType  = 'default';
            $logoValue = '';
        } elseif ($logoMode === 'url') {
            if (!filter_var($logoUrl, FILTER_VALIDATE_URL)) {
                json_response(['error' => 'Please enter a valid https:// logo URL'], 400);
            }
            $logoType  = 'url';
            $logoValue = $logoUrl;
        } elseif (!empty($_FILES['logo_file']) && $_FILES['logo_file']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['logo_file'];
            if ($file['size'] > 2 * 1024 * 1024) {
                json_response(['error' => 'Logo file must be under 2 MB'], 400);
            }
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $allowedExt = ['png', 'jpg', 'jpeg', 'webp', 'svg'];
            if (!in_array($ext, $allowedExt, true)) {
                json_response(['error' => 'Allowed logo formats: PNG, JPG, WebP, SVG'], 400);
            }
            $uploadDir = __DIR__ . '/uploads';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

            if ($ext === 'svg') {
                $svgContent = file_get_contents($file['tmp_name']);
                // Basic SVG safety strip for scripts/event handlers
                if (preg_match('/<script|on\w+\s*=|javascript:/i', $svgContent)) {
                    json_response(['error' => 'SVG contains disallowed script content'], 400);
                }
            } else {
                if (@getimagesize($file['tmp_name']) === false) {
                    json_response(['error' => 'Uploaded file is not a valid image'], 400);
                }
            }

            $destName = 'brand_logo_' . time() . '.' . $ext;
            $destPath = $uploadDir . '/' . $destName;
            if (!move_uploaded_file($file['tmp_name'], $destPath)) {
                json_response(['error' => 'Failed to save logo file — check uploads/ permissions'], 500);
            }
            chmod($destPath, 0644);
            $logoType  = 'upload';
            $logoValue = 'uploads/' . $destName;
        }

        $pairs = [
            'app_name'     => $appName,
            'app_tagline'  => $appTagline,
            'accent_color' => strtoupper($accent),
            'logo_type'    => $logoType,
            'logo_value'   => $logoValue,
        ];
        $stmt = db()->prepare(
            'INSERT INTO panel_settings (key, value, updated_at) VALUES (?, ?, NOW())
             ON CONFLICT (key) DO UPDATE SET value = EXCLUDED.value, updated_at = NOW()'
        );
        foreach ($pairs as $k => $v) {
            $stmt->execute([$k, $v]);
        }
        audit_log('update_branding', $appName, "Accent={$accent}, LogoType={$logoType}");
        json_response(['ok' => true, 'branding' => get_branding()]);

    /* =====================================================
     * 2. DOMAINS & DKIM
     * ===================================================== */
    case 'list_domains':
        $res = mailcore_jmap([['x:Domain/get', ['ids' => null], 'c0']]);
        if (isset($res['error'])) json_response($res, 502);
        $list = $res['methodResponses'][0][1]['list'] ?? [];
        $allowed = allowed_domains($user);
        if ($allowed !== null) {
            $list = array_values(array_filter($list, fn($d) => in_array(strtolower($d['name'] ?? ''), $allowed, true)));
        }
        json_response(['domains' => $list]);

    case 'add_domain':
        require_superadmin();
        $domain = clean_domain($input['domain'] ?? '');
        $desc   = trim($input['description'] ?? '');
        if (!$domain) json_response(['error' => 'Invalid domain name'], 400);

        pdns_api('/zones', 'POST', [
            'name'        => $domain . '.',
            'kind'        => 'Native',
            'nameservers' => ['ns1.' . $domain . '.', 'ns2.' . $domain . '.'],
        ]);
        pdns_api('/zones/' . $domain . './metadata', 'POST', [
            'kind'     => 'TSIG-ALLOW-DNSUPDATE',
            'metadata' => ['postcoral-key'],
        ]);

        $res = mailcore_jmap([['x:Domain/set', [
            'create' => ['d1' => [
                'name'                  => $domain,
                'description'           => $desc,
                'dkimManagement'        => ['@type' => 'Automatic'],
                'dnsManagement'         => ['@type' => 'Automatic'],
                'certificateManagement' => ['@type' => 'Automatic'],
            ]],
        ], 'c0']]);
        if (isset($res['error'])) json_response($res, 502);
        audit_log('add_domain', $domain);
        json_response(['ok' => true]);

    case 'delete_domain':
        require_superadmin();
        $id     = $input['id'] ?? '';
        $domain = clean_domain($input['domain'] ?? '');
        if (!$id || !$domain) json_response(['error' => 'Domain ID and name required'], 400);
        mailcore_jmap([['x:Domain/set', ['destroy' => [$id]], 'c0']]);
        if (!empty($input['delete_dns'])) {
            pdns_api('/zones/' . $domain . '.', 'DELETE');
        }
        audit_log('delete_domain', $domain);
        json_response(['ok' => true]);

    case 'rotate_dkim':
        $domain = clean_domain($input['domain'] ?? '');
        assert_domain_access($user, $domain);
        $domRes = mailcore_jmap([['x:Domain/get', ['ids' => null], 'c0']]);
        $domId = null;
        foreach ($domRes['methodResponses'][0][1]['list'] ?? [] as $d) {
            if (strtolower($d['name'] ?? '') === $domain) { $domId = $d['id']; break; }
        }
        if (!$domId) json_response(['error' => 'Domain not found'], 404);
        mailcore_jmap([['x:Domain/set', [
            'update' => [$domId => [
                'dkimManagement' => ['@type' => 'Automatic'],
                'dnsManagement'  => ['@type' => 'Automatic'],
            ]],
        ], 'c0']]);
        audit_log('rotate_dkim', $domain);
        json_response(['ok' => true]);

    /* =====================================================
     * 3. MAILBOXES & ALIASES
     * ===================================================== */
    case 'list_mailboxes':
        $filterDom = clean_domain($_GET['domain'] ?? '');
        $res = mailcore_jmap([['x:Account/get', ['ids' => null], 'c0']]);
        if (isset($res['error'])) json_response($res, 502);
        $list = $res['methodResponses'][0][1]['list'] ?? [];
        $allowed = allowed_domains($user);

        $filtered = [];
        foreach ($list as $acc) {
            $primary = $acc['emails'][0] ?? $acc['name'] ?? '';
            $dom = str_contains($primary, '@') ? strtolower(explode('@', $primary)[1]) : '';
            if ($allowed !== null && !in_array($dom, $allowed, true)) continue;
            if ($filterDom !== '' && $dom !== $filterDom) continue;
            $filtered[] = $acc;
        }
        json_response(['accounts' => $filtered]);

    case 'save_mailbox':
        $id          = $input['id'] ?? '';
        $localPart   = preg_replace('/[^a-zA-Z0-9._+-]/', '', strtolower(trim($input['local_part'] ?? '')));
        $domain      = clean_domain($input['domain'] ?? '');
        $description = trim($input['description'] ?? '');
        $password    = $input['password'] ?? '';
        $quotaMb     = max(64, (int)($input['quota_mb'] ?? 2048));
        $aliases     = array_values(array_filter(array_map('trim', $input['aliases'] ?? [])));

        assert_domain_access($user, $domain);
        if (!$localPart) json_response(['error' => 'Valid mailbox username required'], 400);

        $email  = $localPart . '@' . $domain;
        $emails = array_values(array_unique(array_merge([$email], $aliases)));

        foreach ($emails as $addr) {
            if (!filter_var($addr, FILTER_VALIDATE_EMAIL)) {
                json_response(['error' => 'Invalid email/alias: ' . $addr], 400);
            }
            assert_domain_access($user, explode('@', $addr)[1]);
        }

        $payload = [
            'name'        => $email,
            'description' => $description,
            'emails'      => $emails,
            'quota'       => $quotaMb * 1048576,
            'type'        => 'individual',
        ];
        if ($password !== '') $payload['secrets'] = [$password];

        if ($id !== '') {
            $res = mailcore_jmap([['x:Account/set', ['update' => [$id => $payload]], 'c0']]);
            audit_log('update_mailbox', $email, "Quota={$quotaMb}MB");
        } else {
            if (strlen($password) < 8) json_response(['error' => 'Password must be at least 8 characters'], 400);
            $res = mailcore_jmap([['x:Account/set', ['create' => ['m1' => $payload]], 'c0']]);
            audit_log('create_mailbox', $email, "Quota={$quotaMb}MB");
        }
        if (isset($res['error'])) json_response($res, 502);
        json_response(['ok' => true]);

    case 'delete_mailbox':
        $id    = $input['id'] ?? '';
        $email = trim($input['email'] ?? '');
        if (!$id || !str_contains($email, '@')) json_response(['error' => 'Account ID and email required'], 400);
        assert_domain_access($user, explode('@', $email)[1]);
        mailcore_jmap([['x:Account/set', ['destroy' => [$id]], 'c0']]);
        audit_log('delete_mailbox', $email);
        json_response(['ok' => true]);

    case 'save_alias':
        $aliasLocal = preg_replace('/[^a-zA-Z0-9._+-]/', '', strtolower(trim($input['local_part'] ?? '')));
        $domain     = clean_domain($input['domain'] ?? '');
        $targets    = array_values(array_filter(array_map('trim', $input['targets'] ?? [])));
        assert_domain_access($user, $domain);
        if (!$aliasLocal || empty($targets)) json_response(['error' => 'Alias and destination required'], 400);

        $aliasEmail = $aliasLocal . '@' . $domain;
        $res = mailcore_jmap([['x:Account/set', [
            'create' => ['a1' => [
                'name'        => $aliasEmail,
                'type'        => 'list',
                'emails'      => [$aliasEmail],
                'members'     => $targets,
                'description' => 'Alias -> ' . implode(', ', $targets),
            ]],
        ], 'c0']]);
        if (isset($res['error'])) json_response($res, 502);
        audit_log('create_alias', $aliasEmail, implode(', ', $targets));
        json_response(['ok' => true]);

    /* =====================================================
     * 4. POWERDNS ZONES & RECORDS
     * ===================================================== */
    case 'list_zones':
        $zones = pdns_api('/zones');
        if (isset($zones['error'])) json_response($zones, 502);
        $allowed = allowed_domains($user);
        if (is_array($zones) && $allowed !== null) {
            $zones = array_values(array_filter($zones, fn($z) => in_array(rtrim(strtolower($z['name']), '.'), $allowed, true)));
        }
        json_response(['zones' => $zones]);

    case 'get_zone_records':
        $zone = clean_domain($_GET['zone'] ?? '');
        assert_domain_access($user, $zone);
        $data = pdns_api('/zones/' . $zone . '.');
        if (isset($data['error'])) json_response($data, 502);
        json_response(['zone' => $zone, 'rrsets' => $data['rrsets'] ?? []]);

    case 'save_dns_record':
        $zone    = clean_domain($input['zone'] ?? '');
        $name    = strtolower(trim($input['name'] ?? ''));
        $type    = strtoupper(trim($input['type'] ?? 'A'));
        $ttl     = max(60, (int)($input['ttl'] ?? 300));
        $records = $input['records'] ?? [];

        assert_domain_access($user, $zone);
        $allowedTypes = ['A', 'AAAA', 'CNAME', 'MX', 'TXT', 'SRV', 'CAA', 'TLSA', 'NS', 'PTR'];
        if (!in_array($type, $allowedTypes, true)) json_response(['error' => 'Unsupported DNS record type'], 400);

        if ($name === '' || $name === '@') {
            $fqdn = $zone . '.';
        } elseif (!str_ends_with($name, $zone) && !str_ends_with($name, $zone . '.')) {
            $fqdn = rtrim($name, '.') . '.' . $zone . '.';
        } else {
            $fqdn = rtrim($name, '.') . '.';
        }

        $formatted = [];
        foreach ($records as $r) {
            $content = trim($r['content'] ?? '');
            if ($content === '') continue;
            if ($type === 'TXT' && !(str_starts_with($content, '"') && str_ends_with($content, '"'))) {
                $content = '"' . str_replace('"', '\\"', $content) . '"';
            }
            $formatted[] = ['content' => $content, 'disabled' => !empty($r['disabled'])];
        }
        if (empty($formatted)) json_response(['error' => 'Record value required'], 400);

        $res = pdns_api('/zones/' . $zone . '.', 'PATCH', [
            'rrsets' => [[
                'name'       => $fqdn,
                'type'       => $type,
                'ttl'        => $ttl,
                'changetype' => 'REPLACE',
                'records'    => $formatted,
            ]],
        ]);
        if (isset($res['error'])) json_response($res, 400);
        audit_log('dns_save', "{$fqdn} ({$type})");
        json_response(['ok' => true]);

    case 'delete_dns_record':
        $zone = clean_domain($input['zone'] ?? '');
        $fqdn = rtrim(strtolower(trim($input['name'] ?? '')), '.') . '.';
        $type = strtoupper(trim($input['type'] ?? ''));
        assert_domain_access($user, $zone);
        if ($type === 'SOA') json_response(['error' => 'Cannot delete SOA record'], 400);
        $res = pdns_api('/zones/' . $zone . '.', 'PATCH', [
            'rrsets' => [['name' => $fqdn, 'type' => $type, 'changetype' => 'DELETE']],
        ]);
        if (isset($res['error'])) json_response($res, 400);
        audit_log('dns_delete', "{$fqdn} ({$type})");
        json_response(['ok' => true]);

    /* =====================================================
     * 5. ANTISPAM RULES
     * ===================================================== */
    case 'list_antispam':
        $dom = clean_domain($_GET['domain'] ?? '');
        if ($dom !== '') assert_domain_access($user, $dom);
        $stmt = $dom !== ''
            ? db()->prepare('SELECT * FROM panel_antispam_rules WHERE domain = ? ORDER BY id DESC')
            : db()->prepare('SELECT * FROM panel_antispam_rules ORDER BY id DESC');
        $stmt->execute($dom !== '' ? [$dom] : []);
        $b = get_branding();
        json_response([
            'rules'        => $stmt->fetchAll(),
            'mark_score'   => $b['spam_mark_score'],
            'reject_score' => $b['spam_reject_score'],
        ]);

    case 'save_antispam_rule':
        $dom   = clean_domain($input['domain'] ?? '');
        $type  = ($input['rule_type'] ?? 'block') === 'allow' ? 'allow' : 'block';
        $entry = trim($input['entry'] ?? '');
        assert_domain_access($user, $dom);
        if ($entry === '') json_response(['error' => 'Sender email or domain required'], 400);
        db()->prepare('INSERT INTO panel_antispam_rules (domain, rule_type, entry) VALUES (?, ?, ?)')->execute([$dom, $type, $entry]);
        audit_log('antispam_rule', $dom, "{$type}: {$entry}");
        json_response(['ok' => true]);

    case 'delete_antispam_rule':
        $id = (int)($input['id'] ?? 0);
        db()->prepare('DELETE FROM panel_antispam_rules WHERE id = ?')->execute([$id]);
        json_response(['ok' => true]);

    /* =====================================================
     * 6. SSL MANAGER (Let's Encrypt + Custom PEM Upload)
     * ===================================================== */
    case 'ssl_status':
        $certs = [];
        $leCert = '/etc/letsencrypt/live/' . MAIL_HOST . '/fullchain.pem';
        if (file_exists($leCert)) {
            $info = @openssl_x509_parse(file_get_contents($leCert));
            if ($info) {
                $certs[] = [
                    'domain'    => MAIL_HOST,
                    'source'    => "Let's Encrypt (Auto)",
                    'issuer'    => $info['issuer']['O'] ?? "Let's Encrypt",
                    'valid_to'  => date('Y-m-d H:i', $info['validTo_time_t']),
                    'days_left' => (int)floor(($info['validTo_time_t'] - time()) / 86400),
                ];
            }
        }
        foreach (glob(CUSTOM_SSL_DIR . '/*.fullchain.pem') ?: [] as $file) {
            $dom = str_replace('.fullchain.pem', '', basename($file));
            if ($user['role'] !== 'superadmin' && !in_array($dom, allowed_domains($user), true)) continue;
            $info = @openssl_x509_parse(file_get_contents($file));
            if ($info) {
                $certs[] = [
                    'domain'    => $dom,
                    'source'    => 'Custom PEM',
                    'issuer'    => $info['issuer']['O'] ?? $info['issuer']['CN'] ?? 'Custom CA',
                    'valid_to'  => date('Y-m-d H:i', $info['validTo_time_t']),
                    'days_left' => (int)floor(($info['validTo_time_t'] - time()) / 86400),
                ];
            }
        }
        json_response(['certificates' => $certs]);

    case 'ssl_issue':
        require_superadmin();
        $domain = clean_domain($input['domain'] ?? MAIL_HOST);
        $out = shell_exec('sudo certbot --nginx -d ' . escapeshellarg($domain) . ' --non-interactive --agree-tos --redirect 2>&1');
        audit_log('ssl_letsencrypt', $domain);
        json_response(['ok' => true, 'log' => $out]);

    case 'ssl_upload_pem':
        $domain   = clean_domain($input['domain'] ?? '');
        $certPem  = trim($input['certificate'] ?? '');
        $keyPem   = trim($input['private_key'] ?? '');
        $chain    = trim($input['ca_bundle'] ?? '');
        $applyWeb = !empty($input['apply_nginx']);

        if (!$domain) json_response(['error' => 'Valid domain required'], 400);
        assert_domain_access($user, $domain);
        if ($applyWeb && $user['role'] !== 'superadmin') {
            json_response(['error' => 'Only SuperAdmin can replace Nginx web SSL'], 403);
        }

        $x509 = @openssl_x509_read($certPem);
        $pkey = @openssl_pkey_get_private($keyPem);
        if (!$x509) json_response(['error' => 'Invalid X.509 Certificate PEM'], 400);
        if (!$pkey) json_response(['error' => 'Invalid Private Key PEM (must be unencrypted)'], 400);
        if (!@openssl_x509_check_private_key($x509, $pkey)) {
            json_response(['error' => 'Private key does NOT match the certificate'], 400);
        }

        $fullchain = $chain !== '' ? ($certPem . "\n" . $chain . "\n") : ($certPem . "\n");
        $tmpDir = sys_get_temp_dir() . '/ssl_' . bin2hex(random_bytes(8));
        mkdir($tmpDir, 0700, true);
        file_put_contents($tmpDir . '/fullchain.pem', $fullchain);
        file_put_contents($tmpDir . '/privkey.pem', $keyPem . "\n");

        $flag = $applyWeb ? '--nginx' : '--mail-only';
        $cmd  = sprintf(
            'sudo /opt/postcoral/apply-ssl.sh %s %s %s %s 2>&1',
            escapeshellarg($domain),
            escapeshellarg($tmpDir . '/fullchain.pem'),
            escapeshellarg($tmpDir . '/privkey.pem'),
            $flag
        );
        $out = trim(shell_exec($cmd) ?? '');
        @unlink($tmpDir . '/fullchain.pem');
        @unlink($tmpDir . '/privkey.pem');
        @rmdir($tmpDir);

        mailcore_jmap([['x:Certificate/set', [
            'create' => ['c1' => [
                'name'       => 'custom-' . $domain,
                'cert'       => $fullchain,
                'privateKey' => $keyPem . "\n",
                'default'    => ($domain === MAIL_HOST),
            ]],
        ], 'c0']]);

        audit_log('ssl_upload_pem', $domain, $applyWeb ? 'Mail + Nginx' : 'Mail SNI');
        json_response(['ok' => true, 'output' => $out]);

    /* =====================================================
     * 7. DOMAIN ADMINS & BACKUPS (SuperAdmin)
     * ===================================================== */
    case 'list_admins':
        require_superadmin();
        $users = db()->query('SELECT id, username, email, role, active, last_login FROM panel_users ORDER BY id')->fetchAll();
        $map   = [];
        foreach (db()->query('SELECT user_id, domain FROM panel_domain_admins')->fetchAll() as $r) {
            $map[$r['user_id']][] = $r['domain'];
        }
        foreach ($users as &$u) $u['domains'] = $map[$u['id']] ?? [];
        json_response(['admins' => $users]);

    case 'save_admin':
        require_superadmin();
        $id       = (int)($input['id'] ?? 0);
        $username = preg_replace('/[^a-zA-Z0-9._-]/', '', trim($input['username'] ?? ''));
        $email    = filter_var(trim($input['email'] ?? ''), FILTER_VALIDATE_EMAIL);
        $role     = ($input['role'] ?? 'domainadmin') === 'superadmin' ? 'superadmin' : 'domainadmin';
        $password = $input['password'] ?? '';
        $active   = !empty($input['active']);
        $domains  = array_values(array_filter(array_map('clean_domain', $input['domains'] ?? [])));

        if (!$username || !$email) json_response(['error' => 'Valid username and email required'], 400);

        $pdo = db();
        $pdo->beginTransaction();
        try {
            if ($id > 0) {
                if ($password !== '') {
                    $stmt = $pdo->prepare('UPDATE panel_users SET username=?, email=?, role=?, active=?, password_hash=? WHERE id=?');
                    $stmt->execute([$username, $email, $role, $active ? 't' : 'f', password_hash($password, PASSWORD_DEFAULT), $id]);
                } else {
                    $stmt = $pdo->prepare('UPDATE panel_users SET username=?, email=?, role=?, active=? WHERE id=?');
                    $stmt->execute([$username, $email, $role, $active ? 't' : 'f', $id]);
                }
            } else {
                if (strlen($password) < 8) json_response(['error' => 'Password must be at least 8 characters'], 400);
                $stmt = $pdo->prepare('INSERT INTO panel_users (username, email, password_hash, role, active) VALUES (?, ?, ?, ?, ?) RETURNING id');
                $stmt->execute([$username, $email, password_hash($password, PASSWORD_DEFAULT), $role, $active ? 't' : 'f']);
                $id = (int)$stmt->fetchColumn();
            }

            $pdo->prepare('DELETE FROM panel_domain_admins WHERE user_id = ?')->execute([$id]);
            if ($role === 'domainadmin') {
                $ins = $pdo->prepare('INSERT INTO panel_domain_admins (user_id, domain) VALUES (?, ?)');
                foreach ($domains as $d) $ins->execute([$id, $d]);
            }
            $pdo->commit();
            audit_log('save_admin', $username, "Role={$role}");
            json_response(['ok' => true, 'id' => $id]);
        } catch (Throwable $e) {
            $pdo->rollBack();
            json_response(['error' => $e->getMessage()], 400);
        }

    case 'delete_admin':
        require_superadmin();
        $id = (int)($input['id'] ?? 0);
        if ($id === $user['id']) json_response(['error' => 'Cannot delete your own active account'], 400);
        db()->prepare('DELETE FROM panel_users WHERE id = ?')->execute([$id]);
        audit_log('delete_admin', (string)$id);
        json_response(['ok' => true]);

    case 'list_backups':
        require_superadmin();
        $files = glob(BACKUP_DIR . '/postcoral_*.tar') ?: [];
        rsort($files);
        $list = array_map(fn($f) => [
            'name' => basename($f),
            'size' => round(filesize($f) / 1048576, 2) . ' MB',
            'date' => date('Y-m-d H:i', filemtime($f)),
        ], $files);
        json_response(['backups' => $list]);

    case 'run_backup':
        require_superadmin();
        $out = trim(shell_exec('sudo /opt/postcoral/backup.sh 2>&1') ?? '');
        audit_log('backup_create', $out);
        json_response(['ok' => true, 'result' => $out]);

    case 'run_restore':
        require_superadmin();
        $file = basename($input['file'] ?? '');
        $path = BACKUP_DIR . '/' . $file;
        if (!file_exists($path)) json_response(['error' => 'Archive not found'], 404);
        $out = trim(shell_exec('sudo /opt/postcoral/restore.sh ' . escapeshellarg($path) . ' 2>&1') ?? '');
        audit_log('backup_restore', $file);
        json_response(['ok' => true, 'result' => $out]);

    case 'download_backup':
        require_superadmin();
        $file = basename($_GET['file'] ?? '');
        $path = BACKUP_DIR . '/' . $file;
        if (!file_exists($path)) json_response(['error' => 'Not found'], 404);
        header('Content-Type: application/x-tar');
        header('Content-Disposition: attachment; filename="' . $file . '"');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;

    default:
        json_response(['error' => 'Unknown API action'], 404);
}
