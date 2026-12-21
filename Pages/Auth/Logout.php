<?php

if ($conn !== null) {
    rememberLoginRevoke($conn);
} else {
    rememberLoginClearCookie();
}
$_SESSION = [];
$params = session_get_cookie_params();
setcookie(session_name(), '', [
    'expires' => time() - 3600,
    'path' => $params['path'],
    'domain' => $params['domain'],
    'secure' => $params['secure'],
    'httponly' => $params['httponly'],
    'samesite' => $params['samesite'] ?: 'Lax',
]);
session_destroy();
header('Location: /');
exit();
