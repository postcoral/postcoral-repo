<?php page_hero('aliases'); ?>
<form class="card add-card" data-form="createAlias" style="--c:#6366F1">
  <div class="add-title"><span class="add-ic"><?= icon('plus', 20) ?></span><div><h3><?= h(t('Add alias')) ?></h3></div></div>
  <div class="row wrap end">
    <label id="alias-local-label"><?= h(t('Alias')) ?><span class="join" dir="ltr"><input name="local_part" placeholder="sales" required><em data-domain-suffix></em></span></label>
    <label class="grow"><?= h(t('Forward to (comma separated)')) ?><input name="targets" required dir="ltr"></label>
    <button class="btn primary"><?= h(t('Add alias')) ?></button>
  </div>
  <label class="check">
    <input type="checkbox" name="catch_all" id="alias-catch-all">
    <?= h(t('Whole domain (catch-all): send every address at this domain that has no mailbox or alias of its own to the targets above')) ?>
  </label>
</form>
<div class="card table"><table><thead><tr><th><?= h(t('Alias')) ?></th><th><?= h(t('Forwards to')) ?></th><th></th></tr></thead><tbody id="aliases-body"></tbody></table></div>
