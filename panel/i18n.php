<?php
// English text is the key. Missing translations fall back to English.
const PC_LANGS = ['en' => 'English', 'bn' => 'বাংলা', 'fr' => 'Français', 'ar' => 'العربية'];

function lang(): string {
    static $lang = null;
    if ($lang === null) {
        $lang = (string)($_COOKIE['pc_lang'] ?? '');
        if (!isset(PC_LANGS[$lang])) {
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
function text_dir(): string { return lang() === 'ar' ? 'rtl' : 'ltr'; }
