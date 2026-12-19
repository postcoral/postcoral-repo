<?php
$dav = 'https://' . WEBMAIL_HOST . '/SOGo/dav/';
$nc = $s['nextcloud_url'];
page_hero('calendar', webmail_button(t('Open calendar in webmail'), 'btn primary')
    . ($nc !== '' ? '<a class="btn" href="' . h($nc) . '" target="_blank" rel="noopener">' . icon('calendar', 16) . 'Nextcloud ↗</a>' : ''));
?>
<div class="card"><h3><?= h(t('Calendar and contacts are ready')) ?></h3>
  <p class="muted"><?= h(t('Every mailbox already has a calendar and an address book. Sign in to webmail with the email address and password, then open the calendar icon at the top.')) ?></p>
  <div class="list">
    <div><span><?= h(t('Server address (CalDAV / CardDAV)')) ?></span><span class="row"><code><?= h($dav) ?></code><button type="button" class="btn sm" data-action="copy" data-text="<?= h($dav) ?>"><?= icon('copy', 14) ?><?= h(t('Copy')) ?></button></span></div>
    <div><span><?= h(t('Username')) ?></span><span><?= h(t('The full email address')) ?></span></div>
    <div><span><?= h(t('Password')) ?></span><span><?= h(t('The mailbox password or an app password')) ?></span></div>
  </div>
</div>
<div class="grid g3 start">
  <div class="card howto"><span class="step-ic">iOS</span><h3>iPhone / iPad / Mac</h3>
    <ol><li><?= h(t('Settings → Calendar → Accounts → Add Account → Other')) ?></li><li><?= h(t('Choose "Add CalDAV Account"')) ?></li><li><?= h(t('Server:')) ?> <code><?= h(WEBMAIL_HOST) ?></code></li><li><?= h(t('For contacts, do the same with "Add CardDAV Account".')) ?></li></ol></div>
  <div class="card howto"><span class="step-ic" style="--c:#16A34A">And</span><h3>Android</h3>
    <ol><li><?= h(t('Install the app DAVx⁵.')) ?></li><li><?= h(t('Add account → Login with URL and user name')) ?></li><li><code><?= h($dav) ?></code></li><li><?= h(t('Select the calendars and address books to sync.')) ?></li></ol></div>
  <div class="card howto"><span class="step-ic" style="--c:#2563EB">TB</span><h3>Thunderbird</h3>
    <ol><li><?= h(t('Calendar → New Calendar → On the Network')) ?></li><li><?= h(t('Username: the full email address')) ?></li><li><?= h(t('Address:')) ?> <code><?= h($dav) ?></code></li></ol></div>
</div>
<?php if ($super && $nc === ''): ?>
<div class="card stack"><h3><?= h(t('Optional: add Nextcloud Calendar')) ?></h3>
  <p class="muted"><?= h(t('If you also want Nextcloud (calendar, contacts and files), first point a new hostname such as cloud.yourdomain.com to this server, then run:')) ?></p>
  <pre dir="ltr">sudo postcoral-ctl nextcloud cloud.yourdomain.com</pre></div>
<?php endif; ?>
