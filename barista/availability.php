<?php
require_once __DIR__ . '/../includes/db.php';

if (!isset($_SESSION['user_id']) or !in_array($_SESSION['role'] ?? '', ['barista', 'admin'], true)) {
    header("Location: " . BASE_PATH . "/barista/login.php");
    exit;
}

$flashSuccess = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_stock') {
    $productId = (int)($_POST['product_id'] ?? 0);
    $newState = (int)($_POST['new_state'] ?? 1) === 1 ? 1 : 0;

    if ($productId > 0) {
        $stmt = $pdo->prepare("UPDATE products SET is_available = ? WHERE product_id = ?");
        $stmt->execute([$newState, $productId]);
        $flashSuccess = $newState === 1 ? 'Product marked as In Stock.' : 'Product marked as Sold Out.';
    }
}

$search = trim($_GET['q'] ?? '');
if ($search !== '') {
    $stmt = $pdo->prepare("SELECT * FROM products WHERE name LIKE ? OR category LIKE ? ORDER BY category, name");
    $like = "%{$search}%";
    $stmt->execute([$like, $like]);
    $products = $stmt->fetchAll();
} else {
    $products = $pdo->query("SELECT * FROM products ORDER BY category, name")->fetchAll();
}

$wideLayout = true;
$pageTitle = 'Product Availability · Richiamo Coffee UNIMAS';
require_once __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="<?= $basePath ?>/assets/css/barista.css">

<div class="barista-layout">
  <aside class="barista-sidebar">
    <div class="sidebar-label">Coffee Bar</div>
    <div class="sidebar-outlet">UNIMAS Campus Outlet</div>

    <nav class="sidebar-nav">
      <a href="<?= $basePath ?>/barista/dashboard.php" class="sidebar-link">
        <span>Dashboard</span>
      </a>
      <a href="<?= $basePath ?>/barista/dashboard.php#live-queue" class="sidebar-link">
        <span>Live order queue</span>
      </a>
      <a href="<?= $basePath ?>/barista/availability.php" class="sidebar-link active">
        <span>Availability</span>
      </a>
    </nav>

    <div class="outlet-status-box">
      <div class="outlet-status-title"><span class="status-dot"></span> Outlet is open</div>
      <p>Order faster.<br>Customise better.<br>Pick up easier.</p>
    </div>

    <a href="<?= $basePath ?>/barista/logout.php" class="btn btn-outline btn-block" style="font-size:0.82rem;">
      Leave barista workspace
    </a>
  </aside>

  <section>
    <div class="page-header-row">
      <div>
        <div class="page-kicker">Barista / Operations</div>
        <h1 class="page-title">Availability</h1>
        <div class="page-meta"><?= date('l, j F Y') ?> · Richiamo Coffee UNIMAS</div>
      </div>
      <a href="<?= $basePath ?>/customer/menu.php" class="btn btn-outline" target="_blank">Preview Customer Menu ↗</a>
    </div>

    <?php if ($flashSuccess): ?>
      <div class="alert-msg alert-success"><?= e($flashSuccess) ?></div>
    <?php endif; ?>

    <div class="panel-card">
      <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
        <div>
          <h2 style="font-size:1.1rem; font-weight:800; color:var(--espresso);">Product availability</h2>
          <div style="font-size:0.8rem; color:var(--text-muted);"><?= count($products) ?> products · Changes appear immediately in the customer menu.</div>
        </div>

        <form method="GET" class="queue-filters">
          <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search products...">
          <button type="submit" class="btn btn-dark" style="padding:8px 14px; font-size:0.84rem;">Search</button>
          <?php if ($search !== ''): ?>
            <a href="<?= $basePath ?>/barista/availability.php" class="btn btn-outline" style="padding:8px 12px; font-size:0.84rem;">Clear</a>
          <?php endif; ?>
        </form>
      </div>

      <div style="overflow-x:auto;">
        <table class="avail-table">
          <thead>
            <tr>
              <th>Product</th>
              <th>Category</th>
              <th>Price</th>
              <th>Availability</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($products)): ?>
              <tr>
                <td colspan="4" style="text-align:center; color:var(--text-muted); padding:24px;">No matching products found.</td>
              </tr>
            <?php else: ?>
              <?php foreach ($products as $prod):
                $inStock = (int)$prod['is_available'] === 1;
              ?>
                <tr>
                  <td>
                    <div style="font-weight:700; color:var(--espresso);"><?= e($prod['name']) ?></div>
                    <div style="font-size:0.78rem; color:var(--text-muted);"><?= e($prod['description'] ?? '') ?></div>
                  </td>
                  <td><span class="badge-pill"><?= e($prod['category']) ?></span></td>
                  <td style="font-weight:700;">RM <?= number_format((float)$prod['price'], 2) ?></td>
                  <td>
                    <form method="POST" style="margin:0;">
                      <input type="hidden" name="action" value="toggle_stock">
                      <input type="hidden" name="product_id" value="<?= (int)$prod['product_id'] ?>">
                      <input type="hidden" name="new_state" value="<?= $inStock ? 0 : 1 ?>">
                      <button type="submit" class="stock-btn <?= $inStock ? 'stock-in' : 'stock-out' ?>">
                        <?= $inStock ? '● In stock' : '✕ Sold out' ?>
                      </button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </section>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>