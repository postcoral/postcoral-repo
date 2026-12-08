<?php
// Small QR encoder (byte mode, error level M, versions 1-10), enough for 2FA links.
function qr_svg(string $text, int $px = 180): string {
    // [data codewords, EC codewords per block, number of blocks]
    $spec = [1=>[16,10,1],2=>[28,16,1],3=>[44,26,1],4=>[64,18,2],5=>[86,24,2],6=>[108,16,4],7=>[124,18,4],8=>[154,22,4],9=>[182,22,5],10=>[216,26,5]];
    $len = strlen($text);
    $ver = 0;
    foreach ($spec as $v => $s) if ($len + ($v < 10 ? 2 : 3) <= $s[0]) { $ver = $v; break; }
    if (!$ver) return '';
    [$nData, $nEc, $nBlocks] = $spec[$ver];

    $bits = '0100' . str_pad(decbin($len), $ver < 10 ? 8 : 16, '0', STR_PAD_LEFT);
    foreach (str_split($text) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    $bits .= str_repeat('0', min(4, $nData * 8 - strlen($bits)));
    if (strlen($bits) % 8) $bits .= str_repeat('0', 8 - strlen($bits) % 8);
    $data = array_map('bindec', str_split($bits, 8));
    for ($i = 0; count($data) < $nData; $i++) $data[] = $i % 2 ? 0x11 : 0xEC;

    // Reed-Solomon over GF(256)
    $exp = $log = [];
    for ($i = 0, $x = 1; $i < 255; $i++) { $exp[$i] = $x; $log[$x] = $i; $x <<= 1; if ($x & 256) $x ^= 0x11D; }
    $mul = fn($a, $b) => ($a && $b) ? $exp[($log[$a] + $log[$b]) % 255] : 0;
    $gen = [1];
    for ($i = 0; $i < $nEc; $i++) {
        $next = array_fill(0, count($gen) + 1, 0);
        foreach ($gen as $j => $g) { $next[$j] ^= $g; $next[$j + 1] ^= $mul($g, $exp[$i]); }
        $gen = $next;
    }
    $short = intdiv($nData, $nBlocks);
    $extra = $nData % $nBlocks;
    $blocks = $ecs = [];
    for ($b = 0, $pos = 0; $b < $nBlocks; $b++) {
        $n = $short + ($b >= $nBlocks - $extra ? 1 : 0);
        $block = array_slice($data, $pos, $n);
        $pos += $n;
        $rem = array_merge($block, array_fill(0, $nEc, 0));
        for ($i = 0; $i < $n; $i++) {
            $f = $rem[$i];
            if ($f) foreach ($gen as $j => $g) $rem[$i + $j] ^= $mul($g, $f);
        }
        $blocks[] = $block;
        $ecs[] = array_slice($rem, $n);
    }
    $words = [];
    for ($i = 0; $i <= $short; $i++) foreach ($blocks as $b) if (isset($b[$i])) $words[] = $b[$i];
    for ($i = 0; $i < $nEc; $i++) foreach ($ecs as $e) $words[] = $e[$i];

    $size = $ver * 4 + 17;
    $m = array_fill(0, $size, array_fill(0, $size, 0));
    $fixed = $m;
    $set = function (int $r, int $c, int $v) use (&$m, &$fixed, $size) {
        if ($r >= 0 && $c >= 0 && $r < $size && $c < $size) { $m[$r][$c] = $v; $fixed[$r][$c] = 1; }
    };
    foreach ([[0, 0], [0, $size - 7], [$size - 7, 0]] as [$r0, $c0]) {
        for ($r = -1; $r <= 7; $r++) for ($c = -1; $c <= 7; $c++) {
            $d = max(abs($r - 3), abs($c - 3));
            $set($r0 + $r, $c0 + $c, ($d !== 2 && $d !== 4) ? 1 : 0);
        }
    }
    $align = [2=>[6,18],3=>[6,22],4=>[6,26],5=>[6,30],6=>[6,34],7=>[6,22,38],8=>[6,24,42],9=>[6,26,46],10=>[6,28,50]][$ver] ?? [];
    foreach ($align as $r0) foreach ($align as $c0) {
        if ($fixed[$r0][$c0]) continue;
        for ($r = -2; $r <= 2; $r++) for ($c = -2; $c <= 2; $c++) $set($r0 + $r, $c0 + $c, max(abs($r), abs($c)) !== 1 ? 1 : 0);
    }
    for ($i = 8; $i < $size - 8; $i++) {
        if (!$fixed[6][$i]) $set(6, $i, ($i + 1) % 2);
        if (!$fixed[$i][6]) $set($i, 6, ($i + 1) % 2);
    }
    $format = function (int $mask) use ($set, $size) {
        $d = $mask; // level M = 00
        $rem = $d;
        for ($i = 0; $i < 10; $i++) $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        $f = (($d << 10) | $rem) ^ 0x5412;
        $bit = fn($i) => ($f >> $i) & 1;
        for ($i = 0; $i <= 5; $i++) $set($i, 8, $bit($i));
        $set(7, 8, $bit(6)); $set(8, 8, $bit(7)); $set(8, 7, $bit(8));
        for ($i = 9; $i < 15; $i++) $set(8, 14 - $i, $bit($i));
        for ($i = 0; $i < 8; $i++) $set(8, $size - 1 - $i, $bit($i));
        for ($i = 8; $i < 15; $i++) $set($size - 15 + $i, 8, $bit($i));
        $set($size - 8, 8, 1);
    };
    $format(0);
    if ($ver >= 7) {
        $rem = $ver;
        for ($i = 0; $i < 12; $i++) $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
        $v = ($ver << 12) | $rem;
        for ($i = 0; $i < 18; $i++) {
            $a = $size - 11 + $i % 3; $b = intdiv($i, 3);
            $set($b, $a, ($v >> $i) & 1); $set($a, $b, ($v >> $i) & 1);
        }
    }
    $total = count($words) * 8;
    for ($right = $size - 1, $i = 0; $right >= 1; $right -= 2) {
        if ($right === 6) $right = 5;
        for ($k = 0; $k < $size; $k++) {
            for ($j = 0; $j < 2; $j++) {
                $c = $right - $j;
                $r = (($right + 1) & 2) === 0 ? $size - 1 - $k : $k;
                if (!$fixed[$r][$c] && $i < $total) { $m[$r][$c] = ($words[$i >> 3] >> (7 - ($i & 7))) & 1; $i++; }
            }
        }
    }
    // mask 0, written into the format bits above
    for ($r = 0; $r < $size; $r++) for ($c = 0; $c < $size; $c++) if (!$fixed[$r][$c] && ($r + $c) % 2 === 0) $m[$r][$c] ^= 1;

    $path = '';
    foreach ($m as $r => $row) foreach ($row as $c => $v) if ($v) $path .= "M{$c} {$r}h1v1h-1z";
    $box = $size + 8;
    return "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"-4 -4 {$box} {$box}\" width=\"{$px}\" height=\"{$px}\" shape-rendering=\"crispEdges\" role=\"img\" aria-label=\"QR code\"><rect x=\"-4\" y=\"-4\" width=\"{$box}\" height=\"{$box}\" fill=\"#fff\"/><path d=\"{$path}\" fill=\"#000\"/></svg>";
}
