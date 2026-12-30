
User accounts (adminusers.php) — super_admin only.

Lists every admin-panel employee (tbl_admin) with name, role,
contact, status, and last login; creates accounts for the other
admin roles (passwords stored via password_hash(), never plain
text); and suspendsreactivates accounts. Suspending flips
status to 'inactive' AND bumps session_version, so the account's
live sessions drop on their next request via admin_guard()
(admin_roles.php).

Guardrails from the roles spec enforced here:
- You cannot suspend your own account.
- The last active super_admin cannot be suspended.
Every createsuspendreactivate is written to the error log for
now; the append-only audit_logs table lands with the audit module.
Campusdepartment scope assignment is not offered yet — tbl_admin
has no scope columns (see admin_roles.php header).

Gated on the user_accounts.manage capability, i.e. super_admin.

