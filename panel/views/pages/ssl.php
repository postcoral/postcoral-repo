<?php page_hero('ssl', '<button type="button" class="btn primary" data-action="issueSsl">' . icon('lock', 16) . h(t('Get / renew certificates')) . '</button>'); ?>
<div id="ssl-status" class="card row mid" style="margin-bottom:16px;gap:12px" hidden>
  <span class="spinner" aria-hidden="true"></span>
  <span id="ssl-status-text"></span>
</div>
<div class="card table"><div class="row between wrap"><h3><?= h(t('Certificates')) ?></h3></div>
  <table><thead><tr><th><?= h(t('Hostname')) ?></th><th><?= h(t('Status')) ?></th></tr></thead><tbody id="ssl-body"></tbody></table></div>
<form class="card stack" data-form="sslUpload"><h3><?= h(t('Upload your own certificate (PEM)')) ?></h3>
  <label><?= h(t('Hostname')) ?><input name="domain" required dir="ltr"></label>
  <div class="grid g3">
    <label><?= h(t('Certificate')) ?><textarea name="certificate" rows="5" required dir="ltr"></textarea></label>
    <label><?= h(t('Private key')) ?><textarea name="private_key" rows="5" required dir="ltr"></textarea></label>
    <label><?= h(t('CA bundle (optional)')) ?><textarea name="ca_bundle" rows="5" dir="ltr"></textarea></label>
  </div>
  <label class="check"><input type="checkbox" name="apply_web"> <?= h(t('Also use it for the websites (panel and webmail)')) ?></label>
  <button class="btn primary"><?= h(t('Check and install')) ?></button></form>
