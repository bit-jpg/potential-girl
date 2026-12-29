<?php

declare(strict_types=1);

/*
 * Admin panel (landing page for every admin role).
 *
 * Guarded by admin_guard() (admin_roles.php): requires the admin_*
 * session keys set in login.php and revalidates status/session_version
 * against tbl_admin every request, so suspending an account drops its
 * live sessions. This is separate from the student lobby
 * (../index.php), which requires student_id.
 *
 * Role-aware shell: the sidebar only lists modules the signed-in role
 * can access (admin_can() in admin_roles.php); modules without pages
 * yet are shown as disabled "coming soon" placeholders, following the
 * student dashboard's convention. Widgets use real data only
 * (tbl_students / tbl_enroll / tbl_admin counts, recent enrollments,
 * role matrix + duties) and degrade to empty states or "—" when the
 * DB is down, matching the student lobby's fallback. Module pages
 * added later must gate on admin_can() + admin_guard().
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

// Requires a valid admin session and revalidates it against the DB
// (active? session_version unchanged?); redirects to login.php otherwise.
admin_guard();

$displayName = trim(implode(' ', array_filter([
    (string) ($_SESSION['admin_fname'] ?? ''),
    (string) ($_SESSION['admin_lname'] ?? ''),
    (string) ($_SESSION['admin_suffix'] ?? ''),
])));
if ($displayName === '') {
    $displayName = (string) ($_SESSION['admin_username'] ?? 'Admin');
}
$firstName = (string) ($_SESSION['admin_fname'] ?? '');
$firstName = $firstName !== '' ? $firstName : $displayName;
$initials = strtoupper(
    substr((string) ($_SESSION['admin_fname'] ?? ''), 0, 1)
    . substr((string) ($_SESSION['admin_lname'] ?? ''), 0, 1)
);
if ($initials === '') {
    $initials = '?';
}

/** Current admin's role (tbl_admin.role); matrix + labels live in admin_roles.php. */
$currentRole = (string) ($_SESSION['admin_role'] ?? '');
$role = admin_role_label($currentRole);

// Sidebar navigation (role-filtered) lives in admin_panel.php.

/** Single COUNT query; null when the DB cannot answer ("—" in the UI). */
function countRows(string $sql): ?int
{
    try {
        return (int) db_connect()->query($sql)->fetchColumn();
    } catch (PDOException $countError) {
        error_log('Admin overview count failed: ' . $countError->getMessage());
        return null;
    }
}

$stats = [
    ['label' => 'Registered students', 'caption' => 'Student records on file', 'icon' => 'fa-user-graduate',
     'value' => countRows('SELECT COUNT(*) FROM tbl_students')],
    ['label' => 'Pending enrollments', 'caption' => 'Waiting to be processed', 'icon' => 'fa-hourglass-half',
     'value' => countRows("SELECT COUNT(*) FROM tbl_enroll WHERE enrollment_status = 'pending'")],
    ['label' => 'Total enrollments', 'caption' => 'All enrollment records', 'icon' => 'fa-clipboard-list',
     'value' => countRows('SELECT COUNT(*) FROM tbl_enroll')],
    ['label' => 'Active admin accounts', 'caption' => 'Across all admin roles', 'icon' => 'fa-user-gear',
     'value' => countRows("SELECT COUNT(*) FROM tbl_admin WHERE status = 'active'")],
];
$pendingCount = $stats[1]['value'];

/** Latest enrollments for the recent-activity card ([] + flag when unavailable). */
$recentEnrollments = [];
$recentUnavailable = false;
try {
    $stmt = db_connect()->prepare(
        'SELECT s.fname, s.lname, e.grade_level, e.strand, e.campus,
                e.enrollment_status, e.date_enrolled
         FROM tbl_enroll e
         INNER JOIN tbl_students s ON s.student_id = e.student_id
         ORDER BY e.date_enrolled DESC, e.enrollment_id DESC
         LIMIT 5'
    );
    $stmt->execute();
    $recentEnrollments = $stmt->fetchAll();
} catch (PDOException $recentError) {
    error_log('Admin recent enrollments failed: ' . $recentError->getMessage());
    $recentUnavailable = true;
}

