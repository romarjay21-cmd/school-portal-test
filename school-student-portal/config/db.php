<?php
/**
 * Database connection singleton.
 * Returns a PDO instance configured for the XAMPP MySQL server.
 */

function get_db(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $host     = 'localhost';
        $dbname   = 'school_portal';
        $user     = 'root';
        $password = '';
        $charset  = 'utf8mb4';

        $dsn = "mysql:host={$host};dbname={$dbname};charset={$charset}";

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        $pdo = new PDO($dsn, $user, $password, $options);
    }

    return $pdo;
}
