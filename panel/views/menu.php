<?php
/** page => [label, icon, menu group, who (all|manager|super), subtitle, color] */
function pages(): array {
    return [
        'dashboard' => ['Dashboard', 'grid', '', 'all', '', '#E4573D'],
        'domains' => ['Domains', 'globe', 'Mail', 'all', 'Add domains and open their mailboxes and DNS.', '#0EA5E9'],
        'verify' => ['Verify Domain', 'check', 'Mail', 'all', 'Confirm MX, SPF, DKIM and DMARC before creating mailboxes.', '#CA8A04'],
        'mailboxes' => ['Mailboxes', 'mail', 'Mail', 'all', 'Create email accounts and manage passwords and storage.', '#16A34A'],
        'webmail' => ['Webmail', 'inbox', 'Mail', 'all', 'Open your inbox in SOGo.', '#16A34A'],
        'aliases' => ['Aliases', 'alias', 'Mail', 'all', 'Extra addresses that forward to real mailboxes.', '#6366F1'],
        'autoreply' => ['Auto Reply', 'reply', 'Mail', 'all', 'Answer incoming email automatically.', '#E4573D'],
        'calendar' => ['Calendar', 'calendar', 'Mail', 'all', 'Calendar and contacts on the web and on every phone.', '#DB2777'],
        'details' => ['Mail settings', 'info', 'Mail', 'all', 'Settings for Outlook, Thunderbird and phones.', '#0D9488'],
        'accounts' => ['Accounts', 'users', 'Hosting', 'manager', 'Reseller and user accounts, like web hosting.', '#7C3AED'],
        'packages' => ['Packages', 'package', 'Hosting', 'manager', 'Limits for domains, mailboxes, storage and daily sending.', '#B45309'],
        'security' => ['Security Center', 'shield', 'Security', 'super', 'Protect the panel and the mailboxes.', '#BE123C'],
        'dns' => ['DNS Records', 'dns', 'Security', 'all', 'The DNS zone of the selected domain.', '#0891B2'],
        'ips' => ['IP Management', 'network', 'Security', 'super', 'Assign sending IPv4 and IPv6 addresses as shared or dedicated.', '#0E7490'],
        'ssl' => ['SSL / TLS', 'lock', 'Security', 'super', 'Certificates for the panel, webmail and mail apps.', '#059669'],
        'antispam' => ['Antispam', 'filter', 'Security', 'super', 'Always block or always allow a sender.', '#EA580C'],
        'fail2ban' => ['Fail2Ban', 'ban', 'Security', 'super', 'IP addresses blocked after wrong passwords.', '#DC2626'],
        'automation' => ['Automation', 'zap', 'Smart tools', 'super', 'Connect n8n, Activepieces, Zapier, Make or your own AI agent.', '#7C3AED'],
        'deliverability' => ['Deliverability', 'send', 'Smart tools', 'all', 'Check that your email will reach the inbox.', '#0284C7'],
        'migration' => ['Mail Migration', 'move', 'Smart tools', 'super', 'Copy old mail from another server.', '#4F46E5'],
        'queue' => ['Mail Queue', 'queue', 'Server', 'super', 'Mail that is waiting to be delivered.', '#D97706'],
        'services' => ['Services', 'pulse', 'Server', 'super', 'Health of every part of your mail server.', '#16A34A'],
        'backups' => ['Backups & Restore', 'backup', 'Server', 'super', 'Back up or restore the full system, or one user or reseller.', '#475569'],
        'settings' => ['Brand & System', 'gear', 'Settings', 'super', 'Name, logo, theme and system information.', '#0F766E'],
        'global_dns' => ['Global DNS Record', 'dns', 'Settings', 'super', 'Default nameservers, SPF, DKIM selector, DMARC and MX used for new domains.', '#0891B2'],
        'account' => ['My account', 'user', '', 'all', 'Your password and two-step verification.', '#E4573D'],
    ];
}

function can_open(array $page, array $user): bool {
    return $page[3] === 'all' || ($page[3] === 'manager' && $user['role'] !== 'user') || $user['role'] === 'superadmin';
}

function role_label(string $role): string {
    return t(['superadmin' => 'Administrator', 'reseller' => 'Reseller', 'user' => 'User'][$role] ?? $role);
}

/** The coloured banner at the top of a page. $actions is ready-made, escaped HTML. */
function page_hero(string $id, string $actions = '', string $title = '', string $subtitle = ''): void {
    [$label, $ic, , , $sub, $color] = pages()[$id];
    echo '<div class="hero card" style="--c:' . $color . '"><span class="hero-ic">' . icon($ic, 30) . '</span>'
        . '<div class="hero-text"><h1>' . h($title !== '' ? $title : t($label)) . '</h1><p>' . h($subtitle !== '' ? $subtitle : ($sub !== '' ? t($sub) : '')) . '</p></div>'
        . '<div class="hero-actions">' . $actions . '</div></div>';
}

function webmail_button(string $label, string $class = 'btn'): string {
    return '<a class="' . $class . '" href="' . h(webmail_url()) . '" target="_blank" rel="noopener">' . icon('inbox', 16) . h($label) . ' ↗</a>';
}
