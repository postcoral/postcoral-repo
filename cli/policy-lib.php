<?php
/** Decides one Postfix policy request. One request = one recipient. */
function policy_decide(array $a): string {
    if (($a['request'] ?? '') !== 'smtpd_access_policy') return 'DUNNO';
    $sender = strtolower((string)($a['sasl_username'] ?? ''));
    $at = strrpos($sender, '@');
    if ($at === false) return 'DUNNO';   // incoming mail, not one of our signed-in users
    $d = q('SELECT owner_id, suspended::int AS suspended FROM mail_domains WHERE name = ?', [substr($sender, $at + 1)])->fetch();
    if (!$d) return 'DUNNO';
    if ($d['suspended']) return '554 5.7.1 This hosting account is suspended';
    if (!$d['owner_id']) return 'DUNNO';

    // The owner, then its reseller: every level has its own daily total
    $levels = q('SELECT u.id, k.send_per_day FROM panel_users u LEFT JOIN panel_packages k ON k.id = u.package_id
        WHERE u.id = ? OR u.id = (SELECT parent_id FROM panel_users WHERE id = ?)', [(int)$d['owner_id'], (int)$d['owner_id']])->fetchAll();
    db()->beginTransaction();
    foreach ($levels as $level) {
        $max = $level['send_per_day'];
        $ok = ($max === null || (int)$max > 0) && q('INSERT INTO panel_send_counts (account_id, day, sent) VALUES (?, CURRENT_DATE, 1)
            ON CONFLICT (account_id, day) DO UPDATE SET sent = panel_send_counts.sent + 1 WHERE panel_send_counts.sent < ? RETURNING sent',
            [(int)$level['id'], $max === null ? 2147483647 : (int)$max])->fetchColumn() !== false;
        if (!$ok) {
            db()->rollBack();
            return '450 4.7.1 Daily sending limit of this account is reached, try again tomorrow';
        }
    }
    db()->commit();
    return 'DUNNO';
}
