<?php page_hero('deliverability', '<button type="button" class="btn primary" data-action="checkDelivery">' . icon('send', 16) . h(t('Run check')) . '</button>'); ?>
<div class="card stack"><div class="row between wrap"><h3><?= h(t('Will my email reach the inbox?')) ?></h3></div>
  <div id="deliver-box" class="list"><p class="muted"><?= h(t('Checks DNS records, reverse DNS, blocklists and port 25 for the selected domain.')) ?></p></div></div>
