<?php

declare(strict_types=1);

/*
 * Student counterpart of admin_guard(): call after session_start()
 * and dbconn.php; redirects (exit) to login without valid session.
 *
 * Tiers: full = account 'active' plus an 'enrolled' tbl_enroll row.
 * Limited = not suspended, enrollment not finalized yet (pending,
 * awaiting promotion, or awaiting encoding). The lobby stays usable
 * with limited access; settings.php bounces limited users. None =
 * suspended or missing account, or enrollments exist but none is
 * pending/enrolled (all cancelled). login.php applies the same
 * tiers before issuing a session, so dropped accounts lose live
 * sessions here. DB unreachable: allow at full (session checked)
 * and log the failure. Callers fall back to session state.
 */

require_once __DIR__ . '/dbconn.php';

/** Student login session keys (login.php). */
const STUDENT_SESSION_KEYS = [
    'account_id', 'student_id', 'username', 'id_no',
    'fname', 'mname', 'lname', 'suffix',
];

/**
 * Clear every student-login session key (STUDENT_SESSION_KEYS).
 * Other session data is left untouched.
 */
function student_clear_session(): void
{
    foreach (STUDENT_SESSION_KEYS as $key) {
        unset($_SESSION[$key]);
    }
}

/**
 * Access tier: 'full' | 'limited' | 'none' (see file header).
 * Null when DB cannot answer, so callers degrade to session.
 * Missing/suspended account = 'none'; failure is logged.
 */
function student_access_tier(int $studentId): ?string
{
    try {
        $stmt = db_connect()->prepare(
            'SELECT status FROM tbl_student_accounts WHERE student_id = ?'
        );
        $stmt->execute([$studentId]);
        $accountStatus = $stmt->fetchColumn();

        $stmt = db_connect()->prepare(
            'SELECT enrollment_status FROM tbl_enroll WHERE student_id = ?'
        );
        $stmt->execute([$studentId]);
        $statuses = $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $tierError) {
        error_log('Student access tier lookup failed: ' . $tierError->getMessage());
        return null;
    }

    if ($accountStatus === false || $accountStatus === 'suspended') {
        return 'none';
    }

    $hasEnrolled = in_array('enrolled', $statuses, true);
    $hasPending = in_array('pending', $statuses, true);
    $hasCancelled = in_array('cancelled', $statuses, true);

    if ($hasEnrolled && $accountStatus === 'active') {
        return 'full';
    }
    if (!$hasEnrolled && !$hasPending && $hasCancelled) {
        return 'none';
    }

    return 'limited';
}

/**
 * Require valid student session; returns 'full' | 'limited'
 * ('none' never returns). Guests and no access users: clear
 * student keys, redirect to LoginPage.html (exit). Limited tier
 * has limited access only. Pages needing full access (settings.php)
 * must bounce it themselves. DB unreachable returns 'full'.
 */
function student_guard(): string
{
    if (empty($_SESSION['student_id']) || !is_numeric($_SESSION['student_id'])) {
        header('Location: LoginPage.html');
        exit;
    }

    $tier = student_access_tier((int) $_SESSION['student_id']);

    if ($tier === null) {
        // DB down: session check already passed.
        return 'full';
    }

    if ($tier === 'none') {
        student_clear_session();
        header('Location: LoginPage.html');
        exit;
    }

    return $tier;
}
