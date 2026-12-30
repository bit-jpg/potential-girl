Returns a shared PDO connection to the school portal database.

Connection settings can be overridden with the DB_HOST, DB_PORT,
DB_NAME, DB_USER and DB_PASS environment variables; the defaults match
a stock XAMPP install. Nothing is echoed, so this file is safe to
include from any page. A PDOException is thrown if the database
cannot be reached.

