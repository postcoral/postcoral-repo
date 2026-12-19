<?php page_hero('security', ''); ?>
<div class="grid g4">
  <div class="card"><div class="muted"><?= h(t('Admins with 2FA')) ?></div><div class="big" data-sec="twofa">–</div></div>
  <div class="card"><div class="muted"><?= h(t('Failed sign-ins (24h)')) ?></div><div class="big" data-sec="blocked">–</div></div>
  <div class="card"><div class="muted"><?= h(t('Sending limit per hour')) ?></div><div class="big" data-sec="limit">–</div></div>
  <div class="card stack"><div class="muted"><?= h(t('Your own account')) ?></div><a class="btn primary" href="/account"><?= h(t('Set up my 2FA')) ?></a></div>
</div>
<form class="grid g2 start" data-form="saveSecurity" id="sec-form">
  <div class="card stack"><h3><?= h(t('Admin panel protection')) ?></h3>
    <label class="check"><input type="checkbox" name="require_2fa"> <?= h(t('Require 2FA for all admins')) ?></label>
    <label><?= h(t('Lock after this many wrong sign-ins')) ?><input type="number" name="lock_attempts" min="3" max="20"></label>
    <label><?= h(t('Sign out when idle (minutes)')) ?><input type="number" name="idle_minutes" min="5" max="1440"></label>
    <label><?= h(t('Allow the panel only from these IPs (empty = everywhere)')) ?><textarea name="ip_allowlist" rows="2" dir="ltr"></textarea></label>
    <div class="muted"><?= h(t('Your IP now:')) ?> <code id="your-ip"></code></div>
  </div>
  <div class="card stack"><h3><?= h(t('Mailbox protection')) ?></h3>
    <label><?= h(t('Minimum password length')) ?><input type="number" name="password_min" min="8" max="64"></label>
    <label><?= h(t('Maximum emails one mailbox may send per hour')) ?><input type="number" name="send_limit_hour" min="10"></label>
    <ul class="ticks">
      <li><?= h(t('App passwords and "mail apps only with app password" in each mailbox')) ?></li>
      <li><?= h(t('Webmail 2FA: each user turns it on in SOGo preferences')) ?></li>
      <li><?= h(t('Spam filter (Rspamd), encrypted connections and Fail2Ban')) ?></li>
    </ul>
    <button class="btn primary"><?= h(t('Save security settings')) ?></button>
  </div>
</form>
<div class="card table"><h3><?= h(t('Recent sign-ins')) ?></h3><table><thead><tr><th><?= h(t('Account')) ?></th><th>IP</th><th><?= h(t('When')) ?></th><th><?= h(t('Result')) ?></th><th></th></tr></thead><tbody id="signins-body"></tbody></table></div>
