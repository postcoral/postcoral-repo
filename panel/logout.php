<?php
require_once __DIR__ . '/auth.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok()) {
    if (current_user()) audit_log('logout', current_user()['username']);
    $_SESSION = [];
    session_destroy();
}
header('Location: /login.php');
exit;
