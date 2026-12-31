<?php

declare(strict_types=1);

/*
 * Enrollment and records (registrar, enrollment.manage). Shell is
 * shared with users.php (admin_panel.php, admin.css). Flow:
 * 1) promote pending tbl_student_accounts from register.php to
 * 'active' (id_no is permanent); 2) encode tbl_enroll rows as
 * 'pending'; 3) approve pending to enrolled (stamps
 * handled_by_admin_id), cancel pending rows only, with a reason,
 * to 'cancelled' (never hard delete), and edit year, level,
 * strand, campus, and legal names (reason doubles as the document
 * note). Late, overload, and cross campus exceptions go to the
 * super_admin approvals queue. 4) Rosters list enrolled students
 * grouped by campus, level, and strand, and are printable.
 *
 * TODO: intake plus per document flags (PSA, SF9/Form 138,
 *   SF10/Form 137, Good Moral, transfer credentials), sections and
 *   schedules, grade verification and locking, and document
 *   release (SF9, SF10, COR, COG, TOR) tables are missing.
 *   Promotion is the step available today.
 * TODO: an accounting assessment and financial_cleared column;
 *   'pending' is the handoff state until then.
 * TODO: a scoped audit_logs table replaces error_log (see
 *   users.php). tbl_admin scope columns are absent (see
 *   admin_roles.php), so campus and department scoping is not
 *   enforced here.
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
$selfId = (int) ($_SESSION['admin_id'] ?? 0);
$canManage = admin_can($currentRole, 'enrollment.manage');

if (empty($_SESSION['admin_csrf_token']) || !is_string($_SESSION['admin_csrf_token'])) {
    $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
}

$textLen = static fn (string $value): int => function_exists('mb_strlen') ? mb_strlen($value) : strlen($value);

/** Single COUNT query; null when the DB cannot answer ("N/A" in the UI). */
function countRows(string $sql): ?int
{
    try {
        return (int) db_connect()->query($sql)->fetchColumn();
    } catch (PDOException $countError) {
        error_log('Registrar enrollments count failed: ' . $countError->getMessage());
        return null;
    }
}
$pendingCount = countRows("SELECT COUNT(*) FROM tbl_enroll WHERE enrollment_status = 'pending'");

const ENROLL_CAMPUSES = ['Harrison Campus', 'Naguilian Campus'];
const ENROLL_STRANDS = ['STEM', 'ABM', 'HUMSS', 'TVL'];
const ENROLL_SUFFIXES = ['', 'Jr.', 'Sr.', 'II', 'III', 'IV'];
const ENROLL_LEVELS = ['Grade 7', 'Grade 8', 'Grade 9', 'Grade 10', 'Grade 11', 'Grade 12', '1st Year', '2nd Year', '3rd Year', '4th Year'];

$errors = [];
$editErrors = [];
$generalError = '';
$flash = null;
if (isset($_SESSION['admin_enrollments_flash']) && is_string($_SESSION['admin_enrollments_flash'])) {
    $flash = $_SESSION['admin_enrollments_flash'];
    unset($_SESSION['admin_enrollments_flash']);
}

