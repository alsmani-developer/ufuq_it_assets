<?php

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $file = dirname(__DIR__) . '/config/database.php';
    if (!is_file($file)) {
        throw new RuntimeException('Database is not configured.');
    }
    $c = require $file;
    $host = $c['host'] ?? '127.0.0.1';
    $port = $c['port'] ?? '3306';
    $name = $c['name'] ?? '';
    $user = $c['user'] ?? '';
    $pass = $c['pass'] ?? '';
    $charset = $c['charset'] ?? 'utf8mb4';
    $dsn = "mysql:host={$host};port={$port};dbname={$name};charset={$charset}";
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $pdo;
}
