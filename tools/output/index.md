
Admin panel (landing page for every admin role).

Guarded by admin_guard() (admin_roles.php): requires the admin_
session keys set in login.php and revalidates statussession_version
against tbl_admin every request, so suspending an account drops its
live sessions. This is separate from the student lobby
(..index.php), which requires student_id.

Role-aware shell: the sidebar only lists modules the signed-in role
can access (admin_can() in admin_roles.php); modules without pages
yet are shown as disabled "coming soon" placeholders, following the
student dashboard's convention. Widgets use real data only
(tbl_students  tbl_enroll  tbl_admin counts, recent enrollments,
role matrix + duties) and degrade to empty states or "N/A" when the
DB is down, matching the student lobby's fallback. Module pages
added later must gate on admin_can() + admin_guard().

