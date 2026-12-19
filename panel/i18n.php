<?php
// English text is the key. Missing translations fall back to English.
// More languages are added as their translation files are finished; each
// code here must have a matching panel/lang/<code>.php or it silently shows
// English. (Still to add: hi, zh, ja, id, ur, tr, vi, ko, sw, fa, th.)
const PC_LANGS = [
    'en' => 'English', 'es' => 'Español', 'pt' => 'Português', 'bn' => 'বাংলা',
    'ru' => 'Русский', 'fr' => 'Français', 'de' => 'Deutsch', 'it' => 'Italiano',
    'ar' => 'العربية',
];

/** Guesses a first-time visitor's language from their browser's Accept-Language
 *  header, matched against the languages this panel supports. Only used until
 *  someone picks a language from the top bar, which is then remembered in a
 *  cookie and always wins after that. */
function detect_browser_lang(): ?string {
    $header = (string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '');
    if ($header === '') return null;
    $best = null; $bestQ = -1.0;
    foreach (explode(',', $header) as $part) {
        $part = trim($part);
        if ($part === '') continue;
        $bits = explode(';', $part);
        $tag = strtolower(trim($bits[0]));
        $q = 1.0;
        if (isset($bits[1]) && preg_match('/q=([0-9.]+)/', $bits[1], $m)) $q = (float)$m[1];
        if ($q <= $bestQ) continue;
        $primary = explode('-', $tag)[0];
        if (isset(PC_LANGS[$tag])) { $best = $tag; $bestQ = $q; }
        elseif (isset(PC_LANGS[$primary])) { $best = $primary; $bestQ = $q; }
    }
    return $best;
}

function lang(): string {
    static $lang = null;
    if ($lang === null) {
        $cookie = (string)($_COOKIE['pc_lang'] ?? '');
        if (isset(PC_LANGS[$cookie])) {
            $lang = $cookie;
        } else {
            $lang = function_exists('setting') ? setting('default_lang') : 'en';
            if (!isset(PC_LANGS[$lang])) $lang = 'en';
        }
    }
    return $lang;
}

function lang_map(): array {
    static $map = null;
    if ($map === null) {
        $file = __DIR__ . '/lang/' . lang() . '.php';
        $map = (lang() !== 'en' && is_file($file)) ? require $file : [];
    }
    return $map;
}

function t(string $s): string { return lang_map()[$s] ?? $s; }
function text_dir(): string { return in_array(lang(), ['ar', 'ur', 'fa'], true) ? 'rtl' : 'ltr'; }
