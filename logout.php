<?php

declare(strict_types=1);

/*
 * Logs the student out: clears the session created by login.php and
 * sends the visitor back to the login page. Cookie parameters match
 * login.php / register.php / index.php so the same session is cleared.
 */

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

$_SESSION = [];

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
