# Login and Registration Stuff

# TODO:
| Name |Desc| Importance | Completed |
|------|----|-----------|-----------|
| Split HTML & PHP | Split PHP and HTML files to improve file organization. | LOW | OPTIONAL |
|XAMPP display issue| XAMPP will list its `htdocs/`directory instead of displaying a html file. |MEDIUM|YES|
| Create Deployment Script | Script wil be used to quickly setup a server| OPTIONAL | NOPE |
| MySQL  | Setup MySQL and try to integrate it | HIGH | NOPE |

# Setting up stuff
- This is a very barebones ENV setup
- Do not complain, ok?

## Warning:
1. You don't need to open PowerShell or Command Prompt with **administrator privileges**.
2. If you accidentaly deleted a file, do not panic this is where `git` comes in.
    - Simply use `git pull` and it will download deleted files back on your computer.
        - Note that if you modified that file, well idk goog luck.
3. Ask if you don't understand stuff.

## Actual Steps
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
|`index.html`| On page load, redirects to `LoginPage.php`|
|`login.html`| desc not done |
|`LoginPage.html`| desc not done |
|`register.php`| desc not done |
|`RegistrationPage.html`| desc not done |
|`css/`| contains reusable css stylesheets |
|`images/`| contains static images |
|`js/`| contains JavaScript code |
|`data/`| unknown |