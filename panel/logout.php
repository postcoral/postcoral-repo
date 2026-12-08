<?php
require_once __DIR__ . '/auth.php';
if (current_user()) {
    audit_log('logout', current_user()['username']);
}
$_SESSION = [];
session_destroy();
header('Location: /login.php');
exit;
