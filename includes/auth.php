<?php

// Shared login/registration helpers
// Include on any page that handles logins, forms or role redirects:
//   require_once __DIR__ . '/../includes/auth.php';

require_once __DIR__ . '/db.php';

date_default_timezone_set('Asia/Kuala_Lumpur');

// Same base path as header.php. On InfinityFree this becomes '' (site root).
if (!defined('BASE_PATH')) {
    define('BASE_PATH', '/richiamo-unimas');
}

const MAX_LOGIN_ATTEMPTS = 5;   // wrong passwords before the account is locked
const LOCK_MINUTES       = 15;  // how long the lock lasts

// CSRF protection: stops other sites submitting our forms
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_valid(): bool {
    return isset($_POST['csrf'], $_SESSION['csrf'])
        && hash_equals($_SESSION['csrf'], (string)$_POST['csrf']);
}

// Validation rules (same rules are checked again in auth.js) 
// 6–8 characters, at least 1 uppercase, 1 number, 1 special character, no spaces
function isValidPassword(string $pw): bool {
    return preg_match('/^(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z0-9\s])\S{6,8}$/', $pw) === 1;
}

// Letters (upper/lower/mixed) and single spaces only, 2–100 characters
function isValidFullName(string $name): bool {
    return preg_match('/^[A-Za-z]+( [A-Za-z]+)*$/', $name) === 1
        && strlen($name) >= 2 && strlen($name) <= 100;
}

// Malaysian mobile number, e.g. 012-3456789 or 0112345678 (optional field)
function isValidPhone(string $phone): bool {
    return $phone === '' || preg_match('/^01\d-?\d{7,8}$/', $phone) === 1;
}

// Session helpers 
// Called after a successful login or registration
function loginUser(array $user): void {
    session_regenerate_id(true);               // new session ID: blocks session fixation
    $_SESSION['user_id']   = (int)$user['user_id'];
    $_SESSION['role']      = $user['role'];
    $_SESSION['full_name'] = $user['full_name'];
}

// Where each role lands after logging in
function homeForRole(string $role): string {
    switch ($role) {
        case 'admin':   return BASE_PATH . '/admin/dashboard.php';
        case 'barista': return BASE_PATH . '/barista/dashboard.php';
        default:        return BASE_PATH . '/customer/menu.php';
    }
}

// Only allow redirects back to our own customer pages (no open redirects)
function safeNext(?string $next): ?string {
    $allowed = ['cart' => '/customer/cart.php', 'profile' => '/customer/profile.php'];
    return isset($allowed[$next]) ? BASE_PATH . $allowed[$next] : null;
}

function redirect(string $url): void {
    header('Location: ' . $url);
    exit;
}

// One-time messages shown on the next page (e.g. "Account created")
function flash(string $type, string $message): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function showFlash(): string {
    if (empty($_SESSION['flash'])) return '';
    $f = $_SESSION['flash'];
    unset($_SESSION['flash']);
    $class = $f['type'] === 'success' ? 'alert-success' : 'alert-error';
    return '<div class="alert-msg ' . $class . '" role="alert">' . e($f['message']) . '</div>';
}