$form = [
    'student_id' => '', 'school_year' => date('Y') . '-' . ((int) date('Y') + 1),
    'grade_level' => '', 'strand' => 'STEM', 'campus' => ENROLL_CAMPUSES[0],
];
$editForm = [
    'enrollment_id' => '', 'school_year' => '', 'grade_level' => '', 'strand' => '', 'campus' => '',
    'fname' => '', 'mname' => '', 'lname' => '', 'suffix' => '', 'reason' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage) {
    $tokenOk = isset($_POST['csrf_token'], $_SESSION['admin_csrf_token'])
        && is_string($_POST['csrf_token'])
        && hash_equals($_SESSION['admin_csrf_token'], $_POST['csrf_token']);
    $action = (string) ($_POST['action'] ?? '');

    if (!$tokenOk) {
        $generalError = 'Your session has expired. Please try again.';
    } elseif ($action === 'promote_account') {
        $studentId = (int) ($_POST['student_id'] ?? 0);
        try {
            $stmt = db_connect()->prepare(
                "UPDATE tbl_student_accounts SET status = 'active' WHERE student_id = ? AND status = 'pending'"
            );
            $stmt->execute([$studentId]);
            if ($stmt->rowCount() === 1) {
                error_log(sprintf('Registrar %s promoted student account %d to active.', $_SESSION['admin_username'] ?? $selfId, $studentId));
                $_SESSION['admin_enrollments_flash'] = 'Student promoted to an official record. You can now encode their term enrollment.';
            } else {
                $generalError = 'That account is not pending review (already promoted or missing).';
            }
            $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
            header('Location: enrollments.php');
            exit;
        } catch (PDOException $promoteError) {
            error_log('Registrar promote failed: ' . $promoteError->getMessage());
            $generalError = 'Could not promote that student right now. Please try again later.';
        }
    } elseif ($action === 'approve_enrollment') {
        $enrollmentId = (int) ($_POST['enrollment_id'] ?? 0);
        try {
            $stmt = db_connect()->prepare(
                "UPDATE tbl_enroll SET enrollment_status = 'enrolled', handled_by_admin_id = ?
                 WHERE enrollment_id = ? AND enrollment_status = 'pending'"
            );
            $stmt->execute([$selfId, $enrollmentId]);
            if ($stmt->rowCount() === 1) {
                error_log(sprintf('Registrar %s finalized enrollment %d.', $_SESSION['admin_username'] ?? $selfId, $enrollmentId));
                $_SESSION['admin_enrollments_flash'] = 'Enrollment finalized. The student appears on the official class rosters below.';
            } else {
                $generalError = 'That enrollment is not pending (already processed or missing).';
            }
            $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
            header('Location: enrollments.php');
            exit;
        } catch (PDOException $approveError) {
            error_log('Registrar approve failed: ' . $approveError->getMessage());
            $generalError = 'Could not finalize that enrollment right now. Please try again later.';
        }
    } elseif ($action === 'cancel_enrollment') {
        $enrollmentId = (int) ($_POST['enrollment_id'] ?? 0);
        $reason = trim((string) ($_POST['reason'] ?? ''));
        if ($reason === '' || $textLen($reason) > 500) {
            $generalError = 'A reason is required to cancel an enrollment (up to 500 characters).';
        } else {
            try {
                // Pending-only: 'enrolled' is final here; late drops
                // go via Edit/transfer or super_admin approvals queue.
                $stmt = db_connect()->prepare(
                    "UPDATE tbl_enroll SET enrollment_status = 'cancelled', handled_by_admin_id = ?
                     WHERE enrollment_id = ? AND enrollment_status = 'pending'"
                );
                $stmt->execute([$selfId, $enrollmentId]);
                if ($stmt->rowCount() === 1) {
                    error_log(sprintf('Registrar %s cancelled enrollment %d. Reason: %s', $_SESSION['admin_username'] ?? $selfId, $enrollmentId, $reason));
                    $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
                    $_SESSION['admin_enrollments_flash'] = 'Enrollment cancelled with your reason recorded. The record is kept, not deleted.';
                    header('Location: enrollments.php');
                    exit;
                }
                $generalError = 'That enrollment cannot be cancelled (only pending enrollments can be cancelled; enrolled records are final here).';
            } catch (PDOException $cancelError) {
                error_log('Registrar cancel failed: ' . $cancelError->getMessage());
                $generalError = 'Could not cancel that enrollment right now. Please try again later.';
            }
        }
    } elseif ($action === 'encode') {
        foreach (array_keys($form) as $field) {
            $form[$field] = trim((string) ($_POST[$field] ?? ''));
        }
        $studentId = (int) $form['student_id'];

        if ($studentId <= 0) {
            $errors['student_id'] = 'Please select a student.';
        }
        if ($form['school_year'] === '') {
            $errors['school_year'] = 'School year is required.';
        } elseif ($textLen($form['school_year']) > 20) {
            $errors['school_year'] = 'School year must be at most 20 characters.';
        }
        if ($form['grade_level'] === '') {
            $errors['grade_level'] = 'Grade level / year level is required.';
        } elseif ($textLen($form['grade_level']) > 20) {
            $errors['grade_level'] = 'Grade level must be at most 20 characters.';
        }
        if (!in_array($form['strand'], ENROLL_STRANDS, true)) {
            $errors['strand'] = 'Please select a valid strand.';
        }
        if (!in_array($form['campus'], ENROLL_CAMPUSES, true)) {
            $errors['campus'] = 'Please select a valid campus.';
        }

        if ($errors === []) {
            try {
                $probe = db_connect()->prepare('SELECT 1 FROM tbl_students WHERE student_id = ?');
                $probe->execute([$studentId]);
                if ($probe->fetchColumn() === false) {
                    $errors['student_id'] = 'That student no longer exists.';
                } else {
                    $dup = db_connect()->prepare('SELECT 1 FROM tbl_enroll WHERE student_id = ? AND school_year = ?');
                    $dup->execute([$studentId, $form['school_year']]);
                    if ($dup->fetchColumn() !== false) {
                        $errors['school_year'] = 'This student already has an enrollment for that school year.';
                    }
                }
            } catch (PDOException $probeError) {
                error_log('Registrar encode checks failed: ' . $probeError->getMessage());
                $generalError = 'We could not verify those details right now. Please try again later.';
            }
        }

        if ($errors === [] && $generalError === '') {
            try {
                $stmt = db_connect()->prepare(
                    "INSERT INTO tbl_enroll (student_id, date_enrolled, school_year, grade_level, strand, campus, enrollment_status)
                     VALUES (:student_id, CURDATE(), :school_year, :grade_level, :strand, :campus, 'pending')"
                );
                $stmt->bindValue(':student_id', $studentId, PDO::PARAM_INT);
                $stmt->bindValue(':school_year', $form['school_year'], PDO::PARAM_STR);
                $stmt->bindValue(':grade_level', $form['grade_level'], PDO::PARAM_STR);
                $stmt->bindValue(':strand', $form['strand'], PDO::PARAM_STR);
                $stmt->bindValue(':campus', $form['campus'], PDO::PARAM_STR);
                $stmt->execute();

                error_log(sprintf('Registrar %s encoded enrollment %d for student %d (%s).', $_SESSION['admin_username'] ?? $selfId, (int) db_connect()->lastInsertId(), $studentId, $form['school_year']));
                $_SESSION['admin_enrollments_flash'] = 'Enrollment encoded as pending. Finalize it below once it is ready to take effect.';
                $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
                header('Location: enrollments.php');
                exit;
            } catch (PDOException $insertError) {
                if ((string) $insertError->getCode() === '23000') {
                    $errors['school_year'] = 'This student already has an enrollment for that school year.';
                    $generalError = 'Please fix the highlighted field below.';
                } else {
                    error_log('Registrar encode failed: ' . $insertError->getMessage());
                    $generalError = 'Enrollment encoding is currently unavailable. Please try again later.';
                }
            }
        }

        if ($errors !== [] && $generalError === '') {
            $generalError = 'Please fix the highlighted fields below.';
        }
    } elseif ($action === 'update_enrollment') {
        foreach (array_keys($editForm) as $field) {
            $editForm[$field] = trim((string) ($_POST[$field] ?? ''));
        }
        $enrollmentId = (int) $editForm['enrollment_id'];

        if ($enrollmentId <= 0) {
            $generalError = 'Please open a record from the list below to edit it.';
        }
        if ($editForm['school_year'] === '' || $textLen($editForm['school_year']) > 20) {
            $editErrors['school_year'] = 'School year is required (at most 20 characters).';
        }
        if ($editForm['grade_level'] === '' || $textLen($editForm['grade_level']) > 20) {
            $editErrors['grade_level'] = 'Grade level / year level is required (at most 20 characters).';
        }
        if (!in_array($editForm['strand'], ENROLL_STRANDS, true)) {
            $editErrors['strand'] = 'Please select a valid strand.';
        }
        if (!in_array($editForm['campus'], ENROLL_CAMPUSES, true)) {
            $editErrors['campus'] = 'Please select a valid campus.';
        }
        if ($editForm['fname'] === '' || $textLen($editForm['fname']) > 100) {
            $editErrors['fname'] = 'Legal first name is required (at most 100 characters).';
        }
        if ($editForm['lname'] === '' || $textLen($editForm['lname']) > 100) {
            $editErrors['lname'] = 'Legal last name is required (at most 100 characters).';
        }
        if ($textLen($editForm['mname']) > 100) {
            $editErrors['mname'] = 'Legal middle name must be at most 100 characters.';
        }
        if (!in_array($editForm['suffix'], ENROLL_SUFFIXES, true)) {
            $editErrors['suffix'] = 'Please select a valid suffix.';
        }
        if ($editForm['reason'] === '' || $textLen($editForm['reason']) > 500) {
            $editErrors['reason'] = 'A reason / supporting document note is required for any correction or transfer.';
        }

        if ($editErrors === [] && $generalError === '') {
            $pdo = db_connect();
            try {
                $pdo->beginTransaction();
                $lookup = $pdo->prepare('SELECT student_id FROM tbl_enroll WHERE enrollment_id = ?');
                $lookup->execute([$enrollmentId]);
                $studentId = $lookup->fetchColumn();
                if ($studentId === false) {
                    $pdo->rollBack();
                    $generalError = 'That enrollment no longer exists.';
                } else {
                    $updEnroll = $pdo->prepare(
                        'UPDATE tbl_enroll SET school_year = :school_year, grade_level = :grade_level, strand = :strand, campus = :campus, handled_by_admin_id = :handler
                         WHERE enrollment_id = :enrollment_id'
                    );
                    $updEnroll->bindValue(':school_year', $editForm['school_year'], PDO::PARAM_STR);
                    $updEnroll->bindValue(':grade_level', $editForm['grade_level'], PDO::PARAM_STR);
                    $updEnroll->bindValue(':strand', $editForm['strand'], PDO::PARAM_STR);
                    $updEnroll->bindValue(':campus', $editForm['campus'], PDO::PARAM_STR);
                    $updEnroll->bindValue(':handler', $selfId, PDO::PARAM_INT);
                    $updEnroll->bindValue(':enrollment_id', $enrollmentId, PDO::PARAM_INT);
                    $updEnroll->execute();

                    $updStudent = $pdo->prepare(
                        'UPDATE tbl_students SET fname = :fname, mname = :mname, lname = :lname, suffix = :suffix WHERE student_id = :student_id'
                    );
                    $updStudent->bindValue(':fname', $editForm['fname'], PDO::PARAM_STR);
                    $updStudent->bindValue(':mname', $editForm['mname'] !== '' ? $editForm['mname'] : null, $editForm['mname'] !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
                    $updStudent->bindValue(':lname', $editForm['lname'], PDO::PARAM_STR);
                    $updStudent->bindValue(':suffix', $editForm['suffix'] !== '' ? $editForm['suffix'] : null, $editForm['suffix'] !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
                    $updStudent->bindValue(':student_id', (int) $studentId, PDO::PARAM_INT);
                    $updStudent->execute();

                    $pdo->commit();
                    error_log(sprintf('Registrar %s updated enrollment %d (transfer/correction). Reason: %s', $_SESSION['admin_username'] ?? $selfId, $enrollmentId, $editForm['reason']));
                    $_SESSION['admin_enrollments_flash'] = 'Record updated with your reason recorded. Nothing was deleted.';
                    $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
                    header('Location: enrollments.php');
                    exit;
                }
            } catch (PDOException $updateError) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ((string) $updateError->getCode() === '23000') {
                    $editErrors['school_year'] = 'This student already has an enrollment for that school year.';
                    $generalError = 'Please fix the highlighted field below.';
                } else {
                    error_log('Registrar update failed: ' . $updateError->getMessage());
                    $generalError = 'That record could not be updated right now. Please try again later.';
                }
            }
        }

        if ($editErrors !== [] && $generalError === '') {
            $generalError = 'Please fix the highlighted fields in the edit form.';
        }
    } else {
        $generalError = 'Unknown action. Please try again.';
    }

    // Rotate token so replay of this POST fails.
    $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
}

$editRow = null;
if ($canManage && isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    try {
        $stmt = db_connect()->prepare(
            'SELECT e.enrollment_id, e.school_year, e.grade_level, e.strand, e.campus,
                    s.fname, s.mname, s.lname, s.suffix
             FROM tbl_enroll e
             INNER JOIN tbl_students s ON s.student_id = e.student_id
             WHERE e.enrollment_id = ?'
        );
        $stmt->execute([(int) $_GET['edit']]);
        $found = $stmt->fetch();
        if ($found !== false) {
            $editRow = $found;
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                $editForm = [
                    'enrollment_id' => (string) $editRow['enrollment_id'],
                    'school_year' => (string) $editRow['school_year'],
                    'grade_level' => (string) $editRow['grade_level'],
                    'strand' => (string) $editRow['strand'],
                    'campus' => (string) $editRow['campus'],
                    'fname' => (string) $editRow['fname'],
                    'mname' => (string) ($editRow['mname'] ?? ''),
                    'lname' => (string) $editRow['lname'],
                    'suffix' => (string) ($editRow['suffix'] ?? ''),
                    'reason' => '',
                ];
            }
        } elseif ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $generalError = 'That enrollment no longer exists.';
        }
    } catch (PDOException $editError) {
        error_log('Registrar edit lookup failed: ' . $editError->getMessage());
        $generalError = 'The edit form is unavailable right now.';
    }
}

