
Admin login (adminlogin.php) — deliberately minimal, unlike the
student login (slideshow, animations, Font Awesome).

Authenticates against tbl_admin (see Databasesinquiriesschoolportaldb.sql):
username  email   login identifier (either is accepted)
password_hash      password_verify() against the typed password
role               super_admin | registrar | faculty | staff |
accounting (stored in session; grants are mapped
in resourcesphp_scriptsadmin_roles.php)
status             only "active" accounts may sign in; suspending
an account (status='inactive') or bumping its
session_version drops live sessions — enforced
per-request by admin_guard() (admin_roles.php)
last_login         stamped on every successful sign-in

The dump seeds no admin rows, so create the first account by hand, e.g.:
php -r "echo password_hash('change-me', PASSWORD_DEFAULT);"
INSERT INTO tbl_admin (lname, fname, contact_no, email, username,
password_hash, role, status)
VALUES ('Doe', 'Admin', '09171234567', 'admin@school.edu', 'admin',
'<hash from above>', 'super_admin', 'active');

On success the admin is stored under admin_ session keys (separate from
the student keys in login.php  index.php) and sent to index.php here.
Field names: adminUsername  adminPassword.

