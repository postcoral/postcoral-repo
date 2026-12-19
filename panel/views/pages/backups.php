<?php page_hero('backups', '<button type="button" class="btn primary" data-action="runBackup">' . icon('backup', 16) . h(t('Create backup now')) . '</button>'); $keep = (int)setting('backup_keep'); ?>
<div class="card row wrap mid between" style="margin-bottom:16px">
  <div><h3 style="margin:0"><?= h(t('Keep this many backups')) ?></h3><p class="muted" style="margin:4px 0 0"><?= h(t('Runs daily at 03:00. Older backups beyond this count are deleted automatically.')) ?></p></div>
  <select id="backup-keep">
    <?php foreach ([1, 3, 7, 14] as $n): ?><option value="<?= $n ?>"<?= $keep === $n ? ' selected' : '' ?>><?= h(sprintf(t('Last %d'), $n)) ?></option><?php endforeach; ?>
  </select>
</div>
<div class="card table"><div class="row between wrap"><h3><?= h(t('Backups (daily at 03:00)')) ?></h3></div>
  <table><thead><tr><th><?= h(t('File')) ?></th><th><?= h(t('Size')) ?></th><th><?= h(t('Date')) ?></th><th></th></tr></thead><tbody id="backups-body"></tbody></table></div>
