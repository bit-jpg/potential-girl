<?php

declare(strict_types=1);

/*
 * Admin roles and permissions — the single source of truth.
 *
 * Roles (tbl_admin.role enum): super_admin, registrar, faculty, staff,
 * accounting. The matrix below is the agreed module/access table;
 * "label" is that table's wording shown in the UI, "capabilities" are
 * the machine-checkable grants behind it. ADMIN_ROLE_DUTIES holds the
 * detailed responsibilities behind each role (shown on the dashboard).
 * The original umbrella capabilities (e.g. enrollment.manage) are kept
 * alongside the granular ones so existing checks keep working.
 *
 * Future admin pages must gate on capabilities, e.g.:
 *   require_once __DIR__ . '/../../resources/php_scripts/admin_roles.php';
 *   if (!admin_can((string) ($_SESSION['admin_role'] ?? ''), 'enrollment.manage')) {
 *       http_response_code(403);
 *       exit('You do not have access to this page.');
 *   }
 *
 * Scope (campus + department) — NOT YET STORED: the detailed spec binds
 * every admin to a campus and a level/department ('shs' or 'college';
 * registrar/faculty/staff/accounting audit and record access are
 * filtered to that scope, faculty rows additionally to their own
 * assignments, super_admin unscoped). tbl_admin has no scope columns
 * and there are no campus/department tables yet, so scope enforcement
 * starts when those tables exist; the scoped capabilities below
 * (audit_logs.view_own_*, term_grades.assigned_classes) already keep
 * the distinction instead of granting blanket access.
 *
 * Hard guardrails for every module built on these roles:
 *  - Append-only audit log (actor, role, campus, table/record, action,
 *    old/new values as JSON, required reason for overrides); no UPDATE
 *    or DELETE routes on it, even for super_admin.
 *  - No hard deletes on academic/payment history: status flags
 *    (dropped, voided, cancelled, archived) instead, money as
 *    DECIMAL(12,2), corrections as new reversal/adjustment rows.
 *  - Overrides go through an approval queue (pending/approved/
 *    rejected), never silent edits; approving writes the change in a
 *    transaction plus an audit entry.
 *  - No self-demotion and never delete/deactivate the last active
 *    super_admin (enforce in the future user-management pages).
 *
 * Session invalidation: tbl_admin.status='inactive' is the spec's
 * is_active=0; bumping session_version (with status) forces the
 * account's active sessions out on their next request via
 * admin_guard() below. login.php stores the version in the session.
 *
 * Unknown roles get no capabilities (least privilege) so a mistyped or
 * legacy role value can never accidentally widen access.
 */

/** All admin roles, in display order. */
const ADMIN_ROLES = ['super_admin', 'registrar', 'faculty', 'staff', 'accounting'];

/** tbl_admin.role value -> human-readable label. */
const ADMIN_ROLE_LABELS = [
    'super_admin' => 'Super Admin',
    'registrar' => 'Registrar',
    'faculty' => 'Faculty',
    'staff' => 'Staff',
    'accounting' => 'Accounting',
];

/** Levels/departments an admin can be scoped to (see header note). */
const ADMIN_DEPARTMENTS = ['shs', 'college'];

/** One-line role summary for the dashboard welcome subtitle. */
const ADMIN_ROLE_TAGLINES = [
    'super_admin' => 'System-wide oversight across campuses, departments, terms, and exception approvals.',
    'registrar' => 'Admissions, enrollment and sectioning, class lists, grade locking, and official documents.',
    'faculty' => 'Your assigned classes, rosters, attendance, and grade encoding inside grading windows.',
    'staff' => 'Walk-in intake, document receiving, status lookups, and front-desk handovers.',
    'accounting' => 'Fee tables, assessments, payments and receipts, and financial clearance flags.',
];

