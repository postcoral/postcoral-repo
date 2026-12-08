<?php page_hero('queue', '<button type="button" class="btn primary" data-action="flushQueue">' . icon('send', 16) . h(t('Send all now')) . '</button>'); ?>
<div class="card table"><div class="row between wrap"><h3><?= h(t('Mail waiting to be delivered')) ?></h3></div>
  <table><thead><tr><th>ID</th><th><?= h(t('Sender')) ?></th><th><?= h(t('Queue')) ?></th><th></th></tr></thead><tbody id="queue-body"></tbody></table></div>