// Never fetched for other roles (permission boundary).
$students = [];
$applicants = [];
$enrollments = [];
$dataUnavailable = false;
$statusCounts = ['enrolled' => 0, 'pending' => 0, 'cancelled' => 0];
if ($canManage) {
    try {
        $pdo = db_connect();

        // busy_years: any-status enroll years; unique (student_id,
        // school_year) blocks dupes, so dropdown hides those students
        // for that year (still offered for future years).
        $stmt = $pdo->prepare(
            "SELECT s.student_id, s.id_no, s.fname, s.mname, s.lname, s.suffix,
                    GROUP_CONCAT(e.school_year SEPARATOR ',') AS busy_years
             FROM tbl_students s
             LEFT JOIN tbl_enroll e ON e.student_id = s.student_id
             GROUP BY s.student_id, s.id_no, s.fname, s.mname, s.lname, s.suffix
             ORDER BY s.lname, s.fname"
        );
        $stmt->execute();
        $students = $stmt->fetchAll();

        $stmt = $pdo->prepare(
            "SELECT s.student_id, s.id_no, s.fname, s.mname, s.lname, s.suffix, s.birth_date, s.contact_no, s.email,
                    a.username AS account_username, a.status AS account_status
             FROM tbl_students s
             LEFT JOIN tbl_student_accounts a ON a.student_id = s.student_id
             WHERE a.status = 'pending' OR a.student_id IS NULL
             ORDER BY s.lname, s.fname"
        );
        $stmt->execute();
        $applicants = $stmt->fetchAll();

        $stmt = $pdo->prepare(
            'SELECT e.enrollment_id, e.school_year, e.grade_level, e.strand, e.campus,
                    e.enrollment_status, e.date_enrolled,
                    s.student_id, s.id_no, s.fname, s.mname, s.lname, s.suffix,
                    h.username AS handled_by
             FROM tbl_enroll e
             INNER JOIN tbl_students s ON s.student_id = e.student_id
             LEFT JOIN tbl_admin h ON h.admin_id = e.handled_by_admin_id
             ORDER BY e.date_enrolled DESC, e.enrollment_id DESC'
        );
        $stmt->execute();
        $enrollments = $stmt->fetchAll();
        foreach ($enrollments as $enrollmentRow) {
            if (isset($statusCounts[$enrollmentRow['enrollment_status']])) {
                $statusCounts[$enrollmentRow['enrollment_status']]++;
            }
        }
    } catch (PDOException $listError) {
        error_log('Registrar enrollments list failed: ' . $listError->getMessage());
        $dataUnavailable = true;
    }
}

