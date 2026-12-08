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
        'grid' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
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
    ];
    return '<svg class="ic" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($p[$name] ?? '') . '</svg>';
}
