<?php
define('BASE_PATH', __DIR__);
define('BASE_URL',  '/rdv_medical');
require_once 'includes/functions.php';
startSession();
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 3600,
        $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}
session_destroy();
header('Location: /rdv_medical/login.php');
exit;
