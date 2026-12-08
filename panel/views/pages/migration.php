<?php page_hero('migration', ''); ?>
<form class="card stack" data-form="addMigration" autocomplete="off"><h3><?= h(t('Copy old mail into a mailbox')) ?></h3>
  <div class="row wrap">
    <label class="grow"><?= h(t('Into this mailbox')) ?><select name="mailbox" id="mig-mailbox" dir="ltr"></select></label>
    <label class="grow"><?= h(t('Old IMAP server')) ?><input name="host" required placeholder="imap.gmail.com" dir="ltr"></label>
    <label style="width:200px"><?= h(t('Security')) ?><select name="security" id="mig-security"><option value="ssl">SSL (993)</option><option value="starttls">STARTTLS (143)</option></select></label>
  </div>
  <div class="row wrap">
    <label class="grow"><?= h(t('Old username')) ?><input name="remote_user" required dir="ltr" autocomplete="off"></label>
    <label class="grow"><?= h(t('Old password')) ?><input name="password" type="password" required autocomplete="new-password"></label>
  </div>
  <p class="muted"><?= h(t('Gmail needs an app password. Microsoft 365 does not allow password login, so it is not supported. Nothing is deleted on the old server.')) ?></p>
  <button class="btn primary"><?= h(t('Start copying')) ?></button></form>
<div class="card table"><table><thead><tr><th><?= h(t('Mailbox')) ?></th><th><?= h(t('From')) ?></th><th><?= h(t('Status')) ?></th></tr></thead><tbody id="mig-body"></tbody></table></div>
