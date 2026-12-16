<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Auto-switch between Local XAMPP and InfinityFree
$isLocal = in_array($_SERVER['HTTP_HOST'] ?? 'localhost', ['localhost', '127.0.0.1']);

// Web path of the project: '/richiamo-unimas' on XAMPP, '' (site root) on InfinityFree.
// Use BASE_PATH in every link and redirect instead of typing '/richiamo-unimas'.
if (!defined('BASE_PATH')) {
    define('BASE_PATH', $isLocal ? '/richiamo-unimas' : '');
}

if ($isLocal) {
    $host = 'localhost';
    $dbname = 'richiamo_unimas';
    $username = 'root';
    $password = '';
} else {
    // Replace these 4 values with your InfinityFree MySQL details later
    $host = 'sqlXXX.infinityfree.com';
    $dbname = 'if0_XXXXXXX_richiamo';
    $username = 'if0_XXXXXXX';
    $password = 'YOUR_INFINITYFREE_PASSWORD';
}

try {
    $dsn = "mysql:host=$host;dbname=$dbname;charset=utf8mb4";
    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
} catch (PDOException $e) {
    die("Database connection failed. Please try again later.". $e->getMessage());
}

// XSS Output Sanitizer
function e($str) {
    return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
}

// RBAC Guard (call at top of protected pages, e.g., requireRole('admin'))
function requireRole($allowedRoles) {
    $allowed = (array)$allowedRoles;
    if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'] ?? '', $allowed, true)) {
        header("Location: " . BASE_PATH . "/customer/login.php");
        exit;
    }
}
?>