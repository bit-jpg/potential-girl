<?php

declare(strict_types=1);

/*
 * Admin settings (admin/settings.php) — the page behind the topbar
 * settings gear (there is no sidebar Settings item). Preferences (site theme,
 * seasonal theme mode/theme) are this site's own, stored separately
 * from the student site's in localStorage; see
 * resources/php_scripts/settings_panel.php. No form is submitted:
 * settings.js applies every change live. The reduce-motion toggle
 * is omitted here (see settings_controls_markup()).
 *
 * Guarded by admin_guard() like every other panel page.
 */

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

require_once __DIR__ . '/../resources/php_scripts/dbconn.php';
require_once __DIR__ . '/../resources/php_scripts/admin_roles.php';
require_once __DIR__ . '/../resources/php_scripts/admin_panel.php';

/** Escape a value for safe output in HTML text and attributes. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

admin_guard();

$displayName = trim(implode(' ', array_filter([
    (string) ($_SESSION['admin_fname'] ?? ''),
    (string) ($_SESSION['admin_lname'] ?? ''),
    (string) ($_SESSION['admin_suffix'] ?? ''),
])));
if ($displayName === '') {
    $displayName = (string) ($_SESSION['admin_username'] ?? 'Admin');
}
$initials = strtoupper(
    substr((string) ($_SESSION['admin_fname'] ?? ''), 0, 1)
    . substr((string) ($_SESSION['admin_lname'] ?? ''), 0, 1)
);
if ($initials === '') {
    $initials = '?';
}
$currentRole = (string) ($_SESSION['admin_role'] ?? '');
$role = admin_role_label($currentRole);

/** Pending-enrollment count for the topbar badge; null when the DB cannot answer. */
function countRows(string $sql): ?int
{
    try {
        return (int) db_connect()->query($sql)->fetchColumn();
    } catch (PDOException $countError) {
        error_log('Admin settings pending count failed: ' . $countError->getMessage());
        return null;
    }
}
$pendingCount = countRows("SELECT COUNT(*) FROM tbl_enroll WHERE enrollment_status = 'pending'");
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <?= settings_init_script('admin') ?>
    <title>Settings | Admin | Baguio College of Technology</title>
    <link rel="icon" type="image/png" href="../resources/images/logos/BCTLogo.png" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
    <link rel="stylesheet" href="../resources/css/admin.css?v=<?= filemtime(__DIR__ . '/../resources/css/admin.css') ?>" />
    <link rel="stylesheet" href="../resources/css/settings.css?v=<?= filemtime(__DIR__ . '/../resources/css/settings.css') ?>" />
</head>

<body class="admin-page">
    <div class="admin-scrim" id="adminScrim" hidden></div>

    <?= admin_panel_sidebar($currentRole, $displayName, $initials, (string) ($_SESSION['admin_username'] ?? ''), 'settings.php') ?>

    <div class="admin-shell">
        <?= admin_panel_topbar($displayName, $initials, $role, $pendingCount) ?>

        <main class="admin-main">
            <section class="admin-welcome" aria-labelledby="settingsHeading">
                <h1 id="settingsHeading">Settings</h1>
                <p>Appearance preferences for the admin panel on this device.</p>
            </section>

            <div class="settings-page">
                <?= settings_controls_markup(false) ?>
            </div>

            <footer class="admin-footer">
                &copy; <?= e(date('Y')) ?> Baguio College of Technology &middot; Admin Panel
            </footer>
        </main>
    </div>

    <?= admin_panel_scripts() ?>
</body>

</html>
