<?php page_hero('automation', '<a class="btn" href="https://postcoral.com/docs.php" target="_blank" rel="noopener">' . icon('info', 16) . h(t('Documentation')) . ' ↗</a>'); ?>
<ol class="steps">
  <li class="card"><b>1</b><div><h3><?= h(t('Choose your tool')) ?></h3><p class="muted"><?= h(t('Click one of the cards below.')) ?></p></div></li>
  <li class="card"><b>2</b><div><h3><?= h(t('Connect it')) ?></h3><p class="muted"><?= h(t('Paste its webhook address, or give it an API key.')) ?></p></div></li>
  <li class="card"><b>3</b><div><h3><?= h(t('Automate')) ?></h3><p class="muted"><?= h(t('New email, new mailbox and security events start your workflows.')) ?></p></div></li>
</ol>
<div class="platforms" id="platforms">
  <?php foreach ([
      ['n8n', 'n8n', 'n8', '#D6336C', 'Open-source workflows. Use the "Webhook" trigger node.'],
      ['activepieces', 'Activepieces', 'AP', '#6741D9', 'Open-source automation. Use the "Webhook" trigger.'],
      ['zapier', 'Zapier', 'Za', '#D9480F', 'Use "Webhooks by Zapier" with "Catch Hook".'],
      ['make', 'Make', 'Mk', '#862E9C', 'Use the "Custom webhook" module.'],
      ['custom', 'Custom AI agent', 'AI', '#0F766E', 'Connect an AI agent with an API key (REST or MCP).'],
  ] as [$id, $label, $short, $c, $how]): ?>
    <button type="button" class="card platform" data-action="pickPlatform" data-platform="<?= $id ?>" style="--c:<?= $c ?>"><span class="platform-ic"><?= $short ?></span><b><?= h(t($label)) ?></b><span class="muted"><?= h(t($how)) ?></span><small class="pill" data-platform-count="<?= $id ?>"></small></button>
  <?php endforeach; ?>
</div>
<div class="card stack" id="outbox-card" hidden><h3><?= h(t('Emails waiting for your approval')) ?></h3><div id="outbox" class="stack"></div></div>
<div class="grid g2 start">
  <form class="card stack" data-form="addWebhook" id="hook-form"><h3><?= icon('zap', 17) ?> <?= h(t('Send events to a webhook')) ?></h3>
    <label><?= h(t('Platform')) ?><select name="platform"><option value="n8n">n8n</option><option value="activepieces">Activepieces</option><option value="zapier">Zapier</option><option value="make">Make</option><option value="custom"><?= h(t('Custom')) ?></option></select></label>
    <label><?= h(t('Webhook URL')) ?><input name="url" type="url" required placeholder="https://…" dir="ltr"></label>
    <div class="field-label"><?= h(t('When should it run?')) ?></div>
    <div class="options" id="hook-events"><?php
        $names = ['email.received' => 'A new email arrives', 'mailbox.created' => 'A mailbox is created', 'mailbox.password_changed' => 'A mailbox password changes',
            'mailbox.deleted' => 'A mailbox is deleted', 'domain.added' => 'A domain is added', 'security.login_blocked' => 'A sign-in is blocked'];
        foreach (PC_WEBHOOK_EVENTS as $ev): ?><label class="option"><input type="checkbox" value="<?= $ev ?>"><span><b><?= h(t($names[$ev] ?? $ev)) ?></b><code><?= $ev ?></code></span></label><?php endforeach; ?></div>
    <label><?= h(t('Mailboxes to watch for email.received (comma separated)')) ?><input name="watch" dir="ltr"></label>
    <button class="btn primary"><?= h(t('Add webhook')) ?></button>
    <div id="hook-list" class="stack"></div>
  </form>
  <div class="stack">
    <form class="card stack" data-form="createKey" id="key-form"><h3><?= icon('key', 17) ?> <?= h(t('API keys')) ?></h3>
      <label><?= h(t('Name')) ?><input name="name" required></label>
      <div class="field-label"><?= h(t('What may this key do?')) ?></div>
      <div id="key-scopes" class="options">
        <label class="option"><input type="checkbox" value="directory" checked><span><b><?= h(t('List domains and mailboxes')) ?></b></span></label>
        <label class="option"><input type="checkbox" value="manage"><span><b><?= h(t('Create mailboxes, aliases and auto replies')) ?></b></span></label>
        <label class="option"><input type="checkbox" value="mail_read"><span><b><?= h(t('Read mail in chosen mailboxes')) ?></b></span></label>
        <label class="option"><input type="checkbox" value="mail_draft"><span><b><?= h(t('Write drafts (you approve before sending)')) ?></b></span></label>
      </div>
      <label><?= h(t('Chosen mailboxes (comma separated)')) ?><input name="mailboxes" dir="ltr"></label>
      <button class="btn primary"><?= h(t('Create key')) ?></button>
      <div id="new-key" class="card success" hidden></div>
      <div id="key-list" class="list"></div>
    </form>
    <div class="card stack"><h3><?= icon('globe', 17) ?> <?= h(t('Addresses')) ?></h3><div class="list">
      <?php foreach ([['REST API', 'https://' . MAIL_HOST . '/v1.php?do=list_domains'], [t('AI agent (MCP)'), 'https://' . MAIL_HOST . '/mcp.php'], [t('Header'), 'Authorization: Bearer pc_…']] as [$k, $v]): ?>
        <div><span><?= h($k) ?></span><span class="row"><code><?= h($v) ?></code><button type="button" class="btn sm" data-action="copy" data-text="<?= h($v) ?>" title="<?= h(t('Copy')) ?>" aria-label="<?= h(t('Copy')) ?>"><?= icon('copy', 14) ?></button></span></div>
      <?php endforeach; ?></div></div>
  </div>
</div>
