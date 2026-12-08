<section data-view="account" hidden>
  <div class="grid g2 start">
    <div class="card stack"><h3><?= h(t('Two-step verification (2FA)')) ?></h3>
      <?php if ($user['totp_enabled']): ?>
        <p><span class="pill ok"><?= h(t('On')) ?></span></p>
        <?php if ($s['require_2fa'] !== '1'): ?>
        <form data-form="totpDisable" class="stack"><label><?= h(t('Your password')) ?><input type="password" name="password" required autocomplete="current-password"></label><button class="btn danger"><?= h(t('Turn off 2FA')) ?></button></form>
        <?php endif; ?>
      <?php else: require __DIR__ . '/twofa.php'; endif; ?>
    </div>
    <form class="card stack" data-form="changeOwnPassword"><h3><?= h(t('Change your password')) ?></h3>
      <label><?= h(t('Current password')) ?><input type="password" name="current" required autocomplete="current-password"></label>
      <label><?= h(t('New password')) ?><input type="password" name="password" required autocomplete="new-password"></label>
      <button class="btn primary"><?= h(t('Update password')) ?></button></form>
  </div>
</section>

<section data-view="dns" hidden>
  <form class="card row wrap end" data-form="dnsSave">
    <label><?= h(t('Name')) ?><input name="name" placeholder="@" dir="ltr"></label>
    <label><?= h(t('Type')) ?><select name="type"><option>A</option><option>AAAA</option><option>CNAME</option><option>MX</option><option>TXT</option><option>SRV</option><option>CAA</option><option>TLSA</option></select></label>
    <label style="width:100px">TTL<input name="ttl" type="number" value="300"></label>
    <label class="grow"><?= h(t('Value')) ?><input name="content" required dir="ltr"></label>
    <button class="btn primary"><?= h(t('Save record')) ?></button>
  </form>
  <div class="card table"><table><thead><tr><th><?= h(t('Name')) ?></th><th><?= h(t('Type')) ?></th><th>TTL</th><th><?= h(t('Value')) ?></th><th></th></tr></thead><tbody id="dns-body"></tbody></table></div>
</section>

<section data-view="dkim" hidden>
  <div class="card stack"><div class="row between wrap"><h3><?= h(t('DKIM and mail records')) ?></h3><button type="button" class="btn primary" data-action="rotateDkim"><?= h(t('Create new DKIM key')) ?></button></div>
    <p class="muted"><?= h(t('If your DNS is hosted elsewhere (for example Cloudflare), copy these records there.')) ?></p>
    <div id="dkim-box" class="stack"></div></div>
</section>

<section data-view="deliverability" hidden>
  <div class="card stack"><div class="row between wrap"><h3><?= h(t('Will my email reach the inbox?')) ?></h3><button type="button" class="btn primary" data-action="checkDelivery"><?= h(t('Run check')) ?></button></div>
    <div id="deliver-box" class="list"><p class="muted"><?= h(t('Checks DNS records, reverse DNS, blocklists and port 25 for the selected domain.')) ?></p></div></div>
</section>

