<?php page_hero('dkim', '<button type="button" class="btn primary" data-action="rotateDkim">' . h(t('Create new DKIM key')) . '</button>'); ?>
<div class="card stack"><div class="row between wrap"><h3><?= h(t('DKIM and mail records')) ?></h3></div>
  <p class="muted"><?= h(t('If your DNS is hosted elsewhere (for example Cloudflare), copy these records there.')) ?></p>
  <div id="dkim-box" class="stack"></div></div>
