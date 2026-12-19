<?php page_hero('deliverability', '<button type="button" class="btn primary" data-action="checkDelivery">' . icon('send', 16) . h(t('Run check')) . '</button>'); ?>
<div id="verify-box" class="card stack" hidden></div>
<div class="card stack"><div class="row between wrap"><h3><?= h(t('Will my email reach the inbox?')) ?></h3></div>
  <p class="muted"><?= h(t('Checks DNS records, reverse DNS, blocklists and port 25 for the selected domain. MX, SPF, DKIM and DMARC must all pass before you can verify this domain and create mailboxes on it.')) ?></p>
  <div id="deliver-box" class="list"><p class="muted"><?= h(t('Checking…')) ?></p></div></div>
