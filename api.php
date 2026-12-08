<?php
require_once __DIR__ . '/auth.php';

$user   = require_api_auth();
$action = $_GET['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'POST') {
    verify_csrf();
}

$rawBody = file_get_contents('php://input');
$input   = json_decode($rawBody ?: '{}', true) ?: [];

switch ($action) {
    /* =====================================================
     * 1. SYSTEM STATS, SERVICES & BRANDING
     * ===================================================== */
    case 'system_stats':
        $load      = sys_getloadavg();
        $diskFree  = disk_free_space('/');
        $diskTotal = disk_total_space('/');
        $svcRaw    = trim(shell_exec('sudo /opt/postcoral/scripts/service-ctl.sh status-json 2>/dev/null') ?? '{}');
        $services  = json_decode($svcRaw, true) ?: [];
        $logs      = [];
        if ($user['role'] === 'superadmin') {
            $logs = db()->query('SELECT * FROM panel_audit_logs ORDER BY id DESC LIMIT 25')->fetchAll();
        }
        json_response([
            'load'       => round($load[0], 2),
            'disk_used'  => round((($diskTotal - $diskFree) / $diskTotal) * 100, 1),
            'mail_host'  => MAIL_HOST,
            'server_ip'  => SERVER_IP,
            'webmail'    => 'https://' . WEBMAIL_HOST,
            'role'       => $user['role'],
            'services'   => $services,
            'branding'   => get_branding(),
            'audit_logs' => $logs,
        ]);

    case 'restart_service':
        require_superadmin();
        $svc = preg_replace('/[^a-z0-9-]/', '', strtolower(trim($input['service'] ?? '')));
        $out = trim(shell_exec('sudo /opt/postcoral/scripts/service-ctl.sh restart ' . escapeshellarg($svc) . ' 2>&1') ?? '');
        if (str_starts_with($out, 'ERROR:')) json_response(['error' => $out], 400);
        audit_log('restart_service', $svc);
        json_response(['ok' => true, 'result' => $out]);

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
            json_response(['error' => 'Accent color must be a valid hex code'], 400);
        }

        $cur = get_branding();
        $logoType  = $cur['logo_type'];
        $logoValue = $cur['logo_value'];

        if ($logoMode === 'reset') {
            $logoType  = 'default';
            $logoValue = '';
        } elseif ($logoMode === 'url') {
            if (!filter_var($logoUrl, FILTER_VALIDATE_URL)) {
                json_response(['error' => 'Enter a valid https:// logo URL'], 400);
            }
            $logoType  = 'url';
            $logoValue = $logoUrl;
        } elseif (!empty($_FILES['logo_file']) && $_FILES['logo_file']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['logo_file'];
            if ($file['size'] > 2 * 1024 * 1024) json_response(['error' => 'Logo must be under 2 MB'], 400);
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'svg'], true)) {
                json_response(['error' => 'Allowed logo formats: PNG, JPG, WebP, SVG'], 400);
            }
            $uploadDir = __DIR__ . '/uploads';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
            if ($ext === 'svg') {
                $svg = file_get_contents($file['tmp_name']) ?: '';
                if (preg_match('/<script|on\w+\s*=|javascript:/i', $svg)) {
                    json_response(['error' => 'SVG contains disallowed script content'], 400);
                }
            } elseif (@getimagesize($file['tmp_name']) === false) {
                json_response(['error' => 'File is not a valid image'], 400);
            }
            $destName = 'brand_logo_' . time() . '.' . $ext;
            $destPath = $uploadDir . '/' . $destName;
            if (!move_uploaded_file($file['tmp_name'], $destPath)) {
                json_response(['error' => 'Failed to write logo to uploads/'], 500);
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
        foreach ($pairs as $k => $v) $stmt->execute([$k, $v]);
        audit_log('update_branding', $appName, "Accent={$accent}, Logo={$logoType}");
        json_response(['ok' => true, 'branding' => get_branding()]);

    /* =====================================================
     * 2. DOMAINS & NATIVE OPENDKIM + POWERDNS AUTO-PROVISION
     * ===================================================== */
    case 'list_domains':
        $allowed = allowed_domains($user);
        $rows = db()->query(
            'SELECT d.id, d.name, d.description, d.dkim_selector, d.active,
                    (SELECT COUNT(*) FROM mail_users u WHERE u.domain_id = d.id) AS mailbox_count,
                    (SELECT COUNT(*) FROM mail_aliases a WHERE a.domain_id = d.id) AS alias_count
             FROM mail_domains d ORDER BY d.name'
        )->fetchAll();
        if ($allowed !== null) {
            $rows = array_values(array_filter($rows, fn($d) => in_array(strtolower($d['name']), $allowed, true)));
        }
        json_response(['domains' => $rows]);

    case 'add_domain':
        require_superadmin();
        $domain = clean_domain($input['domain'] ?? '');
        $desc   = trim($input['description'] ?? '');
        if (!$domain) json_response(['error' => 'Invalid domain name'], 400);

        $stmt = db()->prepare('INSERT INTO mail_domains (name, description, dkim_selector) VALUES (?, ?, ?) ON CONFLICT (name) DO NOTHING RETURNING id');
        $stmt->execute([$domain, $desc, 'mail']);
        if (!$stmt->fetchColumn()) {
            json_response(['error' => 'Domain already exists'], 409);
        }

        // Provision PowerDNS Zone + Default Mail Records (A, MX, SPF, DMARC)
        pdns_api('/zones', 'POST', [
            'name'        => $domain . '.',
            'kind'        => 'Native',
            'nameservers' => ['ns1.' . $domain . '.', 'ns2.' . $domain . '.'],
        ]);
        pdns_api('/zones/' . $domain . '.', 'PATCH', [
            'rrsets' => [
                ['name' => $domain . '.', 'type' => 'MX', 'ttl' => 300, 'changetype' => 'REPLACE', 'records' => [['content' => '10 ' . MAIL_HOST . '.', 'disabled' => false]]],
                ['name' => $domain . '.', 'type' => 'TXT', 'ttl' => 300, 'changetype' => 'REPLACE', 'records' => [['content' => '"v=spf1 mx ip4:' . SERVER_IP . ' ~all"', 'disabled' => false]]],
                ['name' => '_dmarc.' . $domain . '.', 'type' => 'TXT', 'ttl' => 300, 'changetype' => 'REPLACE', 'records' => [['content' => '"v=DMARC1; p=quarantine; rua=mailto:postmaster@' . $domain . '"', 'disabled' => false]]],
                ['name' => 'mail.' . $domain . '.', 'type' => 'A', 'ttl' => 300, 'changetype' => 'REPLACE', 'records' => [['content' => SERVER_IP, 'disabled' => false]]],
            ],
        ]);

        // Generate Native OpenDKIM 2048-bit key and publish to PowerDNS
        $dkimTxt = trim(shell_exec('sudo /opt/postcoral/scripts/dkim-manager.sh generate ' . escapeshellarg($domain) . ' mail 2>/dev/null') ?? '');
        if ($dkimTxt !== '') {
            pdns_publish_dkim($domain, 'mail', $dkimTxt);
        }

        audit_log('add_domain', $domain);
        json_response(['ok' => true, 'dkim_txt' => $dkimTxt]);

    case 'delete_domain':
        require_superadmin();
        $id     = (int)($input['id'] ?? 0);
        $domain = clean_domain($input['domain'] ?? '');
        if (!$id || !$domain) json_response(['error' => 'Domain ID and name required'], 400);

        db()->prepare('DELETE FROM mail_domains WHERE id = ?')->execute([$id]);
        shell_exec('sudo /opt/postcoral/scripts/dkim-manager.sh delete ' . escapeshellarg($domain) . ' 2>/dev/null');
        if (!empty($input['delete_dns'])) {
            pdns_api('/zones/' . $domain . '.', 'DELETE');
        }
        audit_log('delete_domain', $domain);
        json_response(['ok' => true]);

    case 'rotate_dkim':
        $domain = clean_domain($input['domain'] ?? '');
        assert_domain_access($user, $domain);
        $dkimTxt = trim(shell_exec('sudo /opt/postcoral/scripts/dkim-manager.sh generate ' . escapeshellarg($domain) . ' mail 2>&1') ?? '');
        if ($dkimTxt === '' || str_starts_with($dkimTxt, 'ERROR:')) {
            json_response(['error' => 'DKIM generation failed: ' . $dkimTxt], 500);
        }
        pdns_publish_dkim($domain, 'mail', $dkimTxt);
        audit_log('rotate_dkim', $domain);
        json_response(['ok' => true, 'dkim_txt' => $dkimTxt]);

    /* =====================================================
     * 3. MAILBOXES & ALIASES (Native Postfix + Dovecot SQL)
     * ===================================================== */
    case 'list_mailboxes':
        $filterDom = clean_domain($_GET['domain'] ?? '');
        if ($filterDom !== '') assert_domain_access($user, $filterDom);
        $allowed = allowed_domains($user);

        $sql = 'SELECT u.id, u.email, u.full_name, u.quota_mb, u.active, d.name AS domain
                FROM mail_users u JOIN mail_domains d ON d.id = u.domain_id';
        $params = [];
        if ($filterDom !== '') {
            $sql .= ' WHERE d.name = ?';
            $params[] = $filterDom;
        }
        $sql .= ' ORDER BY u.email';
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        $boxes = $stmt->fetchAll();

        $asql = 'SELECT a.id, a.source, a.destination, a.active, d.name AS domain
                 FROM mail_aliases a JOIN mail_domains d ON d.id = a.domain_id';
        $aparams = [];
        if ($filterDom !== '') {
            $asql .= ' WHERE d.name = ?';
            $aparams[] = $filterDom;
        }
        $asql .= ' ORDER BY a.source';
        $astmt = db()->prepare($asql);
        $astmt->execute($aparams);
        $aliases = $astmt->fetchAll();

        if ($allowed !== null) {
            $boxes   = array_values(array_filter($boxes, fn($b) => in_array($b['domain'], $allowed, true)));
            $aliases = array_values(array_filter($aliases, fn($a) => in_array($a['domain'], $allowed, true)));
        }
        json_response(['mailboxes' => $boxes, 'aliases' => $aliases]);

    case 'save_mailbox':
        $id        = (int)($input['id'] ?? 0);
        $localPart = preg_replace('/[^a-z0-9._+-]/', '', strtolower(trim($input['local_part'] ?? '')));
        $domain    = clean_domain($input['domain'] ?? '');
        $fullName  = trim($input['full_name'] ?? '');
        $password  = (string)($input['password'] ?? '');
        $quotaMb   = max(64, (int)($input['quota_mb'] ?? 2048));

        assert_domain_access($user, $domain);
        if (!$localPart) json_response(['error' => 'Valid mailbox username required'], 400);

        $domRow = db()->prepare('SELECT id FROM mail_domains WHERE name = ?');
        $domRow->execute([$domain]);
        $domId = (int)$domRow->fetchColumn();
        if (!$domId) json_response(['error' => 'Domain not found'], 404);

        $email = $localPart . '@' . $domain;
        if ($id > 0) {
            if ($password !== '') {
                if (strlen($password) < 8) json_response(['error' => 'Password must be at least 8 characters'], 400);
                $stmt = db()->prepare('UPDATE mail_users SET full_name = ?, quota_mb = ?, password_hash = ? WHERE id = ? AND domain_id = ?');
                $stmt->execute([$fullName, $quotaMb, dovecot_password_hash($password), $id, $domId]);
            } else {
                $stmt = db()->prepare('UPDATE mail_users SET full_name = ?, quota_mb = ? WHERE id = ? AND domain_id = ?');
                $stmt->execute([$fullName, $quotaMb, $id, $domId]);
            }
            audit_log('update_mailbox', $email, "Quota={$quotaMb}MB");
        } else {
            if (strlen($password) < 8) json_response(['error' => 'Password must be at least 8 characters'], 400);
            try {
                $stmt = db()->prepare('INSERT INTO mail_users (domain_id, email, password_hash, full_name, quota_mb) VALUES (?, ?, ?, ?, ?)');
                $stmt->execute([$domId, $email, dovecot_password_hash($password), $fullName, $quotaMb]);
            } catch (PDOException $e) {
                json_response(['error' => 'Mailbox already exists'], 409);
            }
            audit_log('create_mailbox', $email, "Quota={$quotaMb}MB");
        }
        json_response(['ok' => true]);

    case 'delete_mailbox':
        $id = (int)($input['id'] ?? 0);
        $row = db()->prepare('SELECT u.email, d.name AS domain FROM mail_users u JOIN mail_domains d ON d.id = u.domain_id WHERE u.id = ?');
        $row->execute([$id]);
        $mb = $row->fetch();
        if (!$mb) json_response(['error' => 'Mailbox not found'], 404);
        assert_domain_access($user, $mb['domain']);
        db()->prepare('DELETE FROM mail_users WHERE id = ?')->execute([$id]);
        $local = explode('@', $mb['email'])[0];
        shell_exec('sudo /opt/postcoral/scripts/service-ctl.sh del-maildir ' . escapeshellarg($mb['domain']) . ' ' . escapeshellarg($local) . ' 2>/dev/null');
        audit_log('delete_mailbox', $mb['email']);
        json_response(['ok' => true]);

    case 'save_alias':
        $local   = preg_replace('/[^a-z0-9._+-]/', '', strtolower(trim($input['local_part'] ?? '')));
        $domain  = clean_domain($input['domain'] ?? '');
        $targets = array_values(array_filter(array_map('trim', $input['targets'] ?? [])));

        assert_domain_access($user, $domain);
        if (!$local || empty($targets)) json_response(['error' => 'Alias and destination email required'], 400);
        foreach ($targets as $t) {
            if (!filter_var($t, FILTER_VALIDATE_EMAIL)) json_response(['error' => 'Invalid target email: ' . $t], 400);
        }

        $domRow = db()->prepare('SELECT id FROM mail_domains WHERE name = ?');
        $domRow->execute([$domain]);
        $domId = (int)$domRow->fetchColumn();
        if (!$domId) json_response(['error' => 'Domain not found'], 404);

        $source = $local . '@' . $domain;
        $dest   = implode(',', $targets);
        db()->prepare('INSERT INTO mail_aliases (domain_id, source, destination) VALUES (?, ?, ?) ON CONFLICT (source, destination) DO NOTHING')
            ->execute([$domId, $source, $dest]);
        audit_log('create_alias', $source, $dest);
        json_response(['ok' => true]);

    case 'delete_alias':
        $id = (int)($input['id'] ?? 0);
        $row = db()->prepare('SELECT a.source, d.name AS domain FROM mail_aliases a JOIN mail_domains d ON d.id = a.domain_id WHERE a.id = ?');
        $row->execute([$id]);
        $al = $row->fetch();
        if (!$al) json_response(['error' => 'Alias not found'], 404);
        assert_domain_access($user, $al['domain']);
        db()->prepare('DELETE FROM mail_aliases WHERE id = ?')->execute([$id]);
        audit_log('delete_alias', $al['source']);
        json_response(['ok' => true]);

    /* =====================================================
     * 4. POWERDNS ZONES & RECORDS
     * ===================================================== */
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
        if (!in_array($type, $allowedTypes, true)) json_response(['error' => 'Unsupported record type'], 400);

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
        if (empty($formatted)) json_response(['error' => 'Record content required'], 400);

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
     * 5. ANTISPAM (Native Postfix sender_access)
     * ===================================================== */
    case 'list_antispam':
        $dom = clean_domain($_GET['domain'] ?? '');
        if ($dom !== '') assert_domain_access($user, $dom);
        $stmt = $dom !== ''
            ? db()->prepare('SELECT * FROM panel_antispam_rules WHERE domain = ? ORDER BY id DESC')
            : db()->prepare('SELECT * FROM panel_antispam_rules ORDER BY id DESC');
        $stmt->execute($dom !== '' ? [$dom] : []);
        json_response(['rules' => $stmt->fetchAll()]);

    case 'save_antispam_rule':
        $dom   = clean_domain($input['domain'] ?? '');
        $type  = ($input['rule_type'] ?? 'block') === 'allow' ? 'allow' : 'block';
        $entry = strtolower(trim($input['entry'] ?? ''));
        assert_domain_access($user, $dom);
        if (!preg_match('/^[a-z0-9@._+-]+$/', $entry)) json_response(['error' => 'Enter a valid email or domain'], 400);
        db()->prepare('INSERT INTO panel_antispam_rules (domain, rule_type, entry) VALUES (?, ?, ?)')->execute([$dom, $type, $entry]);
        shell_exec('sudo /opt/postcoral/scripts/sync-antispam.sh 2>/dev/null');
        audit_log('antispam_rule', $dom, "{$type}: {$entry}");
        json_response(['ok' => true]);

    case 'delete_antispam_rule':
        $id = (int)($input['id'] ?? 0);
        db()->prepare('DELETE FROM panel_antispam_rules WHERE id = ?')->execute([$id]);
        shell_exec('sudo /opt/postcoral/scripts/sync-antispam.sh 2>/dev/null');
        json_response(['ok' => true]);

    /* =====================================================
     * 6. MAIL QUEUE & FAIL2BAN (SuperAdmin)
     * ===================================================== */
    case 'queue_list':
        require_superadmin();
        $raw = trim(shell_exec('sudo /opt/postcoral/scripts/service-ctl.sh queue-list 2>/dev/null') ?? '');
        $items = [];
        foreach (explode("\n", $raw) as $line) {
            $j = json_decode(trim($line), true);
            if (is_array($j)) $items[] = $j;
        }
        json_response(['queue' => $items]);

    case 'queue_flush':
        require_superadmin();
        shell_exec('sudo /opt/postcoral/scripts/service-ctl.sh queue-flush 2>/dev/null');
        audit_log('queue_flush', 'postfix');
        json_response(['ok' => true]);

    case 'queue_delete':
        require_superadmin();
        $qid = preg_replace('/[^A-Za-z0-9]/', '', (string)($input['queue_id'] ?? ''));
        if (!$qid) json_response(['error' => 'Queue ID required'], 400);
        shell_exec('sudo /opt/postcoral/scripts/service-ctl.sh queue-delete ' . escapeshellarg($qid) . ' 2>/dev/null');
        audit_log('queue_delete', $qid);
        json_response(['ok' => true]);

    case 'f2b_list':
        require_superadmin();
        $raw = trim(shell_exec('sudo /opt/postcoral/scripts/service-ctl.sh f2b-list 2>/dev/null') ?? '');
        $bans = [];
        foreach (explode("\n", $raw) as $line) {
            if (!str_contains($line, '|')) continue;
            [$jail, $ip] = explode('|', trim($line), 2);
            $bans[] = ['jail' => $jail, 'ip' => $ip];
        }
        json_response(['bans' => $bans]);

    case 'f2b_unban':
        require_superadmin();
        $jail = trim($input['jail'] ?? '');
        $ip   = trim($input['ip'] ?? '');
        $out  = trim(shell_exec('sudo /opt/postcoral/scripts/service-ctl.sh f2b-unban ' . escapeshellarg($jail) . ' ' . escapeshellarg($ip) . ' 2>&1') ?? '');
        if (str_starts_with($out, 'ERROR:')) json_response(['error' => $out], 400);
        audit_log('f2b_unban', "{$jail}: {$ip}");
        json_response(['ok' => true]);

    /* =====================================================
     * 7. SSL MANAGER (Let's Encrypt + Custom PEM)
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
                    'valid_to'  => date('Y-m-d H:i', $info['validTo_time_t']),
                    'days_left' => (int)floor(($info['validTo_time_t'] - time()) / 86400),
                ];
            }
        }
        json_response(['certificates' => $certs]);

    case 'ssl_issue':
        require_superadmin();
        $out = shell_exec('sudo certbot --nginx -d ' . escapeshellarg(MAIL_HOST) . ' -d ' . escapeshellarg(WEBMAIL_HOST) . ' --non-interactive --agree-tos --redirect 2>&1');
        audit_log('ssl_letsencrypt', MAIL_HOST);
        json_response(['ok' => true, 'log' => $out]);

    case 'ssl_upload_pem':
        $domain   = clean_domain($input['domain'] ?? '');
        $certPem  = trim($input['certificate'] ?? '');
        $keyPem   = trim($input['private_key'] ?? '');
        $chain    = trim($input['ca_bundle'] ?? '');
        $applyWeb = !empty($input['apply_nginx']);

        if (!$domain) json_response(['error' => 'Valid domain required'], 400);
        assert_domain_access($user, $domain);
        if ($applyWeb && $user['role'] !== 'superadmin') json_response(['error' => 'SuperAdmin required for Nginx SSL'], 403);

        $x509 = @openssl_x509_read($certPem);
        $pkey = @openssl_pkey_get_private($keyPem);
        if (!$x509) json_response(['error' => 'Invalid X.509 Certificate PEM'], 400);
        if (!$pkey) json_response(['error' => 'Invalid Private Key PEM'], 400);
        if (!@openssl_x509_check_private_key($x509, $pkey)) json_response(['error' => 'Private key does NOT match certificate'], 400);

        $fullchain = $chain !== '' ? ($certPem . "\n" . $chain . "\n") : ($certPem . "\n");
        $tmpDir = sys_get_temp_dir() . '/ssl_' . bin2hex(random_bytes(8));
        mkdir($tmpDir, 0700, true);
        file_put_contents($tmpDir . '/fullchain.pem', $fullchain);
        file_put_contents($tmpDir . '/privkey.pem', $keyPem . "\n");

        $flag = $applyWeb ? '--nginx' : '--mail-only';
        $cmd  = sprintf(
            'sudo /opt/postcoral/scripts/apply-ssl.sh %s %s %s %s 2>&1',
            escapeshellarg($domain),
            escapeshellarg($tmpDir . '/fullchain.pem'),
            escapeshellarg($tmpDir . '/privkey.pem'),
            $flag
        );
        $out = trim(shell_exec($cmd) ?? '');
        @unlink($tmpDir . '/fullchain.pem');
        @unlink($tmpDir . '/privkey.pem');
        @rmdir($tmpDir);

        audit_log('ssl_upload_pem', $domain, $out);
        json_response(['ok' => true, 'output' => $out]);

    /* =====================================================
     * 8. DOMAIN ADMINS & BACKUPS (SuperAdmin)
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
        $password = (string)($input['password'] ?? '');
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
        if ($id === $user['id']) json_response(['error' => 'Cannot delete active account'], 400);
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
        $out = trim(shell_exec('sudo /opt/postcoral/scripts/backup.sh 2>&1') ?? '');
        audit_log('backup_create', $out);
        json_response(['ok' => true, 'result' => $out]);

    case 'run_restore':
        require_superadmin();
        $file = basename($input['file'] ?? '');
        $path = BACKUP_DIR . '/' . $file;
        if (!file_exists($path)) json_response(['error' => 'Archive not found'], 404);
        $out = trim(shell_exec('sudo /opt/postcoral/scripts/restore.sh ' . escapeshellarg($path) . ' 2>&1') ?? '');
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
