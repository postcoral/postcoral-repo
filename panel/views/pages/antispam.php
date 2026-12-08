<?php page_hero('antispam', ''); ?>
<form class="card row wrap end" data-form="addSpamRule">
  <label><?= h(t('Action')) ?><select name="rule_type"><option value="block"><?= h(t('Block')) ?></option><option value="allow"><?= h(t('Allow')) ?></option></select></label>
  <label class="grow"><?= h(t('Sender email or domain')) ?><input name="entry" required dir="ltr"></label>
  <button class="btn primary"><?= h(t('Add rule')) ?></button>
</form>
<div class="card table"><table><thead><tr><th><?= h(t('Action')) ?></th><th><?= h(t('Sender')) ?></th><th></th></tr></thead><tbody id="spam-body"></tbody></table></div>