/** Enrollment counts by status for the donut (defaults keep the card renderable at zero/down). */
$statusCounts = ['enrolled' => 0, 'pending' => 0, 'cancelled' => 0];
try {
    $stmt = db_connect()->query('SELECT enrollment_status, COUNT(*) AS n FROM tbl_enroll GROUP BY enrollment_status');
    foreach ($stmt->fetchAll() as $row) {
        if (isset($statusCounts[$row['enrollment_status']])) {
            $statusCounts[$row['enrollment_status']] = (int) $row['n'];
        }
    }
} catch (PDOException $donutError) {
    error_log('Admin enrollment status counts failed: ' . $donutError->getMessage());
}
$enrollmentTotal = array_sum($statusCounts);
$statusMeta = [
    'enrolled' => ['label' => 'Enrolled', 'color' => '#9e1b1e'],
    'pending' => ['label' => 'Pending', 'color' => '#d97706'],
    'cancelled' => ['label' => 'Cancelled', 'color' => '#c3cad2'],
];
$circumference = 2 * M_PI * 70;
$donutSegments = [];
$accumulated = 0.0;
foreach ($statusMeta as $status => $meta) {
    $length = $enrollmentTotal > 0 ? $circumference * ($statusCounts[$status] / $enrollmentTotal) : 0.0;
    $donutSegments[] = [
        'color' => $meta['color'],
        'dasharray' => sprintf('%.2F %.2F', $length, max(0.0, $circumference - $length)),
        'dashoffset' => sprintf('%.2F', -$accumulated),
        'visible' => $length > 0,
    ];
    $accumulated += $length;
}

/** Modules this role has any access to (access-summary card). */
$myModules = [];
foreach (ADMIN_MODULES as $module => $moduleLabel) {
    $access = admin_access_label($currentRole, $module);
    if ($access !== 'None') {
        $myModules[] = ['label' => $moduleLabel, 'access' => $access];
    }
}

/** Real-signal notices (no notifications table exists yet). */
$todayLabel = date('l, F j, Y');
$notices = [
    ['icon' => 'fa-hourglass-half', 'title' => $pendingCount === null ? 'Pending enrollments unavailable' : $pendingCount . ' pending enrollment' . ($pendingCount === 1 ? '' : 's'),
     'sub' => 'Waiting to be processed in Enrollment & records'],
    ['icon' => 'fa-user-graduate', 'title' => $stats[0]['value'] === null ? 'Student count unavailable' : number_format($stats[0]['value']) . ' registered students',
     'sub' => 'Official student records on file'],
    ['icon' => 'fa-user-gear', 'title' => $stats[3]['value'] === null ? 'Admin count unavailable' : number_format($stats[3]['value']) . ' active admin accounts',
     'sub' => 'Super Admin, Registrar, Faculty, Staff, Accounting'],
];
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <?= settings_init_script('admin') ?>
    <title>Admin Panel | Baguio College of Technology</title>
    <link rel="icon" type="image/png" href="../resources/images/logos/BCTLogo.png" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
    <link rel="stylesheet" href="../resources/css/admin.css?v=<?= filemtime(__DIR__ . '/../resources/css/admin.css') ?>" />
    <link rel="stylesheet" href="../resources/css/settings.css?v=<?= filemtime(__DIR__ . '/../resources/css/settings.css') ?>" />
</head>

