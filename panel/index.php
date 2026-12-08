<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/views/layout.php';
require_once __DIR__ . '/views/menu.php';
enforce_ip_allowlist();
$user = current_user();
if (!$user) { header('Location: /login.php'); exit; }
$super = $user['role'] === 'superadmin';
$manager = $user['role'] !== 'user';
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

// Every page has its own address: /domains, /mailboxes, ... (index.php?page=domains works too)
$PAGES = pages();
$page = trim((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
if ($page === '' || $page === 'index.php') $page = (string)($_GET['page'] ?? 'dashboard');
if (!isset($PAGES[$page]) || !can_open($PAGES[$page], $user)) { header('Location: /'); exit; }

page_head(t($PAGES[$page][0]), 'app');
?>
<div class="shell" data-page="<?= h($page) ?>" data-super="<?= $super ? 1 : 0 ?>" data-role="<?= h($user['role']) ?>" data-webmail="<?= h(webmail_url()) ?>" data-mailhost="<?= h(MAIL_HOST) ?>" data-quota="<?= h($s['default_quota']) ?>">
  <aside id="side">
    <a class="brand" href="/"><img src="<?= h(logo_url()) ?>" alt="" width="36" height="36"><span><?= h($s['app_name']) ?></span></a>
    <nav>
      <?php $group = '';
      foreach ($PAGES as $id => $p):
          if ($id === 'account' || !can_open($p, $user)) continue;
          if ($p[2] !== $group): $group = $p[2]; ?><div class="sec"><?= h(t($group)) ?></div><?php endif; ?>
          <a class="nav<?= $id === $page ? ' on' : '' ?>" href="<?= $id === 'dashboard' ? '/' : '/' . $id ?>"<?= $id === $page ? ' aria-current="page"' : '' ?>><?= icon($p[1], 17) ?><span><?= h(t($p[0])) ?></span></a>
      <?php endforeach; ?>
      <a class="nav" href="<?= h(webmail_url()) ?>" target="_blank" rel="noopener"><?= icon('inbox', 17) ?><span><?= h(t('Webmail')) ?> ↗</span></a>
    </nav>
  </aside>

  <div class="main">
    <header class="top">
      <button type="button" class="sq burger" data-action="menu" aria-label="Menu"><?= icon('menu') ?></button>
      <div class="crumb"><small><?= h($PAGES[$page][2] !== '' ? t($PAGES[$page][2]) : $s['app_name']) ?></small><b><?= h(t($PAGES[$page][0])) ?></b></div>
      <div class="top-tools">
        <a class="topbox webmail" href="<?= h(webmail_url()) ?>" target="_blank" rel="noopener"><span class="topbox-ic"><?= icon('inbox', 20) ?></span><span><b>SOGo Webmail</b><small><?= h(t('Open in one click')) ?> ↗</small></span></a>
        <label class="topbox domain"><span class="topbox-ic"><?= icon('globe', 20) ?></span><span><small><?= h(t('Domain')) ?></small><select id="domain" aria-label="<?= h(t('Domain')) ?>" dir="ltr"></select></span></label>
        <?php view_switches(); ?>
        <a class="sq me" href="/account" title="<?= h(t('My account')) ?> — <?= h($user['username']) ?>"><?= h(strtoupper(substr($user['username'], 0, 1))) ?></a>
        <form method="post" action="/logout.php"><input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
          <button class="sq" title="<?= h(t('Sign out')) ?>" aria-label="<?= h(t('Sign out')) ?>"><?= icon('out') ?></button></form>
      </div>
    </header>
    <div class="content">
      <main class="page page-<?= h($page) ?>">
        <?php require __DIR__ . '/views/pages/' . $page . '.php'; ?>
      </main>
      <?php if ($super && $page === 'settings'): ?>
      <a class="fuel" href="https://postcoral.com/fuel" target="_blank" rel="noopener">
        <span class="fuel-ic"><?= icon('coffee', 26) ?></span>
        <span class="fuel-text"><b>Fuel the next project—treat me to a coffee!</b><small dir="ltr">https://postcoral.com/fuel</small></span>
        <span class="btn primary"><?= h(t('Support Postcoral')) ?> ↗</span>
      </a>
      <?php endif; ?>
    </div>
  </div>
</div>
<aside id="drawer" class="card" hidden></aside>
<div id="toast" role="status" hidden></div>
<?php page_foot();
      <?php endif; ?>
        <span class="btn primary"><?= h(t('Support Postcoral')) ?> ↗</span>
      </a>
      <?php endif; ?>
    </div>
  </div>
</div>
<aside id="drawer" class="card" hidden></aside>
<div id="toast" role="status" hidden></div>
<?php page_foot();
