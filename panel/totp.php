<?php
// RFC 6238 time-based one-time passwords (SHA-1, 6 digits, 30 seconds)
const B32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

function base32_encode(string $bin): string {
    $bits = '';
    foreach (str_split($bin) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    $out = '';
    foreach (str_split($bits, 5) as $chunk) $out .= B32[bindec(str_pad($chunk, 5, '0'))];
    return $out;
}

function base32_decode(string $s): string {
    $bits = '';
    foreach (str_split(strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $s))) as $c) {
        $bits .= str_pad(decbin(strpos(B32, $c)), 5, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 8) as $byte) if (strlen($byte) === 8) $out .= chr(bindec($byte));
    return $out;
}

function totp_code(string $secret, int $step, int $digits = 6): string {
    $hash = hash_hmac('sha1', pack('J', $step), base32_decode($secret), true);
    $off = ord($hash[19]) & 15;
    $num = unpack('N', substr($hash, $off, 4))[1] & 0x7FFFFFFF;
    return str_pad((string)($num % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
}

/** Returns the matched time step (to block re-use), or null. */
function totp_verify(string $secret, string $code, int $lastStep = 0, ?int $now = null): ?int {
    $code = preg_replace('/\s+/', '', $code);
    if (!preg_match('/^\d{6}$/', $code)) return null;
    $cur = intdiv($now ?? time(), 30);
    for ($step = $cur - 1; $step <= $cur + 1; $step++) {
        if ($step > $lastStep && hash_equals(totp_code($secret, $step), $code)) return $step;
    }
    return null;
}

function totp_new_secret(): string { return base32_encode(random_bytes(20)); }

/** Returns [plain codes shown once, hashes to store]. */
function backup_codes(): array {
    $plain = $hashed = [];
    for ($i = 0; $i < 8; $i++) {
        $raw = substr(base32_encode(random_bytes(6)), 0, 8);
        $plain[] = substr($raw, 0, 4) . '-' . substr($raw, 4);
        $hashed[] = hash('sha256', $raw);
    }
    return [$plain, $hashed];
}

/** Uses up a backup code. Returns the remaining hashes, or null if wrong. */
function backup_use(array $hashes, string $code): ?array {
    $h = hash('sha256', strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code)));
    $i = array_search($h, $hashes, true);
    if ($i === false) return null;
    unset($hashes[$i]);
    return array_values($hashes);
}
