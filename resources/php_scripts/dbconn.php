<?php

declare(strict_types=1);

/**
 * Returns a shared PDO connection to the school portal database.
 *
 * Connection settings can be overridden with the DB_HOST, DB_PORT,
 * DB_NAME, DB_USER and DB_PASS environment variables; the defaults match
 * a stock XAMPP install. Nothing is echoed, so this file is safe to
 * include from any page. A PDOException is thrown if the database
 * cannot be reached.
 */
function db_connect(): PDO
{
    static $pdo = null;

    // Reuse a single connection for the whole request.
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    // Connection settings (defaults suit stock XAMPP; override via environment variables).
    $host = getenv('DB_HOST') ?: 'localhost';
    $port = getenv('DB_PORT') ?: '3306';
    $dbname = getenv('DB_NAME') ?: 'inquiriesschoolportaldb';
    $username = getenv('DB_USER') ?: 'root';
    $password = getenv('DB_PASS');
    if ($password === false) {
        $password = '';
    }

    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $dbname);

    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}
