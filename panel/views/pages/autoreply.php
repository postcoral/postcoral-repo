<?php page_hero('autoreply', ''); ?>
<div class="grid g2 start">
  <form class="card stack" data-form="saveAutoreply" id="ar-form">
    <h3><?= h(t('Auto reply')) ?></h3>
    <div class="row wrap">
      <label class="grow"><?= h(t('Who is it for?')) ?><select name="scope" id="ar-scope"><option value="domain"><?= h(t('Everyone on this domain')) ?></option><option value="mailbox"><?= h(t('One mailbox')) ?></option></select></label>
      <label class="grow" id="ar-box" hidden><?= h(t('Mailbox')) ?><select name="mailbox" id="ar-mailbox" dir="ltr"></select></label>
    </div>
    <label class="check"><input type="checkbox" name="enabled" checked> <?= h(t('Auto reply is on')) ?></label>
    <label><?= h(t('Subject')) ?><input name="subject" maxlength="200" required value="<?= h(t('We received your email')) ?> — {subject}"></label>
    <label><?= h(t('Message')) ?><textarea name="message" rows="8" required><?= h(t("Dear {sender_name},\n\nThank you for contacting us. We have received your email about \"{subject}\" and our team will reply as soon as possible.\n\nKind regards,\n{mailbox_name}")) ?></textarea></label>
    <div class="muted" dir="ltr">{sender_name} · {subject} · {mailbox_name} · {domain} · {date}</div>
    <div class="row wrap">
      <label class="grow"><?= h(t('Start date (optional)')) ?><input type="date" name="start_date"></label>
      <label class="grow"><?= h(t('End date (optional)')) ?><input type="date" name="end_date"></label>
    </div>
    <label class="check"><input type="checkbox" name="office_only" id="ar-office"> <?= h(t('Only reply outside office hours (server time)')) ?></label>
    <div id="ar-hours" class="stack" hidden>
      <div class="row wrap" id="ar-days">
        <?php foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $i => $d): ?><label class="check"><input type="checkbox" value="<?= $i ?>"<?= $i >= 1 && $i <= 5 ? ' checked' : '' ?>> <?= h(t($d)) ?></label><?php endforeach; ?>
      </div>
      <div class="row"><label class="grow"><?= h(t('Opens (hour)')) ?><input type="number" name="work_start" min="0" max="23" value="9"></label><label class="grow"><?= h(t('Closes (hour)')) ?><input type="number" name="work_end" min="1" max="24" value="18"></label></div>
    </div>
    <button class="btn primary"><?= h(t('Save auto reply')) ?></button>
    <p class="muted"><?= h(t('Each sender gets at most one reply per day. Spam, newsletters and no-reply addresses are skipped.')) ?></p>
  </form>
  <div class="card"><h3><?= h(t('Saved auto replies')) ?></h3><div id="ar-list" class="list"></div></div>
</div>
