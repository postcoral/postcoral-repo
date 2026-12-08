'use strict';
(() => {
  const $ = (s, el = document) => el.querySelector(s);
  const $$ = (s, el = document) => [...el.querySelectorAll(s)];
  const DICT = JSON.parse($('#i18n')?.textContent || '{}');
  const T = s => DICT[s] || s;
  const CSRF = $('meta[name="csrf-token"]')?.content || '';
  const shell = $('.shell');
  const SUPER = shell?.dataset.super === '1';
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const store = {
    get: k => { try { return localStorage.getItem(k); } catch { return null; } },
    set: (k, v) => { try { localStorage.setItem(k, v); } catch { /* private mode */ } }
  };
  const setCookie = (k, v) => { document.cookie = `${k}=${v};path=/;max-age=31536000;samesite=lax${location.protocol === 'https:' ? ';secure' : ''}`; };
  let domain = '';
  let domains = [];
  let toastTimer;

  function toast(msg, isError) {
    const el = $('#toast');
    if (!el) return;
    el.textContent = msg;
    el.classList.toggle('err', !!isError);
    el.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { el.hidden = true; }, isError ? 6000 : 3000);
  }

  async function api(action, body, query = {}) {
    const url = 'api.php?' + new URLSearchParams({ action, ...query });
    const opts = body === undefined ? {} : { method: 'POST', headers: { 'X-CSRF-Token': CSRF }, body };
    if (body !== undefined && !(body instanceof FormData)) {
      opts.headers['Content-Type'] = 'application/json';
      opts.body = JSON.stringify(body);
    }
    let data;
    try {
      const res = await fetch(url, opts);
      if (res.status === 401) { location.href = '/login.php'; throw new Error('signed out'); }
      data = await res.json();
    } catch (e) {
      toast(T('The server did not answer.'), true);
      throw e;
    }
    if (data.error) { toast(data.error, true); throw new Error(data.error); }
    return data;
  }

  const done = msg => toast(msg || T('Saved'));
  const rows = (id, list, fn, cols) => { const el = $(id); if (el) el.innerHTML = list.length ? list.map(fn).join('') : `<tr><td colspan="${cols}" class="empty">${esc(T('Nothing here yet.'))}</td></tr>`; };
  const items = (id, list, fn) => { const el = $(id); if (el) el.innerHTML = list.length ? list.map(fn).join('') : `<div class="muted">${esc(T('Nothing here yet.'))}</div>`; };
  const btn = (action, label, data = {}, cls = '') => `<button type="button" class="btn sm ${cls}" data-action="${action}" ${Object.entries(data).map(([k, v]) => `data-${k}="${esc(v)}"`).join(' ')}>${esc(label)}</button>`;
  const pill = (text, kind) => `<span class="pill ${kind}">${esc(text)}</span>`;
  const when = s => (s ? String(s).slice(0, 16).replace('T', ' ') : '–');

  function randomPassword(len = 16) {
    const sets = ['abcdefghijkmnpqrstuvwxyz', 'ABCDEFGHJKLMNPQRSTUVWXYZ', '23456789', '!#%+?@*-'];
    const all = sets.join('');
    const rnd = n => { const a = new Uint32Array(1); crypto.getRandomValues(a); return a[0] % n; };
    const out = sets.map(s => s[rnd(s.length)]);
    while (out.length < len) out.push(all[rnd(all.length)]);
    for (let i = out.length - 1; i > 0; i--) { const j = rnd(i + 1); [out[i], out[j]] = [out[j], out[i]]; }
    return out.join('');
  }

  /* ---------- loaders for each page ---------- */
  async function loadDomains() {
    domains = (await api('list_domains')).domains;
    const select = $('#domain');
    const saved = store.get('pc_domain');
    domain = domains.some(d => d.name === domain) ? domain : (domains.some(d => d.name === saved) ? saved : domains[0]?.name || '');
    select.innerHTML = domains.map(d => `<option ${d.name === domain ? 'selected' : ''}>${esc(d.name)}</option>`).join('');
    $$('[data-domain-suffix]').forEach(e => { e.textContent = '@' + domain; });
    rows('#domains-body', domains, d => `<tr><td><b dir="ltr">${esc(d.name)}</b></td><td>${d.mailbox_count}</td><td>${d.alias_count}</td><td class="actions">${SUPER ? btn('deleteDomain', T('Delete'), { domain: d.name }, 'danger') : ''}</td></tr>`, 4);
  }

  const mailData = () => (domain ? api('list_mailboxes', undefined, { domain }) : Promise.resolve({ mailboxes: [], aliases: [] }));

  async function loadMailboxes() {
    const data = await mailData();
    rows('#mailboxes-body', data.mailboxes, m => `<tr>
      <td><span class="avatar">${esc(m.email[0].toUpperCase())}</span><b dir="ltr">${esc(m.email)}</b></td>
      <td>${Math.round(m.quota_mb / 1024 * 10) / 10} GB</td>
      <td>${m.active == 1 ? pill(T('Active'), 'ok') : pill(T('Disabled'), 'bad')} ${m.app_only == 1 ? pill(T('App passwords only'), '') : ''} ${m.autoreply == 1 ? pill(T('Auto Reply'), 'warn') : ''}</td>
      <td class="actions">${btn('passwordDrawer', T('Password'), { email: m.email })}<a class="btn sm" href="${esc(shell.dataset.webmail)}" target="_blank" rel="noopener">${esc(T('Webmail'))} ↗</a>${btn('mailboxDrawer', T('Manage'), { email: m.email, quota: m.quota_mb, name: m.full_name || '', active: m.active, apponly: m.app_only })}</td></tr>`, 4);
  }

  async function loadAliases() {
    const data = await mailData();
    rows('#aliases-body', data.aliases, a => `<tr><td><b dir="ltr">${esc(a.source)}</b></td><td dir="ltr">${esc(a.destination.replace(/,/g, ', '))}</td><td class="actions">${btn('deleteAlias', T('Delete'), { id: a.id }, 'danger')}</td></tr>`, 3);
  }

  let autoreplies = [];
  async function loadAutoreply() {
    if (!domain) return;
    const [data, list] = await Promise.all([mailData(), api('list_autoreplies', undefined, { domain })]);
    autoreplies = list.items;
    const keep = $('#ar-mailbox').value;
    $('#ar-mailbox').innerHTML = data.mailboxes.map(m => `<option ${m.email === keep ? 'selected' : ''}>${esc(m.email)}</option>`).join('');
    items('#ar-list', autoreplies, (r, i) => `<div><span><b dir="ltr">${esc(r.scope === 'domain' ? '@' + r.target : r.target)}</b><br><span class="muted">${esc(r.subject)}</span></span><span class="row">${r.enabled == 1 ? pill(T('On'), 'ok') : pill(T('Off'), '')}${btn('editAutoreply', T('Edit'), { scope: r.scope, target: r.target })}${btn('deleteAutoreply', T('Delete'), { scope: r.scope, target: r.target }, 'danger')}</span></div>`);
  }

  async function dnsRecords() {
    if (!domain) return [];
    const data = await api('dns_records', undefined, { zone: domain });
    return data.rrsets;
  }

  async function loadDns() {
    const list = [];
    (await dnsRecords()).forEach(s => (s.records || []).forEach(r => list.push({ ...s, content: r.content })));
    rows('#dns-body', list, r => `<tr><td dir="ltr">${esc(r.name)}</td><td><b>${esc(r.type)}</b></td><td>${r.ttl}</td><td><code>${esc(r.content)}</code></td><td class="actions">${r.type === 'SOA' ? '' : btn('dnsDelete', T('Delete'), { name: r.name, type: r.type }, 'danger')}</td></tr>`, 5);
  }

  function mailRecords(sets) {
    const find = (type, name, start) => sets.find(s => s.type === type && s.name === name && (!start || (s.records || []).some(r => r.content.includes(start))));
    return [
      ['MX', find('MX', domain + '.')],
      ['SPF', find('TXT', domain + '.', 'v=spf1')],
      ['DKIM', find('TXT', 'mail._domainkey.' + domain + '.')],
      ['DMARC', find('TXT', '_dmarc.' + domain + '.')]
    ];
  }

  async function loadDkim() {
    const box = $('#dkim-box');
    box.innerHTML = mailRecords(await dnsRecords()).map(([label, set]) => `<div><b>${label}</b> ${set ? pill(T('Published'), 'ok') : pill(T('Missing'), 'warn')}${set ? `<pre>${esc(set.name)}  ${esc(set.type)}\n${esc(set.records.map(r => r.content).join('\n'))}</pre>` : ''}</div>`).join('');
  }

  async function loadDashboard() {
    const s = await api('stats');
    const set = (k, v) => $$(`[data-stat="${k}"]`).forEach(e => { e.textContent = v; });
    set('domains', s.domains); set('mailboxes', s.mailboxes); set('aliases', s.aliases);
    set('disk', s.disk_used + '%');
    $('#disk-bar').style.width = s.disk_used + '%';
    set('ssl', s.ssl_days === null ? T('SSL certificate: not found yet') : `${T('SSL certificate days left:')} ${s.ssl_days}`);
    const services = Object.entries(s.services);
    items('#dash-services', services, ([n, st]) => `<div><b>${esc(n)}</b>${st === 'active' ? pill(T('Running'), 'ok') : pill(st, 'bad')}</div>`);
    items('#dash-logs', s.logs, l => `<div><span><b>${esc(l.action.replace(/_/g, ' '))}</b> <span class="muted" dir="ltr">${esc(l.target)}</span></span><span class="muted">${when(l.created_at)}</span></div>`);
    const sets = await dnsRecords();
    items('#dash-dns', mailRecords(sets), ([label, set2]) => `<div><b>${label}</b>${set2 ? pill(T('Published'), 'ok') : pill(T('Missing'), 'warn')}</div>`);
  }

  async function loadServices() {
    const s = await api('stats');
    $('#services-grid').innerHTML = Object.entries(s.services).map(([n, st]) => `<div class="card stack"><div class="row between"><b>${esc(n)}</b>${st === 'active' ? pill(T('Running'), 'ok') : pill(st, 'bad')}</div>${btn('restartService', T('Restart'), { service: n })}</div>`).join('') || `<div class="card muted">${esc(T('Nothing here yet.'))}</div>`;
  }

  async function loadSecurity() {
    const s = await api('security');
    const f = $('#sec-form');
    f.require_2fa.checked = s.require_2fa;
    ['lock_attempts', 'idle_minutes', 'ip_allowlist', 'password_min', 'send_limit_hour'].forEach(k => { f[k].value = s[k]; });
    $('#your-ip').textContent = s.your_ip;
    $('[data-sec=twofa]').textContent = `${s.admins_2fa} / ${s.admins}`;
    $('[data-sec=blocked]').textContent = s.blocked_today;
    $('[data-sec=limit]').textContent = s.send_limit_hour;
    rows('#signins-body', s.signins, r => `<tr><td dir="ltr">${esc(r.username)}</td><td><code>${esc(r.ip)}</code></td><td>${when(r.created_at)}</td><td>${r.result === 'success' ? pill(T('Success'), 'ok') : pill(r.result === 'blocked' ? T('Blocked') : T('Failed'), 'bad')}</td><td class="actions">${r.result === 'success' ? '' : btn('unlockIp', T('Unlock'), { ip: r.ip })}</td></tr>`, 5);
  }

  async function loadSsl() {
    const s = await api('ssl_status');
    rows('#ssl-body', s.certificates, c => `<tr><td dir="ltr"><b>${esc(c.domain)}</b></td><td>${c.days_left === null ? pill(T('No trusted certificate'), 'warn') : pill(`${T('Days left:')} ${c.days_left}`, c.days_left > 14 ? 'ok' : 'warn')}</td></tr>`, 2);
  }

  const loadSpam = async () => rows('#spam-body', (await api('list_antispam')).rules, r => `<tr><td>${r.rule_type === 'allow' ? pill(T('Allow'), 'ok') : pill(T('Block'), 'bad')}</td><td dir="ltr">${esc(r.entry)}</td><td class="actions">${btn('deleteSpamRule', T('Delete'), { id: r.id }, 'danger')}</td></tr>`, 3);
  const loadF2b = async () => rows('#f2b-body', (await api('f2b_list')).bans, b => `<tr><td>${esc(b.jail)}</td><td><code>${esc(b.ip)}</code></td><td class="actions">${btn('unban', T('Unban'), { jail: b.jail, ip: b.ip })}</td></tr>`, 3);
  const loadQueue = async () => rows('#queue-body', (await api('queue_list')).queue, m => `<tr><td><code>${esc(m.queue_id)}</code></td><td dir="ltr">${esc(m.sender)}</td><td>${esc(m.queue_name)}</td><td class="actions">${btn('deleteQueued', T('Delete'), { id: m.queue_id }, 'danger')}</td></tr>`, 4);
  const loadBackups = async () => rows('#backups-body', (await api('list_backups')).backups, b => `<tr><td><code>${esc(b.name)}</code></td><td>${esc(b.size)}</td><td>${esc(b.date)}</td><td class="actions"><a class="btn sm" href="api.php?action=download_backup&file=${encodeURIComponent(b.name)}">${esc(T('Download'))}</a>${btn('restore', T('Restore'), { file: b.name }, 'danger')}</td></tr>`, 4);

  let admins = [];
  async function loadAdmins() {
    admins = (await api('list_admins')).admins;
    rows('#admins-body', admins, a => `<tr><td><b dir="ltr">${esc(a.username)}</b><br><span class="muted" dir="ltr">${esc(a.email)}</span></td><td>${a.role === 'superadmin' ? 'SuperAdmin' : esc(T('Domain admin')) + '<br><span class="muted">' + esc(a.domains.join(', ')) + '</span>'} ${a.active == 1 ? '' : pill(T('Disabled'), 'bad')}</td><td>${a.totp == 1 ? pill(T('On'), 'ok') : pill(T('Off'), 'warn')}</td><td class="actions">${btn('editAdmin', T('Edit'), { id: a.id })}${a.totp == 1 ? btn('resetAdmin2fa', T('Reset 2FA'), { id: a.id }) : ''}${btn('deleteAdmin', T('Delete'), { id: a.id }, 'danger')}</td></tr>`, 4);
  }

  async function loadAutomation() {
    const d = await api('automation');
    $$('[data-platform-count]').forEach(e => {
      const n = d.webhooks.filter(w => w.platform === e.dataset.platformCount).length;
      e.textContent = n ? `${T('Connected')} (${n})` : T('Not connected');
    });
    items('#hook-list', d.webhooks, w => `<div class="card stack"><b>${esc(w.platform)}</b><code>${esc(w.url)}</code><span class="muted" dir="ltr">${esc(w.events.replace(/,/g, ', '))}</span><span class="muted">${esc(T('Signing secret:'))} <code>${esc(w.secret)}</code></span><span class="muted">${esc(T('Last result:'))} ${esc(w.last_status || '–')}</span><div class="row">${btn('testWebhook', T('Send test'), { id: w.id })}${btn('deleteWebhook', T('Delete'), { id: w.id }, 'danger')}</div></div>`);
    items('#key-list', d.keys, k => `<div><span><b>${esc(k.name)}</b><br><code>${esc(k.prefix)}…</code> <span class="muted">${esc(k.scopes)}</span></span>${btn('revokeKey', T('Revoke'), { id: k.id }, 'danger')}</div>`);
    $('#outbox-card').hidden = !d.outbox.length;
    $('#outbox').innerHTML = d.outbox.map(m => `<div class="card stack"><span dir="ltr"><b>${esc(m.mailbox)}</b> → ${esc(m.recipient)}</span><b>${esc(m.subject)}</b><pre dir="auto">${esc(m.body)}</pre><span class="muted">${esc(m.created_by)} · ${when(m.created_at)}</span><div class="row">${btn('approveDraft', T('Approve and send'), { id: m.id }, 'primary')}${btn('rejectDraft', T('Reject'), { id: m.id }, 'danger')}</div></div>`).join('');
  }

  async function loadMigration() {
    const [data, jobs] = await Promise.all([mailData(), api('list_migrations')]);
    $('#mig-mailbox').innerHTML = data.mailboxes.map(m => `<option>${esc(m.email)}</option>`).join('');
    const state = { queued: T('Waiting'), running: T('Copying'), done: T('Done'), failed: T('Failed') };
    rows('#mig-body', jobs.jobs, j => `<tr><td dir="ltr">${esc(j.mailbox)}</td><td dir="ltr">${esc(j.remote_user)} @ ${esc(j.host)}</td><td>${pill(state[j.status] || j.status, j.status === 'done' ? 'ok' : j.status === 'failed' ? 'bad' : 'warn')}${j.status === 'failed' ? `<br><code>${esc(j.log)}</code>` : ''}</td></tr>`, 3);
  }

  const LOADERS = {
    dashboard: loadDashboard, domains: loadDomains, mailboxes: loadMailboxes, aliases: loadAliases, autoreply: loadAutoreply,
    dns: loadDns, dkim: loadDkim, security: loadSecurity, ssl: loadSsl, antispam: loadSpam, fail2ban: loadF2b,
    automation: loadAutomation, migration: loadMigration, queue: loadQueue, services: loadServices, backups: loadBackups, admins: loadAdmins
  };

  function currentView() {
    const name = location.hash.slice(1);
    return $(`section[data-view="${CSS.escape(name)}"]`) ? name : 'dashboard';
  }

  function show() {
    const name = currentView();
    $$('section[data-view]').forEach(s => { s.hidden = s.dataset.view !== name; });
    $$('[data-nav]').forEach(a => a.classList.toggle('on', a.dataset.nav === name));
    const nav = $(`[data-nav="${name}"] span`);
    $('#page-title').textContent = nav ? nav.textContent : T('My account');
    document.body.classList.remove('menu-open');
    closeDrawer();
    window.scrollTo(0, 0);
    LOADERS[name]?.().catch(() => {});
  }
  const reload = () => LOADERS[currentView()]?.().catch(() => {});

  /* ---------- side drawer ---------- */
  function drawer(title, email, html) {
    const el = $('#drawer');
    el.innerHTML = `<div class="row between"><h3>${esc(title)}</h3>${btn('closeDrawer', '✕')}</div><div class="muted" dir="ltr">${esc(email)}</div>${html}`;
    el.dataset.email = email;
    el.hidden = false;
  }
  function closeDrawer() { const el = $('#drawer'); if (el) { el.hidden = true; el.innerHTML = ''; } }

  function passwordDrawer(email) {
    drawer(T('Change password'), email, `<form data-form="setPassword" class="stack">
      <label>${esc(T('New password'))}<span class="join"><input name="password" id="drawer-pass" required autocomplete="new-password" dir="ltr">${`<button type="button" data-action="generate" data-target="drawer-pass">${esc(T('Generate'))}</button>`}</span></label>
      <div class="meter"><i></i><i></i><i></i><i></i></div>
      <label>${esc(T('Confirm password'))}<input name="confirm" required autocomplete="new-password" dir="ltr"></label>
      <button class="btn primary">${esc(T('Update password'))}</button></form>
      <a class="btn" href="${esc(shell.dataset.webmail)}" target="_blank" rel="noopener">${esc(T('Open webmail login'))} ↗</a>`);
  }

  async function mailboxDrawer(d) {
    drawer(T('Manage mailbox'), d.email, `
      <form data-form="updateMailbox" class="stack">
        <label>${esc(T('Full name'))}<input name="full_name" value="${esc(d.name)}"></label>
        <label>${esc(T('Quota (MB)'))}<input name="quota_mb" type="number" min="64" value="${esc(d.quota)}"></label>
        <label class="check"><input type="checkbox" name="active" ${d.active == 1 ? 'checked' : ''}> ${esc(T('Mailbox is active'))}</label>
        <label class="check"><input type="checkbox" name="app_only" ${d.apponly == 1 ? 'checked' : ''}> ${esc(T('Mail apps must use an app password'))}</label>
        <button class="btn primary">${esc(T('Save'))}</button></form>
      <h3>${esc(T('App passwords'))}</h3>
      <div id="app-list" class="list"></div>
      <form data-form="createAppPassword" class="row end"><label class="grow">${esc(T('Device name'))}<input name="label" required></label><button class="btn">${esc(T('Create'))}</button></form>
      <div id="app-new" class="card success" hidden></div>
      ${btn('resetWebmail2fa', T('Reset webmail 2FA'))}
      ${btn('deleteMailbox', T('Delete mailbox and its mail'), {}, 'danger')}`);
    await loadAppPasswords(d.email);
  }

  async function loadAppPasswords(email) {
    const d = await api('list_app_passwords', undefined, { email });
    items('#app-list', d.items, p => `<div><span><b>${esc(p.label)}</b> <span class="muted">${when(p.created_at)}</span></span>${btn('deleteAppPassword', T('Delete'), { id: p.id }, 'danger')}</div>`);
  }

  /* ---------- clicks ---------- */
  const confirmThen = async (question, action, body, msg) => {
    if (!window.confirm(question)) return;
    await api(action, body);
    done(msg);
    reload();
  };
  const drawerEmail = () => $('#drawer').dataset.email;

  const CLICK = {
    theme: el => {
      document.documentElement.classList.remove('light', 'dark');
      document.documentElement.classList.add(el.dataset.theme);
      setCookie('pc_theme', el.dataset.theme);
    },
    menu: () => document.body.classList.toggle('menu-open'),
    reload: () => location.reload(),
    generate: el => { const input = document.getElementById(el.dataset.target); input.value = randomPassword(); input.type = 'text'; input.dispatchEvent(new Event('input', { bubbles: true })); const c = input.form?.elements.confirm; if (c) c.value = input.value; },
    closeDrawer,
    passwordDrawer: el => passwordDrawer(el.dataset.email),
    mailboxDrawer: el => mailboxDrawer(el.dataset),
    copy: el => { navigator.clipboard?.writeText(el.dataset.text); done(T('Copied')); },
    totpStart: async el => {
      const d = await api('totp_start', {});
      el.hidden = true;
      $('#totp-qr').innerHTML = d.qr;
      $('#totp-secret').textContent = d.secret;
      $('#totp-setup').hidden = false;
    },
    deleteDomain: el => confirmThen(`${T('Delete this domain and all its mailboxes?')} ${el.dataset.domain}`, 'delete_domain', { domain: el.dataset.domain }).then(loadDomains),
    deleteAlias: el => confirmThen(T('Delete this alias?'), 'delete_alias', { id: el.dataset.id }),
    deleteMailbox: () => { const email = drawerEmail(); if (window.confirm(`${T('Delete this mailbox and all its mail?')} ${email}`)) api('delete_mailbox', { email }).then(() => { closeDrawer(); $('#created').hidden = true; done(); reload(); }); },
    resetWebmail2fa: () => confirmThen(T('Turn off webmail 2FA for this user?'), 'reset_webmail_2fa', { email: drawerEmail() }),
    deleteAppPassword: async el => { await api('delete_app_password', { email: drawerEmail(), id: el.dataset.id }); await loadAppPasswords(drawerEmail()); },
    editAutoreply: el => {
      const r = autoreplies.find(x => x.scope === el.dataset.scope && x.target === el.dataset.target);
      if (!r) return;
      const f = $('#ar-form');
      f.scope.value = r.scope;
      $('#ar-box').hidden = r.scope !== 'mailbox';
      if (r.scope === 'mailbox') f.mailbox.value = r.target;
      f.enabled.checked = r.enabled == 1;
      ['subject', 'message', 'start_date', 'end_date', 'work_start', 'work_end'].forEach(k => { f[k].value = r[k] ?? ''; });
      f.office_only.checked = r.office_only == 1;
      $('#ar-hours').hidden = r.office_only != 1;
      $$('#ar-days input').forEach(c => { c.checked = r.work_days.split(',').includes(c.value); });
      window.scrollTo(0, 0);
    },
    deleteAutoreply: el => confirmThen(T('Delete this auto reply?'), 'delete_autoreply', { scope: el.dataset.scope, target: el.dataset.target }),
    dnsDelete: el => confirmThen(T('Delete this DNS record?'), 'dns_delete', { zone: domain, name: el.dataset.name, type: el.dataset.type }),
    rotateDkim: () => confirmThen(T('Create a new DKIM key? The old one stops working.'), 'rotate_dkim', { domain }),
    checkDelivery: async el => {
      el.disabled = true;
      $('#deliver-box').innerHTML = `<p class="muted">${esc(T('Checking…'))}</p>`;
      try {
        const d = await api('deliverability', undefined, { domain });
        const kind = { pass: [T('Pass'), 'ok'], warn: [T('Check'), 'warn'], fail: [T('Fix'), 'bad'] };
        items('#deliver-box', d.checks, c => `<div><span><b>${esc(c.name)}</b>${c.found ? `<br><code>${esc(c.found)}</code>` : ''}${c.state !== 'pass' && c.fix ? `<br><span class="muted">${esc(c.fix)}</span>` : ''}</span>${pill(...kind[c.state])}</div>`);
      } finally { el.disabled = false; }
    },
    issueSsl: async el => { el.disabled = true; try { const d = await api('ssl_issue', {}); window.alert(d.log || 'OK'); reload(); } finally { el.disabled = false; } },
    deleteSpamRule: el => confirmThen(T('Delete this rule?'), 'delete_antispam', { id: el.dataset.id }),
    unban: el => confirmThen(`${T('Unban this IP?')} ${el.dataset.ip}`, 'f2b_unban', { jail: el.dataset.jail, ip: el.dataset.ip }),
    unlockIp: async el => { await api('unlock_ip', { ip: el.dataset.ip }); done(); reload(); },
    flushQueue: async () => { await api('queue_flush', {}); done(); reload(); },
    deleteQueued: el => confirmThen(T('Delete this waiting email?'), 'queue_delete', { queue_id: el.dataset.id }),
    restartService: el => confirmThen(`${T('Restart this service?')} ${el.dataset.service}`, 'restart_service', { service: el.dataset.service }),
    runBackup: async el => { el.disabled = true; toast(T('Backup started…')); try { await api('run_backup', {}); done(T('Backup finished')); reload(); } finally { el.disabled = false; } },
    restore: el => confirmThen(`${T('Restore replaces current mail and settings. Continue?')} ${el.dataset.file}`, 'run_restore', { file: el.dataset.file }),
    editAdmin: el => {
      const a = admins.find(x => String(x.id) === el.dataset.id);
      if (!a) return;
      const f = $('#admin-form');
      f.elements.id.value = a.id;
      f.username.value = a.username; f.email.value = a.email; f.role.value = a.role; f.password.value = '';
      f.domains.value = a.domains.join(', '); f.active.checked = a.active == 1;
      window.scrollTo(0, 0);
    },
    newAdmin: () => { $('#admin-form').elements.id.value = 0; },
    resetAdmin2fa: el => confirmThen(T('Turn off 2FA for this admin?'), 'reset_admin_2fa', { id: el.dataset.id }),
    deleteAdmin: el => confirmThen(T('Delete this admin?'), 'delete_admin', { id: el.dataset.id }),
    pickPlatform: el => { const f = $('#hook-form'); f.platform.value = el.dataset.platform; (el.dataset.platform === 'custom' ? $('#key-form') : f).scrollIntoView({ behavior: 'smooth' }); },
    testWebhook: async el => { try { const d = await api('test_webhook', { id: el.dataset.id }); done(d.status); } finally { reload(); } },
    deleteWebhook: el => confirmThen(T('Delete this webhook?'), 'delete_webhook', { id: el.dataset.id }),
    revokeKey: el => confirmThen(T('Revoke this key?'), 'revoke_api_key', { id: el.dataset.id }),
    approveDraft: el => confirmThen(T('Send this email now?'), 'outbox_decide', { id: el.dataset.id, approve: true }, T('Sent')),
    rejectDraft: el => confirmThen(T('Reject this draft?'), 'outbox_decide', { id: el.dataset.id, approve: false })
  };

  /* ---------- forms ---------- */
  const values = form => {
    const out = {};
    [...form.elements].forEach(e => { if (e.name) out[e.name] = e.type === 'checkbox' ? e.checked : e.value; });
    return out;
  };
  const checked = sel => $$(sel + ' input:checked').map(e => e.value);
  const list = s => s.split(',').map(x => x.trim()).filter(Boolean);

  const SUBMIT = {
    addDomain: async (v, f) => { await api('add_domain', v); f.reset(); domain = v.domain.trim().toLowerCase(); done(); await loadDomains(); },
    createMailbox: async (v, f) => {
      const d = await api('create_mailbox', { ...v, domain });
      const host = shell.dataset.mailhost;
      const details = `${T('Email')}: ${d.email}\n${T('Password')}: ${v.password}\n${T('Webmail')}: ${shell.dataset.webmail}\nIMAP: ${host} 993 SSL\nSMTP: ${host} 587 STARTTLS`;
      const box = $('#created');
      box.innerHTML = `<div class="row between wrap"><b dir="ltr">✓ ${esc(d.email)} — ${esc(T('created'))}</b><div class="row wrap"><a class="btn primary" href="${esc(shell.dataset.webmail)}" target="_blank" rel="noopener">${esc(T('Open webmail login'))} ↗</a>${btn('passwordDrawer', T('Change password'), { email: d.email })}${btn('copy', T('Copy login details'), { text: details })}</div></div>`;
      box.hidden = false;
      f.reset();
      await loadMailboxes();
    },
    setPassword: async v => {
      if (v.password !== v.confirm) { toast(T('The two passwords are not the same.'), true); return; }
      await api('set_password', { email: drawerEmail(), password: v.password });
      closeDrawer(); done(T('Password updated'));
    },
    updateMailbox: async v => { await api('update_mailbox', { email: drawerEmail(), ...v }); done(); reload(); },
    createAppPassword: async (v, f) => {
      const d = await api('create_app_password', { email: drawerEmail(), label: v.label });
      f.reset();
      const box = $('#app-new');
      box.innerHTML = `<b>${esc(T('Copy this password now. It is not shown again.'))}</b><pre>${esc(d.password)}</pre>${btn('copy', T('Copy'), { text: d.password })}`;
      box.hidden = false;
      await loadAppPasswords(drawerEmail());
    },
    createAlias: async (v, f) => { await api('create_alias', { domain, local_part: v.local_part, targets: list(v.targets) }); f.reset(); done(); reload(); },
    saveAutoreply: async v => {
      const target = v.scope === 'domain' ? domain : v.mailbox;
      await api('save_autoreply', { ...v, target, work_days: checked('#ar-days').join(',') });
      done(); reload();
    },
    totpConfirm: async v => {
      const d = await api('totp_confirm', v);
      $('#totp-codes').textContent = d.backup_codes.join('\n');
      $('#totp-setup').hidden = true;
      $('#totp-done').hidden = false;
    },
    totpDisable: async v => { await api('totp_disable', v); location.reload(); },
    changeOwnPassword: async (v, f) => { await api('change_own_password', v); f.reset(); done(T('Password updated')); },
    dnsSave: async (v, f) => { await api('dns_save', { zone: domain, ...v }); f.reset(); done(); reload(); },
    saveSecurity: async v => { await api('save_security', v); done(); reload(); },
    sslUpload: async (v, f) => { await api('ssl_upload', v); f.reset(); done(); reload(); },
    addSpamRule: async (v, f) => { await api('add_antispam', v); f.reset(); done(); reload(); },
    addWebhook: async (v, f) => { await api('add_webhook', { ...v, events: checked('#hook-events') }); f.reset(); done(); reload(); },
    createKey: async (v, f) => {
      const d = await api('create_api_key', { ...v, scopes: checked('#key-scopes') });
      f.reset();
      const box = $('#new-key');
      box.innerHTML = `<b>${esc(T('Copy this key now. It is not shown again.'))}</b><pre>${esc(d.key)}</pre>${btn('copy', T('Copy'), { text: d.key })}`;
      box.hidden = false;
      reload();
    },
    addMigration: async (v, f) => { await api('add_migration', { ...v, port: v.security === 'starttls' ? 143 : 993 }); f.reset(); done(); reload(); },
    saveAdmin: async (v, f) => { await api('save_admin', { ...v, domains: list(v.domains) }); f.reset(); f.elements.id.value = 0; done(); reload(); },
    saveSettings: async (v, f) => { await api('save_settings', new FormData(f)); location.reload(); }
  };

  document.addEventListener('click', e => {
    const el = e.target.closest('[data-action]');
    if (el && CLICK[el.dataset.action]) Promise.resolve(CLICK[el.dataset.action](el)).catch(() => {});
  });

  document.addEventListener('submit', e => {
    const form = e.target.closest('form[data-form]');
    if (!form) return;
    e.preventDefault();
    const button = e.submitter;
    if (button) button.disabled = true;
    SUBMIT[form.dataset.form](values(form), form).catch(() => {}).finally(() => { if (button) button.disabled = false; });
  });

  document.addEventListener('input', e => {
    if (e.target.id === 'drawer-pass') {
      const v = e.target.value;
      const score = (v.length >= 10) + (v.length >= 14) + (/[a-z]/.test(v) && /[A-Z]/.test(v)) + (/\d/.test(v) && /[^A-Za-z0-9]/.test(v));
      $$('#drawer .meter i').forEach((bar, i) => bar.classList.toggle('on', i < score));
    }
  });

  $('#lang-select')?.addEventListener('change', e => { setCookie('pc_lang', e.target.value); location.reload(); });

  if (shell) {
    $('#ar-scope')?.addEventListener('change', e => { $('#ar-box').hidden = e.target.value !== 'mailbox'; });
    $('#ar-office')?.addEventListener('change', e => { $('#ar-hours').hidden = !e.target.checked; });
    $('#domain').addEventListener('change', e => {
      domain = e.target.value;
      store.set('pc_domain', domain);
      $$('[data-domain-suffix]').forEach(x => { x.textContent = '@' + domain; });
      $('#created').hidden = true;
      reload();
    });
    window.addEventListener('hashchange', show);
    loadDomains().catch(() => {}).finally(show);
  }
})();
