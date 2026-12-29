<?php

declare(strict_types=1);

/*
 * Signs the admin out: clears only the admin_* keys set by
 * admin/login.php and returns to the admin login. Unlike ../logout.php
 * (which destroys the shared session), this leaves any student login
 * in the same browser untouched.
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
