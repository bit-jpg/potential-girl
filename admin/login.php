<?php

declare(strict_types=1);

/*
 * Admin login (admin/login.php) — deliberately minimal, unlike the
 * student login (slideshow, animations, Font Awesome).
 *
 * Authenticates against tbl_admin (see Databases/inquiriesschoolportaldb.sql):
 *   username / email   login identifier (either is accepted)
 *   password_hash      password_verify() against the typed password
 *   role               super_admin | registrar | faculty | staff |
 *                      accounting (stored in session; grants are mapped
 *                      in resources/php_scripts/admin_roles.php)
 *   status             only "active" accounts may sign in; suspending
 *                      an account (status='inactive') or bumping its
 *                      session_version drops live sessions — enforced
 *                      per-request by admin_guard() (admin_roles.php)
 *   last_login         stamped on every successful sign-in
 *
 * The dump seeds no admin rows, so create the first account by hand, e.g.:
 *   php -r "echo password_hash('change-me', PASSWORD_DEFAULT);"
 *   INSERT INTO tbl_admin (lname, fname, contact_no, email, username,
 *                          password_hash, role, status)
 *   VALUES ('Doe', 'Admin', '09171234567', 'admin@school.edu', 'admin',
 *           '<hash from above>', 'super_admin', 'active');
 *
 * On success the admin is stored under admin_* session keys (separate from
 * the student keys in login.php / index.php) and sent to index.php here.
 * Field names: adminUsername / adminPassword.
 */

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

require_once __DIR__ . '/../resources/php_scripts/dbconn.php';

/** Escape a value for safe output in HTML text and attributes. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// Already signed in as an admin: skip the form.
if (!empty($_SESSION['admin_id']) && is_numeric($_SESSION['admin_id'])) {
    header('Location: index.php');
    exit;
}

if (empty($_SESSION['admin_csrf_token']) || !is_string($_SESSION['admin_csrf_token'])) {
    $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
}

$message = '';
$usernameInput = '';

if (($_GET['logged_out'] ?? '') === '1') {
    $message = 'You have been signed out.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $usernameInput = trim((string) ($_POST['adminUsername'] ?? ''));
    $password = (string) ($_POST['adminPassword'] ?? '');

    $tokenOk = isset($_POST['csrf_token'], $_SESSION['admin_csrf_token'])
        && is_string($_POST['csrf_token'])
        && hash_equals($_SESSION['admin_csrf_token'], $_POST['csrf_token']);

    if (!$tokenOk) {
        $message = 'Your session has expired. Please try again.';
    } elseif ($usernameInput === '' && $password === '') {
        $message = 'Both username/email and password are required!';
    } elseif ($usernameInput === '') {
        $message = 'Please enter your username or email.';
    } elseif ($password === '') {
        $message = 'Password is empty!';
    } else {
        try {
            $stmt = db_connect()->prepare(
                'SELECT admin_id, username, email, password_hash, role, status,
                        session_version, fname, mname, lname, suffix
                 FROM tbl_admin
                 WHERE username = ? OR email = ?'
            );
            $stmt->execute([$usernameInput, $usernameInput]);
            $rows = $stmt->fetchAll();

            // A username could theoretically equal another admin's email,
            // so verify the password against every matching row.
            $matched = null;
            foreach ($rows as $row) {
                if (password_verify($password, $row['password_hash'])) {
                    $matched = $row;
                    break;
                }
            }

            if ($matched !== null && $matched['status'] !== 'active') {
                $message = 'This admin account is inactive. Please contact a super admin.';
            } elseif ($matched !== null) {
                try {
                    // Best effort: failing to stamp last_login must not block the login.
                    $update = db_connect()->prepare(
                        'UPDATE tbl_admin SET last_login = NOW() WHERE admin_id = ?'
                    );
                    $update->execute([$matched['admin_id']]);
                } catch (PDOException $updateError) {
                    error_log('Could not update admin last_login: ' . $updateError->getMessage());
                }

                session_regenerate_id(true);
                $_SESSION['admin_id'] = (int) $matched['admin_id'];
                $_SESSION['admin_username'] = (string) $matched['username'];
                $_SESSION['admin_email'] = (string) $matched['email'];
                $_SESSION['admin_role'] = (string) $matched['role'];
                $_SESSION['admin_fname'] = (string) $matched['fname'];
                $_SESSION['admin_mname'] = (string) ($matched['mname'] ?? '');
                $_SESSION['admin_lname'] = (string) $matched['lname'];
                $_SESSION['admin_suffix'] = (string) ($matched['suffix'] ?? '');
                $_SESSION['admin_session_version'] = (int) ($matched['session_version'] ?? 1);
                $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
                header('Location: index.php');
                exit;
            } else {
                $message = 'Invalid username/email or password.';
            }
        } catch (PDOException $exception) {
            error_log('Admin login failed: ' . $exception->getMessage());
            $message = 'Admin login is currently unavailable. Please try again later.';
        }
    }

    // One token per attempt: the re-rendered form gets a fresh one.
    $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
}
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Admin Login | Baguio College of Technology</title>
    <link rel="icon" type="image/png" href="../resources/images/logos/BCTLogo.png" />
    <link rel="stylesheet" href="../resources/css/admin.css?v=<?= filemtime(__DIR__ . '/../resources/css/admin.css') ?>" />
</head>

<body class="admin-body">
    <main class="admin-card">
        <img class="admin-seal" src="../resources/images/logos/BCTLogo.png" alt="" />
        <h1>Admin Login</h1>
        <p class="admin-subtitle">Baguio College of Technology</p>

        <?php if ($message !== ''): ?>
            <p class="admin-message<?= ($_GET['logged_out'] ?? '') === '1' && $_SERVER['REQUEST_METHOD'] !== 'POST' ? ' is-info' : '' ?>" role="alert"><?= e($message) ?></p>
        <?php endif; ?>

        <form class="admin-form" action="login.php" method="POST">
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['admin_csrf_token']) ?>" />

            <div class="admin-field">
                <label for="adminUsername">Username or email</label>
                <input type="text" id="adminUsername" name="adminUsername" value="<?= e($usernameInput) ?>"
                    placeholder="Username or email" autocomplete="username" required autofocus />
            </div>

            <div class="admin-field">
                <label for="adminPassword">Password</label>
                <input type="password" id="adminPassword" name="adminPassword"
                    placeholder="Password" autocomplete="current-password" required />
            </div>

            <button type="submit" class="admin-btn">Sign in</button>
        </form>
    </main>
</body>

</html>
