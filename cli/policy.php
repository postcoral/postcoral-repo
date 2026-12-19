<?php
// Postfix policy service (started by Postfix): counts recipients per account and
// per day, and stops sending when the package limit is reached.
// If anything fails it answers DUNNO, so mail never stops because of this check.
require __DIR__ . '/../panel/config.php';
require __DIR__ . '/policy-lib.php';

set_time_limit(0);
$in = fopen('php://stdin', 'r');
$out = fopen('php://stdout', 'w');
$attr = [];
while (($line = fgets($in)) !== false) {
    $line = rtrim($line, "\r\n");
    if ($line !== '') {
        [$k, $v] = array_pad(explode('=', $line, 2), 2, '');
        $attr[$k] = $v;
        continue;
    }
    $failed = false;
    try {
        $action = policy_decide($attr);
    } catch (Throwable $e) {
        error_log('postcoral policy: ' . $e->getMessage());
        $action = 'DUNNO';
        $failed = true;
    }
    fwrite($out, "action=$action\n\n");
    fflush($out);
    if ($failed) exit(0);   // Postfix starts a fresh process with a new database connection
    $attr = [];
}
