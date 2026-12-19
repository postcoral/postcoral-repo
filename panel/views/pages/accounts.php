<?php page_hero('accounts', '<div class="hero-stats">' . ($super ? '<span><b data-total="reseller">–</b>' . h(t('Resellers')) . '</span>' : '') . '<span><b data-total="user">–</b>' . h(t('Users')) . '</span></div>'); ?>
<form class="card add-card" data-form="saveAccount" id="account-form" autocomplete="off" style="--c:#7C3AED">
  <div class="add-title"><span class="add-ic"><?= icon('user', 20) ?></span><div><h3 id="account-form-title"><?= h(t('Create account')) ?></h3>
    <p class="muted"><?= h($super ? t('A reseller can create users with packages. A user manages only their own domains and mailboxes.') : t('Each user manages only their own domains and mailboxes, inside the package you choose.')) ?></p></div></div>
  <input type="hidden" name="id" value="0">
  <div class="form-grid">
    <label><?= h(t('Username')) ?><input name="username" required dir="ltr" autocomplete="off"></label>
    <label><?= h(t('Email')) ?><input name="email" type="email" required dir="ltr"></label>
    <label><?= h(t('Password (leave empty to keep)')) ?><span class="join"><input name="password" id="account-pass" autocomplete="new-password" dir="ltr"><button type="button" data-action="generate" data-target="account-pass"><?= h(t('Generate')) ?></button></span></label>
    <?php if ($super): ?>
    <label><?= h(t('Account type')) ?><select name="role" id="account-role"><option value="user"><?= h(t('User')) ?></option><option value="reseller"><?= h(t('Reseller')) ?></option><option value="superadmin"><?= h(t('Administrator')) ?></option></select></label>
    <label id="account-parent-label"><?= h(t('Belongs to reseller')) ?><select name="parent_id" id="account-parent"></select></label>
    <?php else: ?><input type="hidden" name="role" value="user"><?php endif; ?>
    <label id="account-package-label"><?= h(t('Package')) ?><select name="package_id" id="account-package"></select></label>
  </div>
  <div id="account-domains-box"><div class="field-label"><?= h(t('Domains owned by this account')) ?></div><div class="chips" id="account-domains"></div></div>
  <label class="check"><input type="checkbox" name="active" checked> <?= h(t('Active (turn off to suspend: no sign-in and no sending, incoming mail is still kept)')) ?></label>
  <div class="row wrap"><button class="btn primary lg"><?= h(t('Save account')) ?></button><button type="button" class="btn" data-action="newAccount"><?= h(t('Clear')) ?></button><a class="btn" href="/packages"><?= icon('package', 16) ?><?= h(t('Packages')) ?></a></div>
</form>
<label class="search"><?= icon('search', 17) ?><input type="search" data-filter="#account-cards" placeholder="<?= h(t('Search accounts')) ?>"></label>
<div class="mcards" id="account-cards"></div>
