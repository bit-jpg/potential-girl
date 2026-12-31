<?php

declare(strict_types=1);

/**
 * Shared PDO connection, reused for the whole request (static).
 * Env overrides DB_HOST/DB_PORT/DB_NAME/DB_USER/DB_PASS; defaults
 * suit stock XAMPP. Echoes nothing, safe to include anywhere.
 * Throws PDOException if unreachable; native prepares, exceptions
 * on error, assoc fetch by default. Callers that must survive a DB
 * outage catch PDOException and fall back to session state.
 */
function db_connect(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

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
