
Step-by-step registration wizard (this file renders the form AND
handles every submission).

Step 1 - Student information  (tbl_students: id_no, fname, mname, lname, suffix)
Step 2 - Contact details      (tbl_students: birth_date, contact_no, email)
Step 3 - Account              (tbl_student_accounts: username, password)
Step 4 - Review and confirm   (both rows inserted in one transaction)

How it flows:
- GET renders the current step from session state.
- POST (action = next  back  clear  confirm) validates that step,
stores the values in $_SESSION['reg_data'], then moves on.
- Confirm writes to the database and redirects (PostRedirectGet)
to a one-time success message, so refreshing never resubmits.

Notes for maintainers:
- Form field names intentionally match the database column names.
- Progress lives in the session; the password is only ever stored
as a hash, never in plain text.
- Every POST must carry the session CSRF token (see "Wizard state").

