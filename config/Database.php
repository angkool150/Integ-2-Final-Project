<?php

declare(strict_types=1);

/**
 * Database Singleton Pattern.
 * Ensures a single shared PDO connection across the entire application lifecycle.
 */
final class Database
{
    private static ?Database $instance = null;
    private PDO $connection;

    private function __construct()
    {
        $host = getenv('ABISO_DB_HOST') ?: '127.0.0.1';
        $port = getenv('ABISO_DB_PORT') ?: '3306';
        $name = getenv('ABISO_DB_NAME') ?: 'abiso_db';
        $user = getenv('ABISO_DB_USER') ?: 'root';
        $pass = getenv('ABISO_DB_PASS') !== false ? (string) getenv('ABISO_DB_PASS') : '';

        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $name);

        $this->connection = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    private function __clone() {}

    public function __wakeup(): void
    {
        throw new RuntimeException('Cannot unserialize Database singleton.');
    }

    public static function getInstance(): Database
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function getConnection(): PDO
    {
        return $this->connection;
    }
}
