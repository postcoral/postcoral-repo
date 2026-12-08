<?php page_hero('dns', ''); ?>
<form class="card row wrap end" data-form="dnsSave">
  <label><?= h(t('Name')) ?><input name="name" placeholder="@" dir="ltr"></label>
  <label><?= h(t('Type')) ?><select name="type"><option>A</option><option>AAAA</option><option>CNAME</option><option>MX</option><option>TXT</option><option>SRV</option><option>CAA</option><option>TLSA</option></select></label>
  <label style="width:100px">TTL<input name="ttl" type="number" value="300"></label>
  <label class="grow"><?= h(t('Value')) ?><input name="content" required dir="ltr"></label>
  <button class="btn primary"><?= h(t('Save record')) ?></button>
</form>
<div class="card table"><table><thead><tr><th><?= h(t('Name')) ?></th><th><?= h(t('Type')) ?></th><th>TTL</th><th><?= h(t('Value')) ?></th><th></th></tr></thead><tbody id="dns-body"></tbody></table></div>
