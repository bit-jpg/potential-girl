<?php

declare(strict_types=1);

/*
 * Student lobby, landed on after login.php seeds the session.
 * student_guard() revalidates the session against the DB every
 * request: enrolled=full, pending=limited, cancelled/suspended=none.
 *
 * TODO: link quick tiles to schedule/payment/grades pages and
 * feed $notifications from a table, once those backends exist.
 */

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

require_once __DIR__ . '/resources/php_scripts/dbconn.php';
require_once __DIR__ . '/resources/php_scripts/student_guard.php';
require_once __DIR__ . '/resources/php_scripts/settings_panel.php';

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// Guard bounces guests/no-access tiers to login, dropping a
// cancelled live session at once; 'limited' means pending only.
$accessTier = student_guard();
$isLimited = $accessTier === 'limited';
$enrollmentLabel = $isLimited ? 'Pending' : 'Enrolled';
$studentId = (int) $_SESSION['student_id'];

// Degrade to session copy when DB is down; refresh from DB when up.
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

// Campus: newest enrolled row wins, else pending (ORDER BY below).
$campus = null;
try {
    $stmt = db_connect()->prepare(
        "SELECT campus
         FROM tbl_enroll
         WHERE student_id = ? AND enrollment_status IN ('enrolled', 'pending')
         ORDER BY (enrollment_status = 'enrolled') DESC, date_enrolled DESC, enrollment_id DESC
         LIMIT 1"
    );
    $stmt->execute([$studentId]);
    $enrolledCampus = $stmt->fetchColumn();
    if (is_string($enrolledCampus) && $enrolledCampus !== '') {
        $campus = $enrolledCampus;
    }
} catch (PDOException $dbError) {
    error_log('Lobby could not load student campus: ' . $dbError->getMessage());
}

// Display name: middle name reduced to its initial.
$middleInitial = $student['mname'] !== ''
    ? strtoupper(substr(trim($student['mname']), 0, 1)) . '.'
    : '';
$displayName = implode(' ', array_filter(
    [$student['fname'], $middleInitial, $student['lname'], $student['suffix']],
    static fn (string $part): bool => $part !== ''
));
$firstName = $student['fname'] !== '' ? $student['fname'] : 'there';

// No photo column exists, so initials stand in for an avatar.
$initials = strtoupper(
    substr($student['fname'], 0, 1) . substr($student['lname'], 0, 1)
);
if ($initials === '') {
    $initials = '?';
}

// TODO: real hrefs once schedule/payment/grades pages exist.
// No enrollment link: enrollment is admin-handled, not self-service.
// FAQ stays available to the limited tier (help for pending
// applicants), unlike the other tiles.
$quickLinks = [
    ['icon' => 'fa-calendar-days', 'label' => 'Class Schedule', 'hint' => 'View your classes', 'href' => '#'],
    ['icon' => 'fa-credit-card', 'label' => 'Payment', 'hint' => 'Settle your balance', 'href' => '#'],
    ['icon' => 'fa-circle-question', 'label' => 'FAQ / Helper', 'hint' => 'Get help and answers', 'href' => 'faq.php', 'alwaysAvailable' => true],
    ['icon' => 'fa-star', 'label' => 'Grades', 'hint' => 'View your results', 'href' => '#'],
];

// TODO: load rows once a notifications table exists; [] = empty state.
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
                <?php $linkLocked = $isLimited && empty($link['alwaysAvailable']); ?>
                <li>
                    <a href="<?= e($link['href']) ?>" class="<?= $link['href'] === '#' ? 'quick-link-placeholder' : '' ?><?= $linkLocked ? ' is-locked' : '' ?>"<?= $linkLocked ? ' aria-disabled="true"' : '' ?>>
                        <i class="fas <?= $linkLocked ? 'fa-lock' : e($link['icon']) ?>" aria-hidden="true"></i> <?= e($link['label']) ?>
                    </a>
                </li>
            <?php endforeach; ?>
            <?php if (!$isLimited): ?>
                <li>
                    <a href="settings.php">
                        <i class="fas fa-gear" aria-hidden="true"></i> Settings
                    </a>
                </li>
            <?php endif; ?>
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

        <?php if ($isLimited): ?>
            <section class="dash-limited-notice" role="status">
                <span class="dash-limited-icon" aria-hidden="true"><i class="fas fa-lock"></i></span>
                <span class="dash-limited-text">
                    <strong>Limited access</strong>
                    <span>Your enrollment is still pending. Full portal access unlocks once the registrar finalizes your enrollment to <em>Enrolled</em>.</span>
                </span>
            </section>
        <?php endif; ?>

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
                        <dd><?= e($campus ?? 'N/A') ?></dd>
                    </div>
                    <div>
                        <dt><i class="fas fa-clipboard-check" aria-hidden="true"></i> Enrollment</dt>
                        <dd><?= e($enrollmentLabel) ?><?= $isLimited ? ' (limited access)' : '' ?></dd>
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
                        <?php $linkLocked = $isLimited && empty($link['alwaysAvailable']); ?>
                        <li>
                            <?php if ($linkLocked): ?>
                                <span class="dash-link-tile is-locked" aria-label="<?= e($link['label']) ?> (available once officially enrolled)" aria-disabled="true">
                                    <span class="dash-link-icon"><i class="fas <?= e($link['icon']) ?>" aria-hidden="true"></i></span>
                                    <span class="dash-link-text">
                                        <span class="dash-link-label"><?= e($link['label']) ?></span>
                                        <span class="dash-link-hint">Available once officially enrolled</span>
                                    </span>
                                    <i class="fas fa-lock dash-link-chevron" aria-hidden="true"></i>
                                </span>
                            <?php else: ?>
                                <a class="dash-link-tile<?= $link['href'] === '#' ? ' quick-link-placeholder' : '' ?>" href="<?= e($link['href']) ?>"
                                    aria-label="<?= e($link['label']) ?><?= $link['href'] === '#' ? ' (coming soon)' : '' ?>">
                                    <span class="dash-link-icon"><i class="fas <?= e($link['icon']) ?>" aria-hidden="true"></i></span>
                                    <span class="dash-link-text">
                                        <span class="dash-link-label"><?= e($link['label']) ?></span>
                                        <span class="dash-link-hint"><?= e($link['hint']) ?></span>
                                    </span>
                                    <i class="fas fa-chevron-right dash-link-chevron" aria-hidden="true"></i>
                                </a>
                            <?php endif; ?>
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
