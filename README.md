# Login and Registration Stuff
[Documentation](documentation/0.introduction.md)

## Naming Conventions
- use lowercase when naming folders
- instead of spaces, use underscores or dashes
## Setting up stuff
- This is a very barebones Environment setup
- Do not complain, ok?

## How tos
How to add a value to a table:
- Open XAMPP and press Shell; that opens XAMPP's command prompt.
- Run `php -r "echo password_hash('TemporaryPass', PASSWORD_DEFAULT) . PHP_EOL;"` Replace 'TemporaryPass' with your desired one; don't paste it because it'll run it automatically; the outcome will be a 60 character long line that starts with "$2y$".
- Open PhpMyAdmin, select your database, and click the table you want to add a value to.
- Click the Insert tab in the top menu.
- Leave auto increment ids blank so MySQL fills them automatically.
- Type in the details and paste the password hash into the password column; leave the function dropdown blank or not, and find out the hard way.
- Click Go at the bottom, and now you're done.
- Alternatively, you can use SQL to insert if you prefer that, you damn masochist.
- Press your database or the table and press the SQL tab on top
- Run (this is an example replace the table name, column names, and placeholder values with your own): 
```sql
  INSERT INTO `users` (`username`, `email`, `password_hash`, `role`)
  VALUES ('admin_user', 'admin@example.com', '\(2y\)password_hash_here', 'super_admin');
```

### Warning:
1. You don't need to open PowerShell or Command Prompt with **administrator privileges**.
2. If you accidentaly deleted a file, do not panic this is where `git` comes in.
    - Simply use `git pull` and it will download deleted files back on your computer.
        - Note that if you modified that file, well idk goog luck.
3. Ask if you don't understand stuff.

### Actual Steps
1. Go to XAMPP's htdocs folder:
    ```
    cd C:\xampp\htdocs
    ```
    > Folder Location may vary depending on how you installed XAMPP!
2. Clone this repository:
    ```cmd
    git clone https://github.com/bit-jpg/potential-girl.git StudentLogin
    ```
    > If you used `dir` you should see a folder named **StudentLogin**.
3. Go to StudentLogin Folder:
    ```
    cd StudentLogin
    ```
4. Assuming you have VSCode:
    ```cmd
    code .
    ```
    > This will open VSCode under the current working directory/folder.

5. If you want to test, start XAMPP.
    - Go to localhost/StudentLogin [or simple click this](http://localhost/StudentLogin).
    > Please make sure that XAMPP is instaled correctly!

## Terms
|File/Folder Name| Description or Description |
|----------------|----------------------------|
|`index.php`| Main lobby/home page after login; guests are redirected to `LoginPage.html`|
|`logout.php`| Clears the login session and redirects to `LoginPage.html`|
|`faq.php`| FAQ / Helper page (programs, admission requirements, scholarships & discounts, contact info from the school flyer + draft FAQ); viewable by pending and enrolled students|
|`login.html`| desc not done |
|`LoginPage.html`| desc not done |
|`register.php`| desc not done |
|`admin/login.php`| Admin login (minimal design); authenticates against `tbl_admin`, redirects to `admin/index.php`|
|`admin/index.php`| Admin landing page; requires an admin session, otherwise redirects to `admin/login.php`|
|`admin/users.php`| User accounts (super_admin only); lists admin employees by role, creates accounts (faculty accounts also record handled level SHS/College/both, section count, assigned sections, and subjects handled: same subject in all sections or a different subject per section), suspends/reactivates|
|`admin/enrollments.php`| Enrollment & records (registrar only); promotes pending applicants, encodes/finalizes/cancels/transfers enrollments with reason, publishes class rosters|
|`admin/logout.php`| Clears the admin session and redirects to `admin/login.php`|
|`RegistrationPage.html`| desc not done |
|`css/`| contains reusable css stylesheets |
|`images/`| contains static images |
|`js/`| contains JavaScript code |
|`data/`| unknown |