<?php if ($super): ?>
<section data-view="security" hidden>
  <div class="grid g4">
    <div class="card"><div class="muted"><?= h(t('Admins with 2FA')) ?></div><div class="big" data-sec="twofa">–</div></div>
    <div class="card"><div class="muted"><?= h(t('Failed sign-ins (24h)')) ?></div><div class="big" data-sec="blocked">–</div></div>
    <div class="card"><div class="muted"><?= h(t('Sending limit per hour')) ?></div><div class="big" data-sec="limit">–</div></div>
    <a class="card quick" href="#account"><b><?= h(t('Set up my 2FA')) ?></b></a>
  </div>
  <form class="grid g2 start" data-form="saveSecurity" id="sec-form">
    <div class="card stack"><h3><?= h(t('Admin panel protection')) ?></h3>
      <label class="check"><input type="checkbox" name="require_2fa"> <?= h(t('Require 2FA for all admins')) ?></label>
      <label><?= h(t('Lock after this many wrong sign-ins')) ?><input type="number" name="lock_attempts" min="3" max="20"></label>
      <label><?= h(t('Sign out when idle (minutes)')) ?><input type="number" name="idle_minutes" min="5" max="1440"></label>
      <label><?= h(t('Allow the panel only from these IPs (empty = everywhere)')) ?><textarea name="ip_allowlist" rows="2" dir="ltr"></textarea></label>
      <div class="muted"><?= h(t('Your IP now:')) ?> <code id="your-ip"></code></div>
    </div>
    <div class="card stack"><h3><?= h(t('Mailbox protection')) ?></h3>
      <label><?= h(t('Minimum password length')) ?><input type="number" name="password_min" min="8" max="64"></label>
      <label><?= h(t('Maximum emails one mailbox may send per hour')) ?><input type="number" name="send_limit_hour" min="10"></label>
      <ul class="ticks">
        <li><?= h(t('App passwords and "mail apps only with app password" in each mailbox')) ?></li>
        <li><?= h(t('Webmail 2FA: each user turns it on in SOGo preferences')) ?></li>
        <li><?= h(t('Spam filter (Rspamd), encrypted connections and Fail2Ban')) ?></li>
      </ul>
      <button class="btn primary"><?= h(t('Save security settings')) ?></button>
    </div>
  </form>
  <div class="card table"><h3><?= h(t('Recent sign-ins')) ?></h3><table><thead><tr><th><?= h(t('Account')) ?></th><th>IP</th><th><?= h(t('When')) ?></th><th><?= h(t('Result')) ?></th><th></th></tr></thead><tbody id="signins-body"></tbody></table></div>
</section>

<section data-view="ssl" hidden>
  <div class="card table"><div class="row between wrap"><h3><?= h(t('Certificates')) ?></h3><button type="button" class="btn primary" data-action="issueSsl"><?= h(t('Get / renew certificates')) ?></button></div>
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
</section>

<section data-view="antispam" hidden>
  <form class="card row wrap end" data-form="addSpamRule">
    <label><?= h(t('Action')) ?><select name="rule_type"><option value="block"><?= h(t('Block')) ?></option><option value="allow"><?= h(t('Allow')) ?></option></select></label>
    <label class="grow"><?= h(t('Sender email or domain')) ?><input name="entry" required dir="ltr"></label>
    <button class="btn primary"><?= h(t('Add rule')) ?></button>
  </form>
  <div class="card table"><table><thead><tr><th><?= h(t('Action')) ?></th><th><?= h(t('Sender')) ?></th><th></th></tr></thead><tbody id="spam-body"></tbody></table></div>
</section>

<section data-view="fail2ban" hidden>
  <div class="card table"><h3><?= h(t('Banned IPs')) ?></h3><table><thead><tr><th><?= h(t('Jail')) ?></th><th>IP</th><th></th></tr></thead><tbody id="f2b-body"></tbody></table></div>
</section>

