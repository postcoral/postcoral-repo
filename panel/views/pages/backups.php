<?php page_hero('backups', '<button type="button" class="btn primary" data-action="runBackup">' . icon('backup', 16) . h(t('Back up the full system now')) . '</button>'); $keep = (int)setting('backup_keep'); ?>
<div id="backup-status" class="card row mid" style="margin-bottom:16px;gap:12px" hidden>
  <span class="spinner" aria-hidden="true"></span>
  <span id="backup-status-text"></span>
</div>
<div class="card row wrap mid between" style="margin-bottom:16px">
  <div><h3 style="margin:0"><?= h(t('Keep backups for this many days')) ?></h3><p class="muted" style="margin:4px 0 0"><?= h(t('The full system is backed up automatically every 24 hours, at 03:00. Backups older than this are deleted automatically.')) ?></p></div>
  <select id="backup-keep">
    <?php foreach ([1, 3, 7, 14] as $n): ?><option value="<?= $n ?>"<?= $keep === $n ? ' selected' : '' ?>><?= h(sprintf(t('%d days'), $n)) ?></option><?php endforeach; ?>
  </select>
</div>
<div class="card table" style="margin-bottom:16px"><div class="row between wrap"><h3><?= h(t('Full system backups')) ?></h3></div>
  <p class="muted"><?= h(t('Every database, mailbox, DKIM key, certificate and setting. Restoring replaces everything currently on this server.')) ?></p>
  <table><thead><tr><th><?= h(t('File')) ?></th><th><?= h(t('Size')) ?></th><th><?= h(t('Date')) ?></th><th></th></tr></thead><tbody id="backups-body"></tbody></table></div>

<div class="card stack" style="margin-bottom:16px">
  <h3><?= h(t('Back up one user or reseller')) ?></h3>
  <p class="muted"><?= h(t('Backs up just that account\u2019s domains, mailboxes, aliases and mail - nothing else on the server is touched.')) ?></p>
  <form class="row wrap end" data-form="runUserBackup">
    <label class="grow"><?= h(t('Account')) ?><select name="username" id="user-backup-select" required></select></label>
    <button class="btn primary"><?= h(t('Back up this account now')) ?></button>
  </form>
</div>
<div class="card table"><div class="row between wrap"><h3><?= h(t('Per-account backups')) ?></h3></div>
  <table><thead><tr><th><?= h(t('Account')) ?></th><th><?= h(t('File')) ?></th><th><?= h(t('Size')) ?></th><th><?= h(t('Date')) ?></th><th></th></tr></thead><tbody id="user-backups-body"></tbody></table></div>