$rosters = [];
foreach ($enrollments as $enrollmentRow) {
    if ($enrollmentRow['enrollment_status'] !== 'enrolled') {
        continue;
    }
    $groupKey = $enrollmentRow['campus'] . '|' . $enrollmentRow['grade_level'] . '|' . $enrollmentRow['strand'];
    $rosters[$groupKey] ??= [
        'campus' => (string) $enrollmentRow['campus'],
        'grade_level' => (string) $enrollmentRow['grade_level'],
        'strand' => (string) $enrollmentRow['strand'],
        'members' => [],
    ];
    $rosters[$groupKey]['members'][] = $enrollmentRow;
}
ksort($rosters);

$val = static fn (string $field): string => e($form[$field] ?? '');
$eval_ = static fn (string $field): string => e($editForm[$field] ?? '');
$fieldError = static function (string $field, string $source) use (&$errors, &$editErrors): string {
    $bag = $source === 'edit' ? $editErrors : $errors;
    if (!isset($bag[$field])) {
        return '';
    }
    return '<p class="field-error" id="err-' . e($source . '-' . $field) . '">' . e($bag[$field]) . '</p>';
};
$invalid = static function (string $field, string $source) use (&$errors, &$editErrors): string {
    $bag = $source === 'edit' ? $editErrors : $errors;
    return isset($bag[$field]) ? ' is-invalid' : '';
};
$describedBy = static function (string $field, string $source) use (&$errors, &$editErrors): string {
    $bag = $source === 'edit' ? $editErrors : $errors;
    return isset($bag[$field]) ? ' aria-describedby="err-' . e($source . '-' . $field) . '"' : '';
};
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <?= settings_init_script('admin') ?>
    <title>Enrollment &amp; Records | Admin | Baguio College of Technology</title>
    <link rel="icon" type="image/png" href="../resources/images/logos/BCTLogo.png" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
    <link rel="stylesheet" href="../resources/css/admin.css?v=<?= filemtime(__DIR__ . '/../resources/css/admin.css') ?>" />
    <link rel="stylesheet" href="../resources/css/settings.css?v=<?= filemtime(__DIR__ . '/../resources/css/settings.css') ?>" />
</head>

