<?php

declare(strict_types=1);

/*
 * Student settings (settings.php) — the page behind the drawer's
 * Settings link. Preferences (site theme, reduce motion, seasonal
 * theme mode/theme) are this site's own, stored separately from the
 * admin site's in localStorage; see
 * resources/php_scripts/settings_panel.php. No
 * form is submitted: settings.js applies every change live.
 */

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

require_once __DIR__ . '/resources/php_scripts/settings_panel.php';

/** Escape a value for safe output in HTML text and attributes. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// Guests go to the login page (same guard as index.php).
if (empty($_SESSION['student_id']) || !is_numeric($_SESSION['student_id'])) {
    header('Location: LoginPage.html');
    exit;
}

// Drawer quick links, mirroring index.php's placeholders.
$quickLinks = [
    ['icon' => 'fa-calendar-days', 'label' => 'Class Schedule', 'href' => '#'],
    ['icon' => 'fa-credit-card', 'label' => 'Payment', 'href' => '#'],
    ['icon' => 'fa-circle-question', 'label' => 'FAQ / Helper', 'href' => '#'],
    ['icon' => 'fa-star', 'label' => 'Grades', 'href' => '#'],
];

$todayLabel = date('l, F j, Y');
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <?= settings_init_script('student') ?>
    <title>Settings | Baguio College of Technology</title>
    <link rel="icon" type="image/png" href="resources/images/logos/BCTLogo.png" />

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
    <link rel="stylesheet" href="resources/css/default.css?v=<?= filemtime(__DIR__ . '/resources/css/default.css') ?>" />
    <link rel="stylesheet" href="resources/css/dashboard.css?v=<?= is_file(__DIR__ . '/resources/css/dashboard.css') ? filemtime(__DIR__ . '/resources/css/dashboard.css') : 1 ?>" />
    <link rel="stylesheet" href="resources/css/settings.css?v=<?= is_file(__DIR__ . '/resources/css/settings.css') ? filemtime(__DIR__ . '/resources/css/settings.css') : 1 ?>" />
</head>

<body class="page-dashboard">
    <header class="dash-topbar">
        <div class="dash-topbar-left">
            <button class="dash-menu-btn" type="button" id="menuToggle"
                aria-label="Open navigation menu" aria-expanded="false" aria-controls="dashDrawer">
                <i class="fas fa-bars" aria-hidden="true"></i>
            </button>
        </div>

        <div class="dash-topbar-school">
            <span class="dash-school-text">
                <span class="dash-school-name">Baguio College of Technology</span>
                <span class="dash-school-motto">Leader in Technical Education since 1972</span>
            </span>
            <span class="seasonal-logo-frame"><img class="dash-school-logo" src="resources/images/logos/BCTLogo.png"
                alt="Baguio College of Technology seal" /></span>
        </div>
    </header>

    <div class="dash-scrim" id="dashScrim" hidden></div>

    <nav class="dash-drawer" id="dashDrawer" aria-label="Student portal navigation" aria-hidden="true" inert>
        <div class="dash-drawer-head">
            <span class="dash-drawer-title">Menu</span>
            <button class="dash-drawer-close" type="button" id="menuClose" aria-label="Close navigation menu">
                <i class="fas fa-xmark" aria-hidden="true"></i>
            </button>
        </div>

        <ul class="dash-drawer-links">
            <li>
                <a href="index.php">
                    <i class="fas fa-house" aria-hidden="true"></i> Home
                </a>
            </li>
            <?php foreach ($quickLinks as $link): ?>
                <li>
                    <a href="<?= e($link['href']) ?>" class="quick-link-placeholder">
                        <i class="fas <?= e($link['icon']) ?>" aria-hidden="true"></i> <?= e($link['label']) ?>
                    </a>
                </li>
            <?php endforeach; ?>
            <li>
                <a href="settings.php" aria-current="page">
                    <i class="fas fa-gear" aria-hidden="true"></i> Settings
                </a>
            </li>
        </ul>

        <div class="dash-drawer-foot">
            <a href="logout.php">
                <i class="fas fa-right-from-bracket" aria-hidden="true"></i> Log out
            </a>
        </div>
    </nav>

    <main class="dash-main">
        <section class="dash-welcome" aria-labelledby="settingsHeading">
            <div class="dash-welcome-text">
                <h1 id="settingsHeading">Settings</h1>
            </div>
            <p class="dash-date">
                <i class="fas fa-calendar" aria-hidden="true"></i>
                <time datetime="<?= e(date('Y-m-d')) ?>"><?= e($todayLabel) ?></time>
            </p>
        </section>

        <div class="settings-page">
            <?= settings_controls_markup(true) ?>
        </div>

        <footer class="dash-footer">
            &copy; <?= e(date('Y')) ?> Baguio College of Technology &middot; Student Portal
        </footer>
    </main>

    <script src="resources/js/dashboard.js?v=<?= is_file(__DIR__ . '/resources/js/dashboard.js') ? filemtime(__DIR__ . '/resources/js/dashboard.js') : 1 ?>"></script>
    <script data-settings-site="student" src="resources/js/settings.js?v=<?= is_file(__DIR__ . '/resources/js/settings.js') ? filemtime(__DIR__ . '/resources/js/settings.js') : 1 ?>"></script>
</body>

</html>
