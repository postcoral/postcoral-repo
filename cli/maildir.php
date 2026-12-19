<?php
// Read-only Maildir helpers.
function maildir_path(string $email): ?string {
    if (!preg_match('/^([a-z0-9][a-z0-9._+-]*)@([a-z0-9][a-z0-9.-]*)$/', $email, $m) || str_contains($email, '..')) return null;
    return (getenv('PC_VMAIL') ?: '/var/vmail') . "/{$m[2]}/{$m[1]}/Maildir";
}

/** id => file, newest first */
function maildir_files(string $email): array {
    $base = maildir_path($email);
    if ($base === null) return [];
    $files = [];
    foreach (['new', 'cur'] as $sub) {
        foreach (@scandir("$base/$sub") ?: [] as $name) {
            if ($name[0] === '.' || !is_file("$base/$sub/$name") || is_link("$base/$sub/$name")) continue;
            $files[explode(':', $name)[0]] = ["$base/$sub/$name", (int)filemtime("$base/$sub/$name")];
        }
    }
    uasort($files, fn($a, $b) => $b[1] <=> $a[1]);
    return $files;
}

function mime_split(string $raw): array {
    $parts = preg_split('/\r?\n\r?\n/', $raw, 2);
    $headers = [];
    foreach (preg_split('/\r?\n(?![ \t])/', $parts[0]) as $line) {
        if (!str_contains($line, ':')) continue;
        [$k, $v] = explode(':', $line, 2);
        $headers[strtolower($k)] ??= trim(preg_replace('/\r?\n[ \t]+/', ' ', $v));
    }
    return [$headers, $parts[1] ?? ''];
}

function mime_decode_header(string $v): string {
    return (string)@iconv_mime_decode($v, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
}

/** Best plain-text version of a message part. */
function mime_text(array $h, string $body, int $depth = 0): string {
    $type = $h['content-type'] ?? 'text/plain';
    if (stripos($type, 'multipart/') === 0 && $depth < 5 && preg_match('/boundary="?([^";]+)"?/i', $type, $m)) {
        $html = '';
        foreach (array_slice(explode('--' . $m[1], $body), 1) as $chunk) {
            if (str_starts_with($chunk, '--')) break;
            [$ph, $pb] = mime_split(ltrim($chunk, "\r\n"));
            if (stripos($ph['content-disposition'] ?? '', 'attachment') === 0) continue;
            $text = mime_text($ph, $pb, $depth + 1);
            if (stripos($ph['content-type'] ?? 'text/plain', 'text/html') === 0) $html = $text;
            elseif (trim($text) !== '') return $text;
        }
        return $html;
    }
    if (stripos($type, 'text/') !== 0) return '';
    $enc = strtolower($h['content-transfer-encoding'] ?? '');
    if ($enc === 'base64') $body = (string)base64_decode($body);
    if ($enc === 'quoted-printable') $body = quoted_printable_decode($body);
    if (preg_match('/charset="?([A-Za-z0-9._-]+)"?/i', $type, $m) && strcasecmp($m[1], 'utf-8') !== 0) {
        $conv = @iconv($m[1], 'UTF-8//IGNORE', $body);
        if ($conv !== false) $body = $conv;
    }
    if (stripos($type, 'text/html') === 0) $body = html_entity_decode(strip_tags(preg_replace('#<(style|script)\b.*?</\1>#is', '', $body)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return $body;
}

function maildir_summary(string $id, string $file): array {
    [$h] = mime_split((string)file_get_contents($file, false, null, 0, 65536));
    return ['id' => $id, 'from' => mime_decode_header($h['from'] ?? ''), 'to' => mime_decode_header($h['to'] ?? ''),
        'subject' => mime_decode_header($h['subject'] ?? ''), 'date' => $h['date'] ?? ''];
}
