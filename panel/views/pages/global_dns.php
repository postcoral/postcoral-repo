<?php
page_hero('global_dns', '');
[$defNs1, $defNs2] = dns_nameservers();
$s = settings();
// An older, unvalidated save can have left a full SPF record (or anything
// quoted) sitting in this setting. Don't show that back to the admin as if
// it were a safe value to just re-save - spf_content() already ignores it,
// so show the field empty with a note instead of inviting a broken re-save.
$spfExtraInvalid = $s['spf_extra'] !== '' && !spf_extra_is_valid($s['spf_extra']);
$spfOverrideSet = $s['spf_override'] !== '';
?>
<form class="card stack" data-form="saveDns" style="margin-bottom:16px">
  <h3><?= h(t('Global nameservers')) ?></h3>
  <p class="muted"><?= h(t('Shown in every domain\u2019s DNS section and used when a new domain is added. Saving this also repairs the nameservers and SOA record of every existing domain.')) ?></p>
  <div class="row wrap">
    <label class="grow"><?= h(t('Nameserver 1')) ?><input name="dns_ns1" dir="ltr" placeholder="<?= h($defNs1) ?>" value="<?= h($s['dns_ns1']) ?>"></label>
    <label class="grow"><?= h(t('Nameserver 2')) ?><input name="dns_ns2" dir="ltr" placeholder="<?= h($defNs2) ?>" value="<?= h($s['dns_ns2']) ?>"></label>
  </div>
  <label><?= h(t('Hostmaster email (for the SOA record)')) ?><input name="dns_hostmaster" dir="ltr" placeholder="hostmaster@<?= h(MAIL_HOST) ?>" value="<?= h($s['dns_hostmaster']) ?>"></label>

  <h3><?= h(t('SPF record')) ?></h3>
  <p class="muted"><?= h(t('Postcoral always adds the sending IP(s) assigned to each domain\u2019s owner automatically. Use the field below only to add something extra, such as an include: for another mail provider you also use.')) ?></p>
  <pre dir="ltr"><?= h(spf_content()) ?></pre>
  <p class="muted"><?= h($spfOverrideSet ? t('This is the record used for every domain, exactly as you set it below.') : t('This is what Postcoral publishes by default (shown here for a domain with no dedicated IP).')) ?></p>
  <label><?= h(t('Extra SPF mechanism (optional)')) ?><input name="spf_extra" dir="ltr" placeholder="include:example.com" value="<?= h($spfExtraInvalid ? '' : $s['spf_extra']) ?>"></label>
  <?php if ($spfExtraInvalid): ?>
  <p class="muted"><?= h(t('The value saved here before was not a single mechanism, so it is ignored and the field was cleared. Type only one extra mechanism, like include:example.com - not a full SPF record.')) ?></p>
  <?php endif; ?>

  <label><?= h(t('Replace the whole SPF record (advanced, optional)')) ?><textarea name="spf_override" dir="ltr" rows="2" placeholder="v=spf1 mx ip4:<?= h(SERVER_IP) ?> ~all"><?= h($s['spf_override']) ?></textarea></label>
  <p class="muted"><?= h(t('Only for admins who need full control. When this is filled in, it is used exactly as typed for every domain, and the automatic IP list, the extra mechanism above and the automatic ~all are not added - put the whole record here including ~all. Must start with v=spf1. Leave empty to use the automatic record above.')) ?></p>

  <h3>DKIM</h3>
  <p class="muted"><?= h(t('Every domain gets its own DKIM key - that can\u2019t be shared globally. This only sets the selector name used for domains added from now on; existing domains keep the selector they already have.')) ?></p>
  <label><?= h(t('Default DKIM selector for new domains')) ?><input name="dkim_selector" dir="ltr" placeholder="mail" value="<?= h($s['dkim_selector']) ?>"></label>

  <h3><?= h(t('DMARC record')) ?></h3>
  <p class="muted"><?= h(t('Used for every new domain, and for Verify Domain\u2019s suggested record. {domain} is replaced with the domain name.')) ?></p>
  <label><?= h(t('DMARC template')) ?><input name="dmarc_template" dir="ltr" value="<?= h($s['dmarc_template']) ?>"></label>

  <h3>MX</h3>
  <p class="muted"><?= h(t('Every domain\u2019s MX always points at your mail server - there is nothing to configure here.')) ?></p>
  <pre dir="ltr"><?= h(MAIL_HOST) ?></pre>

  <button class="btn primary"><?= h(t('Save and repair all domains')) ?></button>
</form>

<div class="card stack">
  <h3><?= h(t('Create a new DKIM key for a domain')) ?></h3>
  <p class="muted"><?= h(t('Pick any existing domain and rotate its DKIM key. The old key stops working as soon as the new one is created.')) ?></p>
  <div class="row wrap end">
    <label class="grow"><?= h(t('Domain')) ?><select id="dkim-rotate-domain"></select></label>
    <button type="button" class="btn" data-action="rotateDkimFor"><?= h(t('Create new DKIM key')) ?></button>
  </div>
</div>
