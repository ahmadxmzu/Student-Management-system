<?php
declare(strict_types=1);

require_once __DIR__ . '/environment.php';

/**
 * Central PDO connection for the Student Management System.
 * Update these values if your local XAMPP MySQL credentials differ.
 */
define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_NAME', getenv('DB_NAME') ?: 'uthm_academic_analytics');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');

function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ];
    $sslCa = getenv('DB_SSL_CA');
    if (is_string($sslCa) && $sslCa !== '') {
        if (!defined('PDO::MYSQL_ATTR_SSL_CA') || !defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
            throw new RuntimeException('This PHP PDO MySQL build does not support the configured database TLS options.');
        }
        $options[constant('PDO::MYSQL_ATTR_SSL_CA')] = $sslCa;
        $options[constant('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')] = true;
    }

    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);

    return $pdo;
}
