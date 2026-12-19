<?php page_hero('settings', ''); ?>
<div class="grid g2 start">
  <form class="card stack" data-form="saveSettings"><h3><?= h(t('Brand and appearance')) ?></h3>
    <div class="row wrap"><label class="grow"><?= h(t('App name')) ?><input name="app_name" required maxlength="48" value="<?= h($s['app_name']) ?>"></label>
      <label class="grow"><?= h(t('Tagline')) ?><input name="app_tagline" maxlength="80" value="<?= h($s['app_tagline']) ?>"></label></div>
    <div class="row wrap"><img src="<?= h(logo_url()) ?>" alt="" width="56" height="56">
      <label class="grow"><?= h(t('Logo (PNG, JPG or WebP, max 2 MB)')) ?><input type="file" name="logo_file" accept=".png,.jpg,.jpeg,.webp"></label>
      <label class="check"><input type="checkbox" name="reset_logo" value="1"> <?= h(t('Use default logo')) ?></label></div>
    <div class="row wrap">
      <label class="grow"><?= h(t('Default theme')) ?><select name="default_theme"><option value="light"><?= h(t('Light')) ?></option><option value="dark"<?= $s['default_theme'] === 'dark' ? ' selected' : '' ?>><?= h(t('Dark')) ?></option></select></label>
      <label class="grow"><?= h(t('Default language')) ?><select name="default_lang"><?php foreach (PC_LANGS as $c => $n): ?><option value="<?= $c ?>"<?= $s['default_lang'] === $c ? ' selected' : '' ?>><?= h($n) ?></option><?php endforeach; ?></select></label>
      <label class="grow"><?= h(t('Accent color')) ?><select name="accent_color"><?php foreach (['' => 'Coral', '#0E7C57' => 'Green', '#0F7173' => 'Teal', '#2563EB' => 'Blue', '#7C3AED' => 'Purple'] as $c => $n): ?><option value="<?= $c ?>"<?= strtoupper($s['accent_color']) === strtoupper($c) ? ' selected' : '' ?>><?= h(t($n)) ?></option><?php endforeach; ?></select></label>
    </div>
    <label class="check"><input type="checkbox" name="sea_background" value="1"<?= $s['sea_background'] === '1' ? ' checked' : '' ?>> <?= h(t('Sea coral background')) ?></label>
    <label><?= h(t('Default mailbox quota (MB)')) ?><input type="number" name="default_quota" min="64" value="<?= h($s['default_quota']) ?>"></label>
    <button class="btn primary"><?= h(t('Save settings')) ?></button></form>
  <?php if ($super): [$defNs1, $defNs2] = dns_nameservers(); ?>
  <form class="card stack" data-form="saveDns"><h3><?= h(t('Global nameservers')) ?></h3>
    <p class="muted"><?= h(t('Shown in every domain\u2019s DNS section and used when a new domain is added. Saving this also repairs the nameservers and SOA record of every existing domain.')) ?></p>
    <div class="row wrap">
      <label class="grow"><?= h(t('Nameserver 1')) ?><input name="dns_ns1" dir="ltr" placeholder="<?= h($defNs1) ?>" value="<?= h($s['dns_ns1']) ?>"></label>
      <label class="grow"><?= h(t('Nameserver 2')) ?><input name="dns_ns2" dir="ltr" placeholder="<?= h($defNs2) ?>" value="<?= h($s['dns_ns2']) ?>"></label>
    </div>
    <label><?= h(t('Hostmaster email (for the SOA record)')) ?><input name="dns_hostmaster" dir="ltr" placeholder="hostmaster@<?= h(MAIL_HOST) ?>" value="<?= h($s['dns_hostmaster']) ?>"></label>
    <button class="btn primary"><?= h(t('Save and repair all domains')) ?></button></form>
  <?php endif; ?>
  <div class="card stack"><h3><?= h(t('System')) ?></h3><div class="list">
    <div><span><?= h(t('Version')) ?></span><b><?= PC_VERSION ?></b></div>
    <div><span><?= h(t('Mail server')) ?></span><code><?= h(MAIL_HOST) ?></code></div>
    <div><span><?= h(t('Webmail')) ?></span><code><?= h(WEBMAIL_HOST) ?></code></div>
    <div><span>IP</span><code><?= h(SERVER_IP) ?></code></div></div>
    <p class="muted"><?= h(t('To update, run this on your server:')) ?></p>
    <pre dir="ltr">curl -fsSL https://raw.githubusercontent.com/postcoral/postcoral-repo/version2.2.0/update.sh | sudo PC_REF=version2.2.0 bash</pre></div>
</div>
<?php if ($super): ?>
<a class="fuel" href="https://postcoral.com/fuel" target="_blank" rel="noopener">
  <span class="fuel-ic"><?= icon('coffee', 26) ?></span>
  <span class="fuel-text"><b>Fuel the next project—treat me to a coffee!</b><small dir="ltr">https://postcoral.com/fuel</small></span>
  <span class="btn primary"><?= h(t('Support Postcoral')) ?> ↗</span>
</a>
<?php endif; ?>
