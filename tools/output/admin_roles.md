
Admin roles and permissions — the single source of truth.

Roles (tbl_admin.role enum): super_admin, registrar, faculty, staff,
accounting. The matrix below is the agreed moduleaccess table;
"label" is that table's wording shown in the UI, "capabilities" are
the machine-checkable grants behind it. ADMIN_ROLE_DUTIES holds the
detailed responsibilities behind each role (shown on the dashboard).
The original umbrella capabilities (e.g. enrollment.manage) are kept
alongside the granular ones so existing checks keep working.

Future admin pages must gate on capabilities, e.g.:
require_once __DIR__ . '....resourcesphp_scriptsadmin_roles.php';
if (!admin_can((string) ($_SESSION['admin_role'] ?? ''), 'enrollment.manage')) {
http_response_code(403);
exit('You do not have access to this page.');
}

Scope (campus + department) — NOT YET STORED: the detailed spec binds
every admin to a campus and a leveldepartment ('shs' or 'college';
registrarfacultystaffaccounting audit and record access are
filtered to that scope, faculty rows additionally to their own
assignments, super_admin unscoped). tbl_admin has no scope columns
and there are no campusdepartment tables yet, so scope enforcement
starts when those tables exist; the scoped capabilities below
(audit_logs.view_own_, term_grades.assigned_classes) already keep
the distinction instead of granting blanket access.

Hard guardrails for every module built on these roles:
- Append-only audit log (actor, role, campus, tablerecord, action,
oldnew values as JSON, required reason for overrides); no UPDATE
or DELETE routes on it, even for super_admin.
- No hard deletes on academicpayment history: status flags
(dropped, voided, cancelled, archived) instead, money as
DECIMAL(12,2), corrections as new reversaladjustment rows.
- Overrides go through an approval queue (pendingapproved
rejected), never silent edits; approving writes the change in a
transaction plus an audit entry.
- No self-demotion and never deletedeactivate the last active
super_admin (enforce in the future user-management pages).

Session invalidation: tbl_admin.status='inactive' is the spec's
is_active=0; bumping session_version (with status) forces the
account's active sessions out on their next request via
admin_guard() below. login.php stores the version in the session.

Unknown roles get no capabilities (least privilege) so a mistyped or
legacy role value can never accidentally widen access.

Access matrix: module => role => label + capabilities.
A missing role entry means "None" (no capabilities).
'approvals' and 'reports' have no matrix row: they are oversight
functions spanning modules, checkable via admin_can() only.

Detailed responsibilities per role (condensed from the in-depth role
spec), shown on the admin dashboard. Unknown roles have none.

Per-request admin guard for pages in admin: call after
session_start() and after dbconn.php is loaded; exits via redirect
when there is no valid admin session.

Revalidates against tbl_admin on every call: the account must still
exist and be active, and its session_version must match the one
stored at login — suspending an account or bumping its version
therefore drops its live sessions immediately. The session role is
refreshed from the DB so role changes take effect without re-login.
If the DB cannot be reached the request is allowed (session still
checked) and the failure logged, matching the student lobby's
degrade-to-session behaviour.