<body class="admin-page">
    <div class="admin-scrim" id="adminScrim" hidden></div>

    <?= admin_panel_sidebar($currentRole, $displayName, $initials, (string) ($_SESSION['admin_username'] ?? '')) ?>

    <div class="admin-shell">
        <?= admin_panel_topbar($displayName, $initials, $role, $pendingCount) ?>

        <main class="admin-main">
            <section class="admin-welcome" aria-labelledby="welcomeHeading">
                <h1 id="welcomeHeading">Welcome back, <?= e($firstName) ?>.</h1>
                <p><?= e(admin_role_tagline($currentRole)) ?></p>
            </section>

            <ul class="admin-stats">
                <?php foreach ($stats as $stat): ?>
                    <li class="admin-stat">
                        <span class="admin-stat-top">
                            <span class="admin-stat-label"><?= e($stat['label']) ?></span>
                            <span class="admin-stat-icon" aria-hidden="true"><i class="fas <?= e($stat['icon']) ?>"></i></span>
                        </span>
                        <span class="admin-stat-value"><?= $stat['value'] === null ? '—' : number_format($stat['value']) ?></span>
                        <span class="admin-stat-caption"><?= e($stat['caption']) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>

            <div class="admin-grid">
                <section class="admin-card-panel" id="recentCard" aria-labelledby="recentHeading">
                    <div class="admin-panel-head">
                        <h2 id="recentHeading">Recent enrollments</h2>
                        <span class="admin-panel-sub">Latest records</span>
                    </div>
                    <?php if ($recentUnavailable): ?>
                        <p class="admin-empty">Enrollment list is unavailable right now.</p>
                    <?php elseif ($recentEnrollments === []): ?>
                        <p class="admin-empty">No enrollments recorded yet. New enrollments from the registrar will appear here.</p>
                    <?php else: ?>
                        <ul class="admin-recent-list">
                            <?php foreach ($recentEnrollments as $enrollment): ?>
                                <?php
                                $enrolleeInitials = strtoupper(substr((string) $enrollment['fname'], 0, 1) . substr((string) $enrollment['lname'], 0, 1));
                                $status = (string) $enrollment['enrollment_status'];
                                ?>
                                <li class="admin-recent-item">
                                    <span class="admin-avatar admin-avatar-sm" aria-hidden="true"><?= e($enrolleeInitials) ?></span>
                                    <span class="admin-recent-text">
                                        <span class="admin-recent-name"><?= e(trim($enrollment['fname'] . ' ' . $enrollment['lname'])) ?></span>
                                        <span class="admin-recent-sub"><?= e(trim(implode(' · ', array_filter([
                                            (string) $enrollment['grade_level'],
                                            (string) ($enrollment['strand'] ?? ''),
                                            (string) $enrollment['campus'],
                                        ])))) ?></span>
                                    </span>
                                    <span class="admin-recent-right">
                                        <span class="admin-chip is-<?= e($status) ?>"><?= e(ucwords($status)) ?></span>
                                        <time datetime="<?= e($enrollment['date_enrolled']) ?>"><?= e(date('M j, Y', strtotime((string) $enrollment['date_enrolled']))) ?></time>
                                    </span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>

                <section class="admin-card-panel" aria-labelledby="donutHeading">
                    <div class="admin-panel-head">
                        <h2 id="donutHeading">Enrollment status</h2>
                        <span class="admin-panel-sub">All records</span>
                    </div>
                    <div class="admin-donut-wrap">
                        <svg class="admin-donut" viewBox="0 0 180 180" role="img" aria-label="Enrollments by status: <?= e(number_format($enrollmentTotal)) ?> total">
                            <circle class="admin-donut-track" cx="90" cy="90" r="70" />
                            <?php if ($enrollmentTotal > 0): ?>
                                <g transform="rotate(-90 90 90)">
                                    <?php foreach ($donutSegments as $segment): ?>
                                        <?php if ($segment['visible']): ?>
                                            <circle cx="90" cy="90" r="70" fill="none" stroke="<?= e($segment['color']) ?>"
                                                    stroke-width="22" stroke-dasharray="<?= e($segment['dasharray']) ?>"
                                                    stroke-dashoffset="<?= e($segment['dashoffset']) ?>" />
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </g>
                            <?php endif; ?>
                        </svg>
                        <span class="admin-donut-center">
                            <span class="admin-donut-total"><?= e(number_format($enrollmentTotal)) ?></span>
                            <span class="admin-donut-caption">Enrollments</span>
                        </span>
                    </div>
                    <ul class="admin-legend">
                        <?php foreach ($statusMeta as $status => $meta): ?>
                            <li>
                                <span class="admin-legend-dot" style="background: <?= e($meta['color']) ?>" aria-hidden="true"></span>
                                <?= e($meta['label']) ?>
                                <strong><?= e(number_format($statusCounts[$status])) ?></strong>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>

                <section class="admin-card-panel" aria-labelledby="myAccessHeading">
                    <div class="admin-panel-head">
                        <h2 id="myAccessHeading">Your module access</h2>
                        <span class="admin-panel-sub"><?= e(number_format(count($myModules))) ?> of <?= e(number_format(count(ADMIN_MODULES))) ?> modules</span>
                    </div>
                    <?php if ($myModules === []): ?>
                        <p class="admin-empty">Your role has no module access. Please contact a super admin.</p>
                    <?php else: ?>
                        <ul class="admin-access-list">
                            <?php foreach ($myModules as $module): ?>
                                <li>
                                    <span><?= e($module['label']) ?></span>
                                    <span class="admin-access-chip"><?= e($module['access']) ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>

                <section class="admin-card-panel" aria-labelledby="noticesHeading">
                    <div class="admin-panel-head">
                        <h2 id="noticesHeading">Waiting on you</h2>
                        <time class="admin-panel-sub" datetime="<?= e(date('Y-m-d')) ?>"><?= e($todayLabel) ?></time>
                    </div>
                    <ul class="admin-notice-list">
                        <?php foreach ($notices as $notice): ?>
                            <li>
                                <span class="admin-notice-icon" aria-hidden="true"><i class="fas <?= e($notice['icon']) ?>"></i></span>
                                <span class="admin-notice-text">
                                    <span class="admin-notice-title"><?= e($notice['title']) ?></span>
                                    <span class="admin-notice-sub"><?= e($notice['sub']) ?></span>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            </div>

            <section class="admin-card-panel admin-section" aria-labelledby="accessHeading">
                <h2 class="admin-access-title" id="accessHeading">Module access by role (Temporary Card)</h2>
                <div class="admin-table-wrap">
                    <table class="admin-access">
                        <thead>
                            <tr>
                                <th scope="col">Module / Action</th>
                                <?php foreach (ADMIN_ROLES as $matrixRole): ?>
                                    <th scope="col"<?= $matrixRole === $currentRole ? ' class="is-current" aria-current="true"' : '' ?>>
                                        <?= e(ADMIN_ROLE_LABELS[$matrixRole]) ?>
                                    </th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach (ADMIN_MODULES as $module => $moduleLabel): ?>
                                <tr>
                                    <th scope="row"><?= e($moduleLabel) ?></th>
                                    <?php foreach (ADMIN_ROLES as $matrixRole): ?>
                                        <?php $access = admin_access_label($matrixRole, $module); ?>
                                        <td class="<?= $access === 'None' ? 'is-none' : '' ?><?= $matrixRole === $currentRole ? ' is-current' : '' ?>">
                                            <?= e($access) ?>
                                        </td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="admin-note">The highlighted column is your role. Module pages check these grants with <code>admin_can()</code> (see <code>admin_roles.php</code>).</p>
            </section>

            <?php $duties = admin_role_duties($currentRole); ?>
            <?php if ($duties !== []): ?>
                <section class="admin-card-panel admin-section" aria-labelledby="dutiesHeading">
                    <h2 class="admin-access-title" id="dutiesHeading">Your responsibilities — <?= e($role) ?> (Temporary Card)</h2>
                    <ul class="admin-duties">
                        <?php foreach ($duties as $duty): ?>
                            <li><?= e($duty) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; ?>

            <footer class="admin-footer">
                &copy; <?= e(date('Y')) ?> Baguio College of Technology &middot; Admin Panel
            </footer>
        </main>
    </div>

    <?= admin_panel_scripts() ?>
</body>

</html>
