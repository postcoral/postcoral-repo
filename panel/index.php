<?php
require_once __DIR__ . '/auth.php';
$user    = require_web_auth();
$isSuper = ($user['role'] === 'superadmin');
$brand   = get_branding();
?>
<!DOCTYPE html>
<html lang="en" class="dark">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= htmlspecialchars($brand['app_name']) ?> — Unified Mail Control Panel</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
  <meta name="csrf-token" content="<?= htmlspecialchars(csrf_token()) ?>" />
  <style>
    :root {
      --accent: <?= htmlspecialchars($brand['accent_color']) ?>;
      --bg-page: #111214;
      --bg-card: #181A1D;
      --bg-card-hover: #1E2126;
      --bg-header: #141619;
      --border: #26292E;
      --text-main: #F1F5F9;
      --text-muted: #8B93A1;
    }
    html.light-theme {
      --bg-page: #F4F6F9;
      --bg-card: #FFFFFF;
      --bg-card-hover: #F8FAFC;
      --bg-header: #FFFFFF;
      --border: #E2E8F0;
      --text-main: #0F172A;
      --text-muted: #64748B;
    }
    body {
      font-family: 'Inter', system-ui, -apple-system, sans-serif;
      background-color: var(--bg-page);
      color: var(--text-main);
      transition: background-color 0.2s, color 0.2s;
    }
    .font-mono { font-family: 'JetBrains Mono', monospace; }
    .pc-card {
      background-color: var(--bg-card);
      border: 1px solid var(--border);
    }
    .pc-tile {
      background-color: var(--bg-card);
      border: 1px solid var(--border);
      transition: all 0.16s ease;
    }
    .pc-tile:hover {
      background-color: var(--bg-card-hover);
      border-color: var(--accent);
      box-shadow: 0 0 0 1px color-mix(in srgb, var(--accent) 40%, transparent), 0 10px 24px -10px rgba(0,0,0,0.45);
      transform: translateY(-1px);
    }
    .btn-accent {
      background-color: var(--accent);
      color: #052E16;
      font-weight: 600;
    }
    .btn-accent:hover { filter: brightness(0.92); }
    .nav-pill.active {
      background-color: var(--accent);
      color: #052E16;
      font-weight: 600;
    }
    .pc-input {
      background-color: var(--bg-page);
      border: 1px solid var(--border);
      color: var(--text-main);
    }
    .pc-input:focus {
      outline: none;
      border-color: var(--accent);
    }
  </style>
