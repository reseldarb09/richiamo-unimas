<?php
require_once __DIR__ . '/db.php';
$basePath = '/richiamo-unimas';
$role = $_SESSION['role'] ?? 'guest';
$isDashboard = in_array($role, ['barista', 'admin'], true) && !empty($wideLayout);
$cartCount = isset($_SESSION['cart']) ? array_sum(array_column($_SESSION['cart'], 'qty')) : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle ?? 'Richiamo Coffee UNIMAS') ?></title>
  <link rel="stylesheet" href="<?= $basePath ?>/assets/css/style.css">
</head>
<body>
<div class="app-shell <?= $isDashboard ? 'dashboard-wide' : '' ?>">
  <header class="top-bar">
    <div>
      <div class="brand-title">RICHIAMO COFFEE</div>
      <div class="brand-sub">UNIMAS Campus Pickup</div>
    </div>
    <div style="display:flex; gap:8px; align-items:center;">
      <?php if ($role === 'guest'): ?>
        <a href="<?= $basePath ?>/customer/login.php" class="btn btn-outline" style="padding:6px 12px; font-size:0.8rem;">Login</a>
      <?php else: ?>
        <span class="badge-pill"><?= e(ucfirst($role)) ?></span>
        <a href="<?= $basePath ?>/<?= in_array($role, ['barista', 'admin'], true) ? 'barista' : 'customer' ?>/logout.php" class="btn btn-outline" style="padding:6px 10px; font-size:0.8rem;">Logout</a>
      <?php endif; ?>
    </div>
  </header>
  <main class="main-content">