<?php page_hero('verify', ''); ?>
<div class="card stack">
  <p class="muted"><?= h(t('Click a domain to see its MX, SPF, DKIM and DMARC records. Copy them to your DNS host, then press Verify Domain to check them.')) ?></p>
  <div id="verify-list" class="stack"></div>
</div>
