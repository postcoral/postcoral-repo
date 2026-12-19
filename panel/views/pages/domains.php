<?php page_hero('domains', '<div class="hero-stats"><span><b data-total="domains">–</b>' . h(t('Domains')) . '</span><span><b data-total="mailboxes">–</b>' . h(t('Mailboxes')) . '</span><span><b data-total="aliases">–</b>' . h(t('Aliases')) . '</span></div>'); ?>
<form class="card add-card" data-form="addDomain" style="--c:#0EA5E9">
  <div class="add-title"><span class="add-ic"><?= icon('plus', 20) ?></span><div><h3><?= h(t('Add domain')) ?></h3><p class="muted"><?= h(t('Creates the DNS zone with MX, SPF and DMARC records and a DKIM key.')) ?></p></div></div>
  <div class="row wrap end">
    <label class="grow"><?= h(t('Domain name')) ?><input name="domain" class="lg" placeholder="example.com" required dir="ltr"></label>
    <?php if ($manager): ?><label class="grow" id="owner-label"><?= h(t('Owner account')) ?><select name="owner_id" id="owner-select"><option value="0"><?= h(t('Me')) ?></option></select></label><?php endif; ?>
    <button class="btn primary lg"><?= icon('plus', 16) ?><?= h(t('Add domain')) ?></button>
  </div>
</form>
<div id="domain-setup" class="card stack" hidden></div>
<label class="search"><?= icon('search', 17) ?><input type="search" data-filter="#domain-cards" placeholder="<?= h(t('Search domains')) ?>"></label>
<div class="dcards" id="domain-cards"></div>
