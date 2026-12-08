<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/views/layout.php';
enforce_ip_allowlist();
$user = current_user();
if (!$user) { header('Location: /login.php'); exit; }
$super = $user['role'] === 'superadmin';
$s = settings();

if (must_setup_2fa($user)) {
    page_head(t('Turn on 2FA'), 'auth'); ?>
    <div class="auth-top"><?php view_switches(); ?></div>
    <main class="auth-card card" style="width:min(520px,94vw)">
      <img src="<?= h(logo_url()) ?>" alt="" width="60" height="60">
      <h1><?= h(t('Turn on 2FA')) ?></h1>
      <p class="muted"><?= h(t('Your administrator requires two-step verification. Set it up to continue.')) ?></p>
      <?php require __DIR__ . '/views/twofa.php'; ?>
    </main>
    <div id="toast" role="status" hidden></div>
    <?php page_foot();
    exit;
}

// [id, label, icon, superadmin only]
$menu = [
    '' => [['dashboard', 'Dashboard', 'grid', false]],
    'Mail' => [['domains', 'Domains', 'globe', false], ['mailboxes', 'Mailboxes', 'mail', false], ['aliases', 'Aliases', 'alias', false],
        ['autoreply', 'Auto Reply', 'reply', false], ['details', 'Mail settings', 'info', false]],
    'Security' => [['security', 'Security Center', 'shield', true], ['dns', 'DNS Records', 'dns', false], ['dkim', 'DKIM', 'key', false],
        ['ssl', 'SSL / TLS', 'lock', true], ['antispam', 'Antispam', 'filter', true], ['fail2ban', 'Fail2Ban', 'ban', true]],
    'Smart tools' => [['automation', 'Automation', 'zap', true], ['deliverability', 'Deliverability', 'send', false], ['migration', 'Mail Migration', 'move', true]],
    'Server' => [['queue', 'Mail Queue', 'queue', true], ['services', 'Services', 'pulse', true], ['backups', 'Backups', 'backup', true],
        ['admins', 'Admins', 'users', true], ['settings', 'Settings / System', 'gear', true]],
];
page_head(t('Dashboard'), 'app');
?>
<div class="shell" data-super="<?= $super ? 1 : 0 ?>" data-webmail="<?= h(webmail_url()) ?>" data-mailhost="<?= h(MAIL_HOST) ?>" data-quota="<?= h($s['default_quota']) ?>">
  <aside id="side">
    <a class="brand" href="#dashboard"><img src="<?= h(logo_url()) ?>" alt="" width="36" height="36"><span><?= h($s['app_name']) ?></span></a>
    <nav>
      <?php foreach ($menu as $group => $items): ?>
        <?php $items = array_filter($items, fn($i) => $super || !$i[3]); if (!$items) continue; ?>
        <?php if ($group !== ''): ?><div class="sec"><?= h(t($group)) ?></div><?php endif; ?>
        <?php foreach ($items as [$id, $label, $ic]): ?>
          <a class="nav" href="#<?= $id ?>" data-nav="<?= $id ?>"><?= icon($ic, 17) ?><span><?= h(t($label)) ?></span></a>
        <?php endforeach; ?>
      <?php endforeach; ?>
      <a class="nav" href="<?= h(webmail_url()) ?>" target="_blank" rel="noopener"><?= icon('inbox', 17) ?><span><?= h(t('Webmail')) ?> ↗</span></a>
    </nav>
  </aside>

  <div class="main">
    <header class="top">
      <button type="button" class="sq burger" data-action="menu" aria-label="Menu"><?= icon('menu') ?></button>
      <h1 id="page-title"><?= h(t('Dashboard')) ?></h1>
      <div class="top-tools">
        <select id="domain" aria-label="<?= h(t('Domain')) ?>" dir="ltr"></select>
        <?php view_switches(); ?>
        <a class="sq me" href="#account" title="<?= h(t('My account')) ?>"><?= h(strtoupper(substr($user['username'], 0, 1))) ?></a>
        <form method="post" action="/logout.php"><input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
          <button class="sq" title="<?= h(t('Sign out')) ?>" aria-label="<?= h(t('Sign out')) ?>"><?= icon('out') ?></button></form>
      </div>
    </header>
    <div class="content">
      <?php require __DIR__ . '/views/pages_mail.php'; ?>
      <?php require __DIR__ . '/views/pages_server.php'; ?>
    </div>
  </div>
</div>
<aside id="drawer" class="card" hidden></aside>
<div id="toast" role="status" hidden></div>
<?php page_foot();
