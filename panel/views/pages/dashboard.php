<?php
function tile(string $href, string $label, string $sub, string $ic, string $color): void {
    $ext = str_starts_with($href, 'http') ? ' target="_blank" rel="noopener"' : '';
    echo '<a class="card tile" href="' . h($href) . '"' . $ext . ' style="--c:' . $color . '"><span class="tile-ic">' . rich_icon($ic, 48) . '</span><b>' . h(t($label)) . '</b><small>' . h(t($sub)) . '</small></a>';
}
$actions = '<a class="btn primary" href="/mailboxes">' . icon('plus', 16) . h(t('New mailbox')) . '</a><a class="btn" href="/domains">' . icon('globe', 16) . h(t('Add domain')) . '</a>';
if ($super) $actions .= '<button type="button" class="btn" data-action="runBackup">' . icon('backup', 16) . h(t('Run backup')) . '</button>';
page_hero('dashboard', $actions, t('Welcome') . ', ' . $user['username'], role_label($user['role']) . ' · ' . MAIL_HOST);
?>
<?php if (!$super): ?>
<div class="card stack" id="plan-card" hidden><div class="row between wrap"><h3><?= h(t('Your package')) ?>: <span id="plan-name"></span></h3></div><div class="usage-grid" id="plan-usage"></div></div>
<?php endif; ?>

<h2><?= h(t('Mail')) ?></h2>
<div class="tiles">
  <?php tile('/domains', 'Domains', 'Your domains', 'globe', '#0EA5E9');
  tile('/mailboxes', 'Mailboxes', 'Accounts', 'mail', '#16A34A');
  tile('/aliases', 'Aliases', 'Forwarders', 'alias', '#6366F1');
  tile('/autoreply', 'Auto Reply', 'Automatic answers', 'reply', '#E4573D');
  tile(webmail_url(), 'Webmail', 'Open SOGo', 'inbox', '#2563EB');
  tile('/details', 'Mail settings', 'IMAP and SMTP', 'info', '#0D9488'); ?>
</div>
<?php if ($super): ?>
<h2><?= h(t('DNS and security')) ?></h2>
<div class="tiles">
  <?php tile('/security', 'Security Center', '2FA and protection', 'shield', '#BE123C');
  tile('/dns', 'DNS Records', 'PowerDNS zones', 'dns', '#0891B2');
  tile('/dkim', 'DKIM', 'Email signing', 'key', '#CA8A04');
  tile('/ssl', 'SSL / TLS', 'Certificates', 'lock', '#059669');
  tile('/antispam', 'Antispam', 'Allow and block', 'filter', '#EA580C');
  tile('/fail2ban', 'Fail2Ban', 'Banned IPs', 'ban', '#DC2626'); ?>
</div>
<h2><?= h(t('Server and smart tools')) ?></h2>
<div class="tiles">
  <?php tile('/deliverability', 'Deliverability', 'Inbox check', 'send', '#0284C7');
  tile('/automation', 'Automation', 'n8n, Zapier, AI', 'zap', '#7C3AED');
  tile('/queue', 'Mail Queue', 'Waiting mail', 'queue', '#D97706');
  tile('/services', 'Services', 'Server health', 'pulse', '#16A34A');
  tile('/backups', 'Backups', 'Daily 03:00', 'backup', '#475569');
  tile('/settings', 'Settings / System', 'Logo and theme', 'gear', '#0F766E'); ?>
</div>
<h2><?= h(t('Hosting and apps')) ?></h2>
<div class="tiles">
  <?php tile('/accounts', 'Accounts', 'Resellers and users', 'users', '#7C3AED');
  tile('/packages', 'Packages', 'Plans and limits', 'package', '#B45309');
  tile('/calendar', 'Calendar', 'Events and contacts', 'calendar', '#DB2777');
  tile('/migration', 'Mail Migration', 'Bring old mail', 'move', '#4F46E5');
  tile('/account', 'My account', 'Password and 2FA', 'user', '#E4573D');
  tile('https://tools.emails.bd', 'Network tools', 'DNS and email tests', 'search', '#0F766E'); ?>
</div>
<?php else: ?>
<h2><?= h(t('DNS and tools')) ?></h2>
<div class="tiles">
  <?php tile('/dns', 'DNS Records', 'PowerDNS zones', 'dns', '#0891B2');
  tile('/dkim', 'DKIM', 'Email signing', 'key', '#CA8A04');
  tile('/deliverability', 'Deliverability', 'Inbox check', 'send', '#0284C7');
  tile('/calendar', 'Calendar', 'Events and contacts', 'calendar', '#DB2777');
  if ($manager) {
      tile('/accounts', 'Accounts', 'Your users', 'users', '#7C3AED');
      tile('/packages', 'Packages', 'Plans and limits', 'package', '#B45309');
  } else {
      tile('/account', 'My account', 'Password and 2FA', 'user', '#E4573D');
      tile('https://tester.emails.bd', 'Mail Tester', 'Spam score test', 'check', '#0F766E');
  } ?>
</div>
<?php endif; ?>

<div class="grid g4">
  <div class="card stat" style="--c:#0EA5E9"><span class="stat-ic"><?= icon('globe', 20) ?></span><div><div class="muted"><?= h(t('Domains')) ?></div><div class="big" data-stat="domains">–</div></div></div>
  <div class="card stat" style="--c:#16A34A"><span class="stat-ic"><?= icon('mail', 20) ?></span><div><div class="muted"><?= h(t('Mailboxes')) ?></div><div class="big" data-stat="mailboxes">–</div></div></div>
  <div class="card stat" style="--c:#6366F1"><span class="stat-ic"><?= icon('alias', 20) ?></span><div><div class="muted"><?= h(t('Aliases')) ?></div><div class="big" data-stat="aliases">–</div></div></div>
  <div class="card stat" style="--c:#E4573D"><span class="stat-ic"><?= icon('disk', 20) ?></span><div class="grow"><div class="muted"><?= h(t('Disk used')) ?></div><div class="big" data-stat="disk">–</div><div class="bar"><i id="disk-bar"></i></div></div></div>
</div>
<div class="grid g2 start">
  <?php if ($super): ?><div class="card"><h3><?= h(t('Services')) ?></h3><div id="dash-services" class="list"></div></div><?php endif; ?>
  <div class="stack">
    <div class="card"><h3><?= h(t('Mail DNS records')) ?></h3><div id="dash-dns" class="list"></div><div class="muted" data-stat="ssl"></div></div>
    <?php if ($super): ?><div class="card"><h3><?= h(t('Recent activity')) ?></h3><div id="dash-logs" class="list"></div></div><?php endif; ?>
  </div>
</div>
