<?php
// Usage (run as vmail): mailbox.php list <email> [limit] | read <email> <id>
require __DIR__ . '/maildir.php';
[$cmd, $email, $arg] = array_pad(array_slice($argv, 1), 3, '');
$files = maildir_files($email);
if ($cmd === 'list') {
    $out = [];
    foreach (array_slice($files, 0, max(1, min(50, (int)($arg ?: 20))), true) as $id => [$file]) $out[] = maildir_summary((string)$id, $file);
    echo json_encode(['messages' => $out], JSON_INVALID_UTF8_SUBSTITUTE);
} elseif ($cmd === 'read' && isset($files[$arg])) {
    [$h, $body] = mime_split((string)file_get_contents($files[$arg][0], false, null, 0, 2000000));
    $msg = maildir_summary($arg, $files[$arg][0]);
    $msg['text'] = mb_substr(mime_text($h, $body), 0, 20000);
    echo json_encode($msg, JSON_INVALID_UTF8_SUBSTITUTE);
} else {
    echo json_encode(['error' => 'not found']);
}
