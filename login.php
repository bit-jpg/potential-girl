<?php

declare(strict_types=1);

/*
 * POST target of LoginPage.html (field names must stay in sync).
 * ID may be id_no or username. Success seeds the lobby session and
 * redirects to index.php (post/redirect/get). Tiers: enrolled=full,
 * pending=limited, cancelled/suspended=none (see student_guard.php).
 */

// Must match other pages or the session won't carry over.
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

require_once __DIR__ . '/resources/php_scripts/dbconn.php';

$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Password never trimmed. Must match register.php exactly.
    $studentId = trim((string) ($_POST['studentId'] ?? ''));
    $password = (string) ($_POST['studentPassword'] ?? '');

    if ($studentId === '' && $password === '') {
        $message = 'Both Student ID and Password are required!';
        $messageType = 'error';
    } elseif ($studentId === '') {
        $message = 'Please enter your Student ID.';
        $messageType = 'error';
    } elseif ($password === '') {
        $message = 'Password is empty!';
        $messageType = 'error';
    } else {
        try {
            $stmt = db_connect()->prepare(
                'SELECT a.account_id, a.username, a.password_hash, a.status,
                        s.student_id, s.id_no, s.fname, s.mname, s.lname, s.suffix
                 FROM tbl_student_accounts a
                 INNER JOIN tbl_students s ON s.student_id = a.student_id
                 WHERE s.id_no = ? OR a.username = ?'
            );
            $stmt->execute([$studentId, $studentId]);
            $rows = $stmt->fetchAll();

            // Username may collide with another's ID: check every match.
            $matched = null;
            foreach ($rows as $row) {
                if (password_verify($password, $row['password_hash'])) {
                    $matched = $row;
                    break;
                }
            }

            // Tier = best enrollment row: any enrolled wins; cancelled-only
            // is rejected even with the right password. Pending = limited
            // lobby; index.php re-guards every request via student_guard().
            $enrollmentState = 'pending';
            if ($matched !== null && $matched['status'] !== 'suspended') {
                $enrollStmt = db_connect()->prepare(
                    'SELECT enrollment_status FROM tbl_enroll WHERE student_id = ?'
                );
                $enrollStmt->execute([(int) $matched['student_id']]);
                $hasEnrolled = false;
                $hasPending = false;
                $hasCancelled = false;
                foreach ($enrollStmt->fetchAll() as $enrollRow) {
                    if ($enrollRow['enrollment_status'] === 'enrolled') {
                        $hasEnrolled = true;
                    } elseif ($enrollRow['enrollment_status'] === 'pending') {
                        $hasPending = true;
                    } elseif ($enrollRow['enrollment_status'] === 'cancelled') {
                        $hasCancelled = true;
                    }
                }
                $enrollmentState = $hasEnrolled ? 'enrolled'
                    : (!$hasPending && $hasCancelled ? 'cancelled' : 'pending');
            }

            if ($matched !== null && $matched['status'] === 'suspended') {
                $message = 'This account has been suspended. Please contact the registrar.';
                $messageType = 'error';
            } elseif ($matched !== null && $enrollmentState === 'cancelled') {
                $message = 'Your enrollment has been cancelled. Please contact the registrar.';
                $messageType = 'error';
            } elseif ($matched !== null) {
                try {
                    // Best-effort stamp: failure must not block login.
                    $update = db_connect()->prepare(
                        'UPDATE tbl_student_accounts SET last_login = NOW() WHERE account_id = ?'
                    );
                    $update->execute([$matched['account_id']]);
                } catch (PDOException $updateError) {
                    error_log('Could not update last_login: ' . $updateError->getMessage());
                }

                // Regenerate ID before seeding keys (fixation guard).
                session_regenerate_id(true);
                $_SESSION['account_id'] = (int) $matched['account_id'];
                $_SESSION['student_id'] = (int) $matched['student_id'];
                $_SESSION['username'] = (string) $matched['username'];
                $_SESSION['id_no'] = (string) $matched['id_no'];
                $_SESSION['fname'] = (string) $matched['fname'];
                $_SESSION['mname'] = (string) ($matched['mname'] ?? '');
                $_SESSION['lname'] = (string) $matched['lname'];
                $_SESSION['suffix'] = (string) ($matched['suffix'] ?? '');
                header('Location: index.php');
                exit;
            } else {
                $message = 'Invalid Student ID/Username or Password';
                $messageType = 'error';
            }
        } catch (PDOException $e) {
            error_log('Login failed: ' . $e->getMessage());
            $message = 'Login is currently unavailable. Please try again later.';
            $messageType = 'error';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Baguio College of Technology | Login Result</title>
    <link rel="icon" type="image/png" href="resources/images/logos/BCTLogo.png" />

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
    <link rel="stylesheet" href="resources/css/default.css?v=<?= filemtime(__DIR__ . '/resources/css/default.css') ?>" />
    <link rel="stylesheet" href="resources/css/style.css?v=<?= filemtime(__DIR__ . '/resources/css/style.css') ?>" />
    <link rel="stylesheet" href="resources/css/overrides.css?v=<?= filemtime(__DIR__ . '/resources/css/overrides.css') ?>" />
    <link rel="stylesheet" href="resources/css/animations.css?v=<?= filemtime(__DIR__ . '/resources/css/animations.css') ?>" />
</head>

<body class="page-login">
    <div class="bg-slideshow" id="bgSlideshow" aria-hidden="true">
        <div class="bg-slide bg-slide-1 active"></div>
        <div class="bg-slide bg-slide-2"></div>
        <div class="bg-slide bg-slide-3"></div>
    </div>

    <div class="bg-overlay" aria-hidden="true"></div>

    <main class="login-stage">
        <section class="login-panel" aria-labelledby="schoolName">
            <div class="panel-content">
                <div class="seal-badge">
                    <img src="resources/images/logos/BCTLogo.png" alt="Baguio College of Technology seal" />
                </div>

                <h1 class="school-full-name" id="schoolName">Baguio College of Technology</h1>

                <svg class="motto-arc" viewBox="0 0 400 56" xmlns="http://www.w3.org/2000/svg" role="img"
                    aria-label="Leader in Technical Education since 1972">
                    <path id="mottoArcPath" d="M10 10 Q200 54 390 10" fill="none" />
                    <text class="motto-text">
                        <textPath href="#mottoArcPath" startOffset="50%" text-anchor="middle">
                            Leader in Technical Education since 1972
                        </textPath>
                    </text>
                </svg>

                <?php if ($message): ?>
                    <div class="result-box <?= htmlspecialchars($messageType) ?>">
                        <span class="icon">
                            <?= $messageType === 'success' ? '<i class="fas fa-sign-in-alt"></i>' : '<i class="fas fa-exclamation-circle"></i>' ?>
                        </span>
                        <?= nl2br(htmlspecialchars($message)) ?>
                        <p style="margin-top: .75rem;">
                            <a href="LoginPage.html" data-transition><?= $messageType === 'success' ? 'Return to Login' : 'Try Again' ?></a>
                        </p>
                    </div>
                <?php endif; ?>

                <p class="panel-footer">
                    &copy; 2026 Baguio College of Technology &middot; Student Portal
                </p>
            </div>
        </section>
    </main>

    <script src="resources/js/script.js?v=<?= filemtime(__DIR__ . '/resources/js/script.js') ?>"></script>
</body>

</html>
