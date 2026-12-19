<?php page_hero('packages', '<a class="btn" href="/accounts">' . icon('users', 16) . h(t('Accounts')) . '</a>'); ?>
<form class="card add-card" data-form="savePackage" id="package-form" style="--c:#B45309">
  <div class="add-title"><span class="add-ic"><?= icon('package', 20) ?></span><div><h3 id="package-form-title"><?= h(t('Create package')) ?></h3>
    <p class="muted"><?= h(t('Leave a limit empty for unlimited. Reseller limits count everything under that reseller.')) ?></p></div></div>
  <input type="hidden" name="id" value="0">
  <div class="form-grid">
    <label><?= h(t('Package name')) ?><input name="name" required maxlength="80" placeholder="Starter"></label>
    <?php if ($super): ?><label><?= h(t('For')) ?><select name="kind" id="package-kind"><option value="user"><?= h(t('Users')) ?></option><option value="reseller"><?= h(t('Resellers')) ?></option></select></label><?php else: ?><input type="hidden" name="kind" value="user"><?php endif; ?>
    <label id="package-users-label" hidden><?= h(t('User accounts')) ?><input name="max_users" type="number" min="0" placeholder="<?= h(t('Unlimited')) ?>"></label>
    <label><?= h(t('Domains')) ?><input name="max_domains" type="number" min="0" placeholder="<?= h(t('Unlimited')) ?>"></label>
    <label><?= h(t('Mailboxes')) ?><input name="max_mailboxes" type="number" min="0" placeholder="<?= h(t('Unlimited')) ?>"></label>
    <label><?= h(t('Aliases')) ?><input name="max_aliases" type="number" min="0" placeholder="<?= h(t('Unlimited')) ?>"></label>
    <label><?= h(t('Total storage (MB)')) ?><input name="storage_mb" type="number" min="0" placeholder="<?= h(t('Unlimited')) ?>"></label>
    <label><?= h(t('Emails sent per day (counted per recipient)')) ?><input name="send_per_day" type="number" min="0" placeholder="<?= h(t('Unlimited')) ?>"></label>
  </div>
  <div class="row"><button class="btn primary lg"><?= h(t('Save package')) ?></button><button type="button" class="btn" data-action="newPackage"><?= h(t('Clear')) ?></button></div>
</form>
<div class="pcards" id="package-cards"></div>
