<?php page_hero('mailboxes', webmail_button(t('Webmail login page'), 'btn primary')); ?>
<div id="mailbox-gate" class="card warn stack" hidden>
  <h3><?= h(t('Verify this domain before creating mailboxes')) ?></h3>
  <p class="muted"><?= h(t('The selected domain still needs working MX, SPF, DKIM and DMARC records. Open Domains and press Check, fix anything marked, then press Verify domain.')) ?></p>
  <div><a class="btn primary" href="/domains"><?= icon('globe', 16) ?><?= h(t('Open Domains')) ?></a></div>
</div>
<form class="card add-card" data-form="createMailbox" autocomplete="off" style="--c:#16A34A" id="create-mailbox-card">
  <div class="add-title"><span class="add-ic"><?= icon('plus', 20) ?></span><div><h3><?= h(t('Create mailbox')) ?></h3><p class="muted"><?= h(t('The new user can sign in to webmail at once.')) ?></p></div></div>
  <div class="form-grid">
    <label><?= h(t('Username')) ?><span class="join" dir="ltr"><input name="local_part" placeholder="info" required><em data-domain-suffix></em></span></label>
    <label><?= h(t('Full name')) ?><input name="full_name"></label>
    <label><?= h(t('Password')) ?><span class="join"><input name="password" id="new-pass" required autocomplete="new-password" dir="ltr"><button type="button" data-action="generate" data-target="new-pass"><?= h(t('Generate')) ?></button></span></label>
    <label><?= h(t('Quota (MB)')) ?><input name="quota_mb" type="number" min="64" value="<?= h($s['default_quota']) ?>"></label>
  </div>
  <div class="row"><button class="btn primary lg"><?= icon('plus', 16) ?><?= h(t('Create mailbox')) ?></button></div>
</form>
<div id="created" class="card success" hidden></div>
<label class="search"><?= icon('search', 17) ?><input type="search" data-filter="#mailbox-cards" placeholder="<?= h(t('Search mailboxes')) ?>"></label>
<div class="mcards" id="mailbox-cards"></div>