</head>
<body class="min-h-screen flex flex-col antialiased">

  <!-- Top Navigation Bar -->
  <header style="background: var(--bg-header); border-bottom: 1px solid var(--border);" class="sticky top-0 z-30">
    <div class="max-w-[1440px] mx-auto px-4 sm:px-6 h-16 flex items-center justify-between gap-3">
      <div class="flex items-center gap-4 min-w-0">
        <!-- Dynamic Brand Logo + Name -->
        <button onclick="showView('dashboard')" class="flex items-center gap-2.5 shrink-0 cursor-pointer">
          <span id="hdr-logo-wrap"><?= render_brand_logo_html($brand, 'w-9 h-9') ?></span>
          <span id="hdr-app-name" class="font-bold text-base tracking-tight"><?= htmlspecialchars($brand['app_name']) ?></span>
        </button>

        <!-- Active Domain Pill -->
        <div class="hidden sm:flex items-center gap-2 px-3 py-1.5 rounded-lg border" style="background: var(--bg-page); border-color: var(--border);">
          <span class="w-2 h-2 rounded-full" style="background: var(--accent);"></span>
          <select id="active-domain" onchange="onDomainChange()" class="bg-transparent text-xs font-semibold focus:outline-none cursor-pointer pr-1"></select>
        </div>

        <!-- Horizontal Nav Pills -->
        <nav class="hidden lg:flex items-center gap-1 text-xs font-medium ml-2">
          <button data-nav="dashboard" onclick="showView('dashboard')" class="nav-pill active px-3 py-1.5 rounded-lg transition">Dashboard</button>
          <button data-nav="mailboxes" onclick="showView('mailboxes')" class="nav-pill px-3 py-1.5 rounded-lg hover:bg-white/5 transition">Mailboxes</button>
          <button data-nav="aliases"   onclick="showView('aliases')"   class="nav-pill px-3 py-1.5 rounded-lg hover:bg-white/5 transition">Aliases</button>
          <button data-nav="dns"       onclick="showView('dns')"       class="nav-pill px-3 py-1.5 rounded-lg hover:bg-white/5 transition">PowerDNS</button>
          <button data-nav="ssl"       onclick="showView('ssl')"       class="nav-pill px-3 py-1.5 rounded-lg hover:bg-white/5 transition">SSL &amp; Auth</button>
          <?php if ($isSuper): ?>
          <button data-nav="backups"   onclick="showView('backups')"   class="nav-pill px-3 py-1.5 rounded-lg hover:bg-white/5 transition">Backups</button>
          <button data-nav="branding"  onclick="showView('branding')"  class="nav-pill px-3 py-1.5 rounded-lg hover:bg-white/5 transition">Branding</button>
          <button data-nav="admins"    onclick="showView('admins')"    class="nav-pill px-3 py-1.5 rounded-lg hover:bg-white/5 transition">Admins</button>
          <?php endif; ?>
        </nav>
      </div>

      <!-- Right Controls: Navigation Filter + Theme Toggle + User -->
      <div class="flex items-center gap-2.5 shrink-0">
        <div class="hidden md:flex items-center px-3 py-1.5 rounded-lg border text-xs gap-2" style="background: var(--bg-page); border-color: var(--border);">
          <svg class="w-3.5 h-3.5 opacity-60" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
          <input id="nav-filter" oninput="filterTiles()" placeholder="Navigation Filter" class="bg-transparent w-32 focus:outline-none text-xs" />
        </div>

        <button onclick="toggleTheme()" title="Toggle Light / Dark Mode" class="p-2 rounded-lg border hover:opacity-80 transition" style="background: var(--bg-page); border-color: var(--border);">
          <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41m11.32 11.32l1.41 1.41M2 12h2m16 0h2M4.93 19.07l1.41-1.41m11.32-11.32l1.41-1.41"/></svg>
        </button>

        <div class="flex items-center gap-2 pl-2 pr-3 py-1 rounded-lg border" style="background: var(--bg-page); border-color: var(--border);">
          <span class="w-6 h-6 rounded-md flex items-center justify-center text-xs font-bold" style="background: var(--accent); color: #052E16;">
            <?= strtoupper(substr($user['username'], 0, 1)) ?>
          </span>
          <div class="leading-tight hidden sm:block">
            <div class="text-xs font-semibold"><?= htmlspecialchars($user['username']) ?></div>
            <div class="text-[10px] opacity-60"><?= $isSuper ? 'SuperAdmin' : 'Domain Admin' ?></div>
          </div>
          <a href="/logout.php" class="text-[11px] text-rose-400 hover:text-rose-300 font-semibold ml-1">Exit</a>
        </div>
      </div>
    </div>
  </header>

  <div id="toast" class="hidden fixed bottom-5 right-5 z-50 px-4 py-3 rounded-xl shadow-2xl text-xs font-semibold"></div>

  <main class="flex-1 max-w-[1440px] w-full mx-auto px-4 sm:px-6 py-6 space-y-6">

    <!-- ==========================================================
         VIEW 1: DASHBOARD (4-Card Telemetry Strip + 3x5 Grid)
         ========================================================== -->
    <section id="view-dashboard" class="view-pane space-y-7">

      <!-- 4-Column Telemetry Strip -->
      <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
        <div class="pc-card rounded-xl p-4 flex flex-col justify-between gap-2.5">
          <div class="flex items-center justify-between">
            <span class="text-[11px] font-semibold uppercase tracking-wider opacity-60">Active Domain &amp; Auth</span>
            <span class="px-2 py-0.5 rounded text-[10px] font-bold" style="background: color-mix(in srgb, var(--accent) 18%, transparent); color: var(--accent);">Verified</span>
          </div>
          <div id="kpi-domain" class="text-base font-bold truncate">—</div>
          <div class="flex flex-wrap gap-1.5 text-[10px] font-mono">
            <span class="px-1.5 py-0.5 rounded bg-sky-500/15 text-sky-400 border border-sky-500/20">MX ✓</span>
            <span class="px-1.5 py-0.5 rounded bg-emerald-500/15 text-emerald-400 border border-emerald-500/20">SPF ✓</span>
            <span class="px-1.5 py-0.5 rounded bg-indigo-500/15 text-indigo-400 border border-indigo-500/20">DKIM ✓</span>
            <span class="px-1.5 py-0.5 rounded bg-teal-500/15 text-teal-400 border border-teal-500/20">DMARC ✓</span>
            <span class="px-1.5 py-0.5 rounded bg-amber-500/15 text-amber-400 border border-amber-500/20">MTA-STS</span>
          </div>
        </div>

        <div class="pc-card rounded-xl p-4 flex flex-col justify-between gap-2.5">
          <div class="flex items-center justify-between">
            <span class="text-[11px] font-semibold uppercase tracking-wider opacity-60">Mailboxes &amp; Aliases</span>
            <span id="kpi-mb-count" class="text-xs font-semibold" style="color: var(--accent);">0 Boxes · 0 Aliases</span>
          </div>
          <div class="space-y-1.5">
            <div class="flex justify-between text-xs">
              <span class="opacity-60">Server Disk Usage</span>
              <span id="kpi-disk" class="font-mono font-semibold">—</span>
            </div>
            <div class="h-1.5 rounded-full bg-white/10 overflow-hidden">
              <div id="kpi-disk-bar" class="h-full rounded-full" style="width: 15%; background: var(--accent);"></div>
            </div>
          </div>
          <div class="text-[11px] font-mono opacity-60">IMAP/993 · SMTP/587 · Sieve/4190</div>
        </div>

        <div class="pc-card rounded-xl p-4 flex flex-col justify-between gap-2.5">
          <div class="flex items-center justify-between">
            <span class="text-[11px] font-semibold uppercase tracking-wider opacity-60">System Load (1m)</span>
            <span id="kpi-load" class="text-xs font-mono font-bold" style="color: var(--accent);">0.00</span>
          </div>
          <svg viewBox="0 0 220 44" class="w-full h-11">
            <polyline fill="none" stroke="var(--accent)" stroke-width="2" points="0,34 30,28 60,30 90,20 120,23 150,14 180,18 220,10" />
            <polyline fill="none" stroke="#F59E0B" stroke-width="1.5" stroke-dasharray="3 3" points="0,40 40,38 80,39 120,36 160,38 220,35" />
          </svg>
          <div class="text-[11px] opacity-60 truncate">Host: <span id="kpi-host" class="font-mono">—</span></div>
        </div>

        <div class="pc-card rounded-xl p-4 flex flex-col justify-between gap-2.5">
          <div class="flex items-center justify-between">
            <span class="text-[11px] font-semibold uppercase tracking-wider opacity-60">Stack &amp; Primary SSL</span>
            <span id="kpi-ssl" class="px-2 py-0.5 rounded text-[10px] font-bold" style="background: color-mix(in srgb, var(--accent) 18%, transparent); color: var(--accent);">Checking...</span>
          </div>
          <div class="grid grid-cols-2 gap-1.5 text-xs font-mono pt-1">
            <div class="flex items-center gap-1.5"><span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>Postcoral MTA</div>
            <div class="flex items-center gap-1.5"><span class="w-1.5 h-1.5 rounded-full bg-sky-400"></span>PowerDNS 5.2</div>
            <div class="flex items-center gap-1.5"><span class="w-1.5 h-1.5 rounded-full bg-indigo-400"></span>Roundcube</div>
            <div class="flex items-center gap-1.5"><span class="w-1.5 h-1.5 rounded-full bg-amber-400"></span>PostgreSQL 16</div>
          </div>
        </div>
      </div>

      <!-- SECTION 1: MAIL MANAGER -->
      <div class="tile-group space-y-3">
        <h2 class="text-xs font-bold uppercase tracking-widest opacity-70">Mail Manager</h2>
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-4">
          <button onclick="showView('domains')" data-title="domains hosted mail" class="pc-tile rounded-xl p-5 flex flex-col items-center justify-center gap-3 text-center">
            <svg class="w-10 h-10" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" fill="#38BDF8" fill-opacity="0.2" stroke="#38BDF8" stroke-width="1.8"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18" stroke="#7DD3FC" stroke-width="1.5"/></svg>
            <div><div class="text-sm font-semibold">Domains</div><div id="tile-dom-sub" class="text-[11px] opacity-60">Manage Domains</div></div>
          </button>

          <button onclick="showView('mailboxes')" data-title="mailboxes users accounts quota" class="pc-tile rounded-xl p-5 flex flex-col items-center justify-center gap-3 text-center">
            <svg class="w-10 h-10" viewBox="0 0 24 24" fill="none"><rect x="3" y="5" width="18" height="14" rx="2.5" fill="#4ADE80" fill-opacity="0.2" stroke="#4ADE80" stroke-width="1.8"/><path d="M3 8l9 5.5L21 8" stroke="#86EFAC" stroke-width="1.6"/></svg>
            <div><div class="text-sm font-semibold">Mailboxes</div><div id="tile-mb-sub" class="text-[11px] opacity-60">User Accounts</div></div>
          </button>

          <button onclick="showView('aliases')" data-title="aliases routing forwarders" class="pc-tile rounded-xl p-5 flex flex-col items-center justify-center gap-3 text-center">
            <svg class="w-10 h-10" viewBox="0 0 24 24" fill="none"><rect x="3" y="5" width="16" height="12" rx="2.5" fill="#818CF8" fill-opacity="0.2" stroke="#818CF8" stroke-width="1.8"/><path d="M3 8l8 5 8-5" stroke="#A5B4FC" stroke-width="1.5"/><circle cx="18.5" cy="16.5" r="3.5" fill="#38BDF8"/><path d="M17.5 16.5h2m0 0l-1-1m1 1l-1 1" stroke="#0B1120" stroke-width="1.3" stroke-linecap="round"/></svg>
            <div><div class="text-sm font-semibold">Aliases &amp; Routing</div><div id="tile-al-sub" class="text-[11px] opacity-60">Forwarders</div></div>
          </button>

          <a href="https://<?= htmlspecialchars(WEBMAIL_HOST) ?>" target="_blank" data-title="roundcube webmail inbox" class="pc-tile rounded-xl p-5 flex flex-col items-center justify-center gap-3 text-center">
            <svg class="w-10 h-10" viewBox="0 0 24 24" fill="none"><rect x="3" y="4" width="18" height="16" rx="2.5" fill="#60A5FA" fill-opacity="0.18" stroke="#60A5FA" stroke-width="1.8"/><path d="M3 8h18" stroke="#93C5FD" stroke-width="1.6"/><path d="M8 13l4 2.5L16 13" stroke="#93C5FD" stroke-width="1.6" stroke-linecap="round"/></svg>
            <div><div class="text-sm font-semibold">Roundcube Webmail</div><div class="text-[11px] opacity-60">Elastic HTTPS ↗</div></div>
          </a>

          <button onclick="showView('details')" data-title="mail service details imap smtp connection info" class="pc-tile rounded-xl p-5 flex flex-col items-center justify-center gap-3 text-center">
            <svg class="w-10 h-10" viewBox="0 0 24 24" fill="none"><rect x="4" y="4" width="16" height="6" rx="1.5" fill="#FBBF24" fill-opacity="0.2" stroke="#FBBF24" stroke-width="1.8"/><rect x="4" y="14" width="16" height="6" rx="1.5" fill="#38BDF8" fill-opacity="0.2" stroke="#38BDF8" stroke-width="1.8"/><circle cx="7.5" cy="7" r="1" fill="#FBBF24"/><circle cx="7.5" cy="17" r="1" fill="#38BDF8"/></svg>
            <div><div class="text-sm font-semibold">Mail Service Details</div><div class="text-[11px] opacity-60">IMAP / SMTP Info</div></div>
          </button>
        </div>
      </div>

      <!-- SECTION 2: DNS & SECURITY -->
      <div class="tile-group space-y-3">
        <h2 class="text-xs font-bold uppercase tracking-widest opacity-70">DNS &amp; Security</h2>
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-4">
          <button onclick="showView('dns')" data-title="powerdns dns zone records" class="pc-tile rounded-xl p-5 flex flex-col items-center justify-center gap-3 text-center">
            <svg class="w-10 h-10" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" fill="#38BDF8" fill-opacity="0.22" stroke="#38BDF8" stroke-width="1.8"/><text x="12" y="14.5" text-anchor="middle" fill="#BAE6FD" font-size="6.5" font-weight="700" font-family="monospace">DNS</text></svg>
            <div><div class="text-sm font-semibold">PowerDNS Admin</div><div class="text-[11px] opacity-60">Zone Editor</div></div>
          </button>

          <button onclick="showView('dkim')" data-title="dkim spf dmarc email auth" class="pc-tile rounded-xl p-5 flex flex-col items-center justify-center gap-3 text-center">
            <svg class="w-10 h-10" viewBox="0 0 24 24" fill="none"><path d="M12 3l7 3v5c0 4.5-3 8.5-7 10-4-1.5-7-5.5-7-10V6l7-3z" fill="#4ADE80" fill-opacity="0.2" stroke="#4ADE80" stroke-width="1.8"/><circle cx="11" cy="11.5" r="2" stroke="#FDE047" stroke-width="1.6"/><path d="M13 11.5h3v1.5" stroke="#FDE047" stroke-width="1.6" stroke-linecap="round"/></svg>
            <div><div class="text-sm font-semibold">DKIM &amp; Email Auth</div><div class="text-[11px] opacity-60">Auto Key Rotation</div></div>
          </button>

          <button onclick="showView('ssl')" data-title="ssl tls certificates lets encrypt pem" class="pc-tile rounded-xl p-5 flex flex-col items-center justify-center gap-3 text-center">
            <svg class="w-10 h-10" viewBox="0 0 24 24" fill="none"><path d="M12 3l7 3v5c0 4.5-3 8.5-7 10-4-1.5-7-5.5-7-10V6l7-3z" fill="#34D399" fill-opacity="0.2" stroke="#34D399" stroke-width="1.8"/><path d="M9 12l2 2 4-4" stroke="#6EE7B7" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
            <div><div class="text-sm font-semibold">SSL / TLS Certs</div><div class="text-[11px] opacity-60">ACME + Custom PEM</div></div>
          </button>

          <button onclick="showView('antispam')" data-title="antispam filter allowlist blocklist" class="pc-tile rounded-xl p-5 flex flex-col items-center justify-center gap-3 text-center">
            <svg class="w-10 h-10" viewBox="0 0 24 24" fill="none"><path d="M4 5h16l-6 7v6l-4 2v-8L4 5z" fill="#94A3B8" fill-opacity="0.25" stroke="#CBD5E1" stroke-width="1.8" stroke-linejoin="round"/><circle cx="17.5" cy="7.5" r="3" fill="#F59E0B"/></svg>
            <div><div class="text-sm font-semibold">Antispam &amp; Filter</div><div class="text-[11px] opacity-60">Allow / Block Lists</div></div>
          </button>

          <button onclick="showView('details')" data-title="ip rate limits security ports" class="pc-tile rounded-xl p-5 flex flex-col items-center justify-center gap-3 text-center">
            <svg class="w-10 h-10" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="3" fill="#38BDF8"/><path d="M12 4v5m0 6v5M4 12h5m6 0h5" stroke="#7DD3FC" stroke-width="1.8" stroke-linecap="round"/><circle cx="12" cy="4" r="1.5" fill="#4ADE80"/><circle cx="12" cy="20" r="1.5" fill="#4ADE80"/><circle cx="4" cy="12" r="1.5" fill="#4ADE80"/><circle cx="20" cy="12" r="1.5" fill="#4ADE80"/></svg>
            <div><div class="text-sm font-semibold">Ports &amp; Network</div><div class="text-[11px] opacity-60">TLS / SPF Config</div></div>
          </button>
        </div>
      </div>

      <!-- SECTION 3: SERVER & ADMIN TOOLS -->
      <div class="tile-group space-y-3">
        <h2 class="text-xs font-bold uppercase tracking-widest opacity-70">Server &amp; Admin Tools</h2>
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-4">
          <?php if ($isSuper): ?>
          <button onclick="showView('branding')" data-title="branding logo white label color theme app name" class="pc-tile rounded-xl p-5 flex flex-col items-center justify-center gap-3 text-center">
            <svg class="w-10 h-10" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="8.5" fill="#4ADE80" fill-opacity="0.2" stroke="#4ADE80" stroke-width="1.8"/><circle cx="9" cy="10" r="1.3" fill="#FDE047"/><circle cx="13" cy="8.5" r="1.3" fill="#38BDF8"/><circle cx="15.5" cy="11.5" r="1.3" fill="#F472B6"/><path d="M12 16a2 2 0 1 0 0-4" stroke="#86EFAC" stroke-width="1.6" stroke-linecap="round"/></svg>
            <div><div class="text-sm font-semibold">Branding &amp; Logo</div><div class="text-[11px] opacity-60">Change Logo &amp; Name</div></div>
          </button>

          <button onclick="showView('backups')" data-title="backup restore snapshot archive" class="pc-tile rounded-xl p-5 flex flex-col items-center justify-center gap-3 text-center">
            <svg class="w-10 h-10" viewBox="0 0 24 24" fill="none"><path d="M7 18h10a4 4 0 0 0 .8-7.9A5.5 5.5 0 0 0 7.2 8.5 3.5 3.5 0 0 0 7 18z" fill="#E2E8F0" fill-opacity="0.2" stroke="#E2E8F0" stroke-width="1.8"/><path d="M12 12v6m0 0l-2-2m2 2l2-2" stroke="#4ADE80" stroke-width="1.8" stroke-linecap="round"/></svg>
            <div><div class="text-sm font-semibold">Backup &amp; Restore</div><div class="text-[11px] opacity-60">Daily 03:00 UTC</div></div>
          </button>

          <button onclick="showView('admins')" data-title="domain admins rbac roles users" class="pc-tile rounded-xl p-5 flex flex-col items-center justify-center gap-3 text-center">
            <svg class="w-10 h-10" viewBox="0 0 24 24" fill="none"><circle cx="10" cy="8.5" r="3.5" fill="#FB7185" fill-opacity="0.25" stroke="#FB7185" stroke-width="1.8"/><path d="M4 19c0-3 2.7-5 6-5s6 2 6 5" stroke="#FDA4AF" stroke-width="1.8" stroke-linecap="round"/><circle cx="18" cy="14" r="3" fill="#4ADE80"/><path d="M18 12.8v2.4M16.8 14h2.4" stroke="#052E16" stroke-width="1.4" stroke-linecap="round"/></svg>
            <div><div class="text-sm font-semibold">Domain Admins</div><div class="text-[11px] opacity-60">RBAC Access</div></div>
          </button>

          <button onclick="showView('logs')" data-title="system logs audit activity monitor" class="pc-tile rounded-xl p-5 flex flex-col items-center justify-center gap-3 text-center">
            <svg class="w-10 h-10" viewBox="0 0 24 24" fill="none"><rect x="4" y="4" width="14" height="16" rx="2" fill="#818CF8" fill-opacity="0.2" stroke="#818CF8" stroke-width="1.8"/><path d="M8 9h6M8 13h4" stroke="#C7D2FE" stroke-width="1.6" stroke-linecap="round"/><circle cx="17" cy="17" r="3" fill="#38BDF8" fill-opacity="0.3" stroke="#38BDF8" stroke-width="1.6"/></svg>
            <div><div class="text-sm font-semibold">Audit &amp; System Logs</div><div class="text-[11px] opacity-60">Activity Feed</div></div>
          </button>

          <a href="/mailcore-admin/" target="_blank" data-title="advanced engine mail queue" class="pc-tile rounded-xl p-5 flex flex-col items-center justify-center gap-3 text-center">
            <svg class="w-10 h-10" viewBox="0 0 24 24" fill="none"><rect x="4" y="4" width="16" height="16" rx="3" fill="#4ADE80" fill-opacity="0.18" stroke="#4ADE80" stroke-width="1.8"/><path d="M8 15l3-3 2 2 4-5" stroke="#86EFAC" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
            <div><div class="text-sm font-semibold">Mail Queue &amp; Core</div><div class="text-[11px] opacity-60">Advanced Console ↗</div></div>
          </a>
          <?php else: ?>
          <div class="pc-card rounded-xl p-5 col-span-full text-xs opacity-70">
            Signed in as <strong>Domain Admin</strong>. Server-wide tools (Branding, Backups, RBAC Admins) are restricted to SuperAdmin.
          </div>
          <?php endif; ?>
        </div>
      </div>
    </section>

    <!-- ==========================================================
         VIEW 2: DOMAINS
         ========================================================== -->
    <section id="view-domains" class="view-pane hidden pc-card rounded-xl p-6 space-y-4">
      <div class="flex flex-wrap justify-between items-center gap-3">
        <div>
          <h2 class="text-lg font-bold">Hosted Mail Domains</h2>
          <p class="text-xs opacity-60">Automatically provisions PowerDNS zones, TSIG updates, DKIM signing, and ACME SSL.</p>
        </div>
        <div class="flex gap-2">
          <button onclick="showView('dashboard')" class="px-3 py-1.5 rounded-lg border text-xs" style="border-color: var(--border);">← Dashboard</button>
          <?php if ($isSuper): ?>
          <input id="new-dom-name" placeholder="example.com" class="pc-input rounded-lg px-3 py-1.5 text-xs" />
          <button onclick="addDomain()" class="btn-accent px-4 py-1.5 rounded-lg text-xs">+ Add Domain</button>
          <?php endif; ?>
        </div>
      </div>
      <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
          <thead class="text-xs uppercase opacity-60 border-b" style="border-color: var(--border);">
            <tr><th class="py-2.5 px-3">Domain</th><th class="py-2.5 px-3">Description</th><th class="py-2.5 px-3">Auth</th><th class="py-2.5 px-3 text-right">Actions</th></tr>
          </thead>
          <tbody id="domains-tbody" class="divide-y divide-white/5"></tbody>
        </table>
      </div>
    </section>

    <!-- ==========================================================
         VIEW 3: MAILBOXES
         ========================================================== -->
    <section id="view-mailboxes" class="view-pane hidden pc-card rounded-xl p-6 space-y-5">
      <div class="flex flex-wrap justify-between items-center gap-3">
        <div>
          <h2 class="text-lg font-bold">Mailboxes</h2>
          <p class="text-xs opacity-60">Manage accounts, quotas, passwords, and per-box aliases.</p>
        </div>
        <button onclick="showView('dashboard')" class="px-3 py-1.5 rounded-lg border text-xs" style="border-color: var(--border);">← Dashboard</button>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-6 gap-2.5 p-4 rounded-xl border" style="background: var(--bg-page); border-color: var(--border);">
        <input type="hidden" id="mb-id" />
        <input id="mb-local" placeholder="username (e.g. info)" class="pc-input rounded-lg px-3 py-2 text-xs" />
        <input id="mb-desc" placeholder="Full Name" class="pc-input rounded-lg px-3 py-2 text-xs" />
        <input id="mb-pass" placeholder="Password (8+ chars)" class="pc-input rounded-lg px-3 py-2 text-xs font-mono" />
        <input id="mb-quota" type="number" value="2048" placeholder="Quota MB" class="pc-input rounded-lg px-3 py-2 text-xs" />
        <input id="mb-aliases" placeholder="Aliases (comma sep)" class="pc-input rounded-lg px-3 py-2 text-xs" />
        <button onclick="saveMailbox()" class="btn-accent rounded-lg px-3 py-2 text-xs">Save Mailbox</button>
      </div>

      <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
          <thead class="text-xs uppercase opacity-60 border-b" style="border-color: var(--border);">
            <tr><th class="py-2.5 px-3">Email</th><th class="py-2.5 px-3">Name</th><th class="py-2.5 px-3">Quota</th><th class="py-2.5 px-3 text-right">Actions</th></tr>
          </thead>
          <tbody id="mailboxes-tbody" class="divide-y divide-white/5"></tbody>
        </table>
      </div>
    </section>

    <!-- ==========================================================
         VIEW 4: ALIASES
         ========================================================== -->
    <section id="view-aliases" class="view-pane hidden pc-card rounded-xl p-6 space-y-5">
      <div class="flex justify-between items-center">
        <div>
          <h2 class="text-lg font-bold">Aliases &amp; Forwarding</h2>
          <p class="text-xs opacity-60">Forward incoming mail to one or more recipients.</p>
        </div>
        <button onclick="showView('dashboard')" class="px-3 py-1.5 rounded-lg border text-xs" style="border-color: var(--border);">← Dashboard</button>
      </div>
      <div class="grid grid-cols-1 md:grid-cols-4 gap-2.5 p-4 rounded-xl border" style="background: var(--bg-page); border-color: var(--border);">
        <input id="al-local" placeholder="Alias (e.g. sales)" class="pc-input rounded-lg px-3 py-2 text-xs" />
        <input id="al-targets" placeholder="Targets (comma separated)" class="md:col-span-2 pc-input rounded-lg px-3 py-2 text-xs" />
        <button onclick="saveAlias()" class="btn-accent rounded-lg px-3 py-2 text-xs">+ Add Alias</button>
      </div>
      <table class="w-full text-sm text-left">
        <thead class="text-xs uppercase opacity-60 border-b" style="border-color: var(--border);">
          <tr><th class="py-2.5 px-3">Alias</th><th class="py-2.5 px-3">Forwards To</th><th class="py-2.5 px-3 text-right">Actions</th></tr>
        </thead>
        <tbody id="aliases-tbody" class="divide-y divide-white/5"></tbody>
      </table>
    </section>

    <!-- ==========================================================
         VIEW 5: MAIL SERVICE DETAILS (IMAP/SMTP)
         ========================================================== -->
    <section id="view-details" class="view-pane hidden pc-card rounded-xl p-6 space-y-5">
      <div class="flex justify-between items-center">
        <h2 class="text-lg font-bold">Mail Service Details &amp; Client Settings</h2>
        <button onclick="showView('dashboard')" class="px-3 py-1.5 rounded-lg border text-xs" style="border-color: var(--border);">← Dashboard</button>
      </div>
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
        <div class="p-4 rounded-xl border space-y-2.5" style="background: var(--bg-page); border-color: var(--border);">
          <div class="text-xs font-bold uppercase opacity-60">Incoming Mail (IMAP / POP3)</div>
          <div class="flex justify-between"><span>Server Host</span><span class="font-mono font-semibold"><?= htmlspecialchars(MAIL_HOST) ?></span></div>
          <div class="flex justify-between"><span>IMAP SSL/TLS</span><span class="font-mono">Port 993</span></div>
          <div class="flex justify-between"><span>IMAP STARTTLS</span><span class="font-mono">Port 143</span></div>
          <div class="flex justify-between"><span>ManageSieve</span><span class="font-mono">Port 4190</span></div>
        </div>
        <div class="p-4 rounded-xl border space-y-2.5" style="background: var(--bg-page); border-color: var(--border);">
          <div class="text-xs font-bold uppercase opacity-60">Outgoing Mail (SMTP) &amp; Webmail</div>
          <div class="flex justify-between"><span>SMTP Host</span><span class="font-mono font-semibold"><?= htmlspecialchars(MAIL_HOST) ?></span></div>
          <div class="flex justify-between"><span>SMTP STARTTLS</span><span class="font-mono">Port 587</span></div>
          <div class="flex justify-between"><span>SMTP SSL/TLS</span><span class="font-mono">Port 465</span></div>
          <div class="flex justify-between"><span>Roundcube URL</span><a href="https://<?= htmlspecialchars(WEBMAIL_HOST) ?>" target="_blank" style="color: var(--accent);" class="font-mono hover:underline">https://<?= htmlspecialchars(WEBMAIL_HOST) ?></a></div>
        </div>
      </div>
    </section>

    <!-- ==========================================================
         VIEW 6: POWERDNS ZONE EDITOR
         ========================================================== -->
    <section id="view-dns" class="view-pane hidden pc-card rounded-xl p-6 space-y-5">
      <div class="flex justify-between items-center">
        <div>
          <h2 class="text-lg font-bold">PowerDNS Authoritative Records</h2>
          <p class="text-xs opacity-60">Live zone editing synchronized with Postcoral DKIM/SPF/DMARC.</p>
        </div>
        <button onclick="showView('dashboard')" class="px-3 py-1.5 rounded-lg border text-xs" style="border-color: var(--border);">← Dashboard</button>
      </div>
      <div class="grid grid-cols-1 md:grid-cols-6 gap-2.5 p-4 rounded-xl border" style="background: var(--bg-page); border-color: var(--border);">
        <input id="dns-name" placeholder="@ or mail" class="pc-input rounded-lg px-3 py-2 text-xs" />
        <select id="dns-type" class="pc-input rounded-lg px-2 py-2 text-xs">
          <option>A</option><option>AAAA</option><option>CNAME</option><option>MX</option><option>TXT</option><option>SRV</option><option>CAA</option>
        </select>
        <input id="dns-ttl" type="number" value="300" class="pc-input rounded-lg px-3 py-2 text-xs" />
        <input id="dns-val" placeholder="Record value" class="md:col-span-2 pc-input rounded-lg px-3 py-2 text-xs font-mono" />
        <button onclick="saveDnsRecord()" class="btn-accent rounded-lg px-3 py-2 text-xs">Save Record</button>
      </div>
      <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
          <thead class="text-xs uppercase opacity-60 border-b" style="border-color: var(--border);">
            <tr><th class="py-2 px-3">Name</th><th class="py-2 px-3">Type</th><th class="py-2 px-3">TTL</th><th class="py-2 px-3">Content</th><th class="py-2 px-3 text-right">Actions</th></tr>
          </thead>
          <tbody id="dns-tbody" class="divide-y divide-white/5"></tbody>
        </table>
      </div>
    </section>

    <!-- ==========================================================
         VIEW 7: DKIM & EMAIL AUTH
         ========================================================== -->
    <section id="view-dkim" class="view-pane hidden pc-card rounded-xl p-6 space-y-5">
      <div class="flex justify-between items-center">
        <div>
          <h2 class="text-lg font-bold">DKIM &amp; Email Authentication</h2>
          <p class="text-xs opacity-60">Postcoral automatically generates DKIM keys and publishes them to PowerDNS.</p>
        </div>
        <div class="flex gap-2">
          <button onclick="rotateDkim()" class="btn-accent px-4 py-1.5 rounded-lg text-xs">Sync / Rotate DKIM Key</button>
          <button onclick="showView('dashboard')" class="px-3 py-1.5 rounded-lg border text-xs" style="border-color: var(--border);">← Dashboard</button>
        </div>
      </div>
      <div id="dkim-records-box" class="space-y-2 text-xs font-mono"></div>
    </section>

    <!-- ==========================================================
         VIEW 8: SSL / TLS CERTS + PEM UPLOAD
         ========================================================== -->
    <section id="view-ssl" class="view-pane hidden space-y-5">
      <div class="pc-card rounded-xl p-6 space-y-4">
        <div class="flex justify-between items-center">
          <div>
            <h2 class="text-lg font-bold">SSL / TLS Certificates</h2>
            <p class="text-xs opacity-60">Automated Let's Encrypt (Certbot + ACME) and Custom PEM certificate upload.</p>
          </div>
          <div class="flex gap-2">
            <?php if ($isSuper): ?>
            <button onclick="issueSSL()" class="btn-accent px-4 py-1.5 rounded-lg text-xs">Renew Let's Encrypt</button>
            <?php endif; ?>
            <button onclick="showView('dashboard')" class="px-3 py-1.5 rounded-lg border text-xs" style="border-color: var(--border);">← Dashboard</button>
          </div>
        </div>
        <table class="w-full text-sm text-left">
          <thead class="text-xs uppercase opacity-60 border-b" style="border-color: var(--border);">
            <tr><th class="py-2 px-3">Domain</th><th class="py-2 px-3">Source</th><th class="py-2 px-3">Expires</th><th class="py-2 px-3">Remaining</th></tr>
          </thead>
          <tbody id="ssl-tbody" class="divide-y divide-white/5"></tbody>
        </table>
      </div>

      <div class="pc-card rounded-xl p-6 space-y-4">
        <h3 class="font-bold text-base">Upload Custom SSL Certificate (PEM)</h3>
        <form onsubmit="uploadPem(event)" class="space-y-3">
          <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <input id="ssl-dom" required placeholder="Domain (e.g. mail.example.com)" class="pc-input rounded-lg px-3 py-2 text-xs" />
            <?php if ($isSuper): ?>
            <label class="inline-flex items-center gap-2 text-xs">
              <input id="ssl-nginx" type="checkbox" class="rounded" /> Apply to Nginx Web Panel / Webmail HTTPS
            </label>
            <?php endif; ?>
          </div>
          <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <textarea id="ssl-cert" required rows="5" placeholder="Certificate PEM" class="pc-input rounded-lg p-2.5 text-xs font-mono"></textarea>
            <textarea id="ssl-key" required rows="5" placeholder="Private Key PEM" class="pc-input rounded-lg p-2.5 text-xs font-mono"></textarea>
            <textarea id="ssl-chain" rows="5" placeholder="CA Bundle PEM (Optional)" class="pc-input rounded-lg p-2.5 text-xs font-mono"></textarea>
          </div>
          <button type="submit" class="btn-accent px-4 py-2 rounded-lg text-xs">Validate &amp; Install Custom SSL</button>
        </form>
      </div>
    </section>

    <!-- ==========================================================
         VIEW 9: ANTISPAM
         ========================================================== -->
    <section id="view-antispam" class="view-pane hidden pc-card rounded-xl p-6 space-y-5">
      <div class="flex justify-between items-center">
        <div>
          <h2 class="text-lg font-bold">Antispam &amp; Sender Filter</h2>
          <p class="text-xs opacity-60">Manage per-domain Allowlist and Blocklist rules.</p>
        </div>
        <button onclick="showView('dashboard')" class="px-3 py-1.5 rounded-lg border text-xs" style="border-color: var(--border);">← Dashboard</button>
      </div>
      <div class="grid grid-cols-1 md:grid-cols-4 gap-2.5 p-4 rounded-xl border" style="background: var(--bg-page); border-color: var(--border);">
        <select id="spam-type" class="pc-input rounded-lg px-3 py-2 text-xs">
          <option value="block">Block Sender / Domain</option>
          <option value="allow">Allow Sender / Domain</option>
        </select>
        <input id="spam-entry" placeholder="spammer@bad.org or bad.org" class="md:col-span-2 pc-input rounded-lg px-3 py-2 text-xs" />
        <button onclick="saveSpamRule()" class="btn-accent rounded-lg px-3 py-2 text-xs">+ Add Rule</button>
      </div>
      <table class="w-full text-sm text-left">
        <thead class="text-xs uppercase opacity-60 border-b" style="border-color: var(--border);">
          <tr><th class="py-2 px-3">Type</th><th class="py-2 px-3">Entry</th><th class="py-2 px-3 text-right">Action</th></tr>
        </thead>
        <tbody id="spam-tbody" class="divide-y divide-white/5"></tbody>
      </table>
    </section>

    <?php if ($isSuper): ?>
    <!-- ==========================================================
         VIEW 10: BRANDING & CUSTOM LOGO (SuperAdmin)
         ========================================================== -->
    <section id="view-branding" class="view-pane hidden pc-card rounded-xl p-6 space-y-6">
      <div class="flex justify-between items-center">
        <div>
          <h2 class="text-lg font-bold">White-Label Branding &amp; Logo</h2>
          <p class="text-xs opacity-60">Customize your Postcoral logo, application name, tagline, and primary accent color across the dashboard and login portal.</p>
        </div>
        <button onclick="showView('dashboard')" class="px-3 py-1.5 rounded-lg border text-xs" style="border-color: var(--border);">← Dashboard</button>
      </div>

      <form id="branding-form" onsubmit="saveBranding(event)" class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="space-y-4">
          <div>
            <label class="block text-xs font-semibold uppercase opacity-70 mb-1.5">Application Name</label>
            <input id="br-name" value="<?= htmlspecialchars($brand['app_name']) ?>" required class="pc-input w-full rounded-lg px-3.5 py-2 text-sm" />
          </div>
          <div>
            <label class="block text-xs font-semibold uppercase opacity-70 mb-1.5">Login Tagline</label>
            <input id="br-tagline" value="<?= htmlspecialchars($brand['app_tagline']) ?>" class="pc-input w-full rounded-lg px-3.5 py-2 text-sm" />
          </div>
          <div>
            <label class="block text-xs font-semibold uppercase opacity-70 mb-1.5">Primary Accent Color</label>
            <div class="flex items-center gap-3">
              <input id="br-color-picker" type="color" value="<?= htmlspecialchars($brand['accent_color']) ?>" oninput="document.getElementById('br-color').value=this.value.toUpperCase()" class="w-11 h-10 rounded-lg cursor-pointer bg-transparent border-0" />
              <input id="br-color" value="<?= htmlspecialchars($brand['accent_color']) ?>" oninput="document.getElementById('br-color-picker').value=this.value" class="pc-input flex-1 rounded-lg px-3 py-2 text-sm font-mono" />
              <button type="button" onclick="setAccentPreset('#4ADE80')" class="px-2.5 py-2 rounded-lg text-xs border" style="border-color: var(--border);">Default Green</button>
            </div>
          </div>
        </div>

        <div class="space-y-4 p-5 rounded-xl border" style="background: var(--bg-page); border-color: var(--border);">
          <div class="flex items-center gap-4">
            <div id="br-preview"><?= render_brand_logo_html($brand, 'w-14 h-14') ?></div>
            <div>
              <div class="text-sm font-semibold">Current Brand Logo</div>
              <div class="text-xs opacity-60">PNG, JPG, WebP, or SVG (max 2 MB)</div>
            </div>
          </div>

          <div>
            <label class="block text-xs font-semibold uppercase opacity-70 mb-1.5">Upload New Logo File</label>
            <input id="br-file" type="file" accept=".png,.jpg,.jpeg,.webp,.svg" class="pc-input w-full rounded-lg px-3 py-2 text-xs" />
          </div>

          <div>
            <label class="block text-xs font-semibold uppercase opacity-70 mb-1.5">Or External Logo URL (Optional)</label>
            <input id="br-url" value="<?= $brand['logo_type'] === 'url' ? htmlspecialchars($brand['logo_value']) : '' ?>" placeholder="https://yourdomain.com/logo.svg" class="pc-input w-full rounded-lg px-3 py-2 text-xs" />
          </div>

          <div class="flex flex-wrap gap-2 pt-2">
            <button type="submit" class="btn-accent px-5 py-2 rounded-lg text-xs">Save Branding Changes</button>
            <button type="button" onclick="resetLogoDefault()" class="px-4 py-2 rounded-lg border text-xs hover:bg-white/5" style="border-color: var(--border);">Reset to Default Postcoral Logo</button>
          </div>
        </div>
      </form>
    </section>

    <!-- ==========================================================
         VIEW 11: BACKUP & RESTORE
         ========================================================== -->
    <section id="view-backups" class="view-pane hidden pc-card rounded-xl p-6 space-y-4">
      <div class="flex justify-between items-center">
        <div>
          <h2 class="text-lg font-bold">Full-Stack Backup &amp; Restore</h2>
          <p class="text-xs opacity-60">Includes Postcoral Mail Engine, PowerDNS, Roundcube, Panel DB, Branding, and SSL.</p>
        </div>
        <div class="flex gap-2">
          <button onclick="runBackup()" class="btn-accent px-4 py-1.5 rounded-lg text-xs">Create Backup Now</button>
          <button onclick="showView('dashboard')" class="px-3 py-1.5 rounded-lg border text-xs" style="border-color: var(--border);">← Dashboard</button>
        </div>
      </div>
      <table class="w-full text-sm text-left">
        <thead class="text-xs uppercase opacity-60 border-b" style="border-color: var(--border);">
          <tr><th class="py-2 px-3">Archive</th><th class="py-2 px-3">Size</th><th class="py-2 px-3">Created</th><th class="py-2 px-3 text-right">Actions</th></tr>
        </thead>
        <tbody id="backups-tbody" class="divide-y divide-white/5"></tbody>
      </table>
    </section>

    <!-- ==========================================================
         VIEW 12: DOMAIN ADMINS
         ========================================================== -->
    <section id="view-admins" class="view-pane hidden pc-card rounded-xl p-6 space-y-5">
      <div class="flex justify-between items-center">
        <div>
          <h2 class="text-lg font-bold">Domain Admins &amp; RBAC</h2>
          <p class="text-xs opacity-60">Assign restricted Domain Admins to manage specific domains only.</p>
        </div>
        <button onclick="showView('dashboard')" class="px-3 py-1.5 rounded-lg border text-xs" style="border-color: var(--border);">← Dashboard</button>
      </div>
      <div class="grid grid-cols-1 md:grid-cols-6 gap-2.5 p-4 rounded-xl border" style="background: var(--bg-page); border-color: var(--border);">
        <input id="adm-user" placeholder="Username" class="pc-input rounded-lg px-3 py-2 text-xs" />
        <input id="adm-email" placeholder="Email" class="pc-input rounded-lg px-3 py-2 text-xs" />
        <select id="adm-role" class="pc-input rounded-lg px-2 py-2 text-xs"><option value="domainadmin">Domain Admin</option><option value="superadmin">SuperAdmin</option></select>
        <input id="adm-pass" placeholder="Password (8+ chars)" class="pc-input rounded-lg px-3 py-2 text-xs" />
        <input id="adm-doms" placeholder="Domains (comma sep)" class="pc-input rounded-lg px-3 py-2 text-xs" />
        <button onclick="saveAdmin()" class="btn-accent rounded-lg px-3 py-2 text-xs">+ Save Admin</button>
      </div>
      <table class="w-full text-sm text-left">
        <thead class="text-xs uppercase opacity-60 border-b" style="border-color: var(--border);">
          <tr><th class="py-2 px-3">Username</th><th class="py-2 px-3">Role</th><th class="py-2 px-3">Assigned Domains</th><th class="py-2 px-3 text-right">Action</th></tr>
        </thead>
        <tbody id="admins-tbody" class="divide-y divide-white/5"></tbody>
      </table>
    </section>

    <!-- ==========================================================
         VIEW 13: AUDIT LOGS
         ========================================================== -->
    <section id="view-logs" class="view-pane hidden pc-card rounded-xl p-6 space-y-4">
      <div class="flex justify-between items-center">
        <h2 class="text-lg font-bold">Audit &amp; System Activity Logs</h2>
        <button onclick="showView('dashboard')" class="px-3 py-1.5 rounded-lg border text-xs" style="border-color: var(--border);">← Dashboard</button>
      </div>
      <table class="w-full text-sm text-left">
        <thead class="text-xs uppercase opacity-60 border-b" style="border-color: var(--border);">
          <tr><th class="py-2 px-3">Time</th><th class="py-2 px-3">Admin</th><th class="py-2 px-3">Action</th><th class="py-2 px-3">Target</th><th class="py-2 px-3">IP</th></tr>
        </thead>
        <tbody id="logs-tbody" class="divide-y divide-white/5"></tbody>
      </table>
    </section>
    <?php endif; ?>

  </main>

  <script>
    const CSRF = document.querySelector('meta[name="csrf-token"]').content;
    const IS_SUPER = <?= $isSuper ? 'true' : 'false' ?>;
    let activeDomain = '';
    let cachedDomains = [];
    let cachedAccounts = [];

    const esc = s => String(s ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));

    async function api(action, body = null) {
      const opts = body !== null
        ? { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF }, body: JSON.stringify(body) }
        : { method: 'GET' };
      const res = await fetch('api.php?action=' + action, opts);
      const data = await res.json();
      if (!res.ok || data.error) { notify(data.error || 'Request failed', true); throw new Error(data.error); }
      return data;
    }

    function notify(msg, isErr = false) {
      const el = document.getElementById('toast');
      el.textContent = msg;
      el.style.background = isErr ? '#DC2626' : 'var(--accent)';
      el.style.color = isErr ? '#FFFFFF' : '#052E16';
      el.classList.remove('hidden');
      setTimeout(() => el.classList.add('hidden'), 3500);
    }

    function toggleTheme() {
      document.documentElement.classList.toggle('light-theme');
      localStorage.setItem('postcoral_theme', document.documentElement.classList.contains('light-theme') ? 'light' : 'dark');
    }
    if (localStorage.getItem('postcoral_theme') === 'light') document.documentElement.classList.add('light-theme');

    function filterTiles() {
      const q = document.getElementById('nav-filter').value.trim().toLowerCase();
      if (q && document.getElementById('view-dashboard').classList.contains('hidden')) showView('dashboard');
      document.querySelectorAll('.pc-tile').forEach(t => {
        const hay = (t.dataset.title || '') + ' ' + t.textContent.toLowerCase();
        t.classList.toggle('hidden', q !== '' && !hay.includes(q));
      });
    }

    function showView(name) {
      document.querySelectorAll('.view-pane').forEach(v => v.classList.add('hidden'));
      const el = document.getElementById('view-' + name);
      if (el) el.classList.remove('hidden');
      document.querySelectorAll('.nav-pill').forEach(b => b.classList.toggle('active', b.dataset.nav === name));
      if (name === 'domains') loadDomains();
      if (name === 'mailboxes' || name === 'aliases') loadMailboxes();
      if (name === 'dns' || name === 'dkim') loadDns();
      if (name === 'ssl') loadSSL();
      if (name === 'antispam') loadSpam();
      if (name === 'backups' && IS_SUPER) loadBackups();
      if (name === 'admins' && IS_SUPER) loadAdmins();
      if (name === 'logs' && IS_SUPER) loadStats();
    }

    function onDomainChange() {
      activeDomain = document.getElementById('active-domain').value;
      document.getElementById('kpi-domain').textContent = activeDomain || '—';
      loadMailboxes().catch(() => {});
    }

    async function loadStats() {
      const s = await api('system_stats');
      document.getElementById('kpi-host').textContent = s.mail_host;
      document.getElementById('kpi-load').textContent = s.load;
      document.getElementById('kpi-disk').textContent = s.disk_used + '%';
      document.getElementById('kpi-disk-bar').style.width = Math.min(100, s.disk_used) + '%';
      if (IS_SUPER && s.audit_logs) {
        document.getElementById('logs-tbody').innerHTML = s.audit_logs.map(l =>
          `<tr><td class="py-2 px-3 font-mono text-xs opacity-60">${esc((l.created_at||'').slice(0,19))}</td>
           <td class="py-2 px-3 font-semibold">${esc(l.username)}</td>
           <td class="py-2 px-3 font-mono text-xs">${esc(l.action)}</td>
           <td class="py-2 px-3 text-xs">${esc(l.target)}</td>
           <td class="py-2 px-3 text-xs opacity-60">${esc(l.ip_address)}</td></tr>`
        ).join('') || '<tr><td colspan="5" class="py-4 text-center opacity-50">No activity yet.</td></tr>';
      }
    }

    async function loadDomains() {
      const d = await api('list_domains');
      cachedDomains = d.domains || [];
      if (!activeDomain && cachedDomains.length) activeDomain = cachedDomains[0].name;
      document.getElementById('active-domain').innerHTML = cachedDomains.map(x =>
        `<option value="${esc(x.name)}" ${x.name === activeDomain ? 'selected' : ''}>${esc(x.name)}</option>`
      ).join('') || '<option value="">No domains</option>';
      document.getElementById('kpi-domain').textContent = activeDomain || 'No domain yet';
      document.getElementById('tile-dom-sub').textContent = cachedDomains.length + ' Active';
      document.getElementById('domains-tbody').innerHTML = cachedDomains.map(x =>
        `<tr>
          <td class="py-2.5 px-3 font-semibold">${esc(x.name)}</td>
          <td class="py-2.5 px-3 opacity-70 text-xs">${esc(x.description || '—')}</td>
          <td class="py-2.5 px-3 text-xs" style="color: var(--accent);">Auto DKIM + PowerDNS</td>
          <td class="py-2.5 px-3 text-right space-x-2">
            ${IS_SUPER ? `<button onclick="deleteDomain('${esc(x.id)}','${esc(x.name)}')" class="text-rose-400 hover:underline text-xs">Delete</button>` : ''}
          </td>
        </tr>`
      ).join('') || '<tr><td colspan="4" class="py-4 text-center opacity-50">Add your first domain above.</td></tr>';
    }

    async function addDomain() {
      const domain = document.getElementById('new-dom-name').value.trim();
      if (!domain) return;
      await api('add_domain', { domain });
      document.getElementById('new-dom-name').value = '';
      notify('Domain provisioned with PowerDNS & Auto SSL');
      await loadDomains();
    }

    async function deleteDomain(id, domain) {
      if (!confirm('Delete ' + domain + '?')) return;
      await api('delete_domain', { id, domain, delete_dns: confirm('Also delete PowerDNS zone?') });
      notify('Domain deleted'); loadDomains();
    }

    async function loadMailboxes() {
      if (!activeDomain) return;
      const data = await api('list_mailboxes&domain=' + encodeURIComponent(activeDomain));
      cachedAccounts = data.accounts || [];
      const boxes = cachedAccounts.filter(a => (a.type || 'individual') !== 'list');
      const lists = cachedAccounts.filter(a => a.type === 'list');
      document.getElementById('kpi-mb-count').textContent = `${boxes.length} Boxes · ${lists.length} Aliases`;
      document.getElementById('tile-mb-sub').textContent = boxes.length + ' Accounts';
      document.getElementById('tile-al-sub').textContent = lists.length + ' Forwarders';

      document.getElementById('mailboxes-tbody').innerHTML = boxes.map(a => {
        const primary = (a.emails && a.emails[0]) || a.name;
        const quotaMb = a.quota ? Math.round(a.quota / 1048576) + ' MB' : 'Unlimited';
        return `<tr>
          <td class="py-2.5 px-3 font-semibold">${esc(primary)}</td>
          <td class="py-2.5 px-3 text-xs opacity-70">${esc(a.description || '—')}</td>
          <td class="py-2.5 px-3 text-xs font-mono">${esc(quotaMb)}</td>
          <td class="py-2.5 px-3 text-right">
            <button onclick="deleteMailbox('${esc(a.id)}','${esc(primary)}')" class="text-rose-400 hover:underline text-xs">Delete</button>
          </td>
        </tr>`;
      }).join('') || '<tr><td colspan="4" class="py-4 text-center opacity-50">No mailboxes yet.</td></tr>';

      document.getElementById('aliases-tbody').innerHTML = lists.map(a => {
        const primary = (a.emails && a.emails[0]) || a.name;
        return `<tr>
          <td class="py-2.5 px-3 font-semibold">${esc(primary)}</td>
          <td class="py-2.5 px-3 text-xs font-mono opacity-75">${esc((a.members || []).join(', '))}</td>
          <td class="py-2.5 px-3 text-right">
            <button onclick="deleteMailbox('${esc(a.id)}','${esc(primary)}')" class="text-rose-400 hover:underline text-xs">Delete</button>
          </td>
        </tr>`;
      }).join('') || '<tr><td colspan="3" class="py-4 text-center opacity-50">No aliases yet.</td></tr>';
    }

    async function saveMailbox() {
      const aliases = document.getElementById('mb-aliases').value.split(',').map(s => s.trim()).filter(Boolean);
      await api('save_mailbox', {
        id: document.getElementById('mb-id').value,
        local_part: document.getElementById('mb-local').value,
        domain: activeDomain,
        description: document.getElementById('mb-desc').value,
        password: document.getElementById('mb-pass').value,
        quota_mb: Number(document.getElementById('mb-quota').value),
        aliases
      });
      document.getElementById('mb-local').value = '';
      document.getElementById('mb-pass').value = '';
      notify('Mailbox saved'); loadMailboxes();
    }

    async function saveAlias() {
      const targets = document.getElementById('al-targets').value.split(',').map(s => s.trim()).filter(Boolean);
      await api('save_alias', { local_part: document.getElementById('al-local').value, domain: activeDomain, targets });
      document.getElementById('al-local').value = '';
      document.getElementById('al-targets').value = '';
      notify('Alias created'); loadMailboxes();
    }

    async function deleteMailbox(id, email) {
      if (!confirm('Delete ' + email + '?')) return;
      await api('delete_mailbox', { id, email });
      notify('Deleted'); loadMailboxes();
    }

    async function loadDns() {
      if (!activeDomain) return;
      const data = await api('get_zone_records&zone=' + encodeURIComponent(activeDomain));
      const rrsets = data.rrsets || [];
      document.getElementById('dns-tbody').innerHTML = rrsets.map(r => {
        const vals = (r.records || []).map(x => x.content).join('\n');
        return `<tr>
          <td class="py-2 px-3 font-mono text-xs">${esc(r.name)}</td>
          <td class="py-2 px-3"><span class="px-2 py-0.5 rounded bg-sky-500/15 text-sky-400 text-xs font-bold">${esc(r.type)}</span></td>
          <td class="py-2 px-3 text-xs">${esc(r.ttl)}</td>
          <td class="py-2 px-3 font-mono text-xs break-all max-w-md">${esc(vals)}</td>
          <td class="py-2 px-3 text-right">
            ${r.type !== 'SOA' ? `<button onclick="deleteDns('${esc(r.name)}','${esc(r.type)}')" class="text-rose-400 hover:underline text-xs">Delete</button>` : ''}
          </td>
        </tr>`;
      }).join('');

      const dkim = rrsets.filter(r => r.name.includes('_domainkey') || r.name.includes('_dmarc') || r.type === 'TXT');
      document.getElementById('dkim-records-box').innerHTML = dkim.map(r =>
        `<div class="p-3 rounded-lg border break-all" style="background: var(--bg-page); border-color: var(--border);">
          <div class="font-bold mb-1" style="color: var(--accent);">${esc(r.name)} (${esc(r.type)})</div>
          <div class="opacity-80">${esc((r.records||[]).map(x=>x.content).join(' '))}</div>
        </div>`
      ).join('') || '<div class="opacity-60">No TXT / DKIM records found yet.</div>';
    }

    async function saveDnsRecord() {
      await api('save_dns_record', {
        zone: activeDomain,
        name: document.getElementById('dns-name').value,
        type: document.getElementById('dns-type').value,
        ttl: Number(document.getElementById('dns-ttl').value),
        records: [{ content: document.getElementById('dns-val').value, disabled: false }]
      });
      document.getElementById('dns-val').value = '';
      notify('DNS record saved'); loadDns();
    }

    async function deleteDns(name, type) {
      if (!confirm(`Delete ${type} for ${name}?`)) return;
      await api('delete_dns_record', { zone: activeDomain, name, type });
      notify('DNS record deleted'); loadDns();
    }

    async function rotateDkim() {
      await api('rotate_dkim', { domain: activeDomain });
      notify('DKIM key synced to PowerDNS'); loadDns();
    }

    async function loadSSL() {
      const data = await api('ssl_status');
      const certs = data.certificates || [];
      document.getElementById('kpi-ssl').textContent = certs.length ? (certs[0].days_left + 'd Left') : 'Pending';
      document.getElementById('ssl-tbody').innerHTML = certs.map(c =>
        `<tr><td class="py-2 px-3 font-semibold">${esc(c.domain)}</td><td class="py-2 px-3 text-xs">${esc(c.source)}</td>
         <td class="py-2 px-3 text-xs font-mono">${esc(c.valid_to)}</td>
         <td class="py-2 px-3 text-xs font-bold" style="color: var(--accent);">${esc(c.days_left)} days</td></tr>`
      ).join('') || '<tr><td colspan="4" class="py-4 text-center opacity-50">No certificates detected yet.</td></tr>';
    }

    async function issueSSL() {
      notify("Renewing Let's Encrypt...");
      await api('ssl_issue', {});
      notify('SSL renewal completed'); loadSSL();
    }

    async function uploadPem(e) {
      e.preventDefault();
      await api('ssl_upload_pem', {
        domain: document.getElementById('ssl-dom').value,
        certificate: document.getElementById('ssl-cert').value,
        private_key: document.getElementById('ssl-key').value,
        ca_bundle: document.getElementById('ssl-chain').value,
        apply_nginx: IS_SUPER && document.getElementById('ssl-nginx')?.checked
      });
      notify('Custom SSL installed'); loadSSL();
    }

    async function loadSpam() {
      const d = await api('list_antispam&domain=' + encodeURIComponent(activeDomain));
      document.getElementById('spam-tbody').innerHTML = (d.rules || []).map(r =>
        `<tr><td class="py-2 px-3 uppercase text-xs font-bold ${r.rule_type==='allow'?'text-emerald-400':'text-rose-400'}">${esc(r.rule_type)}</td>
         <td class="py-2 px-3 font-mono text-xs">${esc(r.entry)}</td>
         <td class="py-2 px-3 text-right"><button onclick="delSpam(${r.id})" class="text-rose-400 text-xs hover:underline">Remove</button></td></tr>`
      ).join('') || '<tr><td colspan="3" class="py-4 text-center opacity-50">No custom filter rules yet.</td></tr>';
    }

    async function saveSpamRule() {
      await api('save_antispam_rule', {
        domain: activeDomain,
        rule_type: document.getElementById('spam-type').value,
        entry: document.getElementById('spam-entry').value
      });
      document.getElementById('spam-entry').value = '';
      notify('Filter rule added'); loadSpam();
    }

    async function delSpam(id) { await api('delete_antispam_rule', { id }); loadSpam(); }

    // Branding & Logo customization (multipart upload + live CSS update)
    function setAccentPreset(hex) {
      document.getElementById('br-color').value = hex;
      document.getElementById('br-color-picker').value = hex;
    }

    async function saveBranding(e) {
      e.preventDefault();
      const fd = new FormData();
      fd.append('csrf_token', CSRF);
      fd.append('app_name', document.getElementById('br-name').value);
      fd.append('app_tagline', document.getElementById('br-tagline').value);
      fd.append('accent_color', document.getElementById('br-color').value);
      const fileInput = document.getElementById('br-file');
      const urlInput  = document.getElementById('br-url').value.trim();
      if (fileInput.files.length > 0) {
        fd.append('logo_mode', 'upload');
        fd.append('logo_file', fileInput.files[0]);
      } else if (urlInput !== '') {
        fd.append('logo_mode', 'url');
        fd.append('logo_url', urlInput);
      } else {
        fd.append('logo_mode', 'keep');
      }
      const res = await fetch('api.php?action=save_branding', { method: 'POST', headers: { 'X-CSRF-Token': CSRF }, body: fd });
      const data = await res.json();
      if (!res.ok || data.error) { notify(data.error || 'Failed to save branding', true); return; }
      notify('Branding & logo updated! Reloading...');
      setTimeout(() => location.reload(), 700);
    }

    async function resetLogoDefault() {
      await api('save_branding', {
        app_name: document.getElementById('br-name').value || 'Postcoral',
        app_tagline: document.getElementById('br-tagline').value || 'Enterprise Mail Suite',
        accent_color: document.getElementById('br-color').value || '#4ADE80',
        logo_mode: 'reset'
      });
      notify('Default Postcoral logo restored');
      setTimeout(() => location.reload(), 700);
    }

    async function loadBackups() {
      const d = await api('list_backups');
      document.getElementById('backups-tbody').innerHTML = (d.backups || []).map(b =>
        `<tr><td class="py-2 px-3 font-mono text-xs">${esc(b.name)}</td><td class="py-2 px-3">${esc(b.size)}</td>
         <td class="py-2 px-3 text-xs">${esc(b.date)}</td>
         <td class="py-2 px-3 text-right space-x-3">
           <a href="api.php?action=download_backup&file=${encodeURIComponent(b.name)}" style="color: var(--accent);" class="text-xs hover:underline">Download</a>
           <button onclick="restoreBackup('${esc(b.name)}')" class="text-rose-400 text-xs hover:underline">Restore</button>
         </td></tr>`
      ).join('') || '<tr><td colspan="4" class="py-4 text-center opacity-50">No backups yet.</td></tr>';
    }
    async function runBackup() { notify('Running backup...'); await api('run_backup', {}); notify('Backup finished'); loadBackups(); }
    async function restoreBackup(file) { if (!confirm('Restore from ' + file + '?')) return; await api('run_restore', { file }); notify('Restored'); }

    async function loadAdmins() {
      const d = await api('list_admins');
      document.getElementById('admins-tbody').innerHTML = (d.admins || []).map(a =>
        `<tr><td class="py-2 px-3 font-semibold">${esc(a.username)}</td><td class="py-2 px-3 text-xs">${esc(a.role)}</td>
         <td class="py-2 px-3 text-xs opacity-70">${a.role === 'superadmin' ? 'All Domains' : esc((a.domains||[]).join(', '))}</td>
         <td class="py-2 px-3 text-right"><button onclick="delAdmin(${a.id})" class="text-rose-400 text-xs hover:underline">Delete</button></td></tr>`
      ).join('');
    }
    async function saveAdmin() {
      await api('save_admin', {
        username: document.getElementById('adm-user').value,
        email: document.getElementById('adm-email').value,
        role: document.getElementById('adm-role').value,
        password: document.getElementById('adm-pass').value,
        domains: document.getElementById('adm-doms').value.split(',').map(s=>s.trim()).filter(Boolean),
        active: true
      });
      notify('Admin saved'); loadAdmins();
    }
    async function delAdmin(id) { await api('delete_admin', { id }); loadAdmins(); }

    (async () => {
      await loadStats().catch(() => {});
      await loadDomains().catch(() => {});
      await loadMailboxes().catch(() => {});
      await loadSSL().catch(() => {});
    })();
  </script>
</body>
</html>
