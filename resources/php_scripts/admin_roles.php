<?php

declare(strict_types=1);

/*
 * Single source of truth for admin access: ADMIN_PERMISSIONS holds
 * UI labels plus capabilities checked with admin_can(). Umbrella
 * caps stay next to granular caps so existing checks keep working.
 * Pages gate on capabilities, not role names. Unknown roles get no
 * capabilities, so a mistyped or legacy role cannot widen access.
 *
 * Scope is only partly stored. Faculty accounts carry their level
 * (SHS, College, or both), section count and names, and subjects on
 * tbl_admin (see admin/users.php). Campus scope, other roles'
 * scope, and department or section tables do not exist yet, so
 * scoping is not enforced. Scoped caps such as
 * audit_logs.view_own_* and term_grades.assigned_classes already
 * avoid blanket grants.
 *
 * Guardrails: the audit log is append only (actor, role, campus,
 * record, action, old and new values, override reasons) with no
 * UPDATE or DELETE even for super_admin. Academic and payment
 * history is never hard deleted: use status flags, DECIMAL(12,2)
 * amounts, and reversal rows. Overrides go through the approval
 * queue only, applied in a transaction with an audit entry. Never
 * delete or deactivate the last active super_admin, and never
 * demote yourself. admin_guard() rechecks status and
 * session_version on every request and refreshes the role from the
 * DB. When the DB is down it falls back to the session check and
 * logs the failure.
 */

/** tbl_admin.role enum values, in display order. */
const ADMIN_ROLES = ['super_admin', 'registrar', 'faculty', 'staff', 'accounting'];

/** tbl_admin.role -> UI label. */
const ADMIN_ROLE_LABELS = [
    'super_admin' => 'Super Admin',
    'registrar' => 'Registrar',
    'faculty' => 'Faculty',
    'staff' => 'Staff',
    'accounting' => 'Accounting',
];

/** Scope levels (faculty assignment stored on tbl_admin; see header). */
const ADMIN_DEPARTMENTS = ['shs', 'college'];

/** Faculty-handled levels on tbl_admin.department ('both' = SHS + College). */
const FACULTY_DEPARTMENTS = ['shs', 'college', 'both'];

/** tbl_admin.department -> UI label (faculty accounts only). */
const FACULTY_DEPARTMENT_LABELS = [
    'shs' => 'SHS',
    'college' => 'College',
    'both' => 'SHS & College',
];

/** Faculty subject arrangement on tbl_admin.subject_mode. */
const FACULTY_SUBJECT_MODES = ['same', 'different'];

/** tbl_admin.subject_mode -> UI label (faculty accounts only). */
const FACULTY_SUBJECT_MODE_LABELS = [
    'same' => 'Same subject in all sections',
    'different' => 'Different subject per section',
];

/** Dashboard welcome-subtitle text per role. */
const ADMIN_ROLE_TAGLINES = [
    'super_admin' => 'System-wide oversight across campuses, departments, terms, and exception approvals.',
    'registrar' => 'Admissions, enrollment and sectioning, class lists, grade locking, and official documents.',
    'faculty' => 'Your assigned classes, rosters, attendance, and grade encoding inside grading windows.',
    'staff' => 'Walk-in intake, document receiving, status lookups, and front-desk handovers.',
    'accounting' => 'Fee tables, assessments, payments and receipts, and financial clearance flags.',
];

/** Module key -> display name, in matrix row order. */
const ADMIN_MODULES = [
    'user_accounts' => 'User accounts & roles',
    'campuses' => 'Campuses, programs & terms',
    'grading_windows' => 'Grading windows',
    'enrollment_records' => 'Student enrollment & records',
    'term_grades' => 'Term grades',
    'tuition_fees' => 'Tuition, fees & assessments',
    'payments_receipts' => 'Payments & official receipts',
    'financial_holds' => 'Financial holds & clearances',
    'audit_logs' => 'Audit logs',
];

/**
 * Access matrix, module => role => label + capabilities: the
 * capability source of truth. Missing role/module = "None".
 * 'approvals'/'reports' have no ADMIN_MODULES row (cross-module
 * oversight, checked via admin_can() only).
 */
