<?php
function db(): PDO {
    static $pdo;
    if ($pdo instanceof PDO) return $pdo;
    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        // Máy local nối vào MySQL trong Docker bật DB_EMULATE_PREPARES (config.local.php) cho đỡ chậm; server thật không khai báo nên giữ nguyên.
        PDO::ATTR_EMULATE_PREPARES => defined('DB_EMULATE_PREPARES') && DB_EMULATE_PREPARES,
    ]);
    // Toàn app dùng giờ Việt Nam (UTC+7): NOW() và DEFAULT CURRENT_TIMESTAMP đều ra giờ VN, không phụ thuộc múi giờ máy chủ MySQL.
    $pdo->exec("SET time_zone = '+07:00'");
    return $pdo;
}
