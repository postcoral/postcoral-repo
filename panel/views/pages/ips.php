<?php page_hero('ips', '<button type="button" class="btn primary" data-action="detectIpv6">' . h(t('Detect IPv6')) . '</button>'); ?>
<form class="card row wrap end" data-form="addIp">
  <label class="grow"><?= h(t('IP address')) ?><input name="address" required dir="ltr" placeholder="203.0.113.20 or 2001:db8::1"></label>
  <button class="btn primary"><?= h(t('Add IP')) ?></button>
</form>
<p class="muted"><?= h(t('Dedicated IPs are used first for that user or reseller\u2019s domains (and, if they have more than one, Postfix spreads sending across them). Everyone else uses the shared pool.')) ?></p>
<div class="card table"><table><thead><tr><th><?= h(t('Address')) ?></th><th><?= h(t('Type')) ?></th><th><?= h(t('Assignment')) ?></th><th><?= h(t('Owner')) ?></th><th></th><th></th></tr></thead><tbody id="ips-body"></tbody></table></div>