<section data-view="automation" hidden>
  <div class="grid g5" id="platforms">
    <?php foreach ([['n8n', 'n8n', 'n8', '#D6336C'], ['activepieces', 'Activepieces', 'AP', '#6741D9'], ['zapier', 'Zapier', 'Za', '#D9480F'], ['make', 'Make', 'Mk', '#862E9C'], ['custom', 'Custom AI agent', 'AI', '#0F766E']] as [$id, $label, $short, $c]): ?>
      <button type="button" class="card platform" data-action="pickPlatform" data-platform="<?= $id ?>"><span class="tile-ic" style="--c:<?= $c ?>"><?= $short ?></span><b><?= h(t($label)) ?></b><small data-platform-count="<?= $id ?>"></small></button>
    <?php endforeach; ?>
  </div>
  <div class="card table" id="outbox-card" hidden><h3><?= h(t('Emails waiting for your approval')) ?></h3><div id="outbox" class="stack"></div></div>
  <div class="grid g2 start">
    <form class="card stack" data-form="addWebhook" id="hook-form"><h3><?= h(t('Send events to a webhook')) ?></h3>
      <label><?= h(t('Platform')) ?><select name="platform"><option value="n8n">n8n</option><option value="activepieces">Activepieces</option><option value="zapier">Zapier</option><option value="make">Make</option><option value="custom"><?= h(t('Custom')) ?></option></select></label>
      <label><?= h(t('Webhook URL')) ?><input name="url" type="url" required placeholder="https://…" dir="ltr"></label>
      <div class="stack" id="hook-events"><?php foreach (PC_WEBHOOK_EVENTS as $ev): ?><label class="check"><input type="checkbox" value="<?= $ev ?>"> <code><?= $ev ?></code></label><?php endforeach; ?></div>
      <label><?= h(t('Mailboxes to watch for email.received (comma separated)')) ?><input name="watch" dir="ltr"></label>
      <button class="btn primary"><?= h(t('Add webhook')) ?></button>
      <div id="hook-list" class="stack"></div>
    </form>
    <div class="stack">
      <form class="card stack" data-form="createKey" id="key-form"><h3><?= h(t('API keys')) ?></h3>
        <label><?= h(t('Name')) ?><input name="name" required></label>
        <div id="key-scopes" class="stack">
          <label class="check"><input type="checkbox" value="directory" checked> <?= h(t('List domains and mailboxes')) ?></label>
          <label class="check"><input type="checkbox" value="manage"> <?= h(t('Create mailboxes, aliases and auto replies')) ?></label>
          <label class="check"><input type="checkbox" value="mail_read"> <?= h(t('Read mail in chosen mailboxes')) ?></label>
          <label class="check"><input type="checkbox" value="mail_draft"> <?= h(t('Write drafts (you approve before sending)')) ?></label>
        </div>
        <label><?= h(t('Chosen mailboxes (comma separated)')) ?><input name="mailboxes" dir="ltr"></label>
        <button class="btn primary"><?= h(t('Create key')) ?></button>
        <div id="new-key" class="card success" hidden></div>
        <div id="key-list" class="list"></div>
      </form>
      <div class="card stack"><h3><?= h(t('Addresses')) ?></h3><div class="list">
        <div><span>REST API</span><code>https://<?= h(MAIL_HOST) ?>/v1.php?do=list_domains</code></div>
        <div><span><?= h(t('AI agent (MCP)')) ?></span><code>https://<?= h(MAIL_HOST) ?>/mcp.php</code></div>
        <div><span><?= h(t('Header')) ?></span><code>Authorization: Bearer pc_…</code></div></div></div>
    </div>
  </div>
</section>

<section data-view="migration" hidden>
  <form class="card stack" data-form="addMigration" autocomplete="off"><h3><?= h(t('Copy old mail into a mailbox')) ?></h3>
    <div class="row wrap">
      <label class="grow"><?= h(t('Into this mailbox')) ?><select name="mailbox" id="mig-mailbox" dir="ltr"></select></label>
      <label class="grow"><?= h(t('Old IMAP server')) ?><input name="host" required placeholder="imap.gmail.com" dir="ltr"></label>
      <label style="width:200px"><?= h(t('Security')) ?><select name="security" id="mig-security"><option value="ssl">SSL (993)</option><option value="starttls">STARTTLS (143)</option></select></label>
    </div>
    <div class="row wrap">
      <label class="grow"><?= h(t('Old username')) ?><input name="remote_user" required dir="ltr" autocomplete="off"></label>
      <label class="grow"><?= h(t('Old password')) ?><input name="password" type="password" required autocomplete="new-password"></label>
    </div>
    <p class="muted"><?= h(t('Gmail needs an app password. Microsoft 365 does not allow password login, so it is not supported. Nothing is deleted on the old server.')) ?></p>
    <button class="btn primary"><?= h(t('Start copying')) ?></button></form>
  <div class="card table"><table><thead><tr><th><?= h(t('Mailbox')) ?></th><th><?= h(t('From')) ?></th><th><?= h(t('Status')) ?></th></tr></thead><tbody id="mig-body"></tbody></table></div>
