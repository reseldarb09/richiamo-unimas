<?php
// Logout – clears the session completely and returns to the home page.
require_once __DIR__ . '/../includes/auth.php';

$_SESSION = [];                                   // remove all session data

if (ini_get('session.use_cookies')) {             // delete the session cookie
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}

session_destroy();

session_start();                                  // fresh session just for the message
flash('success', 'You have been logged out.');
redirect(BASE_PATH . '/customer/login.php');