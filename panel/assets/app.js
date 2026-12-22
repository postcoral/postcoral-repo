'use strict';
(() => {
  const $ = (s, el = document) => el.querySelector(s);
  const $$ = (s, el = document) => [...el.querySelectorAll(s)];
  const DICT = JSON.parse($('#i18n')?.textContent || '{}');
  const T = s => DICT[s] || s;
  const CSRF = $('meta[name="csrf-token"]')?.content || '';
  const shell = $('.shell');
  const PAGE = shell?.dataset.page || '';
  const ROLE = shell?.dataset.role || '';
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const store = {
    get: k => { try { return localStorage.getItem(k); } catch { return null; } },
    set: (k, v) => { try { localStorage.setItem(k, v); } catch { /* private mode */ } }
  };
  const setCookie = (k, v) => { document.cookie = `${k}=${v};path=/;max-age=31536000;samesite=lax${location.protocol === 'https:' ? ';secure' : ''}`; };
  let domain = '';
  let domains = [];
  let verifyOpen = '';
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
    const url = '/api.php?' + new URLSearchParams({ action, ...query });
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
  const ICON = {
    mail: '<rect x="3" y="5" width="18" height="14" rx="2.5"/><path d="m3 8 9 6 9-6"/>',
    alias: '<path d="M4 7h11l-3-3M20 17H9l3 3"/><path d="M15 7a5 5 0 0 1 5 5M9 17a5 5 0 0 1-5-5"/>',
    disk: '<ellipse cx="12" cy="6" rx="8" ry="3"/><path d="M4 6v12c0 1.7 3.6 3 8 3s8-1.3 8-3V6M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3"/>',
    user: '<circle cx="12" cy="8" r="4"/><path d="M4.5 20.5c.6-4 3.7-6 7.5-6s6.9 2 7.5 6"/>',
    send: '<path d="m21 3-8 18-2-8-8-2z"/><path d="m11 13 4-4"/>',
    globe: '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18a14 14 0 0 1 0-18"/>',
    inbox: '<path d="M3 13l3-8h12l3 8v6H3z"/><path d="M3 13h5l1.5 3h5L16 13h5"/>',
    shield: '<path d="M12 3l7 3v5c0 4.5-3 8.5-7 10-4-1.5-7-5.5-7-10V6z"/><path d="m9 12 2 2 4-4"/>',
    filter: '<path d="M4 5h16l-6 7v6l-4 2v-8z"/>',
    key: '<circle cx="8" cy="15" r="4"/><path d="m11 12 9-9M16 7l3 3"/>',
    dns: '<rect x="4" y="4" width="16" height="7" rx="2"/><rect x="4" y="13" width="16" height="7" rx="2"/><path d="M8 7.5v.01M8 16.5v.01"/>',
    lock: '<rect x="5" y="11" width="14" height="10" rx="2.5"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
    ban: '<circle cx="12" cy="12" r="9"/><path d="m6 6 12 12"/>',
    pulse: '<path d="M3 12h4l3-7 4 14 3-7h4"/>',
    zap: '<path d="M13 3 5 13h6l-1 8 8-10h-6z"/>'
  };
  const svg = (name, size = 16) => `<svg class="ic" width="${size}" height="${size}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${ICON[name] || ''}</svg>`;
  const hue = text => [...String(text)].reduce((n, c) => (n * 31 + c.charCodeAt(0)) % 360, 7);
  const badge = text => `<span class="letter" style="--h:${hue(text)}">${esc(String(text).charAt(0).toUpperCase())}</span>`;
  const size = mb => (mb >= 1024 ? `${Math.round(mb / 102.4) / 10} GB` : `${mb} MB`);
  const empty = (id, html) => { const el = $(id); if (el) el.innerHTML = html || `<div class="card empty">${esc(T('Nothing here yet.'))}</div>`; };
  const total = (key, value) => $$(`[data-total="${key}"]`).forEach(e => { e.textContent = value; });

  async function loadDomains() {
    const data = await api('list_domains');
    domains = data.domains;
    const select = $('#domain');
    const saved = store.get('pc_domain');
    domain = domains.some(d => d.name === domain) ? domain : (domains.some(d => d.name === saved) ? saved : domains[0]?.name || '');
    select.innerHTML = domains.length ? domains.map(d => `<option ${d.name === domain ? 'selected' : ''}>${esc(d.name)}</option>`).join('') : '<option value="">—</option>';
    $$('[data-domain-suffix]').forEach(e => { e.textContent = '@' + domain; });
    $$('[data-domain-suffix-bare]').forEach(e => { e.textContent = domain; });
    const owners = $('#owner-select');
    if (owners && owners.options.length === 1) data.owners.forEach(o => owners.add(new Option(o.username, o.id)));
    applyMailboxGate();
    if (!$('#domain-cards')) return;
    total('domains', domains.length);
    total('mailboxes', domains.reduce((n, d) => n + Number(d.mailbox_count), 0));
    total('aliases', domains.reduce((n, d) => n + Number(d.alias_count), 0));
    empty('#domain-cards', domains.map(d => `<article class="card dcard" data-search="${esc(d.name + ' ' + (d.owner || ''))}">
      <header>${badge(d.name)}<div><h3 dir="ltr">${esc(d.name)}</h3>${d.suspended == 1 ? pill(T('Suspended'), 'bad') : pill(T('Active'), 'ok')} ${d.verified ? pill(T('DNS verified'), 'ok') : pill(T('DNS setup needed'), 'warn')} ${d.owner && ROLE !== 'user' ? `<span class="pill">${svg('user', 13)}${esc(d.owner)}</span>` : ''}</div></header>
      <div class="facts"><span>${svg('mail', 18)}<b>${d.mailbox_count}</b>${esc(T('Mailboxes'))}</span><span>${svg('alias', 18)}<b>${d.alias_count}</b>${esc(T('Aliases'))}</span><span>${svg('disk', 18)}<b dir="ltr">${size(Number(d.storage_mb))}</b>${esc(T('Storage'))}</span></div>
      <footer>${btn('openDomain', T('Mailboxes'), { domain: d.name, to: '/mailboxes' }, 'primary')}${btn('openDomain', 'DNS', { domain: d.name, to: '/dns' })}${!d.verified ? btn('openDomain', T('Deliverability'), { domain: d.name, to: '/deliverability' }) : ''}${btn('openDomain', d.verified ? T('Verified Domain') : T('Verify Domain'), { domain: d.name, to: '/verify' })}${d.can_delete ? btn('suspendDomain', d.manual_suspend == 1 ? T('Unsuspend') : T('Suspend'), { domain: d.name, suspend: d.manual_suspend == 1 ? '' : '1' }) : ''}${d.can_delete ? btn('deleteDomain', T('Delete'), { domain: d.name }, 'danger end') : ''}</footer></article>`).join(''));
  }

  const mailData = () => (domain ? api('list_mailboxes', undefined, { domain }) : Promise.resolve({ mailboxes: [], aliases: [] }));

  function applyMailboxGate() {
    const gate = $('#mailbox-gate'), card = $('#create-mailbox-card');
    if (!gate || !card) return;
    const d = domains.find(x => x.name === domain);
    const ok = !d || d.verified;
    gate.hidden = ok;
    card.hidden = !ok;
  }

  /** The connection settings block shown after creating a mailbox and for an existing one. */
  function connectionInfo(email, password) {
    const host = shell.dataset.mailhost;
    const pwRow = password ? `<div><span>${esc(T('Password'))}</span><code dir="ltr">${esc(password)}</code></div>` : `<div><span>${esc(T('Password'))}</span><span class="muted">${esc(T('Your mailbox password'))}</span></div>`;
    return `<div class="setup-list">
      <div><span>${esc(T('Username'))}</span><code dir="ltr">${esc(email)}</code></div>
      ${pwRow}
      <div><span>${esc(T('Incoming (IMAP)'))}</span><code dir="ltr">${esc(host)} · 993 SSL / 143 STARTTLS</code></div>
      <div><span>${esc(T('Outgoing (SMTP)'))}</span><code dir="ltr">${esc(host)} · 465 SSL / 587 STARTTLS</code></div>
    </div>
    <p class="muted">${esc(T('In Outlook, Gmail, Thunderbird or your phone, add a new email account by hand using these settings. Use the full email address as the username.'))}</p>`;
  }

  async function loadMailboxes() {
    const data = await mailData();
    applyMailboxGate();
    empty('#mailbox-cards', data.mailboxes.map(m => `<article class="card mcard" data-search="${esc(m.email + ' ' + (m.full_name || ''))}">
      ${badge(m.email)}
      <div class="who"><b dir="ltr">${esc(m.email)}</b><span class="muted">${esc(m.full_name || '—')}</span></div>
      <div class="tags">${m.active == 1 ? pill(T('Active'), 'ok') : pill(T('Disabled'), 'bad')} <span class="pill" dir="ltr">${svg('disk', 13)}${size(Number(m.quota_mb))}</span> ${m.app_only == 1 ? pill(T('App passwords only'), '') : ''} ${m.autoreply == 1 ? pill(T('Auto Reply'), 'warn') : ''}</div>
      <div class="acts">${btn('passwordDrawer', T('Password'), { email: m.email })}<a class="btn sm" href="${esc(shell.dataset.webmail)}" target="_blank" rel="noopener">${esc(T('Webmail'))} ↗</a>${btn('clientInfoDrawer', T('Email app settings'), { email: m.email })}${btn('mailboxDrawer', T('Manage'), { email: m.email, quota: m.quota_mb, name: m.full_name || '', active: m.active, apponly: m.app_only }, 'primary')}</div></article>`).join(''));
  }

  function toggleCatchAll() {
    const box = $('#alias-catch-all'), input = $('#alias-local-label input[name=local_part]');
    if (!box || !input) return;
    input.disabled = box.checked;
    input.required = !box.checked;
    input.closest('label').classList.toggle('dim', box.checked);
  }

  async function loadAliases() {
    const data = await mailData();
    rows('#aliases-body', data.aliases, a => { const whole = a.source.startsWith('@'); return `<tr><td><b dir="ltr">${whole ? '*' + esc(a.source) : esc(a.source)}</b>${whole ? `<br><span class="muted small">${T('Whole domain (catch-all)')}</span>` : ''}</td><td dir="ltr">${esc(a.destination.replace(/,/g, ', '))}</td><td class="actions">${btn('deleteAlias', T('Delete'), { id: a.id }, 'danger')}</td></tr>`; }, 3);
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
    rows('#dns-body', list, r => `<tr><td dir="ltr">${esc(r.name)}</td><td><b>${esc(r.type)}</b></td><td>${r.ttl}</td><td><code dir="ltr">${esc(r.type === 'TXT' ? unquoteTxt(r.content) : r.content)}</code></td><td class="actions">${r.type === 'SOA' ? '' : btn('dnsDelete', T('Delete'), { name: r.name, type: r.type }, 'danger')}</td></tr>`, 5);
  }

  async function loadIps() {
    const d = await api('list_ips');
    const ownerOpts = owner => d.owners.map(o => `<option value="${o.id}" ${Number(owner) === o.id ? 'selected' : ''}>${esc(o.username)}</option>`).join('');
    rows('#ips-body', d.ips, i => `<tr data-id="${i.id}">
        <td dir="ltr"><b>${esc(i.address)}</b></td>
        <td>IPv${i.version}</td>
        <td><select name="kind"><option value="shared" ${i.kind === 'shared' ? 'selected' : ''}>${esc(T('Shared'))}</option><option value="dedicated" ${i.kind === 'dedicated' ? 'selected' : ''}>${esc(T('Dedicated'))}</option></select></td>
        <td><select name="owner_id" ${i.kind === 'dedicated' ? '' : 'hidden'}>${ownerOpts(i.owner_id)}</select></td>
        <td><label class="check"><input type="checkbox" name="active" ${i.active == 1 ? 'checked' : ''}> ${esc(T('Active'))}</label></td>
        <td class="actions">${btn('saveIp', T('Save'), {}, 'primary')}${btn('deleteIp', T('Delete'), {}, 'danger')}</td>
      </tr>`, 6);
    $$('#ips-body select[name="kind"]').forEach(sel => sel.addEventListener('change', () => {
      sel.closest('tr').querySelector('select[name="owner_id"]').hidden = sel.value !== 'dedicated';
    }));
  }

  function mailRecords(sets, forDomain = domain, selector = (domains.find(x => x.name === forDomain)?.dkim_selector || 'mail')) {
    const find = (type, name, start) => sets.find(s => s.type === type && s.name === name && (!start || (s.records || []).some(r => r.content.includes(start))));
    return [
      ['MX', find('MX', forDomain + '.')],
      ['SPF', find('TXT', forDomain + '.', 'v=spf1')],
      ['DKIM', find('TXT', selector + '._domainkey.' + forDomain + '.')],
      ['DMARC', find('TXT', '_dmarc.' + forDomain + '.')]
    ];
  }
  // A TXT record longer than 255 bytes (a DKIM key, usually) is stored as
  // several quoted segments one after another, e.g. "AAAA" "BBBB" - that is
  // correct DNS zone syntax, and only means "the real value is AAAABBBB with
  // nothing in between". Stripping only the outer two quotes left the inner
  // quotes and the space between segments sitting in the middle of the key
  // itself (...AAAA" "BBBB...), which is exactly the corrupted value another
  // DNS host like Cloudflare would then reject when it was copied there. Pull
  // out every quoted segment and join them with nothing in between instead.
  const unquoteTxt = c => {
    if (!c) return '';
    const parts = c.match(/"(?:[^"\\]|\\.)*"/g);
    if (!parts) return c;
    return parts.map(p => p.slice(1, -1).replace(/\\"/g, '"')).join('');
  };
  const cssName = s => s.replace(/[^a-z0-9]/gi, '_');

  /* ---------- Verify Domain: one collapsed row per domain, DNS shown read-only to copy ---------- */
  // Opening a row only reads the DNS zone (fast, local). The MX/SPF/DKIM/DMARC
  // pass-or-fail check and the PTR/blacklist check are slower (real lookups
  // against the public internet), so they only run when "Verify Domain" is
  // pressed, not just from opening a row to look at the records.
  function renderVerifyList() {
    const list = $('#verify-list');
    if (!list) return;
    items('#verify-list', domains, d => {
      const open = verifyOpen === d.name;
      return `<div class="card verify-row" id="verify-row-${cssName(d.name)}">
        <div class="row between mid" data-action="toggleVerify" data-domain="${esc(d.name)}" style="cursor:pointer">
          <span dir="ltr"><b>${esc(d.name)}</b></span>
          <span class="row mid"><span class="verify-pill">${d.verified ? pill(T('Verified'), 'ok') : pill(T('Needs setup'), 'warn')}</span><span class="muted" style="width:1em;text-align:center">${open ? '\u2212' : '+'}</span></span>
        </div>
        ${open ? `<div id="verify-body-${cssName(d.name)}" class="stack" style="margin-top:10px"><p class="muted">${esc(T('Loading…'))}</p></div>` : ''}
      </div>`;
    });
    if (verifyOpen) loadVerifyBody(verifyOpen);
  }

  async function loadVerifyBody(name) {
    const box = document.getElementById('verify-body-' + cssName(name));
    if (!box) return;
    try {
      const dnsData = await api('dns_records', undefined, { zone: name });
      const recordsHTML = mailRecords(dnsData.rrsets || [], name).map(([label, set]) => {
        const current = set ? set.records.map(r => unquoteTxt(r.content)).join('\n') : '';
        return `<div><b>${label}</b> ${set ? pill(T('Published'), 'ok') : pill(T('Missing'), 'warn')}${set ? `<pre dir="ltr">${esc(set.name)}  ${esc(set.type)}\n${esc(current)}</pre>${btn('copy', T('Copy'), { text: current }, 'sm')}` : ''}</div>`;
      }).join('');
      const d = domains.find(x => x.name === name);
      box.innerHTML = `<p class="muted">${esc(T('Copy these into your DNS host (or use the DNS page if Postcoral hosts this domain\u2019s DNS). Once they are updated, press Verify Domain to check them.'))}</p>`
        + recordsHTML
        + `<div class="row wrap mid" style="margin-top:6px">${btn('repairDns', T('Repair DNS now'), { domain: name })}${btn('verifyDomain', d && d.verified ? T('Verified Domain') : T('Verify Domain'), { domain: name }, 'primary')}</div>`
        + `<div id="verify-result-${cssName(name)}" class="stack" style="margin-top:10px"></div>`;
    } catch (e) {
      box.innerHTML = `<p class="muted">${esc(T('Could not load this domain\u2019s records. Try again.'))}</p>`;
    }
  }

  async function loadGlobalDns() {
    const sel = $('#dkim-rotate-domain');
    if (!sel) return;
    sel.innerHTML = domains.length ? domains.map(x => `<option value="${esc(x.name)}">${esc(x.name)}</option>`).join('') : `<option value="">${esc(T('No domains yet'))}</option>`;
  }

  async function loadVerify() {
    const want = store.get('pc_verify_open');
    if (want) { verifyOpen = want; store.set('pc_verify_open', ''); }
    renderVerifyList();
  }

  /* ---------- domain DNS check and verification (shared by Domains and Deliverability) ---------- */
  function checksHTML(checks) {
    const kind = { pass: [T('Pass'), 'ok'], warn: [T('Check'), 'warn'], fail: [T('Fix'), 'bad'] };
    return checks.map(c => `<div><span><b>${esc(c.name)}</b>${c.found ? `<br><code dir="ltr">${esc(c.found)}</code>` : ''}${c.state !== 'pass' && c.fix ? `<br><span class="muted" dir="ltr">${esc(c.fix)}</span>` : ''}</span>${pill(...kind[c.state])}</div>`).join('');
  }
  function verifyBannerHTML(d, forDomain) {
    if (!d.ready) return `<p><b>${esc(T('Some records still need to be updated at your DNS host before you can verify this domain.'))}</b></p>`;
    if (d.verified) return `<p class="row wrap"><b>✓ ${esc(T('This domain is verified.'))}</b>${pill(T('Verified'), 'ok')}</p>`;
    return `<p class="row wrap"><b>✓ ${esc(T('MX, SPF, DKIM and DMARC all look correct.'))}</b>${btn('verifyDomain', T('Verify domain'), { domain: forDomain }, 'primary')}</p>`;
  }
  async function loadDeliverability() {
    if (!domain) return;
    $('#deliver-box').innerHTML = `<p class="muted">${esc(T('Checking…'))}</p>`;
    const d = await api('deliverability', undefined, { domain });
    $('#deliver-box').innerHTML = checksHTML(d.checks);
    const vb = $('#verify-box');
    if (vb) { vb.hidden = false; vb.innerHTML = verifyBannerHTML(d, domain); }
  }
  async function showDomainSetup(forDomain) {
    const box = $('#domain-setup');
    if (!box) return;
    box.hidden = false;
    box.innerHTML = `<p class="muted">${esc(T('Checking…'))}</p>`;
    const d = await api('deliverability', undefined, { domain: forDomain });
    box.innerHTML = `<h3 dir="ltr">${esc(T('DNS records for'))} ${esc(forDomain)}</h3>
      <div class="list">${checksHTML(d.checks.slice(0, 4))}</div>
      ${verifyBannerHTML(d, forDomain)}
      <p class="muted">${esc(T('If this domain\u2019s DNS is hosted elsewhere (for example Cloudflare), copy these records there, then press Verify domain. You can create mailboxes once it is verified.'))}</p>`;
  }

  async function loadDashboard() {
    const s = await api('stats');
    const set = (k, v) => $$(`[data-stat="${k}"]`).forEach(e => { e.textContent = v; });
    set('domains', s.domains); set('mailboxes', s.mailboxes); set('aliases', s.aliases);
    set('disk', s.disk_used + '%');
    $('#disk-bar').style.width = s.disk_used + '%';
    if (s.plan) {
      $('#plan-card').hidden = false;
      $('#plan-name').textContent = s.plan.name;
      $('#plan-usage').innerHTML = usageBars(s.plan.limits, s.plan.used, s.plan.role);
    }
    set('ssl', s.ssl_days === null ? T('SSL certificate: not found yet') : `${T('SSL certificate days left:')} ${s.ssl_days}`);
    const services = Object.entries(s.services);
    items('#dash-services', services, ([n, st]) => `<div><b>${esc(n)}</b>${st === 'active' ? pill(T('Running'), 'ok') : pill(st, 'bad')}</div>`);
    items('#dash-logs', s.logs, l => `<div><span><b>${esc(l.action.replace(/_/g, ' '))}</b> <span class="muted" dir="ltr">${esc(l.target)}</span></span><span class="muted">${when(l.created_at)}</span></div>`);
    const sets = await dnsRecords();
    items('#dash-dns', mailRecords(sets), ([label, set2]) => `<div><b>${label}</b>${set2 ? pill(T('Published'), 'ok') : pill(T('Missing'), 'warn')}</div>`);
  }

  const SERVICES = {
    postfix: ['Postfix', 'Sends and receives email (SMTP)', 'send', '#E4573D'],
    dovecot: ['Dovecot', 'Stores mail and serves mail apps (IMAP)', 'inbox', '#2563EB'],
    sogo: ['SOGo', 'Webmail, calendar and contacts', 'mail', '#16A34A'],
    rspamd: ['Rspamd', 'Spam filter and hourly sending limit', 'filter', '#EA580C'],
    opendkim: ['OpenDKIM', 'Signs outgoing email (DKIM)', 'key', '#CA8A04'],
    pdns: ['PowerDNS', 'DNS server for your zones', 'dns', '#0891B2'],
    postgresql: ['PostgreSQL', 'Database', 'disk', '#4F46E5'],
    nginx: ['Nginx', 'Web server for the panel and webmail', 'globe', '#059669'],
    fail2ban: ['Fail2Ban', 'Blocks password guessing', 'ban', '#DC2626'],
    'redis-server': ['Redis', 'Fast memory store for the spam filter', 'zap', '#BE123C'],
    memcached: ['Memcached', 'Session cache for webmail', 'zap', '#7C3AED'],
    postsrsd: ['PostSRSd', 'Rewrites forwarded mail so it passes SPF', 'send', '#0D9488']
  };

  async function loadServices() {
    const s = await api('stats');
    const list = Object.entries(s.services);
    const running = list.filter(([, st]) => st === 'active').length;
    const all = list.length && running === list.length;
    $('#svc-count').textContent = `${running}/${list.length}`;
    $('#svc-ring').style.setProperty('--p', list.length ? running / list.length * 100 : 0);
    $('#svc-summary').classList.toggle('warn', !all);
    $('#svc-title').textContent = all ? T('All services are running') : T('Some services need attention');
    $('#svc-note').textContent = all ? T('Your mail server is healthy.') : T('Press Restart on the red card. If it stays red, open the server log.');
    empty('#services-grid', list.map(([n, st]) => {
      const [name, what, icon, color] = SERVICES[n] || [n, '', 'pulse', '#475569'];
      const ok = st === 'active';
      return `<article class="card scard ${ok ? '' : 'down'}" style="--c:${color}"><header><span class="scard-ic">${svg(icon, 22)}</span><div><h3>${esc(name)}</h3><span class="state"><i></i>${esc(ok ? T('Running') : st)}</span></div></header><p class="muted">${esc(T(what))}</p>${btn('restartService', T('Restart'), { service: n }, ok ? '' : 'primary')}</article>`;
    }).join(''));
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
  const loadBackups = async () => {
    rows('#backups-body', (await api('list_backups')).backups, b => `<tr><td><code>${esc(b.name)}</code></td><td>${esc(b.size)}</td><td>${esc(b.date)}</td><td class="actions"><a class="btn sm" href="/api.php?action=download_backup&file=${encodeURIComponent(b.name)}">${esc(T('Download'))}</a>${btn('restore', T('Restore'), { file: b.name }, 'danger')}</td></tr>`, 4);
    const ub = await api('list_user_backups');
    const sel = $('#user-backup-select');
    if (sel) sel.innerHTML = ub.accounts.map(a => `<option>${esc(a)}</option>`).join('') || `<option value="">${esc(T('No accounts yet'))}</option>`;
    rows('#user-backups-body', ub.backups, b => `<tr><td dir="ltr">${esc(b.username)}</td><td><code>${esc(b.name)}</code></td><td>${esc(b.size)}</td><td>${esc(b.date)}</td><td class="actions"><a class="btn sm" href="/api.php?action=download_user_backup&file=${encodeURIComponent(b.name)}">${esc(T('Download'))}</a>${btn('restoreUser', T('Restore'), { file: b.name }, 'danger')}</td></tr>`, 5);
  };

  const LIMIT_NAMES = { max_users: 'User accounts', max_domains: 'Domains', max_mailboxes: 'Mailboxes', max_aliases: 'Aliases', storage_mb: 'Storage', send_per_day: 'Sent today' };
  const ROLE_NAMES = { superadmin: 'Administrator', reseller: 'Reseller', user: 'User' };
  function usageBars(limits, used, role) {
    return Object.keys(LIMIT_NAMES).filter(k => k !== 'max_users' || role === 'reseller').map(k => {
      const max = limits[k];
      const have = Number(used[k]);
      const show = v => (k === 'storage_mb' ? size(Number(v)) : v);
      const pct = max === null ? 0 : (Number(max) ? Math.min(100, have / Number(max) * 100) : 100);
      return `<div class="usage"><span>${esc(T(LIMIT_NAMES[k]))}</span><b dir="ltr">${show(have)} / ${max === null ? '∞' : show(max)}</b><div class="bar ${pct >= 90 ? 'full-bar' : ''}"><i style="width:${pct}%"></i></div></div>`;
    }).join('');
  }

  let accounts = { accounts: [], domains: [], packages: [] };
  function accountFields() {
    const f = $('#account-form');
    const role = f.elements.role.value;
    const parent = $('#account-parent');
    if (parent) $('#account-parent-label').hidden = role !== 'user';
    $('#account-package-label').hidden = role === 'superadmin';
    $('#account-domains-box').hidden = role === 'superadmin';
    const owner = role === 'user' ? (parent ? Number(parent.value) : accounts.me) : 0;
    const fits = accounts.packages.filter(p => p.kind === role && (ROLE === 'reseller' || p.owner_id === null || Number(p.owner_id) === owner));
    const select = $('#account-package');
    const keep = select.value;
    select.innerHTML = (ROLE === 'superadmin' ? `<option value="0">${esc(T('No package'))}</option>` : '') + fits.map(p => `<option value="${p.id}">${esc(p.name)}</option>`).join('');
    if ([...select.options].some(o => o.value === keep)) select.value = keep;
  }

  function accountDomains(chosen) {
    $('#account-domains').innerHTML = accounts.domains.length
      ? accounts.domains.map(d => `<label class="chip"><input type="checkbox" value="${esc(d)}" ${chosen.includes(d) ? 'checked' : ''}><span dir="ltr">${esc(d)}</span></label>`).join('')
      : `<span class="muted">${esc(T('No domains yet. The account can add its own, if the package allows it.'))}</span>`;
  }

  async function loadAccounts() {
    accounts = await api('accounts');
    const list = accounts.accounts;
    total('reseller', list.filter(a => a.role === 'reseller').length);
    total('user', list.filter(a => a.role === 'user').length);
    const parent = $('#account-parent');
    if (parent) parent.innerHTML = `<option value="0">${esc(T('Nobody (direct user)'))}</option>` + list.filter(a => a.role === 'reseller').map(a => `<option value="${a.id}">${esc(a.username)}</option>`).join('');
    accountDomains([]);
    accountFields();
    empty('#account-cards', list.map(a => `<article class="card mcard acard" data-search="${esc(a.username + ' ' + a.email + ' ' + a.domains.join(' '))}">
      ${badge(a.username)}
      <div class="who"><b dir="ltr">${esc(a.username)}</b><span class="muted" dir="ltr">${esc(a.email)}</span></div>
      <div class="tags"><span class="pill role-${a.role}">${esc(T(ROLE_NAMES[a.role]))}</span> ${a.active == 1 ? '' : pill(T('Suspended'), 'bad')} ${a.package ? `<span class="pill">${esc(a.package)}</span>` : ''} ${a.parent && ROLE === 'superadmin' ? `<span class="pill">${svg('user', 13)}${esc(a.parent)}</span>` : ''} ${a.totp == 1 ? pill('2FA', 'ok') : ''}</div>
      <div class="acts">${btn('editAccount', T('Edit'), { id: a.id }, 'primary')}${a.totp == 1 ? btn('resetAccount2fa', T('Reset 2FA'), { id: a.id }) : ''}${a.id == accounts.me ? '' : btn('deleteAccount', T('Delete'), { id: a.id }, 'danger')}</div>
      ${a.used ? `<div class="usage-grid full">${usageBars(a.limits, a.used, a.role)}</div>` : ''}
      ${a.domains.length ? `<div class="full muted" dir="ltr">${esc(a.domains.join(' · '))}</div>` : ''}</article>`).join(''));
  }

  let packages = [];
  function packageFields() { $('#package-users-label').hidden = $('#package-form').elements.kind.value !== 'reseller'; }
  async function loadPackages() {
    packages = (await api('packages')).packages;
    packageFields();
    const show = (k, v) => (v === null ? '∞' : (k === 'storage_mb' ? size(Number(v)) : v));
    empty('#package-cards', packages.map(p => `<article class="card pcard ${p.kind}"><header><h3>${esc(p.name)}</h3><span class="pill role-${p.kind === 'reseller' ? 'reseller' : 'user'}">${esc(T(p.kind === 'reseller' ? 'Reseller' : 'User'))}</span></header>
      <ul>${['max_users', 'max_domains', 'max_mailboxes', 'max_aliases', 'storage_mb', 'send_per_day'].filter(k => k !== 'max_users' || p.kind === 'reseller').map(k => `<li><span>${esc(T(k === 'send_per_day' ? 'Emails per day' : LIMIT_NAMES[k]))}</span><b dir="ltr">${show(k, p[k])}</b></li>`).join('')}</ul>
      <div class="muted">${esc(T('Accounts using it:'))} ${p.accounts}${p.owner ? ` · ${esc(p.owner)}` : ''}</div>
      <footer>${btn('editPackage', T('Edit'), { id: p.id }, 'primary')}${btn('deletePackage', T('Delete'), { id: p.id }, 'danger')}</footer></article>`).join(''));
  }

  async function loadAutomation() {
    const d = await api('automation');
    $$('[data-platform-count]').forEach(e => {
      const n = d.webhooks.filter(w => w.platform === e.dataset.platformCount).length;
      e.textContent = n ? `${T('Connected')} (${n})` : T('Not connected');
      e.classList.toggle('ok', n > 0);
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
    dns: loadDns, verify: loadVerify, ips: loadIps, security: loadSecurity, ssl: loadSsl, antispam: loadSpam, fail2ban: loadF2b,
    automation: loadAutomation, migration: loadMigration, queue: loadQueue, services: loadServices, backups: loadBackups,
    accounts: loadAccounts, packages: loadPackages, deliverability: loadDeliverability, global_dns: loadGlobalDns
  };
  const reload = () => LOADERS[PAGE]?.().catch(() => {});

  /* ---------- side drawer ---------- */
  function drawer(title, email, html) {
    const el = $('#drawer');
    el.innerHTML = `<div class="row between"><h3>${esc(title)}</h3>${btn('closeDrawer', '✕')}</div><div class="muted" dir="ltr">${esc(email)}</div>${html}`;
    el.dataset.email = email;
    el.hidden = false;
  }
  function closeDrawer() { const el = $('#drawer'); if (el) { el.hidden = true; el.innerHTML = ''; } }

  function clientInfoDrawer(email) {
    drawer(T('Email app settings'), email, connectionInfo(email, ''));
  }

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
  function backupStatus(text) {
    const box = $('#backup-status');
    if (!box) return;
    box.hidden = !text;
    const t = $('#backup-status-text');
    if (t) t.textContent = text || '';
  }
  function sslStatus(text) {
    const box = $('#ssl-status');
    if (!box) return;
    box.hidden = !text;
    const t = $('#ssl-status-text');
    if (t) t.textContent = text || '';
  }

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
    clientInfoDrawer: el => clientInfoDrawer(el.dataset.email),
    mailboxDrawer: el => mailboxDrawer(el.dataset),
    copy: el => { navigator.clipboard?.writeText(el.dataset.text); done(T('Copied')); },
    totpStart: async el => {
      const d = await api('totp_start', {});
      el.hidden = true;
      $('#totp-qr').innerHTML = d.qr;
      $('#totp-secret').textContent = d.secret;
      $('#totp-setup').hidden = false;
    },
    deleteDomain: el => confirmThen(`${T('Delete this domain, its mailboxes and all their mail?')} ${el.dataset.domain}`, 'delete_domain', { domain: el.dataset.domain }),
    suspendDomain: el => {
      const suspending = !!el.dataset.suspend;
      const go = async () => { await api('suspend_domain', { domain: el.dataset.domain, suspend: el.dataset.suspend }); done(); reload(); };
      if (suspending) confirmThen(`${T('Suspend this domain? Its mailboxes will stop sending and signing in.')} ${el.dataset.domain}`, 'suspend_domain', { domain: el.dataset.domain, suspend: el.dataset.suspend });
      else go();
    },
    openDomain: el => {
      store.set('pc_domain', el.dataset.domain);
      if (el.dataset.to === '/verify') store.set('pc_verify_open', el.dataset.domain);
      location.href = el.dataset.to;
    },
    toggleVerify: el => { verifyOpen = verifyOpen === el.dataset.domain ? '' : el.dataset.domain; renderVerifyList(); },
    repairDns: async el => {
      el.disabled = true;
      try {
        await api('repair_dns', { domain: el.dataset.domain });
        done(T('DNS records repaired.'));
        await loadVerifyBody(el.dataset.domain);
      } finally { el.disabled = false; }
    },
    deleteAlias: el => confirmThen(T('Delete this alias?'), 'delete_alias', { id: el.dataset.id }),
    deleteMailbox: () => { const email = drawerEmail(); if (window.confirm(`${T('Delete this mailbox and all its mail?')} ${email}`)) api('delete_mailbox', { email }).then(() => { closeDrawer(); const c = $('#created'); if (c) c.hidden = true; done(); reload(); }); },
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
    rotateDkimFor: () => {
      const sel = $('#dkim-rotate-domain');
      if (!sel || !sel.value) return;
      confirmThen(`${T('Create a new DKIM key? The old one stops working.')} ${sel.value}`, 'rotate_dkim', { domain: sel.value });
    },
    saveIp: async el => {
      const tr = el.closest('tr');
      await api('save_ip', {
        id: tr.dataset.id,
        kind: tr.querySelector('select[name="kind"]').value,
        owner_id: tr.querySelector('select[name="owner_id"]').value,
        active: tr.querySelector('input[name="active"]').checked ? '1' : '',
      });
      done(); loadIps();
    },
    deleteIp: el => confirmThen(T('Delete this IP address?'), 'delete_ip', { id: el.closest('tr').dataset.id }),
    detectIpv6: async () => {
      const r = await api('detect_ipv6');
      done(r.found ? T('IPv6 address added') + ': ' + r.address : T('No IPv6 address found on this server.'));
      loadIps();
    },
    checkDelivery: async el => { el.disabled = true; try { await loadDeliverability(); } finally { el.disabled = false; } },
    verifyDomain: async el => {
      el.disabled = true;
      try {
        const r = await api('verify_domain', { domain: el.dataset.domain });
        const idx = domains.findIndex(x => x.name === el.dataset.domain);
        if (idx >= 0) domains[idx].verified = r.verified;
        applyMailboxGate();
        if (r.ready) done(T('Domain verified — you can now create mailboxes.'));
        else if (r.verified) toast(T('Still verified from before, but a record looks wrong now — you may want to fix it.'), true);
        else toast(T('Not yet — fix the records marked Fix, then try again.'), true);
        if ($('#deliver-box')) await loadDeliverability();
        if ($('#domain-setup') && !$('#domain-setup').hidden) await showDomainSetup(el.dataset.domain);
        const resultBox = document.getElementById('verify-result-' + cssName(el.dataset.domain));
        if (resultBox) {
          // Update just this row's status and the result area in place, without
          // re-fetching the records we already have on screen.
          resultBox.innerHTML = checksHTML(r.checks.slice(0, 4)) + verifyBannerHTML(r, el.dataset.domain);
          const pillHost = document.querySelector(`#verify-row-${cssName(el.dataset.domain)} .verify-pill`);
          if (pillHost) pillHost.innerHTML = r.verified ? pill(T('Verified'), 'ok') : pill(T('Needs setup'), 'warn');
          el.textContent = r.verified ? T('Verified Domain') : T('Verify Domain');
        } else if ($('#verify-list')) {
          verifyOpen = el.dataset.domain; renderVerifyList();
        }
        if ($('#domain-cards')) await loadDomains();
      } finally { el.disabled = false; }
    },
    issueSsl: async el => {
      el.disabled = true;
      sslStatus(T('Requesting certificates — this can take a few minutes if DNS just changed. Don\u2019t close this page.'));
      try {
        const d = await api('ssl_issue', {});
        sslStatus('');
        const warn = d.log && d.log.split('\n').find(l => l.includes('WARNING'));
        done(warn ? warn.replace(/^WARNING:\s*/, '') : T('Certificates are up to date.'));
        reload();
      }
      catch (e) { sslStatus(''); throw e; }
      finally { el.disabled = false; }
    },
    deleteSpamRule: el => confirmThen(T('Delete this rule?'), 'delete_antispam', { id: el.dataset.id }),
    unban: el => confirmThen(`${T('Unban this IP?')} ${el.dataset.ip}`, 'f2b_unban', { jail: el.dataset.jail, ip: el.dataset.ip }),
    unlockIp: async el => { await api('unlock_ip', { ip: el.dataset.ip }); done(); reload(); },
    flushQueue: async () => { await api('queue_flush', {}); done(); reload(); },
    deleteQueued: el => confirmThen(T('Delete this waiting email?'), 'queue_delete', { queue_id: el.dataset.id }),
    restartService: el => confirmThen(`${T('Restart this service?')} ${el.dataset.service}`, 'restart_service', { service: el.dataset.service }),
    runBackup: async el => {
      el.disabled = true; backupStatus(T('Backing up the full system — this can take a few minutes. Don\u2019t close this page.'));
      try { await api('run_backup', {}); backupStatus(''); done(T('Backup finished')); reload(); }
      catch (e) { backupStatus(''); throw e; } finally { el.disabled = false; }
    },
    restore: async el => {
      if (!window.confirm(`${T('Restore replaces current mail and settings. Continue?')} ${el.dataset.file}`)) return;
      backupStatus(T('Restoring the full system — this can take a few minutes. Don\u2019t close this page.'));
      try { await api('run_restore', { file: el.dataset.file }); backupStatus(''); done(T('Restore finished')); reload(); }
      catch (e) { backupStatus(''); throw e; }
    },
    restoreUser: async el => {
      if (!window.confirm(`${T('Restore replaces this account\u2019s current domains and mail. Continue?')} ${el.dataset.file}`)) return;
      backupStatus(T('Restoring this account — this can take a moment. Don\u2019t close this page.'));
      try { await api('run_user_restore', { file: el.dataset.file }); backupStatus(''); done(T('Restore finished')); reload(); }
      catch (e) { backupStatus(''); throw e; }
    },
    editAccount: el => {
      const a = accounts.accounts.find(x => String(x.id) === el.dataset.id);
      if (!a) return;
      const f = $('#account-form');
      f.elements.id.value = a.id;
      f.username.value = a.username; f.email.value = a.email; f.elements.role.value = a.role; f.password.value = '';
      f.active.checked = a.active == 1;
      const parent = $('#account-parent');
      if (parent) parent.value = a.parent_id || 0;
      accountFields();
      $('#account-package').value = a.package_id || 0;
      accountDomains(a.domains);
      $('#account-form-title').textContent = `${T('Change account')}: ${a.username}`;
      f.scrollIntoView({ behavior: 'smooth' });
    },
    newAccount: () => { const f = $('#account-form'); f.reset(); f.elements.id.value = 0; $('#account-form-title').textContent = T('Create account'); accountDomains([]); accountFields(); },
    resetAccount2fa: el => confirmThen(T('Turn off 2FA for this account?'), 'reset_account_2fa', { id: el.dataset.id }),
    deleteAccount: el => confirmThen(T('Delete this account? Its domains and mail stay on the server.'), 'delete_account', { id: el.dataset.id }),
    editPackage: el => {
      const p = packages.find(x => String(x.id) === el.dataset.id);
      if (!p) return;
      const f = $('#package-form');
      f.elements.id.value = p.id;
      f.elements.name.value = p.name; f.elements.kind.value = p.kind;
      ['max_users', 'max_domains', 'max_mailboxes', 'max_aliases', 'storage_mb', 'send_per_day'].forEach(k => { f.elements[k].value = p[k] ?? ''; });
      packageFields();
      $('#package-form-title').textContent = `${T('Change package')}: ${p.name}`;
      f.scrollIntoView({ behavior: 'smooth' });
    },
    newPackage: () => { const f = $('#package-form'); f.reset(); f.elements.id.value = 0; $('#package-form-title').textContent = T('Create package'); packageFields(); },
    deletePackage: el => confirmThen(T('Delete this package?'), 'delete_package', { id: el.dataset.id }),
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
    addDomain: async (v, f) => { await api('add_domain', v); f.reset(); domain = v.domain.trim().toLowerCase(); store.set('pc_domain', domain); done(); await loadDomains(); await showDomainSetup(domain); },
    createMailbox: async (v, f) => {
      const d = await api('create_mailbox', { ...v, domain });
      const host = shell.dataset.mailhost;
      const details = `${T('Email')}: ${d.email}\n${T('Password')}: ${v.password}\n${T('Webmail')}: ${shell.dataset.webmail}\nIMAP: ${host} 993 SSL\nSMTP: ${host} 587 STARTTLS`;
      const box = $('#created');
      box.innerHTML = `<div class="row between wrap"><b dir="ltr">✓ ${esc(d.email)} — ${esc(T('created'))}</b><div class="row wrap"><a class="btn primary" href="${esc(shell.dataset.webmail)}" target="_blank" rel="noopener">${esc(T('Open webmail login'))} ↗</a>${btn('passwordDrawer', T('Change password'), { email: d.email })}${btn('copy', T('Copy login details'), { text: details })}</div></div>
      <h3>${esc(T('Use this email in Outlook, Gmail or your phone'))}</h3>${connectionInfo(d.email, v.password)}`;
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
    createAlias: async (v, f) => { await api('create_alias', { domain, local_part: v.local_part, targets: list(v.targets), catch_all: !!v.catch_all }); f.reset(); toggleCatchAll(); done(); reload(); },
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
    addIp: async (v, f) => { await api('add_ip', v); f.reset(); done(); reload(); },
    runUserBackup: async (v, f) => {
      backupStatus(T('Backing up this account — this can take a moment. Don\u2019t close this page.'));
      try { await api('run_user_backup', v); backupStatus(''); done(T('Backup finished')); reload(); }
      catch (e) { backupStatus(''); throw e; }
    },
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
    saveAccount: async v => { await api('save_account', { ...v, domains: v.role === 'superadmin' ? [] : checked('#account-domains') }); done(); CLICK.newAccount(); reload(); },
    savePackage: async v => { await api('save_package', v); done(); CLICK.newPackage(); reload(); },
    saveSettings: async (v, f) => { await api('save_settings', new FormData(f)); location.reload(); },
    saveDns: async v => { const r = await api('save_dns', v); done(T('Saved, {n} domains repaired').replace('{n}', r.repaired)); }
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

  document.addEventListener('input', e => {
    const box = e.target.dataset?.filter;
    if (!box) return;
    const needle = e.target.value.trim().toLowerCase();
    $$(`${box} [data-search]`).forEach(card => { card.hidden = !card.dataset.search.toLowerCase().includes(needle); });
  });

  if (shell) {
    // Old bookmarks such as /index.php#domains go to the new page
    const old = location.hash.slice(1);
    if (PAGE === 'dashboard' && /^[a-z0-9]+$/.test(old) && old !== 'dashboard') {
      location.replace('/' + (old === 'admins' ? 'accounts' : old));
      return;
    }
    $('#ar-scope')?.addEventListener('change', e => { $('#ar-box').hidden = e.target.value !== 'mailbox'; });
    $('#ar-office')?.addEventListener('change', e => { $('#ar-hours').hidden = !e.target.checked; });
    $('#alias-catch-all')?.addEventListener('change', toggleCatchAll);
    $('#backup-keep')?.addEventListener('change', async e => { await api('save_backup_keep', { backup_keep: e.target.value }); toast(T('Saved.')); });
    $('#account-role')?.addEventListener('change', accountFields);
    $('#account-parent')?.addEventListener('change', accountFields);
    $('#package-kind')?.addEventListener('change', packageFields);
    $('#domain').addEventListener('change', e => {
      domain = e.target.value;
      store.set('pc_domain', domain);
      $$('[data-domain-suffix]').forEach(x => { x.textContent = '@' + domain; });
      $$('[data-domain-suffix-bare]').forEach(x => { x.textContent = domain; });
      const created = $('#created');
      if (created) created.hidden = true;
      if (PAGE !== 'domains') reload();
    });
    // The domain list is needed by the top bar on every page
    loadDomains().catch(() => {}).finally(() => { if (PAGE !== 'domains') reload(); });
  }
})();