const ADMIN_PERMISSIONS = [
    'user_accounts' => [
        'super_admin' => ['label' => 'Full', 'capabilities' => [
            'user_accounts.manage', 'user_accounts.create', 'user_accounts.update',
            'user_accounts.assign_scope', 'user_accounts.suspend', 'user_accounts.reset_password',
        ]],
    ],
    'campuses' => [
        'super_admin' => ['label' => 'Full', 'capabilities' => [
            'campuses.manage', 'campuses.departments_manage', 'programs.manage',
            'curriculum.manage', 'curriculum.lock_version',
        ]],
        'registrar' => ['label' => 'View', 'capabilities' => ['campuses.view']],
        'faculty' => ['label' => 'View', 'capabilities' => ['campuses.view']],
        'staff' => ['label' => 'View', 'capabilities' => ['campuses.view']],
        'accounting' => ['label' => 'View', 'capabilities' => ['campuses.view']],
    ],
    'grading_windows' => [
        'super_admin' => ['label' => 'Full', 'capabilities' => [
            'grading_windows.manage', 'terms.manage', 'grading_windows.set_cutoffs',
            'grading_windows.extend',
        ]],
        'registrar' => ['label' => 'View', 'capabilities' => ['grading_windows.view']],
        'faculty' => ['label' => 'View', 'capabilities' => ['grading_windows.view']],
        'staff' => ['label' => 'View', 'capabilities' => ['grading_windows.view']],
    ],
    'enrollment_records' => [
        'super_admin' => ['label' => 'Approve exceptions', 'capabilities' => [
            'enrollment.approve_exceptions', 'enrollment.approve_late',
            'enrollment.approve_overload', 'enrollment.approve_cross_campus',
            'enrollment.approve_transfer_drop',
        ]],
        'registrar' => ['label' => 'Full', 'capabilities' => [
            'enrollment.manage', 'admissions.promote_intake', 'admissions.verify_documents',
            'students.update_identity', 'enrollment.sectioning', 'enrollment.add_drop_transfer',
            'enrollment.finalize', 'enrollment.request_exception', 'schedules.manage',
            'rosters.publish', 'documents.issue', 'documents.view_clearance',
        ]],
        'faculty' => ['label' => 'Class roster', 'capabilities' => [
            'enrollment.class_roster', 'schedule.view_assigned', 'schedule.view_past_terms',
            'roster.flag_mismatch', 'attendance.record',
        ]],
        'staff' => ['label' => 'Intake', 'capabilities' => [
            'enrollment.intake', 'intake.create_draft', 'intake.duplicate_check',
            'intake.submit_to_registrar', 'documents.receive', 'intake.print_claim_slip',
            'students.view_basic', 'students.update_contact', 'students.request_correction',
            'document_requests.create', 'document_requests.view_status',
            'document_requests.record_pickup', 'announcements.post', 'inquiries.log',
        ]],
        'accounting' => ['label' => 'View billing info', 'capabilities' => ['enrollment.view_billing']],
    ],
    'term_grades' => [
        'super_admin' => ['label' => 'Logged override', 'capabilities' => [
            'term_grades.override_logged', 'grade_changes.approve',
        ]],
        'registrar' => ['label' => 'Lock / verify', 'capabilities' => [
            'term_grades.lock_verify', 'term_grades.verify', 'term_grades.lock',
            'term_grades.monitor', 'term_grades.track_inc', 'grade_changes.prescreen',
        ]],
        'faculty' => ['label' => 'Assigned classes', 'capabilities' => [
            'term_grades.assigned_classes', 'term_grades.encode', 'term_grades.submit',
            'term_grades.export', 'grade_changes.request', 'grade_changes.inc_request',
        ]],
    ],
    'tuition_fees' => [
        'super_admin' => ['label' => 'Approve waivers', 'capabilities' => [
            'tuition.approve_waivers', 'tuition.approve_discounts',
        ]],
        'registrar' => ['label' => 'View status', 'capabilities' => ['tuition.view_status']],
        'accounting' => ['label' => 'Full', 'capabilities' => [
            'tuition.manage', 'fee_catalogs.manage', 'assessments.generate',
            'assessments.adjust', 'vouchers.apply', 'discounts.apply',
            'tuition.request_waiver', 'installments.set',
        ]],
    ],
    'payments_receipts' => [
        'super_admin' => ['label' => 'View', 'capabilities' => ['payments.view']],
        'registrar' => ['label' => 'View status', 'capabilities' => ['payments.view_status']],
        'accounting' => ['label' => 'Full', 'capabilities' => [
            'payments.manage', 'payments.record', 'receipts.issue', 'payments.reverse_void',
        ]],
    ],
    'financial_holds' => [
        'super_admin' => ['label' => 'Override', 'capabilities' => [
            'financial_holds.override', 'promissory_notes.approve',
        ]],
        'registrar' => ['label' => 'View', 'capabilities' => ['financial_holds.view']],
        'accounting' => ['label' => 'Full', 'capabilities' => [
            'financial_holds.manage', 'financial_clearance.set',
        ]],
    ],
    'audit_logs' => [
        'super_admin' => ['label' => 'Full', 'capabilities' => ['audit_logs.view_all']],
        'registrar' => ['label' => 'Own department', 'capabilities' => ['audit_logs.view_own_department']],
        'accounting' => ['label' => 'Own transactions', 'capabilities' => ['audit_logs.view_own_transactions']],
    ],
    'approvals' => [
        'super_admin' => ['label' => 'Approve exceptions', 'capabilities' => [
            'approvals.review', 'academic_standing.signoff',
        ]],
    ],
    'reports' => [
        'super_admin' => ['label' => 'Full', 'capabilities' => [
            'reports.view', 'reports.export_official',
        ]],
        'accounting' => ['label' => 'Own transactions', 'capabilities' => [
            'reports.cashier_summary', 'reports.aging', 'reports.export',
        ]],
    ],
];