</section>

<section data-view="queue" hidden>
  <div class="card table"><div class="row between wrap"><h3><?= h(t('Mail waiting to be delivered')) ?></h3><button type="button" class="btn primary" data-action="flushQueue"><?= h(t('Send all now')) ?></button></div>
    <table><thead><tr><th>ID</th><th><?= h(t('Sender')) ?></th><th><?= h(t('Queue')) ?></th><th></th></tr></thead><tbody id="queue-body"></tbody></table></div>
</section>

<section data-view="services" hidden><div class="grid g4" id="services-grid"></div></section>

<section data-view="backups" hidden>
  <div class="card table"><div class="row between wrap"><h3><?= h(t('Backups (daily at 03:00, kept 14 days)')) ?></h3><button type="button" class="btn primary" data-action="runBackup"><?= h(t('Create backup now')) ?></button></div>
    <table><thead><tr><th><?= h(t('File')) ?></th><th><?= h(t('Size')) ?></th><th><?= h(t('Date')) ?></th><th></th></tr></thead><tbody id="backups-body"></tbody></table></div>
</section>

<section data-view="admins" hidden>
  <form class="card stack" data-form="saveAdmin" id="admin-form" autocomplete="off"><h3><?= h(t('Add or change an admin')) ?></h3>
    <input type="hidden" name="id" value="0">
    <div class="row wrap">
      <label class="grow"><?= h(t('Username')) ?><input name="username" required dir="ltr"></label>
      <label class="grow"><?= h(t('Email')) ?><input name="email" type="email" required dir="ltr"></label>
      <label><?= h(t('Role')) ?><select name="role"><option value="domainadmin"><?= h(t('Domain admin')) ?></option><option value="superadmin">SuperAdmin</option></select></label>
    </div>
    <div class="row wrap">
      <label class="grow"><?= h(t('Password (leave empty to keep)')) ?><input name="password" type="password" autocomplete="new-password"></label>
      <label class="grow"><?= h(t('Domains for a domain admin (comma separated)')) ?><input name="domains" dir="ltr"></label>
      <label class="check"><input type="checkbox" name="active" checked> <?= h(t('Active')) ?></label>
    </div>
    <div class="row"><button class="btn primary"><?= h(t('Save admin')) ?></button><button type="reset" class="btn" data-action="newAdmin"><?= h(t('Clear')) ?></button></div></form>
  <div class="card table"><table><thead><tr><th><?= h(t('Username')) ?></th><th><?= h(t('Role')) ?></th><th>2FA</th><th></th></tr></thead><tbody id="admins-body"></tbody></table></div>
</section>

<section data-view="settings" hidden>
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
    <div class="card stack"><h3><?= h(t('System')) ?></h3><div class="list">
      <div><span><?= h(t('Version')) ?></span><b><?= PC_VERSION ?></b></div>
      <div><span><?= h(t('Mail server')) ?></span><code><?= h(MAIL_HOST) ?></code></div>
      <div><span><?= h(t('Webmail')) ?></span><code><?= h(WEBMAIL_HOST) ?></code></div>
      <div><span>IP</span><code><?= h(SERVER_IP) ?></code></div></div>
      <p class="muted"><?= h(t('To update, run this on your server:')) ?></p>
      <pre dir="ltr">curl -fsSL https://raw.githubusercontent.com/postcoral/postcoral-repo/main/update.sh | sudo bash</pre></div>
  </div>
</section>
<?php endif; ?>
