</main>

  <?php if (empty($wideLayout)): ?>
  <nav class="bottom-nav">
    <a href="<?= $basePath ?>/index.php" class="<?= ($activeNav ?? '') === 'home' ? 'active' : '' ?>">Home</a>
    <a href="<?= $basePath ?>/customer/menu.php" class="<?= ($activeNav ?? '') === 'menu' ? 'active' : '' ?>">Menu</a>
    <a href="<?= $basePath ?>/customer/cart.php" class="<?= ($activeNav ?? '') === 'cart' ? 'active' : '' ?>">
      Cart (<?= (int)$cartCount ?>)
    </a>
    <a href="<?= $basePath ?>/customer/orders.php" class="<?= ($activeNav ?? '') === 'orders' ? 'active' : '' ?>">Orders</a>
    <a href="<?= $basePath ?>/customer/profile.php" class="<?= ($activeNav ?? '') === 'profile' ? 'active' : '' ?>">Profile</a>
  </nav>
  <?php endif; ?>
</div>
<script src="<?= $basePath ?>/assets/js/app.js"></script>
</body>
</html>