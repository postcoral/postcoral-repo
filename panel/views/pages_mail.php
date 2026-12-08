<?php
function tile(string $view, string $label, string $sub, string $ic, string $color, string $key = ''): void {
    $href = $view === 'webmail' ? webmail_url() : '#' . $view;
    $ext = $view === 'webmail' ? ' target="_blank" rel="noopener"' : '';
    echo '<a class="card tile" href="' . h($href) . '"' . $ext . '><span class="tile-ic" style="--c:' . $color . '">' . icon($ic, 22) . '</span><span><b>' . h(t($label)) . '</b>'
        . '<small' . ($key ? ' data-stat="' . $key . '"' : '') . '>' . h(t($sub)) . '</small></span></a>';
}
?>
<section data-view="dashboard">
  <h2><?= h(t('Mail')) ?></h2>
  <div class="tiles">
    <?php tile('domains', 'Domains', 'Your domains', 'globe', '#0EA5E9');
    tile('mailboxes', 'Mailboxes', 'Accounts', 'mail', '#16A34A');
    tile('aliases', 'Aliases', 'Forwarders', 'alias', '#6366F1');
    tile('autoreply', 'Auto Reply', 'Automatic answers', 'reply', '#E4573D');
    tile('webmail', 'Webmail', 'Open SOGo', 'inbox', '#2563EB');
    tile('details', 'Mail settings', 'IMAP and SMTP', 'info', '#0D9488'); ?>
  </div>
  <h2><?= h(t('DNS and security')) ?></h2>
  <div class="tiles">
    <?php if ($super) tile('security', 'Security Center', '2FA and protection', 'shield', '#BE123C');
    tile('dns', 'DNS Records', 'PowerDNS zones', 'dns', '#0891B2');
    tile('dkim', 'DKIM', 'Email signing', 'key', '#CA8A04');
    if ($super) {
        tile('ssl', 'SSL / TLS', 'Certificates', 'lock', '#059669');
        tile('antispam', 'Antispam', 'Allow and block', 'filter', '#EA580C');
        tile('fail2ban', 'Fail2Ban', 'Banned IPs', 'ban', '#DC2626');
    } ?>
  </div>
  <h2><?= h(t('Server and smart tools')) ?></h2>
  <div class="tiles">
    <?php tile('deliverability', 'Deliverability', 'Inbox check', 'send', '#0284C7');
    if ($super) {
        tile('automation', 'Automation', 'n8n, Zapier, AI', 'zap', '#7C3AED');
        tile('queue', 'Mail Queue', 'Waiting mail', 'queue', '#D97706');
        tile('services', 'Services', 'Server health', 'pulse', '#16A34A');
        tile('backups', 'Backups', 'Daily 03:00', 'backup', '#475569');
        tile('settings', 'Settings / System', 'Logo and theme', 'gear', '#0F766E');
    } ?>
  </div>

  <div class="grid g4">
    <div class="card"><div class="muted"><?= h(t('Domains')) ?></div><div class="big" data-stat="domains">–</div></div>
    <div class="card"><div class="muted"><?= h(t('Mailboxes')) ?></div><div class="big" data-stat="mailboxes">–</div></div>
    <div class="card"><div class="muted"><?= h(t('Aliases')) ?></div><div class="big" data-stat="aliases">–</div></div>
    <div class="card"><div class="muted"><?= h(t('Disk used')) ?></div><div class="big" data-stat="disk">–</div><div class="bar"><i id="disk-bar"></i></div></div>
  </div>
  <div class="grid g4">
    <a class="card quick" href="#mailboxes"><?= icon('plus', 20) ?><b><?= h(t('New mailbox')) ?></b></a>
    <a class="card quick" href="#domains"><?= icon('globe', 20) ?><b><?= h(t('Add domain')) ?></b></a>
    <a class="card quick" href="<?= h(webmail_url()) ?>" target="_blank" rel="noopener"><?= icon('inbox', 20) ?><b><?= h(t('Open webmail')) ?></b></a>
    <?php if ($super): ?><button type="button" class="card quick" data-action="runBackup"><?= icon('backup', 20) ?><b><?= h(t('Run backup')) ?></b></button><?php endif; ?>
  </div>
  <div class="grid g2">
    <?php if ($super): ?><div class="card"><h3><?= h(t('Services')) ?></h3><div id="dash-services" class="list"></div></div><?php endif; ?>
    <div class="stack">
      <div class="card"><h3><?= h(t('Mail DNS records')) ?></h3><div id="dash-dns" class="list"></div><div class="muted" data-stat="ssl"></div></div>
      <?php if ($super): ?><div class="card"><h3><?= h(t('Recent activity')) ?></h3><div id="dash-logs" class="list"></div></div><?php endif; ?>
    </div>
  </div>