<body class="admin-page">
    <div class="admin-scrim" id="adminScrim" hidden></div>

    <?= admin_panel_sidebar($currentRole, $displayName, $initials, (string) ($_SESSION['admin_username'] ?? ''), 'enrollments.php') ?>

    <div class="admin-shell">
        <?= admin_panel_topbar($displayName, $initials, $role, $pendingCount) ?>

        <main class="admin-main">
            <section class="admin-welcome enroll-no-print" aria-labelledby="enrollHeading">
                <h1 id="enrollHeading">Enrollment &amp; records</h1>
                <p>Registrar desk: promote applicants to official students, encode term enrollments, finalize or cancel with a reason, shift sections, and publish class rosters.</p>
            </section>

            <?php if ($flash !== null): ?>
                <p class="admin-message is-success enroll-no-print" role="status"><?= e($flash) ?></p>
            <?php endif; ?>
            <?php if ($generalError !== ''): ?>
                <p class="admin-message enroll-no-print" role="alert"><?= e($generalError) ?></p>
            <?php endif; ?>

            <?php if (!$canManage): ?>
                <section class="admin-card-panel" aria-labelledby="deniedHeading">
                    <h2 class="admin-access-title" id="deniedHeading"><i class="fas fa-lock" aria-hidden="true"></i> Registrar only</h2>
                    <p class="admin-note">Admissions promotion, enrollment encoding, finalizing, and section transfers are limited to the <strong>Registrar</strong> role. Your role (<strong><?= e($role) ?></strong>) can view its own module access on the <a href="index.php">dashboard</a>; enrollment exceptions go through the Super Admin approvals queue.</p>
                </section>
            <?php else: ?>
                <p class="admin-users-summary enroll-no-print">
                    <strong><?= e(number_format(count($students))) ?></strong> official students &middot;
                    <strong><?= e(number_format(count($applicants))) ?></strong> awaiting promotion &middot;
                    <strong><?= e(number_format($statusCounts['pending'])) ?></strong> pending &middot;
                    <strong><?= e(number_format($statusCounts['enrolled'])) ?></strong> enrolled &middot;
                    <strong><?= e(number_format($statusCounts['cancelled'])) ?></strong> cancelled
                </p>

                <?php if ($editRow !== null): ?>
                    <section class="admin-card-panel enroll-section enroll-no-print" aria-labelledby="editHeading">
                        <h2 class="admin-access-title" id="editHeading">Edit / transfer enrollment</h2>
                        <p class="admin-note enroll-edit-sub">
                            <?= e(trim((string) $editRow['fname'] . ' ' . (string) $editRow['lname'])) ?>. Moving campus, level, or strand is a section/program shift.
                            Legal-name changes need the reason below as the supporting document note.
                        </p>
                        <form class="admin-form" action="enrollments.php" method="POST" novalidate>
                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['admin_csrf_token']) ?>" />
                            <input type="hidden" name="action" value="update_enrollment" />
                            <input type="hidden" name="enrollment_id" value="<?= e($editForm['enrollment_id']) ?>" />

                            <div class="users-form-grid">
                                <div class="admin-field">
                                    <label for="editSchoolYear">School year <span aria-hidden="true">*</span></label>
                                    <input type="text" id="editSchoolYear" name="school_year" class="<?= $invalid('school_year', 'edit') ?>" value="<?= $eval_('school_year') ?>"
                                           placeholder="e.g. 2026-2027" autocomplete="off" maxlength="20" required<?= $describedBy('school_year', 'edit') ?> />
                                    <?= $fieldError('school_year', 'edit') ?>
                                </div>
                                <div class="admin-field">
                                    <label for="editGradeLevel">Grade level / year level <span aria-hidden="true">*</span></label>
                                    <input type="text" id="editGradeLevel" name="grade_level" class="<?= $invalid('grade_level', 'edit') ?>" value="<?= $eval_('grade_level') ?>"
                                           placeholder="e.g. Grade 11" autocomplete="off" maxlength="20" list="levelList" required<?= $describedBy('grade_level', 'edit') ?> />
                                    <?= $fieldError('grade_level', 'edit') ?>
                                </div>
                            </div>

                            <div class="users-form-grid">
                                <div class="admin-field">
                                    <label for="editStrand">Strand <span aria-hidden="true">*</span></label>
                                    <select id="editStrand" name="strand" class="<?= $invalid('strand', 'edit') ?>" required<?= $describedBy('strand', 'edit') ?>>
                                        <?php foreach (ENROLL_STRANDS as $strandOption): ?>
                                            <option value="<?= e($strandOption) ?>"<?= $editForm['strand'] === $strandOption ? ' selected' : '' ?>><?= e($strandOption) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <?= $fieldError('strand', 'edit') ?>
                                </div>
                                <div class="admin-field">
                                    <label for="editCampus">Campus <span aria-hidden="true">*</span></label>
                                    <select id="editCampus" name="campus" class="<?= $invalid('campus', 'edit') ?>" required<?= $describedBy('campus', 'edit') ?>>
                                        <?php foreach (ENROLL_CAMPUSES as $campusOption): ?>
                                            <option value="<?= e($campusOption) ?>"<?= $editForm['campus'] === $campusOption ? ' selected' : '' ?>><?= e($campusOption) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <?= $fieldError('campus', 'edit') ?>
                                </div>
                            </div>

                            <div class="users-form-grid">
                                <div class="admin-field">
                                    <label for="editFname">Legal first name <span aria-hidden="true">*</span></label>
                                    <input type="text" id="editFname" name="fname" class="<?= $invalid('fname', 'edit') ?>" value="<?= $eval_('fname') ?>"
                                           autocomplete="off" maxlength="100" required<?= $describedBy('fname', 'edit') ?> />
                                    <?= $fieldError('fname', 'edit') ?>
                                </div>
                                <div class="admin-field">
                                    <label for="editLname">Legal last name <span aria-hidden="true">*</span></label>
                                    <input type="text" id="editLname" name="lname" class="<?= $invalid('lname', 'edit') ?>" value="<?= $eval_('lname') ?>"
                                           autocomplete="off" maxlength="100" required<?= $describedBy('lname', 'edit') ?> />
                                    <?= $fieldError('lname', 'edit') ?>
                                </div>
                            </div>

                            <div class="users-form-grid">
                                <div class="admin-field">
                                    <label for="editMname">Legal middle name <span class="field-hint">(optional)</span></label>
                                    <input type="text" id="editMname" name="mname" class="<?= $invalid('mname', 'edit') ?>" value="<?= $eval_('mname') ?>"
                                           autocomplete="off" maxlength="100"<?= $describedBy('mname', 'edit') ?> />
                                    <?= $fieldError('mname', 'edit') ?>
                                </div>
                                <div class="admin-field">
                                    <label for="editSuffix">Suffix</label>
                                    <select id="editSuffix" name="suffix"<?= $describedBy('suffix', 'edit') ?>>
                                        <?php foreach (ENROLL_SUFFIXES as $suffixOption): ?>
                                            <option value="<?= e($suffixOption) ?>"<?= $editForm['suffix'] === $suffixOption ? ' selected' : '' ?>><?= $suffixOption === '' ? 'None' : e($suffixOption) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <?= $fieldError('suffix', 'edit') ?>
                                </div>
                            </div>

                            <div class="admin-field">
                                <label for="editReason">Reason / supporting document note <span aria-hidden="true">*</span></label>
                                <textarea id="editReason" name="reason" class="<?= $invalid('reason', 'edit') ?>" rows="2" maxlength="500"
                                          placeholder="e.g. Shifted from STEM to ABM per signed request form; PSA name correction attached." required<?= $describedBy('reason', 'edit') ?>><?= $eval_('reason') ?></textarea>
                                <?= $fieldError('reason', 'edit') ?>
                            </div>

                            <div class="enroll-edit-actions">
                                <button type="submit" class="admin-btn">Save changes</button>
                                <a class="users-action-btn" href="enrollments.php">Cancel edit</a>
                            </div>
                        </form>
                    </section>
                <?php endif; ?>

                <div class="users-grid enroll-no-print">
                    <section class="admin-card-panel" aria-labelledby="encodeHeading">
                        <h2 class="admin-access-title" id="encodeHeading">Encode enrollment</h2>
                        <form class="admin-form" action="enrollments.php" method="POST" novalidate>
                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['admin_csrf_token']) ?>" />
                            <input type="hidden" name="action" value="encode" />

                            <div class="admin-field">
                                <label for="encStudent">Student <span aria-hidden="true">*</span></label>
                                <select id="encStudent" name="student_id" class="<?= $invalid('student_id', 'new') ?>" required<?= $describedBy('student_id', 'new') ?>>
                                    <option value="">Select a student</option>
                                    <?php foreach ($students as $studentOption): ?>
                                        <?php
                                        $optionName = trim(implode(' ', array_filter([
                                            (string) $studentOption['fname'], (string) ($studentOption['mname'] ?? ''),
                                            (string) $studentOption['lname'], (string) ($studentOption['suffix'] ?? ''),
                                        ])));
                                        $busyYears = array_values(array_filter(explode(',', (string) ($studentOption['busy_years'] ?? ''))));
                                        $hideForYear = in_array(trim($form['school_year']), $busyYears, true)
                                            && $form['student_id'] !== (string) $studentOption['student_id'];
                                        ?>
                                        <option value="<?= (int) $studentOption['student_id'] ?>" data-busy-years="<?= e(implode(',', $busyYears)) ?>"<?= $hideForYear ? ' hidden disabled' : '' ?><?= $form['student_id'] === (string) $studentOption['student_id'] ? ' selected' : '' ?>>
                                            <?= e($studentOption['id_no'] . ' · ' . $optionName) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <p class="field-hint">Students already encoded for the chosen school year are hidden. One enrollment per student per year.</p>
                                <?= $fieldError('student_id', 'new') ?>
                            </div>

                            <div class="admin-field">
                                <label for="encSchoolYear">School year <span aria-hidden="true">*</span></label>
                                <input type="text" id="encSchoolYear" name="school_year" class="<?= $invalid('school_year', 'new') ?>" value="<?= $val('school_year') ?>"
                                       placeholder="e.g. 2026-2027" autocomplete="off" maxlength="20" required<?= $describedBy('school_year', 'new') ?> />
                                <?= $fieldError('school_year', 'new') ?>
                            </div>

                            <div class="admin-field">
                                <label for="encGradeLevel">Grade level / year level <span aria-hidden="true">*</span></label>
                                <input type="text" id="encGradeLevel" name="grade_level" class="<?= $invalid('grade_level', 'new') ?>" value="<?= $val('grade_level') ?>"
                                       placeholder="e.g. Grade 11" autocomplete="off" maxlength="20" list="levelList" required<?= $describedBy('grade_level', 'new') ?> />
                                <?= $fieldError('grade_level', 'new') ?>
                            </div>
                            <datalist id="levelList">
                                <?php foreach (ENROLL_LEVELS as $levelOption): ?>
                                    <option value="<?= e($levelOption) ?>"></option>
                                <?php endforeach; ?>
                            </datalist>

                            <div class="users-form-grid">
                                <div class="admin-field">
                                    <label for="encStrand">Strand <span aria-hidden="true">*</span></label>
                                    <select id="encStrand" name="strand" class="<?= $invalid('strand', 'new') ?>" required<?= $describedBy('strand', 'new') ?>>
                                        <?php foreach (ENROLL_STRANDS as $strandOption): ?>
                                            <option value="<?= e($strandOption) ?>"<?= $form['strand'] === $strandOption ? ' selected' : '' ?>><?= e($strandOption) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <?= $fieldError('strand', 'new') ?>
                                </div>
                                <div class="admin-field">
                                    <label for="encCampus">Campus <span aria-hidden="true">*</span></label>
                                    <select id="encCampus" name="campus" class="<?= $invalid('campus', 'new') ?>" required<?= $describedBy('campus', 'new') ?>>
                                        <?php foreach (ENROLL_CAMPUSES as $campusOption): ?>
                                            <option value="<?= e($campusOption) ?>"<?= $form['campus'] === $campusOption ? ' selected' : '' ?>><?= e($campusOption) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <?= $fieldError('campus', 'new') ?>
                                </div>
                            </div>

                            <p class="field-hint">Saved as <strong>pending</strong> and handed off for accounting assessment. Finalize below to make it official.</p>
                            <button type="submit" class="admin-btn">Encode enrollment</button>
                        </form>
                    </section>

                    <section class="admin-card-panel" aria-labelledby="recordsHeading">
                        <div class="admin-panel-head">
                            <h2 id="recordsHeading">Enrollment records</h2>
                            <span class="admin-panel-sub"><?= e(number_format(count($enrollments))) ?> records</span>
                        </div>

                        <div class="admin-search users-search">
                            <i class="fas fa-magnifying-glass" aria-hidden="true"></i>
                            <label class="admin-visually-hidden" for="recordSearch">Search enrollment records</label>
                            <input type="search" id="recordSearch" placeholder="Search name, ID no., strand, campus, or status" autocomplete="off" />
                        </div>

                        <?php if ($dataUnavailable): ?>
                            <p class="admin-empty">Enrollment records are unavailable right now.</p>
                        <?php elseif ($enrollments === []): ?>
                            <p class="admin-empty">No enrollments encoded yet. Encode one for an official student to start the list.</p>
                        <?php else: ?>
                            <div class="admin-table-wrap users-table-wrap">
                                <table class="admin-access" id="recordsTable">
                                    <thead>
                                        <tr>
                                            <th scope="col">Student</th>
                                            <th scope="col">Enrollment</th>
                                            <th scope="col">Status</th>
                                            <th scope="col">Handled by</th>
                                            <th scope="col"><span class="admin-visually-hidden">Actions</span></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($enrollments as $enrollmentRow): ?>
                                            <?php
                                            $studentInitials = strtoupper(substr((string) $enrollmentRow['fname'], 0, 1) . substr((string) $enrollmentRow['lname'], 0, 1));
                                            $status = (string) $enrollmentRow['enrollment_status'];
                                            ?>
                                            <tr>
                                                <td>
                                                    <span class="users-employee">
                                                        <span class="admin-avatar admin-avatar-sm" aria-hidden="true"><?= e($studentInitials) ?></span>
                                                        <span class="users-employee-text">
                                                            <span class="users-employee-name"><?= e(trim($enrollmentRow['fname'] . ' ' . $enrollmentRow['lname'])) ?></span>
                                                            <span class="users-employee-sub">ID <?= e($enrollmentRow['id_no']) ?></span>
                                                        </span>
                                                    </span>
                                                </td>
                                                <td>
                                                    <span class="users-cell-main"><?= e($enrollmentRow['school_year']) ?> &middot; <?= e($enrollmentRow['grade_level']) ?> &middot; <?= e($enrollmentRow['strand']) ?></span>
                                                    <span class="users-cell-sub"><?= e($enrollmentRow['campus']) ?> &middot; <?= e(date('M j, Y', strtotime((string) $enrollmentRow['date_enrolled']))) ?></span>
                                                </td>
                                                <td><span class="admin-chip is-<?= e($status) ?>"><?= e(ucwords($status)) ?></span></td>
                                                <td><?= $enrollmentRow['handled_by'] !== null ? e($enrollmentRow['handled_by']) : 'N/A' ?></td>
                                                <td>
                                                    <span class="enroll-row-actions">
                                                        <?php if ($status === 'pending'): ?>
                                                            <form class="users-action-form" action="enrollments.php" method="POST">
                                                                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['admin_csrf_token']) ?>" />
                                                                <input type="hidden" name="action" value="approve_enrollment" />
                                                                <input type="hidden" name="enrollment_id" value="<?= (int) $enrollmentRow['enrollment_id'] ?>" />
                                                                <button type="submit" class="users-action-btn">Finalize</button>
                                                            </form>
                                                        <?php endif; ?>
                                                        <?php if ($status !== 'cancelled'): ?>
                                                            <a class="users-action-btn" href="enrollments.php?edit=<?= (int) $enrollmentRow['enrollment_id'] ?>">Edit / transfer</a>
                                                            <?php if ($status === 'pending'): ?>
                                                                <form class="users-action-form enroll-cancel-form" action="enrollments.php" method="POST">
                                                                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['admin_csrf_token']) ?>" />
                                                                    <input type="hidden" name="action" value="cancel_enrollment" />
                                                                    <input type="hidden" name="enrollment_id" value="<?= (int) $enrollmentRow['enrollment_id'] ?>" />
                                                                    <label class="admin-visually-hidden" for="reason-<?= (int) $enrollmentRow['enrollment_id'] ?>">Cancellation reason</label>
                                                                    <input type="text" id="reason-<?= (int) $enrollmentRow['enrollment_id'] ?>" name="reason" class="enroll-reason-input"
                                                                           placeholder="Cancellation reason" maxlength="500" required />
                                                                    <button type="submit" class="users-action-btn is-danger"
                                                                            onclick="return confirm('Cancel this pending enrollment? The record is kept as cancelled, not deleted.');">Cancel</button>
                                                                </form>
                                                            <?php endif; ?>
                                                        <?php else: ?>
                                                            <span class="users-you">Closed</span>
                                                        <?php endif; ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                        <tr id="noMatchesRow" hidden>
                                            <td colspan="5"><span class="admin-empty">No enrollment records match your search.</span></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </section>
                </div>

                <section class="admin-card-panel admin-section enroll-no-print" aria-labelledby="admissionsHeading">
                    <div class="admin-panel-head">
                        <h2 id="admissionsHeading">Admissions review</h2>
                        <span class="admin-panel-sub"><?= e(number_format(count($applicants))) ?> awaiting promotion</span>
                    </div>
                    <p class="admin-note enroll-edit-sub">Self-registered students waiting for registrar promotion, plus student records with no portal account yet. Promoting activates the student account; their ID No. is the permanent student number.</p>
                    <?php if ($dataUnavailable): ?>
                        <p class="admin-empty">Admissions queue is unavailable right now.</p>
                    <?php elseif ($applicants === []): ?>
                        <p class="admin-empty">No applicants waiting. New registrations will appear here for promotion.</p>
                    <?php else: ?>
                        <div class="admin-table-wrap users-table-wrap">
                            <table class="admin-access">
                                <thead>
                                    <tr>
                                        <th scope="col">Applicant</th>
                                        <th scope="col">Birth date</th>
                                        <th scope="col">Contact</th>
                                        <th scope="col">Portal account</th>
                                        <th scope="col"><span class="admin-visually-hidden">Actions</span></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($applicants as $applicant): ?>
                                        <?php
                                        $applicantInitials = strtoupper(substr((string) $applicant['fname'], 0, 1) . substr((string) $applicant['lname'], 0, 1));
                                        $hasPendingAccount = ($applicant['account_status'] ?? null) === 'pending';
                                        ?>
                                        <tr>
                                            <td>
                                                <span class="users-employee">
                                                    <span class="admin-avatar admin-avatar-sm" aria-hidden="true"><?= e($applicantInitials) ?></span>
                                                    <span class="users-employee-text">
                                                        <span class="users-employee-name"><?= e(trim(implode(' ', array_filter([(string) $applicant['fname'], (string) ($applicant['mname'] ?? ''), (string) $applicant['lname'], (string) ($applicant['suffix'] ?? '')])))) ?></span>
                                                        <span class="users-employee-sub">ID <?= e($applicant['id_no']) ?></span>
                                                    </span>
                                                </span>
                                            </td>
                                            <td><?= e(date('M j, Y', strtotime((string) $applicant['birth_date']))) ?></td>
                                            <td>
                                                <span class="users-cell-main"><?= e($applicant['contact_no']) ?></span>
                                                <span class="users-cell-sub"><?= e($applicant['email'] ?? 'No email') ?></span>
                                            </td>
                                            <td>
                                                <?php if ($hasPendingAccount): ?>
                                                    <span class="users-cell-main">@<?= e($applicant['account_username']) ?></span>
                                                    <span class="admin-chip is-pending">Pending</span>
                                                <?php else: ?>
                                                    <span class="users-cell-sub">No portal account</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($hasPendingAccount): ?>
                                                    <form class="users-action-form" action="enrollments.php" method="POST">
                                                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['admin_csrf_token']) ?>" />
                                                        <input type="hidden" name="action" value="promote_account" />
                                                        <input type="hidden" name="student_id" value="<?= (int) $applicant['student_id'] ?>" />
                                                        <button type="submit" class="users-action-btn"
                                                                onclick="return confirm('Promote this applicant to an official student record?');">Promote</button>
                                                    </form>
                                                <?php else: ?>
                                                    <span class="users-you">Official record</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>

                <section class="admin-card-panel admin-section print-area" aria-labelledby="rosterHeading">
                    <div class="admin-panel-head enroll-no-print">
                        <h2 id="rosterHeading">Official class rosters</h2>
                        <button type="button" class="users-action-btn" id="printRosterBtn">
                            <i class="fas fa-print" aria-hidden="true"></i> Print rosters
                        </button>
                    </div>
                    <div class="admin-panel-head print-only-head" hidden>
                        <h2>Official class rosters</h2>
                        <span class="admin-panel-sub">Baguio College of Technology</span>
                    </div>
                    <?php if ($rosters === []): ?>
                        <p class="admin-empty">No finalized enrollments yet. Officially enrolled students will be grouped here by campus, grade level, and strand.</p>
                    <?php else: ?>
                        <div class="enroll-roster-groups">
                            <?php foreach ($rosters as $roster): ?>
                                <div class="enroll-roster-group">
                                    <h3><?= e($roster['campus']) ?> &middot; <?= e($roster['grade_level']) ?> &middot; <?= e($roster['strand']) ?>
                                        <span class="admin-panel-sub">(<?= e(number_format(count($roster['members']))) ?>)</span>
                                    </h3>
                                    <ol class="enroll-roster-list">
                                        <?php foreach ($roster['members'] as $member): ?>
                                            <li>
                                                <span><?= e(trim(implode(' ', array_filter([(string) $member['lname'], (string) $member['fname'], (string) ($member['mname'] ?? '')])))) ?></span>
                                                <span class="users-cell-sub"><?= e($member['id_no']) ?> &middot; <?= e($member['school_year']) ?></span>
                                            </li>
                                        <?php endforeach; ?>
                                    </ol>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>

                <div class="enroll-guard-grid enroll-no-print">
                    <section class="admin-card-panel" aria-labelledby="guardDocsHeading">
                        <h2 class="admin-access-title" id="guardDocsHeading"><i class="fas fa-file-contract" aria-hidden="true"></i> Documents &amp; clearance</h2>
                        <p class="admin-note">SF9, SF10, COR, COG, TOR, and diplomas release only after Accounting sets the financial clearance flag. That flag is not stored yet, so issuance stays unavailable here. The registrar never sees itemized ledgers or receipt screens.</p>
                    </section>
                    <section class="admin-card-panel" aria-labelledby="guardGradesHeading">
                        <h2 class="admin-access-title" id="guardGradesHeading"><i class="fas fa-pen-to-square" aria-hidden="true"></i> Grade locking</h2>
                        <p class="admin-note">Grade sheets, verification, and locking arrive with the Faculty module&rsquo;s grade tables. Until then there is nothing to lock, and the registrar never edits encoded grades directly either way.</p>
                    </section>
                    <section class="admin-card-panel" aria-labelledby="guardAuditHeading">
                        <h2 class="admin-access-title" id="guardAuditHeading"><i class="fas fa-scroll" aria-hidden="true"></i> Audit trail</h2>
                        <p class="admin-note">Promotions, finalizations, cancellations, and transfers are written to the server log with actor and reason until the append only <code>audit_logs</code> table lands. Records are flagged by status, never hard deleted.</p>
                    </section>
                </div>
            <?php endif; ?>

            <footer class="admin-footer enroll-no-print">
                &copy; <?= e(date('Y')) ?> Baguio College of Technology &middot; Admin Panel
            </footer>
        </main>
    </div>

    <?= admin_panel_scripts() ?>
    <script>
        (function () {
            var input = document.getElementById('recordSearch');
            var table = document.getElementById('recordsTable');
            if (!input || !table) { return; }
            var rows = table.querySelectorAll('tbody tr:not(#noMatchesRow)');
            var noMatches = document.getElementById('noMatchesRow');
            input.addEventListener('input', function () {
                var q = input.value.trim().toLowerCase();
                var visible = 0;
                rows.forEach(function (row) {
                    var show = q === '' || row.textContent.toLowerCase().indexOf(q) !== -1;
                    row.style.display = show ? '' : 'none';
                    if (show) { visible++; }
                });
                noMatches.hidden = visible !== 0;
            });
        })();

        // Hide students already enrolled for typed year (one
        // enrollment per student per year; cf. busy_years above).
        (function () {
            var yearInput = document.getElementById('encSchoolYear');
            var studentSelect = document.getElementById('encStudent');
            if (!yearInput || !studentSelect) { return; }
            function syncStudentOptions() {
                var year = yearInput.value.trim();
                studentSelect.querySelectorAll('option[data-busy-years]').forEach(function (option) {
                    var busy = option.getAttribute('data-busy-years').split(',').filter(Boolean);
                    var hide = year !== '' && busy.indexOf(year) !== -1;
                    option.hidden = hide;
                    option.disabled = hide;
                });
                var selected = studentSelect.selectedOptions[0];
                if (selected && selected.hidden) { studentSelect.value = ''; }
            }
            yearInput.addEventListener('input', syncStudentOptions);
            yearInput.addEventListener('change', syncStudentOptions);
            syncStudentOptions();
        })();

        // Print CSS (admin.css) hides chrome; only trigger print.
        (function () {
            var btn = document.getElementById('printRosterBtn');
            if (btn) { btn.addEventListener('click', function () { window.print(); }); }
        })();
    </script>
</body>

</html>
