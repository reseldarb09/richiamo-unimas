<?php
require_once __DIR__ . '/../includes/db.php';   // starts the session and defines BASE_PATH
$_SESSION = [];
session_destroy();
header("Location: " . BASE_PATH . "/barista/login.php");
exit;