</section>

<section data-view="domains" hidden>
  <?php if ($super): ?>
  <form class="card row wrap" data-form="addDomain">
    <label class="grow"><?= h(t('Domain name')) ?><input name="domain" placeholder="example.com" required dir="ltr"></label>
    <button class="btn primary"><?= h(t('Add domain')) ?></button>
    <p class="muted full"><?= h(t('Creates the DNS zone with MX, SPF and DMARC records and a DKIM key.')) ?></p>
  </form>
  <?php endif; ?>
  <div class="card table"><table><thead><tr><th><?= h(t('Domain')) ?></th><th><?= h(t('Mailboxes')) ?></th><th><?= h(t('Aliases')) ?></th><th></th></tr></thead><tbody id="domains-body"></tbody></table></div>
</section>

<section data-view="mailboxes" hidden>
  <form class="card" data-form="createMailbox" autocomplete="off">
    <div class="row between wrap"><h3><?= h(t('Create mailbox')) ?></h3><a class="btn" href="<?= h(webmail_url()) ?>" target="_blank" rel="noopener"><?= icon('inbox', 16) ?><?= h(t('Webmail login page')) ?> ↗</a></div>
    <div class="row wrap end">
      <label class="grow"><?= h(t('Username')) ?><span class="join" dir="ltr"><input name="local_part" placeholder="info" required><em data-domain-suffix></em></span></label>
      <label class="grow"><?= h(t('Full name')) ?><input name="full_name"></label>
      <label class="grow"><?= h(t('Password')) ?><span class="join"><input name="password" id="new-pass" required autocomplete="new-password" dir="ltr"><button type="button" data-action="generate" data-target="new-pass"><?= h(t('Generate')) ?></button></span></label>
      <label style="width:130px"><?= h(t('Quota (MB)')) ?><input name="quota_mb" type="number" min="64" value="<?= h($s['default_quota']) ?>"></label>
      <button class="btn primary"><?= h(t('Create mailbox')) ?></button>
    </div>
  </form>
  <div id="created" class="card success" hidden></div>
  <div class="card table"><table><thead><tr><th><?= h(t('Mailbox')) ?></th><th><?= h(t('Quota')) ?></th><th><?= h(t('Status')) ?></th><th></th></tr></thead><tbody id="mailboxes-body"></tbody></table></div>
</section>

<section data-view="aliases" hidden>
  <form class="card row wrap end" data-form="createAlias">
    <label><?= h(t('Alias')) ?><span class="join" dir="ltr"><input name="local_part" placeholder="sales" required><em data-domain-suffix></em></span></label>
    <label class="grow"><?= h(t('Forward to (comma separated)')) ?><input name="targets" required dir="ltr"></label>
    <button class="btn primary"><?= h(t('Add alias')) ?></button>
  </form>
  <div class="card table"><table><thead><tr><th><?= h(t('Alias')) ?></th><th><?= h(t('Forwards to')) ?></th><th></th></tr></thead><tbody id="aliases-body"></tbody></table></div>
</section>

<section data-view="autoreply" hidden>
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
</section>

<section data-view="details" hidden>
  <div class="grid g2 start">
    <div class="card"><h3><?= h(t('Incoming mail (IMAP)')) ?></h3><div class="list">
      <div><span><?= h(t('Server')) ?></span><code><?= h(MAIL_HOST) ?></code></div><div><span>SSL/TLS</span><code>993</code></div><div><span>STARTTLS</span><code>143</code></div></div></div>
    <div class="card"><h3><?= h(t('Outgoing mail (SMTP)')) ?></h3><div class="list">
      <div><span><?= h(t('Server')) ?></span><code><?= h(MAIL_HOST) ?></code></div><div><span>STARTTLS</span><code>587</code></div><div><span>SSL/TLS</span><code>465</code></div></div></div>
    <div class="card full"><h3><?= h(t('Webmail, calendar and contacts')) ?></h3><div class="list">
      <div><span><?= h(t('Webmail')) ?></span><a href="<?= h(webmail_url()) ?>" target="_blank" rel="noopener" dir="ltr"><?= h(webmail_url()) ?></a></div>
      <div><span>CalDAV / CardDAV</span><code>https://<?= h(WEBMAIL_HOST) ?>/SOGo/dav/</code></div>
      <div><span><?= h(t('Username')) ?></span><span><?= h(t('The full email address')) ?></span></div></div></div>
  </div>
</section>
