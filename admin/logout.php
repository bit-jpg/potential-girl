<?php

declare(strict_types=1);

/*
 * Signs admin out: clears only admin_* keys (login.php).
 * Unlike ../logout.php, which destroys the shared session, a
 * student sign in in the same browser survives.
 */

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

foreach (['admin_id', 'admin_username', 'admin_email', 'admin_role',
          'admin_fname', 'admin_mname', 'admin_lname', 'admin_suffix',
          'admin_session_version', 'admin_csrf_token'] as $key) {
    unset($_SESSION[$key]);
}

session_regenerate_id(true);

header('Location: login.php?logged_out=1');
exit;
