<?php page_hero('services', '<button type="button" class="btn" data-action="reload">' . icon('restart', 16) . h(t('Refresh')) . '</button>'); ?>
<div class="card health" id="svc-summary"><div class="ring" id="svc-ring"><b id="svc-count">–</b></div><div><h3 id="svc-title"><?= h(t('Checking…')) ?></h3><p class="muted" id="svc-note"></p></div></div>
<div class="scards" id="services-grid"></div>
