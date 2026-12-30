<?php

declare(strict_types=1);

/*
 * Clears the login.php session and returns to the login page.
 * Cookie params must match login/register/index, or a different
 * session is cleared and the old one survives.
 */

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

$_SESSION = [];

// Also expire the cookie, or the browser replays the dead session ID.
if (ini_get('session.use_cookies') !== '' && ini_get('session.use_cookies') !== '0') {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'] ?? '/',
        $params['domain'] ?? '',
        (bool) ($params['secure'] ?? false),
        (bool) ($params['httponly'] ?? false)
    );
}

session_destroy();

header('Location: LoginPage.html');
exit;
