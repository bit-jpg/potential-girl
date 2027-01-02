# Setting Up
> TODO: Fix grammar and other stuff

This document will walk you through on how to setup things

## A little Warning
- Do not open Powershell or Command Prompt with **administrator privileges**.

## Cloning this repository
Right, so lets clone this repository. You will need to use Powershell or CMD for this
1. Navigate to XAMPP's htdocs folder:
    ```cmd
    C\:> cd C:\xampp\htdocs
    ```
2. Clone this repository. 
    ```cmd
    git clone https://github.com/bit-jpg/potential-girl.git
    ```
    - This will create a folder under htdocs named potential-girl
3. Confirm if a new folder appears:
    ```cmd
    C:\xampp\htdocs> dir
    ```
    - Running dir will list all files and folders
    - look for a folder named `potential-girl` before proceeding
4. and... You are done!
    - If you want, you can launch VScode right now and start editing files
        ```cmd
        code .
        ```
        - This command will open VScode under the current folder.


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