/**
 * Per-role responsibilities condensed from the role spec, shown on
 * the dashboard. Unknown roles have none ([] via admin_role_duties()).
 */
const ADMIN_ROLE_DUTIES = [
    'super_admin' => [
        'Account provisioning & role control: create accounts with hashed passwords, assign campus/department scope, suspend accounts and force logout, issue password-reset tokens (never view others\' passwords).',
        'Campus, program & curriculum setup: campuses and departments, SHS tracks/strands and College programs, subject catalogs, and locked curriculum versions per cohort.',
        'School calendar & grading windows: one active term per level, set open/close cutoffs, grant targeted per-faculty grading extensions.',
        'Exception approvals queue: post-deadline grade changes, late/overload/cross-campus enrollments, honor/Dean\'s List/graduation sign-offs, fee waivers and promissory notes.',
        'Oversight dashboards & exports: grade-submission trackers, enrollment/retention snapshots, DepEd (SF9/SF10) and CHED report exports.',
        'Audit oversight: full append-only audit log; never delete the last active super_admin or hard-delete academic/payment history.',
    ],
    'registrar' => [
        'Admissions: promote staff intakes to official students (permanent student number, DepEd LRN), verify documents (PSA, SF9/Form 138, SF10/Form 137, Good Moral, transfer credentials).',
        'Term enrollment & sectioning: encode enrollments (SHS blocks, College subjects with prerequisite/unit checks), process add/drop/transfers; route exceptions to super_admin.',
        'Class lists & schedules: assign subjects, rooms, days and faculty; publish official rosters, locked after the add/drop cutoff.',
        'Grade verification: monitor completeness, verify and lock grade sheets, prescreen grade change requests, track INC completions. Never edit locked grades.',
        'Official documents: evaluate promotion/graduation, check accounting\'s clearance flag, issue and log SF9, SF10, COR, COG, TOR and diplomas.',
        'Audit: read-only audit log scoped to own campus & department; no hard deletes on academic records.',
    ],
    'faculty' => [
        'Assigned teaching load only: own sections and timetable for the active term, plus read-only past-term archives.',
        'Class rosters: officially enrolled students in own sections (dropped students flagged); never PSA uploads, contact/intake notes, balances, receipts or hold amounts. Flag roster mismatches to registrar.',
        'Attendance & scores: record attendance; encode SHS WW/PT/QA or College class standing + Prelim/Midterm/Finals as private drafts.',
        'Grade submission: encode only inside the grading window or a granted extension, submit sheets for verification, export printable copies.',
        'Corrections: file post-deadline grade-change and INC-completion requests with a reason; track pending → verified → approved/rejected.',
        'Ownership: every query must join back to own faculty assignments. No grading other instructors\' classes, and no deletes on submitted records.',
    ],
    'staff' => [
        'Intake queue: encode draft applications (LRN, previous school, strand/program), run duplicate checks, submit to registrar. Never issue student numbers or enroll directly.',
        'Document receiving: mark papers received (received_by_staff/at). The registrar verifies; print claim slips listing what is still missing.',
        'Front desk: search basic student profiles, check requirement/document status, update contact details or ticket corrections to registrar.',
        'Document requests: log requests with purpose, track stages by cleared/blocked flag only, record pickup handover (claimed_by/at).',
        'Announcements & inquiries: campus/level advisories if enabled by super_admin; log and route counter inquiries.',
        'Guardrails: writes limited to draft/submitted_to_registrar and received states; cancelled/duplicate flags instead of deletes.',
    ],
    'accounting' => [
        'Fee setup & assessments: per-campus/level fee tables, itemized assessments with rate snapshots, adjustment lines on add/drop.',
        'Vouchers, discounts & installments: DepEd SHS VP/ESC, scholarships and discounts, installment schedules; custom waivers routed to super_admin approval.',
        'Payments & receipts: transactional payment posting, sequential official receipts, reversal/void entries. Never delete posted payments.',
        'Clearance flags: set financial_cleared / hold / promissory status per term; registrar and staff only ever see the flag.',
        'Reports: daily cashier closing, receivables & aging (voucher receivables separate), CSV/spreadsheet exports.',
        'Audit: audit log scoped to own campus & billing tables; amounts DECIMAL(12,2), corrections as new adjustment rows.',
    ],
];

