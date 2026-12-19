<?php page_hero('account', ''); ?>
<div class="grid g2 start">
  <div class="card stack"><h3><?= h(t('Two-step verification (2FA)')) ?></h3>
    <?php if ($user['totp_enabled']): ?>
      <p><span class="pill ok"><?= h(t('On')) ?></span></p>
      <?php if ($s['require_2fa'] !== '1'): ?>
      <form data-form="totpDisable" class="stack"><label><?= h(t('Your password')) ?><input type="password" name="password" required autocomplete="current-password"></label><button class="btn danger"><?= h(t('Turn off 2FA')) ?></button></form>
      <?php endif; ?>
    <?php else: require __DIR__ . '/../twofa.php'; endif; ?>
  </div>
  <form class="card stack" data-form="changeOwnPassword"><h3><?= h(t('Change your password')) ?></h3>
    <label><?= h(t('Current password')) ?><input type="password" name="current" required autocomplete="current-password"></label>
    <label><?= h(t('New password')) ?><input type="password" name="password" required autocomplete="new-password"></label>
    <button class="btn primary"><?= h(t('Update password')) ?></button></form>
</div>
