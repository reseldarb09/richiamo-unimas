</main>

  <?php if (empty($wideLayout)): ?>
  <?php
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $navCartCount = 0;
    if (!empty($_SESSION['cart']) && is_array($_SESSION['cart'])) {
        foreach ($_SESSION['cart'] as $cartItem) {
            $navCartCount += max(1, (int) ($cartItem['quantity'] ?? 1));
        }
    } elseif (isset($cartCount)) {
        $navCartCount = (int) $cartCount;
    } elseif (isset($_SESSION['cart_count'])) {
        $navCartCount = (int) $_SESSION['cart_count'];
    }
    $_SESSION['cart_count'] = $navCartCount;
  ?>
  <nav class="bottom-nav">
    <a href="<?= $basePath ?>/index.php" class="<?= ($activeNav ?? '') === 'home' ? 'active' : '' ?>">Home</a>
    <a href="<?= $basePath ?>/customer/menu.php" class="<?= ($activeNav ?? '') === 'menu' ? 'active' : '' ?>">Menu</a>
    <a href="<?= $basePath ?>/customer/cart.php" id="navCartLink" class="<?= ($activeNav ?? '') === 'cart' ? 'active' : '' ?>">
      Cart (<?= (int)$navCartCount ?>)
    </a>
    <a href="<?= $basePath ?>/customer/orders.php" class="<?= ($activeNav ?? '') === 'orders' ? 'active' : '' ?>">Orders</a>
    <a href="<?= $basePath ?>/customer/profile.php" class="<?= ($activeNav ?? '') === 'profile' ? 'active' : '' ?>">Profile</a>
  </nav>
  <?php endif; ?>
</div>
<script src="<?= $basePath ?>/assets/js/app.js"></script>
</body>
</html>
