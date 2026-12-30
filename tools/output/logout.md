
Signs the admin out: clears only the admin_ keys set by
adminlogin.php and returns to the admin login. Unlike ..logout.php
(which destroys the shared session), this leaves any student login
in the same browser untouched.

