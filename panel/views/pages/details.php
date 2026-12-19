<?php page_hero('details', ''); ?>
<div class="card stack">
  <h3><?= h(t('Connect this domain to Outlook, Gmail, Thunderbird or a phone')) ?></h3>
  <p class="muted"><?= h(t('Use these settings to add a mailbox by hand in any email app. These are sample values — sign in with the real mailbox address and its own password.')) ?></p>
  <div class="setup-list">
    <div><span><?= h(t('Username')) ?></span><code dir="ltr">yourname@<span data-domain-suffix-bare></span></code></div>
    <div><span><?= h(t('Password')) ?></span><span class="muted"><?= h(t('The mailbox password (or an app password, if app passwords are required)')) ?></span></div>
  </div>
</div>
<div class="grid g2 start">
  <div class="card"><h3><?= h(t('Incoming mail (IMAP)')) ?></h3><div class="list">
    <div><span><?= h(t('Server')) ?></span><code dir="ltr"><?= h(MAIL_HOST) ?></code></div><div><span>SSL/TLS</span><code>993</code></div><div><span>STARTTLS</span><code>143</code></div></div></div>
  <div class="card"><h3><?= h(t('Outgoing mail (SMTP)')) ?></h3><div class="list">
    <div><span><?= h(t('Server')) ?></span><code dir="ltr"><?= h(MAIL_HOST) ?></code></div><div><span>STARTTLS</span><code>587</code></div><div><span>SSL/TLS</span><code>465</code></div></div></div>
  <div class="card full"><h3><?= h(t('Webmail, calendar and contacts')) ?></h3><div class="list">
    <div><span><?= h(t('Webmail')) ?></span><a href="<?= h(webmail_url()) ?>" target="_blank" rel="noopener" dir="ltr"><?= h(webmail_url()) ?></a></div>
    <div><span>CalDAV / CardDAV</span><code dir="ltr">https://<?= h(WEBMAIL_HOST) ?>/SOGo/dav/</code></div>
    <div><span><?= h(t('Username')) ?></span><span><?= h(t('The full email address')) ?></span></div></div></div>
</div>
<div class="grid g2 start">
  <div class="card"><h3><?= h(t('Outlook or Thunderbird')) ?></h3>
    <ol class="client-steps">
      <li><?= h(t('Add account, then choose manual or advanced setup.')) ?></li>
      <li><?= h(t('Pick IMAP and enter the incoming and outgoing servers above.')) ?></li>
      <li><?= h(t('Enter the mailbox address as the username, and its password.')) ?></li>
    </ol></div>
  <div class="card"><h3><?= h(t('Gmail app or phone (Mail)')) ?></h3>
    <ol class="client-steps">
      <li><?= h(t('Add account, then choose "Other" or "IMAP".')) ?></li>
      <li><?= h(t('Enter the mailbox address and its password.')) ?></li>
      <li><?= h(t('If it asks for servers, use the settings above for both incoming and outgoing.')) ?></li>
    </ol></div>
</div>