/** Module key -> display name (matrix rows, in order). */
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
 * Access matrix: module => role => label + capabilities.
 * A missing role entry means "None" (no capabilities).
 * 'approvals' and 'reports' have no matrix row: they are oversight
 * functions spanning modules, checkable via admin_can() only.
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
 * Detailed responsibilities per role (condensed from the in-depth role
 * spec), shown on the admin dashboard. Unknown roles have none.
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
        'Grade verification: monitor completeness, verify and lock grade sheets, pre-screen grade-change requests, track INC completions — never edit locked grades.',
        'Official documents: evaluate promotion/graduation, check accounting\'s clearance flag, issue and log SF9, SF10, COR, COG, TOR and diplomas.',
        'Audit: read-only audit log scoped to own campus & department; no hard deletes on academic records.',
    ],
    'faculty' => [
        'Assigned teaching load only: own sections and timetable for the active term, plus read-only past-term archives.',
        'Class rosters: officially enrolled students in own sections (dropped students flagged); never PSA uploads, contact/intake notes, balances, receipts or hold amounts. Flag roster mismatches to registrar.',
        'Attendance & scores: record attendance; encode SHS WW/PT/QA or College class standing + Prelim/Midterm/Finals as private drafts.',
        'Grade submission: encode only inside the grading window or a granted extension, submit sheets for verification, export printable copies.',
        'Corrections: file post-deadline grade-change and INC-completion requests with a reason; track pending → verified → approved/rejected.',
        'Ownership: every query must join back to own faculty assignments — no grading other instructors\' classes, no deletes on submitted records.',
    ],
    'staff' => [
        'Intake queue: encode draft applications (LRN, previous school, strand/program), run duplicate checks, submit to registrar — never issue student numbers or enroll directly.',
        'Document receiving: mark papers received (received_by_staff/at) — registrar verifies; print claim slips listing what is still missing.',
        'Front desk: search basic student profiles, check requirement/document status, update contact details or ticket corrections to registrar.',
        'Document requests: log requests with purpose, track stages by cleared/blocked flag only, record pickup handover (claimed_by/at).',
        'Announcements & inquiries: campus/level advisories if enabled by super_admin; log and route counter inquiries.',
        'Guardrails: writes limited to draft/submitted_to_registrar and received states; cancelled/duplicate flags instead of deletes.',
    ],
    'accounting' => [
        'Fee setup & assessments: per-campus/level fee tables, itemized assessments with rate snapshots, adjustment lines on add/drop.',
        'Vouchers, discounts & installments: DepEd SHS VP/ESC, scholarships and discounts, installment schedules; custom waivers routed to super_admin approval.',
        'Payments & receipts: transactional payment posting, sequential official receipts, reversal/void entries — never delete posted payments.',
        'Clearance flags: set financial_cleared / hold / promissory status per term; registrar and staff only ever see the flag.',
        'Reports: daily cashier closing, receivables & aging (voucher receivables separate), CSV/spreadsheet exports.',
        'Audit: audit log scoped to own campus & billing tables; amounts DECIMAL(12,2), corrections as new adjustment rows.',
    ],
];

/** Session keys belonging to the admin login (see admin/login.php). */
const ADMIN_SESSION_KEYS = [
    'admin_id', 'admin_username', 'admin_email', 'admin_role', 'admin_fname',
    'admin_mname', 'admin_lname', 'admin_suffix', 'admin_session_version',
    'admin_csrf_token',
];

/** Human label for a role value; unknown values are prettified, never assumed to be a real role. */
function admin_role_label(string $role): string
{
    return ADMIN_ROLE_LABELS[$role] ?? ucwords(str_replace('_', ' ', $role));
}

/** Matrix cell for one module + role, or null when the role has no access ("None"). */
function admin_module_access(string $role, string $module): ?array
{
    return ADMIN_PERMISSIONS[$module][$role] ?? null;
}

/** Display label for one module + role ("None" when there is no access). */
function admin_access_label(string $role, string $module): string
{
    return admin_module_access($role, $module)['label'] ?? 'None';
}

/** Every capability granted to a role across all modules ([] for unknown roles). */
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

/** True when the role holds the given capability (e.g. 'enrollment.manage'). */
function admin_can(string $role, string $capability): bool
{
    return in_array($capability, admin_capabilities($role), true);
}

/** Detailed responsibility bullets for a role ([] for unknown roles). */
function admin_role_duties(string $role): array
{
    return ADMIN_ROLE_DUTIES[$role] ?? [];
}

/** Welcome-subtitle tagline for a role (generic fallback for unknown roles). */
function admin_role_tagline(string $role): string
{
    return ADMIN_ROLE_TAGLINES[$role] ?? 'Signed in to the admin panel.';
}

/** Clears every admin_* session key (leaves any student login untouched). */
function admin_clear_session(): void
{
    foreach (ADMIN_SESSION_KEYS as $key) {
        unset($_SESSION[$key]);
    }
}

/**
 * Per-request admin guard for pages in admin/: call after
 * session_start() and after dbconn.php is loaded; exits via redirect
 * when there is no valid admin session.
 *
 * Revalidates against tbl_admin on every call: the account must still
 * exist and be active, and its session_version must match the one
 * stored at login — suspending an account or bumping its version
 * therefore drops its live sessions immediately. The session role is
 * refreshed from the DB so role changes take effect without re-login.
 * If the DB cannot be reached the request is allowed (session still
 * checked) and the failure logged, matching the student lobby's
 * degrade-to-session behaviour.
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
