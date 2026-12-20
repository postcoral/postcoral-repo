<?php
// Hosting accounts: Admin > Reseller > User. Packages set the limits.
// A NULL limit means unlimited. Reseller limits count everything under the reseller.
const PC_LIMITS = ['max_users', 'max_domains', 'max_mailboxes', 'max_aliases', 'storage_mb', 'send_per_day'];

/** The account with its package limits, or null. */
function account(int $id): ?array {
    $row = q('SELECT u.id, u.username, u.email, u.role, u.parent_id, u.package_id, u.active::int AS active, k.name AS package_name,
        k.max_users, k.max_domains, k.max_mailboxes, k.max_aliases, k.storage_mb, k.send_per_day
        FROM panel_users u LEFT JOIN panel_packages k ON k.id = u.package_id WHERE u.id = ?', [$id])->fetch();
    return $row ?: null;
}

/** Account ids whose domains belong to this account (a reseller includes its users). */
function tree_ids(int $id): array {
    return array_map('intval', q('SELECT id FROM panel_users WHERE id = ? OR parent_id = ?', [$id, $id])->fetchAll(PDO::FETCH_COLUMN));
}

function id_list(array $ids): string { return implode(',', array_map('intval', $ids)) ?: '0'; }

function account_usage(int $id): array {
    $in = id_list(tree_ids($id));
    $one = fn(string $sql) => (int)q($sql)->fetchColumn();
    return [
        'max_users' => $one('SELECT COUNT(*) FROM panel_users WHERE parent_id = ' . $id),
        'max_domains' => $one("SELECT COUNT(*) FROM mail_domains WHERE owner_id IN ($in)"),
        'max_mailboxes' => $one("SELECT COUNT(*) FROM mail_users u JOIN mail_domains d ON d.id = u.domain_id WHERE d.owner_id IN ($in)"),
        'max_aliases' => $one("SELECT COUNT(*) FROM mail_aliases a JOIN mail_domains d ON d.id = a.domain_id WHERE d.owner_id IN ($in)"),
        'storage_mb' => $one("SELECT COALESCE(SUM(u.quota_mb), 0) FROM mail_users u JOIN mail_domains d ON d.id = u.domain_id WHERE d.owner_id IN ($in)"),
        'send_per_day' => $one('SELECT COALESCE(SUM(sent), 0) FROM panel_send_counts WHERE day = CURRENT_DATE AND account_id = ' . $id),
    ];
}

function limit_message(string $key, int $max): string {
    $texts = [
        'max_users' => 'The package limit is reached: user accounts', 'max_domains' => 'The package limit is reached: domains',
        'max_mailboxes' => 'The package limit is reached: mailboxes', 'max_aliases' => 'The package limit is reached: aliases',
        'storage_mb' => 'The package limit is reached: storage (MB)',
    ];
    return t($texts[$key]) . ' (' . $max . ')';
}

/** Throws when adding $add more of $key would pass the account's limit or its reseller's limit. */
function check_limit(?int $accountId, string $key, int $add = 1): void {
    for ($seen = 0; $accountId && $seen < 2; $seen++) {
        $a = account($accountId);
        if (!$a) return;
        if ($a[$key] !== null && account_usage($accountId)[$key] + $add > (int)$a[$key]) throw new PcError(limit_message($key, (int)$a[$key]));
        $accountId = $a['parent_id'] ? (int)$a['parent_id'] : null;
    }
}

/** Throws when an account (or its reseller) is already over any of its limits, for example after moving a domain to it. */
function check_all_limits(?int $accountId): void {
    foreach (['max_domains', 'max_mailboxes', 'max_aliases', 'storage_mb'] as $key) check_limit($accountId, $key, 0);
}

/** One change at a time while limits are counted, so two requests cannot both take the last place. */
function with_limit_lock(callable $fn): mixed {
    if (db()->inTransaction()) return $fn();
    db()->beginTransaction();
    try {
        q('SELECT pg_advisory_xact_lock(731001)');
        $result = $fn();
        db()->commit();
        return $result;
    } catch (Throwable $e) {
        db()->rollBack();
        throw $e;
    }
}

function domain_owner(string $domain): ?int {
    $id = q('SELECT owner_id FROM mail_domains WHERE name = ?', [$domain])->fetchColumn();
    return $id ? (int)$id : null;
}

/** Stops a hosting customer from taking over somebody else's names. */
function check_domain_name(string $domain, int $accountId): void {
    $big = ['gmail.com', 'googlemail.com', 'outlook.com', 'hotmail.com', 'live.com', 'msn.com', 'yahoo.com', 'ymail.com', 'icloud.com', 'me.com', 'aol.com', 'proton.me', 'protonmail.com', 'gmx.com', 'mail.com', 'zoho.com'];
    $related = fn(string $a, string $b) => $a === $b || str_ends_with($a, '.' . $b) || str_ends_with($b, '.' . $a);
    foreach ($big as $b) if ($domain === $b || str_ends_with($domain, '.' . $b)) throw new PcError(t('This domain cannot be added.'));
    if ($domain === MAIL_HOST || $domain === WEBMAIL_HOST || str_ends_with(MAIL_HOST, '.' . $domain) || str_ends_with(WEBMAIL_HOST, '.' . $domain)) throw new PcError(t('This domain cannot be added.'));
    $mine = tree_ids($accountId);
    foreach (q('SELECT name, owner_id FROM mail_domains')->fetchAll() as $d) {
        if ($related($domain, $d['name']) && !in_array((int)$d['owner_id'], $mine, true)) throw new PcError(t('This domain cannot be added.'));
    }
}

/** A domain is suspended either because an admin suspended it directly, or because
 *  its owner account (or the owner's reseller) is inactive. Either way its mailboxes
 *  keep receiving mail but cannot sign in or send. */
function refresh_suspensions(): void {
    $changed = q('UPDATE mail_domains d SET suspended = s.value FROM (
            SELECT m.id, (m.manual_suspend OR EXISTS (SELECT 1 FROM panel_users u LEFT JOIN panel_users p ON p.id = u.parent_id
                WHERE u.id = m.owner_id AND (NOT u.active OR (p.id IS NOT NULL AND NOT p.active)))) AS value
            FROM mail_domains m) s
        WHERE s.id = d.id AND d.suspended <> s.value RETURNING d.id, d.suspended::int AS suspended')->fetchAll();
    foreach ($changed as $d) {
        if (!$d['suspended']) continue;
        foreach (q('SELECT email FROM mail_users WHERE domain_id = ?', [(int)$d['id']])->fetchAll(PDO::FETCH_COLUMN) as $email) {
            root_script('service-ctl.sh', 'kick', $email);
        }
    }
}
