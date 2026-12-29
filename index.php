<?php

declare(strict_types=1);

/*
 * Main lobby / home page (index.php).
 *
 * This is the landing page after a successful login (login.php stores the
 * student in the session and redirects here). Visitors without a session
 * are sent back to the login page, which keeps the old behaviour of
 * index.php as the site entry point.
 *
 * Quick-link targets and notifications have no backend yet: the links are
 * placeholders ("#") and the notifications list is an empty state ready
 * for a future data source (see $notifications).
 */

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

require_once __DIR__ . '/resources/php_scripts/dbconn.php';
require_once __DIR__ . '/resources/php_scripts/settings_panel.php';

/** Escape a value for safe output in HTML text and attributes. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// Guests go to the login page (same destination this file used to redirect to).
if (empty($_SESSION['student_id']) || !is_numeric($_SESSION['student_id'])) {
    header('Location: LoginPage.html');
    exit;
}

$studentId = (int) $_SESSION['student_id'];

// Session values are the fallback; fresher details are pulled from the DB
// when it is reachable, so the lobby still renders if the DB is down.
$student = [
    'id_no' => (string) ($_SESSION['id_no'] ?? ''),
    'fname' => (string) ($_SESSION['fname'] ?? ''),
    'mname' => (string) ($_SESSION['mname'] ?? ''),
    'lname' => (string) ($_SESSION['lname'] ?? ''),
    'suffix' => (string) ($_SESSION['suffix'] ?? ''),
];

try {
    $stmt = db_connect()->prepare(
        'SELECT id_no, fname, mname, lname, suffix
         FROM tbl_students
         WHERE student_id = ?'
    );
    $stmt->execute([$studentId]);
    $row = $stmt->fetch();
    if ($row !== false) {
        $student = [
            'id_no' => (string) $row['id_no'],
            'fname' => (string) $row['fname'],
            'mname' => (string) ($row['mname'] ?? ''),
            'lname' => (string) $row['lname'],
            'suffix' => (string) ($row['suffix'] ?? ''),
        ];
    }
} catch (PDOException $dbError) {
    error_log('Lobby could not load student details: ' . $dbError->getMessage());
}

$campus = null;
try {
    $stmt = db_connect()->prepare(
        'SELECT campus
         FROM tbl_enroll
         WHERE student_id = ?
         ORDER BY date_enrolled DESC, enrollment_id DESC
         LIMIT 1'
    );
    $stmt->execute([$studentId]);
    $enrolledCampus = $stmt->fetchColumn();
    if (is_string($enrolledCampus) && $enrolledCampus !== '') {
        $campus = $enrolledCampus;
    }
} catch (PDOException $dbError) {
    error_log('Lobby could not load student campus: ' . $dbError->getMessage());
}

// Displayed name shortens the middle name to its initial
// (First + full middle name + Last -> First + initial + Last).
$middleInitial = $student['mname'] !== ''
    ? strtoupper(substr(trim($student['mname']), 0, 1)) . '.'
    : '';
$displayName = implode(' ', array_filter(
    [$student['fname'], $middleInitial, $student['lname'], $student['suffix']],
    static fn (string $part): bool => $part !== ''
));
$firstName = $student['fname'] !== '' ? $student['fname'] : 'there';

// Avatar fallback: students have no profile-photo column, so the profile
// card shows initials instead of an <img> that would never load.
$initials = strtoupper(
    substr($student['fname'], 0, 1) . substr($student['lname'], 0, 1)
);
if ($initials === '') {
    $initials = '?';
}

// Quick Links (green in the reference). "href" stays "#" until the
// schedule / payment / help / grades pages exist. Enrollment is handled
// by the admin page, so it is deliberately not a student quick link.
$quickLinks = [
    ['icon' => 'fa-calendar-days', 'label' => 'Class Schedule', 'hint' => 'View your classes', 'href' => '#'],
    ['icon' => 'fa-credit-card', 'label' => 'Payment', 'hint' => 'Settle your balance', 'href' => '#'],
    ['icon' => 'fa-circle-question', 'label' => 'FAQ / Helper', 'hint' => 'Get help and answers', 'href' => '#'],
    ['icon' => 'fa-star', 'label' => 'Grades', 'hint' => 'View your results', 'href' => '#'],
];

// Recent Notifications (green in the reference). No notifications table
// exists yet, so this renders the empty state; loop real rows here later.
$notifications = [];

$todayLabel = date('l, F j, Y');
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <?= settings_init_script('student') ?>
    <title>Baguio College of Technology | Student Portal</title>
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
                <a href="index.php" aria-current="page">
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
                <a href="settings.php">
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
        <section class="dash-welcome" aria-labelledby="welcomeHeading">
            <div class="dash-welcome-text">
                <h1 id="welcomeHeading">Welcome back, <?= e($firstName) ?>!</h1>
               
            </div>
            <p class="dash-date">
                <i class="fas fa-calendar" aria-hidden="true"></i>
                <time datetime="<?= e(date('Y-m-d')) ?>"><?= e($todayLabel) ?></time>
            </p>
        </section>

        <div class="dash-grid">
            <section class="dash-card dash-profile" aria-labelledby="profileHeading">
                <span class="dash-avatar dash-profile-avatar" aria-hidden="true"><?= e($initials) ?></span>
                <h2 class="dash-profile-name" id="profileHeading"><?= e($displayName !== '' ? $displayName : 'Student') ?></h2>

                <dl class="dash-profile-details">
                    <div>
                        <dt><i class="fas fa-id-card" aria-hidden="true"></i> Student ID</dt>
                        <dd><?= e($student['id_no']) ?></dd>
                    </div>
                    <div>
                        <dt><i class="fas fa-school" aria-hidden="true"></i> Campus</dt>
                        <dd><?= e($campus ?? '—') ?></dd>
                    </div>
                </dl>
            </section>

            <section class="dash-card dash-notifications" aria-labelledby="notificationsHeading">
                <div class="dash-card-head">
                    <h2 id="notificationsHeading">Recent Notifications</h2>
                    <span class="dash-card-icon" aria-hidden="true"><i class="fas fa-bell"></i></span>
                </div>

                <?php if ($notifications === []): ?>
                    <div class="dash-empty">
                        <span class="dash-empty-icon" aria-hidden="true"><i class="fas fa-bell-slash"></i></span>
                        <p class="dash-empty-title">No new notifications</p>
                        <p class="dash-empty-hint">You&rsquo;re all caught up. Announcements and balance reminders will appear here.</p>
                    </div>
                <?php else: ?>
                    <ul class="dash-notification-list">
                        <?php foreach ($notifications as $notification): ?>
                            <li class="dash-notification">
                                <span class="dash-notification-icon" aria-hidden="true">
                                    <i class="fas fa-circle-exclamation"></i>
                                </span>
                                <span class="dash-notification-text">
                                    <?= e($notification['message'] ?? '') ?>
                                    <?php if (!empty($notification['when'])): ?>
                                        <span class="dash-notification-when"><?= e($notification['when']) ?></span>
                                    <?php endif; ?>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>

            <section class="dash-card dash-quick-links" aria-labelledby="quickLinksHeading">
                <div class="dash-card-head">
                    <h2 id="quickLinksHeading">Quick Links</h2>
                    <span class="dash-card-icon" aria-hidden="true"><i class="fas fa-link"></i></span>
                </div>

                <ul class="dash-link-grid">
                    <?php foreach ($quickLinks as $link): ?>
                        <li>
                            <a class="dash-link-tile quick-link-placeholder" href="<?= e($link['href']) ?>"
                                aria-label="<?= e($link['label']) ?> (coming soon)">
                                <span class="dash-link-icon"><i class="fas <?= e($link['icon']) ?>" aria-hidden="true"></i></span>
                                <span class="dash-link-text">
                                    <span class="dash-link-label"><?= e($link['label']) ?></span>
                                    <span class="dash-link-hint"><?= e($link['hint']) ?></span>
                                </span>
                                <i class="fas fa-chevron-right dash-link-chevron" aria-hidden="true"></i>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
                
            </section>
            
        </div>

        <footer class="dash-footer">
            &copy; <?= e(date('Y')) ?> Baguio College of Technology &middot; Student Portal
        </footer>
    </main>

    <script src="resources/js/dashboard.js?v=<?= is_file(__DIR__ . '/resources/js/dashboard.js') ? filemtime(__DIR__ . '/resources/js/dashboard.js') : 1 ?>"></script>
    <script data-settings-site="student" src="resources/js/settings.js?v=<?= is_file(__DIR__ . '/resources/js/settings.js') ? filemtime(__DIR__ . '/resources/js/settings.js') : 1 ?>"></script>
</body>

</html>
