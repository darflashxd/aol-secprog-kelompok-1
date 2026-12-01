<?php


require_once __DIR__ . '/app.php';

$dbHost = getenv('DB_HOST') ?: '127.0.0.1';
$dbPort = getenv('DB_PORT') ?: '3306';
$dbName = getenv('DB_NAME') ?: 'aol_secprog';

$dbUser = getenv('DB_USER');
$dbPass = getenv('DB_PASS');
$dbUser = $dbUser === false ? null : $dbUser;
$dbPass = $dbPass === false ? null : $dbPass;

$dsn = "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4";


$dsnOverride = getenv('DB_DSN');
if (APP_ENV !== 'production' && is_string($dsnOverride) && $dsnOverride !== '') {
    $dsn = $dsnOverride;
}
if (str_starts_with($dsn, 'mysql:')
    && (!$dbUser || strcasecmp($dbUser, 'root') === 0 || !$dbPass || (APP_ENV === 'production' && strlen($dbPass) < 16))) {
    app_fail('Konfigurasi database belum siap.', 503);
}

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
    PDO::ATTR_PERSISTENT         => false,
    PDO::ATTR_STRINGIFY_FETCHES  => false,
];

if (str_starts_with($dsn, 'mysql:')) {
    if (defined('PDO::MYSQL_ATTR_MULTI_STATEMENTS')) {
        $options[PDO::MYSQL_ATTR_MULTI_STATEMENTS] = false;
    }
    if (defined('PDO::MYSQL_ATTR_LOCAL_INFILE')) {
        $options[PDO::MYSQL_ATTR_LOCAL_INFILE] = false;
    }
}

try {
    $pdo = new PDO($dsn, $dbUser, $dbPass, $options);
    if (APP_ENV === 'production' && !$pdo->query('SELECT 1 FROM app_migrations WHERE version = 3')->fetchColumn()) {
        app_fail('Migrasi database belum siap.', 503);
    }
} catch (PDOException $e) {
    if (PHP_SAPI === 'cli') {
        throw $e;
    }
    app_fail('Layanan sedang tidak tersedia. Silakan coba lagi nanti.', 503, $e);
}
