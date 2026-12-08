<?php page_hero('backups', '<button type="button" class="btn primary" data-action="runBackup">' . icon('backup', 16) . h(t('Create backup now')) . '</button>'); ?>
<div class="card table"><div class="row between wrap"><h3><?= h(t('Backups (daily at 03:00, kept 14 days)')) ?></h3></div>
  <table><thead><tr><th><?= h(t('File')) ?></th><th><?= h(t('Size')) ?></th><th><?= h(t('Date')) ?></th><th></th></tr></thead><tbody id="backups-body"></tbody></table></div>
