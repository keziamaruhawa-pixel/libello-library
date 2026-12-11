<?php
/**
 * Database Configuration & Connection
 * Di Railway: membaca environment variable (MYSQLHOST, dst).
 * Di lokal (Laragon): membaca .env.php
 */

if (getenv('MYSQLHOST')) {
    // Mode Railway
    define('DB_HOST', getenv('MYSQLHOST'));
    define('DB_PORT', getenv('MYSQLPORT') ?: '3306');
    define('DB_NAME', getenv('MYSQLDATABASE'));
    define('DB_USER', getenv('MYSQLUSER'));
    define('DB_PASS', getenv('MYSQLPASSWORD'));
} else {
    // Mode lokal
    $env_file = __DIR__ . '/.env.php';
    if (!file_exists($env_file)) {
        die("Error: .env.php file not found. Please create it from .env.example");
    }
    require_once $env_file;
    if (!defined('DB_PORT')) define('DB_PORT', '3306');
}

if (!defined('APP_DEBUG')) {
    // Aktifkan sementara (true) untuk melihat pesan error asli, lalu kembalikan ke false
    define('APP_DEBUG', getenv('APP_DEBUG') === '1');
}

// Zona waktu aplikasi = WIB. PHP (date/strtotime) dan MySQL (CURDATE/NOW) harus sama, kalau tidak
// hari telat & denda bisa meleset 1 hari di server UTC (Railway).
date_default_timezone_set('Asia/Jakarta');

if (APP_DEBUG) {
    @ini_set('display_errors', '1');
    @ini_set('display_startup_errors', '1');
    error_reporting(E_ALL & ~E_DEPRECATED);
}

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
    $pdo->exec("SET time_zone = '+07:00'");
} catch (PDOException $e) {
    $debug = APP_DEBUG ? $e->getMessage() : 'Database connection failed';
    die("Error: " . $debug);
}