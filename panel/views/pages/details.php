<?php page_hero('details', ''); ?>
<div class="grid g2 start">
  <div class="card"><h3><?= h(t('Incoming mail (IMAP)')) ?></h3><div class="list">
    <div><span><?= h(t('Server')) ?></span><code><?= h(MAIL_HOST) ?></code></div><div><span>SSL/TLS</span><code>993</code></div><div><span>STARTTLS</span><code>143</code></div></div></div>
  <div class="card"><h3><?= h(t('Outgoing mail (SMTP)')) ?></h3><div class="list">
    <div><span><?= h(t('Server')) ?></span><code><?= h(MAIL_HOST) ?></code></div><div><span>STARTTLS</span><code>587</code></div><div><span>SSL/TLS</span><code>465</code></div></div></div>
  <div class="card full"><h3><?= h(t('Webmail, calendar and contacts')) ?></h3><div class="list">
    <div><span><?= h(t('Webmail')) ?></span><a href="<?= h(webmail_url()) ?>" target="_blank" rel="noopener" dir="ltr"><?= h(webmail_url()) ?></a></div>
    <div><span>CalDAV / CardDAV</span><code>https://<?= h(WEBMAIL_HOST) ?>/SOGo/dav/</code></div>
    <div><span><?= h(t('Username')) ?></span><span><?= h(t('The full email address')) ?></span></div></div></div>
</div>
