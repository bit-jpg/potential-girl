## Terms
|File/Folder Name| Description or Description |
|----------------|----------------------------|
|`index.php`| Main lobby/home page after login; guests are redirected to `LoginPage.html`|
|`logout.php`| Clears the login session and redirects to `LoginPage.html`|
|`faq.php`| FAQ / Helper page (programs, admission requirements, scholarships & discounts, contact info from the school flyer + draft FAQ); viewable by pending and enrolled students|
|`admin/login.php`| Admin login (minimal design); authenticates against `tbl_admin`, redirects to `admin/index.php`|
|`admin/index.php`| Admin landing page; requires an admin session, otherwise redirects to `admin/login.php`|
|`admin/users.php`| User accounts (super_admin only); lists admin employees by role, creates accounts (faculty accounts also record handled level SHS/College/both, section count, assigned sections, and subjects handled: same subject in all sections or a different subject per section), suspends/reactivates|
|`admin/enrollments.php`| Enrollment & records (registrar only); promotes pending applicants, encodes/finalizes/cancels/transfers enrollments with reason, publishes class rosters|
|`admin/logout.php`| Clears the admin session and redirects to `admin/login.php`|
|`css/`| contains reusable css stylesheets |
|`images/`| contains static images |
|`js/`| contains JavaScript code |
