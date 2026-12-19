<?php
function page_head(string $title, string $bodyClass = ''): void {
    $s = settings();
    $style = $s['accent_color'] !== '' ? ' style="--ac:' . h($s['accent_color']) . '"' : '';
    ?><!DOCTYPE html>
<html lang="<?= h(lang()) ?>" dir="<?= text_dir() ?>" class="<?= theme() ?>"<?= $style ?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= h(csrf_token()) ?>">
<meta name="robots" content="noindex,nofollow">
<title><?= h($title) ?> — <?= h($s['app_name']) ?></title>
<link rel="icon" href="<?= h(logo_url()) ?>">
<link rel="stylesheet" href="/assets/app.css?v=<?= PC_VERSION ?>">
<script src="/assets/app.js?v=<?= PC_VERSION ?>" defer></script>
</head>
<body class="<?= h($bodyClass) ?><?= $s['sea_background'] === '1' ? ' sea' : '' ?>">
<script type="application/json" id="i18n"><?= json_encode((object)lang_map(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
<?php
}

function page_foot(): void { echo "\n</body>\n</html>\n"; }

/** Light/Dark switch and language menu, used in the top bar and on the sign-in page. */
function view_switches(): void { ?>
<div class="switch" role="group" aria-label="<?= h(t('Theme')) ?>">
  <button type="button" data-action="theme" data-theme="light"><?= icon('sun', 15) ?><span><?= h(t('Light')) ?></span></button>
  <button type="button" data-action="theme" data-theme="dark"><?= icon('moon', 15) ?><span><?= h(t('Dark')) ?></span></button>
</div>
<label class="lang"><?= icon('globe', 16) ?>
  <select id="lang-select" aria-label="<?= h(t('Language')) ?>">
    <?php foreach (PC_LANGS as $code => $name): ?><option value="<?= $code ?>"<?= $code === lang() ? ' selected' : '' ?>><?= h($name) ?></option><?php endforeach; ?>
  </select>
</label>
<?php }

function icon(string $name, int $size = 18): string {
    static $p = [
        'grid' => '<path d="M4 16a8 8 0 0 1 16 0"/><path d="M12 16 16 9"/><circle cx="12" cy="16" r="1.4"/><path d="M4 16h.01M20 16h.01M12 4.300h.01M6.300 7.500h.01M17.700 7.500h.01"/>',
        'globe' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18a14 14 0 0 1 0-18"/>',
        'mail' => '<rect x="3" y="5" width="18" height="14" rx="2.5"/><path d="m3 8 9 6 9-6"/>',
        'alias' => '<path d="M4 7h11l-3-3M20 17H9l3 3"/><path d="M15 7a5 5 0 0 1 5 5M9 17a5 5 0 0 1-5-5"/>',
        'reply' => '<path d="M9 8 4 12l5 4"/><path d="M4 12h9a7 7 0 0 1 7 7"/>',
        'inbox' => '<path d="M3 13l3-8h12l3 8v6H3z"/><path d="M3 13h5l1.5 3h5L16 13h5"/>',
        'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.5v.01"/>',
        'shield' => '<path d="M12 3l7 3v5c0 4.5-3 8.5-7 10-4-1.5-7-5.5-7-10V6z"/><path d="m9 12 2 2 4-4"/>',
        'dns' => '<rect x="4" y="4" width="16" height="7" rx="2"/><rect x="4" y="13" width="16" height="7" rx="2"/><path d="M8 7.5v.01M8 16.5v.01"/>',
        'key' => '<circle cx="8" cy="15" r="4"/><path d="m11 12 9-9M16 7l3 3"/>',
        'lock' => '<rect x="5" y="11" width="14" height="10" rx="2.5"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
        'filter' => '<path d="M4 5h16l-6 7v6l-4 2v-8z"/>',
        'ban' => '<circle cx="12" cy="12" r="9"/><path d="m6 6 12 12"/>',
        'zap' => '<path d="M13 3 5 13h6l-1 8 8-10h-6z"/>',
        'send' => '<path d="m21 3-8 18-2-8-8-2z"/><path d="m11 13 4-4"/>',
        'move' => '<path d="M4 7h11v10H4z"/><path d="M15 12h6m-3-3 3 3-3 3"/>',
        'queue' => '<path d="M4 6h16M4 12h16M4 18h10"/>',
        'pulse' => '<path d="M3 12h4l3-7 4 14 3-7h4"/>',
        'backup' => '<path d="M7 18h10a4 4 0 0 0 .8-7.9A5.5 5.5 0 0 0 7.2 8.5 3.5 3.5 0 0 0 7 18z"/><path d="M12 11v5m0 0-2-2m2 2 2-2"/>',
        'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M3 20c0-3.3 2.7-5.5 6-5.5s6 2.2 6 5.5M16 4.5a3.5 3.5 0 0 1 0 7M18 15c2 .8 3 2.6 3 5"/>',
        'gear' => '<circle cx="12" cy="12" r="3"/><path d="M12 3v3M12 18v3M3 12h3M18 12h3M5.6 5.6l2.1 2.1M16.3 16.3l2.1 2.1M18.4 5.6l-2.1 2.1M7.7 16.3l-2.1 2.1"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M2 12h2M20 12h2M5 5l1.5 1.5M17.5 17.5 19 19M19 5l-1.5 1.5M6.5 17.5 5 19"/>',
        'moon' => '<path d="M20 14.5A8 8 0 0 1 9.5 4 8 8 0 1 0 20 14.5z"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'out' => '<path d="M10 4H5v16h5M15 8l4 4-4 4M19 12H9"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'disk' => '<ellipse cx="12" cy="6" rx="8" ry="3"/><path d="M4 6v12c0 1.7 3.6 3 8 3s8-1.3 8-3V6M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3"/>',
        'check' => '<path d="m5 12 5 5 9-10"/>',
        'calendar' => '<rect x="3.5" y="5" width="17" height="15.5" rx="3"/><path d="M3.5 10h17M8 3v4M16 3v4M8 14h.01M12 14h.01M16 14h.01M8 17.5h.01M12 17.5h.01"/>',
        'package' => '<path d="M12 3 4 7v10l8 4 8-4V7z"/><path d="m4 7 8 4 8-4M12 11v10M8 5l8 4"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4.5 20.5c.6-4 3.7-6 7.5-6s6.900 2 7.5 6"/>',
        'coffee' => '<path d="M5 9h11v5a5 5 0 0 1-5 5h-1a5 5 0 0 1-5-5z"/><path d="M16 10h1.500a2.500 2.500 0 0 1 0 5H16M8 3v3M11.500 3v3M4 21.500h13"/>',
        'copy' => '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V6a2 2 0 0 1 2-2h8"/>',
        'trash' => '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v6M14 11v6"/>',
        'search' => '<circle cx="11" cy="11" r="7"/><path d="m16.500 16.500 4 4"/>',
        'restart' => '<path d="M20 11a8 8 0 1 0-2.300 6"/><path d="M20 4v7h-7"/>',
        'network' => '<circle cx="12" cy="5" r="2.2"/><circle cx="5" cy="19" r="2.2"/><circle cx="19" cy="19" r="2.2"/><path d="M12 7.2V12M12 12 6.6 17M12 12l5.4 5"/>',
    ];
    return '<svg class="ic" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($p[$name] ?? '') . '</svg>';
}

/* Bespoke multi-colour object icons for the Dashboard tiles (see rich_icon()). */
function rich_icon_defs(): array {
    return [
        'globe' => '<radialGradient id="g_globe" cx="35%" cy="30%" r="75%"><stop offset="0" stop-color="#7DD3FC"/><stop offset="55%" stop-color="#0EA5E9"/><stop offset="100%" stop-color="#0369A1"/></radialGradient>
<filter id="s_globe" x="-50%" y="-20%" width="200%" height="160%"><feDropShadow dx="0" dy="5" stdDeviation="4" flood-color="#0369A1" flood-opacity="0.45"/></filter>
<g filter="url(#s_globe)"><circle cx="50" cy="48" r="34" fill="url(#g_globe)"/>
<path d="M16 48h68M50 14v68M24 28c14 10 38 10 52 0M24 68c14-10 38-10 52 0" fill="none" stroke="#fff" stroke-width="2" opacity=".55"/>
<ellipse cx="50" cy="48" rx="13" ry="34" fill="none" stroke="#fff" stroke-width="2" opacity=".55"/>
<ellipse cx="38" cy="32" rx="13" ry="7" fill="#fff" opacity=".25"/></g>',
        'mail' => '<linearGradient id="g_mail" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#4ADE80"/><stop offset="100%" stop-color="#15803D"/></linearGradient>
<filter id="s_mail" x="-50%" y="-20%" width="200%" height="170%"><feDropShadow dx="0" dy="5" stdDeviation="4" flood-color="#14532D" flood-opacity="0.5"/></filter>
<g filter="url(#s_mail)"><rect x="14" y="28" width="72" height="50" rx="8" fill="url(#g_mail)"/>
<path d="M14 34 50 60 86 34" fill="none" stroke="#fff" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" opacity=".92"/>
<path d="M14 36c18 6 54 6 72 0v-2c0-4-4-6-8-6H22c-4 0-8 2-8 6z" fill="#fff" opacity=".12"/></g>',
        'alias' => '<linearGradient id="g_alias" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#A5B4FC"/><stop offset="100%" stop-color="#4F46E5"/></linearGradient>
<filter id="s_alias" x="-50%" y="-20%" width="200%" height="170%"><feDropShadow dx="0" dy="5" stdDeviation="4" flood-color="#3730A3" flood-opacity="0.5"/></filter>
<g filter="url(#s_alias)" fill="none" stroke="url(#g_alias)" stroke-width="10" stroke-linecap="round">
<path d="M24 38a26 26 0 0 1 44-14"/><path d="M76 62a26 26 0 0 1-44 14"/></g>
<g fill="url(#g_alias)"><path d="M68 16l12 8-12 8z"/><path d="M32 84l-12-8 12-8z"/></g>',
        'reply' => '<linearGradient id="g_reply" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#FCA5A5"/><stop offset="100%" stop-color="#DC2626"/></linearGradient>
<filter id="s_reply" x="-50%" y="-20%" width="200%" height="170%"><feDropShadow dx="0" dy="5" stdDeviation="4" flood-color="#991B1B" flood-opacity="0.5"/></filter>
<g filter="url(#s_reply)" fill="none" stroke="url(#g_reply)" stroke-width="11" stroke-linecap="round" stroke-linejoin="round">
<path d="M70 74V58a16 16 0 0 0-16-16H28"/><path d="M42 26 26 42l16 16"/></g>',
        'inbox' => '<linearGradient id="g_inbox" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#93C5FD"/><stop offset="100%" stop-color="#1D4ED8"/></linearGradient>
<filter id="s_inbox" x="-50%" y="-20%" width="200%" height="170%"><feDropShadow dx="0" dy="5" stdDeviation="4" flood-color="#1E3A8A" flood-opacity="0.5"/></filter>
<g filter="url(#s_inbox)"><path d="M18 50h18l6 10h16l6-10h18v26a6 6 0 0 1-6 6H24a6 6 0 0 1-6-6z" fill="url(#g_inbox)"/>
<path d="M18 50 28 20h44l10 30" fill="none" stroke="url(#g_inbox)" stroke-width="7" stroke-linejoin="round"/>
<path d="M18 50h18l6 10h16l6-10h18" fill="#fff" opacity=".15"/></g>',
        'info' => '<radialGradient id="g_info" cx="35%" cy="30%" r="75%"><stop offset="0" stop-color="#5EEAD4"/><stop offset="100%" stop-color="#0D9488"/></radialGradient>
<filter id="s_info" x="-50%" y="-20%" width="200%" height="170%"><feDropShadow dx="0" dy="5" stdDeviation="4" flood-color="#115E59" flood-opacity="0.5"/></filter>
<g filter="url(#s_info)"><circle cx="50" cy="50" r="34" fill="url(#g_info)"/><ellipse cx="38" cy="36" rx="12" ry="7" fill="#fff" opacity=".25"/>
<circle cx="50" cy="34" r="5.5" fill="#fff"/><rect x="44.5" y="46" width="11" height="26" rx="5" fill="#fff"/></g>',
        'shield' => '<linearGradient id="g_shield" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#FB7185"/><stop offset="100%" stop-color="#BE123C"/></linearGradient>
<filter id="s_shield" x="-50%" y="-20%" width="200%" height="170%"><feDropShadow dx="0" dy="5" stdDeviation="4" flood-color="#9F1239" flood-opacity="0.5"/></filter>
<g filter="url(#s_shield)"><path d="M50 10 80 22v24c0 20-13 33-30 40C33 79 20 66 20 46V22z" fill="url(#g_shield)"/>
<path d="M50 10 80 22v24c0 20-13 33-30 40z" fill="#fff" opacity=".1"/>
<path d="M36 48l10 10 20-22" fill="none" stroke="#fff" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/></g>',
        'dns' => '<linearGradient id="g_dns" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#67E8F9"/><stop offset="100%" stop-color="#0E7490"/></linearGradient>
<filter id="s_dns" x="-50%" y="-20%" width="200%" height="170%"><feDropShadow dx="0" dy="5" stdDeviation="4" flood-color="#164E63" flood-opacity="0.5"/></filter>
<g filter="url(#s_dns)">
<rect x="20" y="20" width="60" height="18" rx="5" fill="url(#g_dns)"/><circle cx="30" cy="29" r="3" fill="#fff"/><rect x="40" y="27" width="28" height="4" rx="2" fill="#fff" opacity=".7"/>
<rect x="20" y="41" width="60" height="18" rx="5" fill="url(#g_dns)"/><circle cx="30" cy="50" r="3" fill="#fff"/><rect x="40" y="48" width="28" height="4" rx="2" fill="#fff" opacity=".7"/>
<rect x="20" y="62" width="60" height="18" rx="5" fill="url(#g_dns)"/><circle cx="30" cy="71" r="3" fill="#fff"/><rect x="40" y="69" width="28" height="4" rx="2" fill="#fff" opacity=".7"/></g>',
        'key' => '<linearGradient id="g_key" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#FDE68A"/><stop offset="100%" stop-color="#CA8A04"/></linearGradient>
<filter id="s_key" x="-50%" y="-20%" width="200%" height="170%"><feDropShadow dx="0" dy="5" stdDeviation="4" flood-color="#92650a" flood-opacity="0.5"/></filter>
<g filter="url(#s_key)" transform="rotate(-45 50 50)">
<circle cx="34" cy="50" r="18" fill="url(#g_key)"/><circle cx="34" cy="50" r="7" fill="#fff" opacity=".85"/>
<rect x="50" y="45" width="36" height="10" rx="2" fill="url(#g_key)"/><rect x="68" y="55" width="8" height="10" fill="url(#g_key)"/><rect x="78" y="55" width="8" height="14" fill="url(#g_key)"/>
<ellipse cx="28" cy="44" rx="6" ry="4" fill="#fff" opacity=".3"/></g>',
        'lock' => '<linearGradient id="g_lock" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#34D399"/><stop offset="100%" stop-color="#047857"/></linearGradient>
<linearGradient id="g2_lock" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#D1D5DB"/><stop offset="100%" stop-color="#9CA3AF"/></linearGradient>
<filter id="s_lock" x="-50%" y="-20%" width="200%" height="170%"><feDropShadow dx="0" dy="5" stdDeviation="4" flood-color="#064E3B" flood-opacity="0.45"/></filter>
<g filter="url(#s_lock)"><path d="M32 44V32a18 18 0 0 1 36 0v12" fill="none" stroke="url(#g2_lock)" stroke-width="9" stroke-linecap="round"/>
<rect x="22" y="42" width="56" height="42" rx="9" fill="url(#g_lock)"/><path d="M22 50c14 5 42 5 56 0v-2c0-3-28-3-56 0z" fill="#fff" opacity=".12"/>
<circle cx="50" cy="60" r="6" fill="#fff" opacity=".9"/><rect x="47.3" y="64" width="5.4" height="11" rx="2.5" fill="#fff" opacity=".9"/></g>',
        'filter' => '<linearGradient id="g_filter" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#FDBA74"/><stop offset="100%" stop-color="#C2410C"/></linearGradient>
<filter id="s_filter" x="-50%" y="-20%" width="200%" height="170%"><feDropShadow dx="0" dy="5" stdDeviation="4" flood-color="#7C2D12" flood-opacity="0.5"/></filter>
<g filter="url(#s_filter)"><path d="M18 22h64l-24 28v22l-16 8V50z" fill="url(#g_filter)"/><path d="M18 22h64l-6 7H24z" fill="#fff" opacity=".2"/>
<circle cx="70" cy="22" r="4" fill="#fff" opacity=".8"/><circle cx="60" cy="14" r="3" fill="#fff" opacity=".6"/><circle cx="78" cy="32" r="2.5" fill="#fff" opacity=".6"/></g>',
        'ban' => '<linearGradient id="g_ban" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#F87171"/><stop offset="100%" stop-color="#B91C1C"/></linearGradient>
<filter id="s_ban" x="-50%" y="-20%" width="200%" height="170%"><feDropShadow dx="0" dy="5" stdDeviation="4" flood-color="#7F1D1D" flood-opacity="0.5"/></filter>
<g filter="url(#s_ban)"><circle cx="50" cy="50" r="34" fill="url(#g_ban)"/><ellipse cx="38" cy="36" rx="12" ry="7" fill="#fff" opacity=".2"/>
<path d="M28 28l44 44" stroke="#fff" stroke-width="7" stroke-linecap="round"/></g>',
        'send' => '<linearGradient id="g_send" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#60A5FA"/><stop offset="100%" stop-color="#0284C7"/></linearGradient>
<filter id="s_send" x="-50%" y="-20%" width="200%" height="170%"><feDropShadow dx="0" dy="5" stdDeviation="4" flood-color="#075985" flood-opacity="0.5"/></filter>
<g filter="url(#s_send)"><path d="M14 50 82 20 60 84 46 58z" fill="url(#g_send)"/><path d="M14 50 82 20 46 58z" fill="#fff" opacity=".22"/>
<path d="M46 58 82 20" stroke="#0c4a6e" stroke-width="2" opacity=".3"/></g>',
        'zap' => '<linearGradient id="g_zap" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#C4B5FD"/><stop offset="100%" stop-color="#6D28D9"/></linearGradient>
<filter id="s_zap" x="-50%" y="-20%" width="200%" height="170%"><feDropShadow dx="0" dy="5" stdDeviation="4" flood-color="#4C1D95" flood-opacity="0.5"/></filter>
<g filter="url(#s_zap)"><path d="M56 12 24 56h20l-6 32 36-46H54z" fill="url(#g_zap)"/><path d="M56 12 40 34h12z" fill="#fff" opacity=".25"/></g>',
        'queue' => '<linearGradient id="g_queue" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#FCD34D"/><stop offset="100%" stop-color="#B45309"/></linearGradient>
<filter id="s_queue" x="-50%" y="-20%" width="200%" height="170%"><feDropShadow dx="0" dy="5" stdDeviation="4" flood-color="#78350F" flood-opacity="0.5"/></filter>
<g filter="url(#s_queue)"><rect x="18" y="22" width="64" height="14" rx="5" fill="url(#g_queue)"/><rect x="18" y="43" width="64" height="14" rx="5" fill="url(#g_queue)" opacity=".85"/><rect x="18" y="64" width="40" height="14" rx="5" fill="url(#g_queue)" opacity=".7"/></g>',
        'pulse' => '<linearGradient id="g_pulse" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#4ADE80"/><stop offset="100%" stop-color="#15803D"/></linearGradient>
<filter id="s_pulse" x="-50%" y="-20%" width="200%" height="170%"><feDropShadow dx="0" dy="5" stdDeviation="4" flood-color="#14532D" flood-opacity="0.5"/></filter>
<g filter="url(#s_pulse)"><rect x="12" y="30" width="76" height="40" rx="10" fill="url(#g_pulse)"/><path d="M12 48c20 6 50-20 76 0" fill="none" stroke="#fff" stroke-width="2" opacity=".2"/>
<path d="M20 50h12l6-14 8 28 8-20 6 6h20" fill="none" stroke="#fff" stroke-width="4.2" stroke-linecap="round" stroke-linejoin="round"/></g>',
        'backup' => '<linearGradient id="g_backup" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#94A3B8"/><stop offset="100%" stop-color="#475569"/></linearGradient>
<filter id="s_backup" x="-50%" y="-20%" width="200%" height="170%"><feDropShadow dx="0" dy="5" stdDeviation="4" flood-color="#334155" flood-opacity="0.5"/></filter>
<g filter="url(#s_backup)"><path d="M30 70a16 16 0 0 1-3-31.7 20 20 0 0 1 38.7-7A15 15 0 0 1 70 70z" fill="url(#g_backup)"/>
<path d="M30 70a16 16 0 0 1-3-31.7 20 20 0 0 1 10-10" fill="#fff" opacity=".15"/>
<path d="M50 50v22m0 0-8-8m8 8 8-8" fill="none" stroke="#fff" stroke-width="4.5" stroke-linecap="round" stroke-linejoin="round"/></g>',
        'gear' => '<linearGradient id="g_gear" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#5EEAD4"/><stop offset="100%" stop-color="#0D9488"/></linearGradient>
<filter id="s_gear" x="-50%" y="-20%" width="200%" height="170%"><feDropShadow dx="0" dy="5" stdDeviation="4" flood-color="#115E59" flood-opacity="0.5"/></filter>
<g filter="url(#s_gear)"><path d="M50 14v10M50 76v10M86 50H76M24 50H14M73 27l-7 7M34 66l-7 7M73 73l-7-7M34 34l-7-7" stroke="url(#g_gear)" stroke-width="9" stroke-linecap="round"/>
<circle cx="50" cy="50" r="22" fill="url(#g_gear)"/><circle cx="50" cy="50" r="9" fill="#fff" opacity=".9"/><ellipse cx="43" cy="42" rx="7" ry="4" fill="#fff" opacity=".2"/></g>',
        'users' => '<linearGradient id="g_users" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#C4B5FD"/><stop offset="100%" stop-color="#6D28D9"/></linearGradient>
<filter id="s_users" x="-50%" y="-20%" width="200%" height="170%"><feDropShadow dx="0" dy="5" stdDeviation="4" flood-color="#4C1D95" flood-opacity="0.5"/></filter>
<g filter="url(#s_users)"><circle cx="38" cy="38" r="14" fill="url(#g_users)"/><path d="M14 82c0-16 11-26 24-26s24 10 24 26" fill="url(#g_users)"/>
<circle cx="68" cy="42" r="11" fill="url(#g_users)" opacity=".85"/><path d="M58 82c0-13 7-21 20-23" fill="none" stroke="url(#g_users)" stroke-width="10" stroke-linecap="round" opacity=".85"/>
<ellipse cx="33" cy="32" rx="5" ry="3" fill="#fff" opacity=".3"/></g>',
        'package' => '<linearGradient id="gTop_package" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#FCD34D"/><stop offset="100%" stop-color="#D97706"/></linearGradient>
<linearGradient id="gL_package" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#B45309"/><stop offset="100%" stop-color="#92400E"/></linearGradient>
<linearGradient id="gR_package" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#D97706"/><stop offset="100%" stop-color="#B45309"/></linearGradient>
<filter id="s_package" x="-50%" y="-20%" width="200%" height="170%"><feDropShadow dx="0" dy="5" stdDeviation="4" flood-color="#78350F" flood-opacity="0.5"/></filter>
<g filter="url(#s_package)"><path d="M50 14 84 30 50 46 16 30z" fill="url(#gTop_package)"/><path d="M16 30v38l34 16V46z" fill="url(#gL_package)"/><path d="M84 30v38L50 84V46z" fill="url(#gR_package)"/>
<path d="M50 14 84 30l-12 6-34-16z" fill="#fff" opacity=".18"/></g>',
        'calendar' => '<linearGradient id="g_calendar" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#F472B6"/><stop offset="100%" stop-color="#BE185D"/></linearGradient>
<filter id="s_calendar" x="-50%" y="-20%" width="200%" height="170%"><feDropShadow dx="0" dy="5" stdDeviation="4" flood-color="#831843" flood-opacity="0.5"/></filter>
<g filter="url(#s_calendar)"><rect x="16" y="24" width="68" height="58" rx="9" fill="url(#g_calendar)"/><rect x="16" y="24" width="68" height="16" rx="9" fill="#9D174D"/>
<rect x="30" y="14" width="7" height="16" rx="3" fill="#FBCFE8"/><rect x="63" y="14" width="7" height="16" rx="3" fill="#FBCFE8"/>
<g fill="#fff" opacity=".9"><circle cx="30" cy="54" r="4"/><circle cx="50" cy="54" r="4"/><circle cx="70" cy="54" r="4"/><circle cx="30" cy="68" r="4"/><circle cx="50" cy="68" r="4"/></g></g>',
        'move' => '<linearGradient id="g_move" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#A5B4FC"/><stop offset="100%" stop-color="#4338CA"/></linearGradient>
<filter id="s_move" x="-50%" y="-20%" width="200%" height="170%"><feDropShadow dx="0" dy="5" stdDeviation="4" flood-color="#312E81" flood-opacity="0.5"/></filter>
<g filter="url(#s_move)"><path d="M14 32h22l7 8h43a4 4 0 0 1 4 4v34a4 4 0 0 1-4 4H14a4 4 0 0 1-4-4V36a4 4 0 0 1 4-4z" fill="url(#g_move)"/>
<path d="M14 32h22l7 8H18z" fill="#fff" opacity=".2"/><path d="M46 60h26m0 0-8-8m8 8-8 8" fill="none" stroke="#fff" stroke-width="4.5" stroke-linecap="round" stroke-linejoin="round"/></g>',
        'user' => '<linearGradient id="g_user" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#FCA5A5"/><stop offset="100%" stop-color="#DC2626"/></linearGradient>
<filter id="s_user" x="-50%" y="-20%" width="200%" height="170%"><feDropShadow dx="0" dy="5" stdDeviation="4" flood-color="#991B1B" flood-opacity="0.5"/></filter>
<g filter="url(#s_user)"><circle cx="50" cy="38" r="18" fill="url(#g_user)"/><ellipse cx="43" cy="31" rx="6" ry="4" fill="#fff" opacity=".3"/>
<path d="M16 84c0-19 15-31 34-31s34 12 34 31" fill="url(#g_user)"/></g>',
        'search' => '<linearGradient id="g_search" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#5EEAD4"/><stop offset="100%" stop-color="#0D9488"/></linearGradient>
<filter id="s_search" x="-50%" y="-20%" width="200%" height="170%"><feDropShadow dx="0" dy="5" stdDeviation="4" flood-color="#115E59" flood-opacity="0.5"/></filter>
<g filter="url(#s_search)"><circle cx="43" cy="43" r="24" fill="none" stroke="url(#g_search)" stroke-width="10"/><ellipse cx="35" cy="33" rx="8" ry="5" fill="#fff" opacity=".3"/>
<path d="M61 61 82 82" stroke="url(#g_search)" stroke-width="11" stroke-linecap="round"/></g>',
    ];
}

function rich_icon(string $name, int $size = 48): string {
    static $defs = null;
    if ($defs === null) $defs = rich_icon_defs();
    if (!isset($defs[$name])) return icon($name, (int)round($size * 0.6));
    return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 100 100" aria-hidden="true">' . $defs[$name] . '</svg>';
}