/** Admin login session keys (admin/login.php). */
const ADMIN_SESSION_KEYS = [
    'admin_id', 'admin_username', 'admin_email', 'admin_role', 'admin_fname',
    'admin_mname', 'admin_lname', 'admin_suffix', 'admin_session_version',
    'admin_csrf_token',
];

/**
 * Human label for a role.
 * Unknown values are prettified, never assumed to be a real role
 * (they grant no capabilities via admin_can()).
 */
function admin_role_label(string $role): string
{
    return ADMIN_ROLE_LABELS[$role] ?? ucwords(str_replace('_', ' ', $role));
}

/**
 * Human label for a faculty department value.
 * '' for null/unknown (non-faculty accounts store NULL).
 */
function faculty_department_label(?string $department): string
{
    return FACULTY_DEPARTMENT_LABELS[$department ?? ''] ?? '';
}

/**
 * Human label for a faculty subject-mode value.
 * '' for null/unknown (non-faculty accounts store NULL).
 */
function faculty_subject_mode_label(?string $mode): string
{
    return FACULTY_SUBJECT_MODE_LABELS[$mode ?? ''] ?? '';
}

/**
 * Matrix cell for one module + role.
 * Null when the role has no access ("None" in the UI).
 */
function admin_module_access(string $role, string $module): ?array
{
    return ADMIN_PERMISSIONS[$module][$role] ?? null;
}

/**
 * Display label for one module + role.
 * "None" when the role has no matrix entry for it.
 */
function admin_access_label(string $role, string $module): string
{
    return admin_module_access($role, $module)['label'] ?? 'None';
}

/**
 * Every capability granted to a role, across all modules.
 * [] for unknown roles (least privilege; see header).
 */
function admin_capabilities(string $role): array
{
    $capabilities = [];
    foreach (ADMIN_PERMISSIONS as $byRole) {
        foreach ($byRole[$role]['capabilities'] ?? [] as $capability) {
            $capabilities[] = $capability;
        }
    }

    return $capabilities;
}

/**
 * True when $role holds $capability (e.g. 'enrollment.manage').
 * Gate pages on this, not on role names (see header).
 */
function admin_can(string $role, string $capability): bool
{
    return in_array($capability, admin_capabilities($role), true);
}

/**
 * Responsibility bullets for a role (dashboard).
 * [] for unknown roles.
 */
function admin_role_duties(string $role): array
{
    return ADMIN_ROLE_DUTIES[$role] ?? [];
}

/**
 * Welcome-subtitle tagline for a role.
 * Generic fallback for unknown roles.
 */
function admin_role_tagline(string $role): string
{
    return ADMIN_ROLE_TAGLINES[$role] ?? 'Signed in to the admin panel.';
}

/**
 * Clear every admin_* session key (ADMIN_SESSION_KEYS).
 * Leaves any student login and other session data untouched.
 */
function admin_clear_session(): void
{
    foreach (ADMIN_SESSION_KEYS as $key) {
        unset($_SESSION[$key]);
    }
}

/**
 * Per-request guard for admin/ pages; call after session_start()
 * and dbconn.php. Redirects to login.php (exit) with no valid
 * admin session, clearing admin keys when the DB rejects it.
 * Revalidates status='active' + session_version each call, so
 * suspending or bumping session_version drops live sessions;
 * refreshes session role from DB (no re-login needed for changes).
 * DB unreachable: allow (session already checked) and log the
 * failure. This falls back to session state, matching student_guard().
 */
function admin_guard(): void
{
    if (empty($_SESSION['admin_id']) || !is_numeric($_SESSION['admin_id'])) {
        header('Location: login.php');
        exit;
    }

    try {
        $stmt = db_connect()->prepare(
            'SELECT status, session_version, role FROM tbl_admin WHERE admin_id = ?'
        );
        $stmt->execute([(int) $_SESSION['admin_id']]);
        $row = $stmt->fetch();
    } catch (PDOException $guardError) {
        error_log('Admin guard could not revalidate session: ' . $guardError->getMessage());
        return;
    }

    $sessionMatches = $row !== false
        && $row['status'] === 'active'
        && (int) ($row['session_version'] ?? 1) === (int) ($_SESSION['admin_session_version'] ?? 1);

    if (!$sessionMatches) {
        admin_clear_session();
        header('Location: login.php');
        exit;
    }

    $_SESSION['admin_role'] = (string) $row['role'];
}
