<?php
$pageTitle = 'Home – Richiamo Coffee UNIMAS';
$activeNav = 'home';
require_once __DIR__ . '/includes/header.php';

function resolveProductImage(array $product, string $basePath): string {
    $explicitMap = [
        'caffè latte'      => 'assets/img/Caffe_Latte.jpg',
        'caffe latte'      => 'assets/img/Caffe_Latte.jpg',
        'americano'        => 'assets/img/Americano.jpg',
        'butter croissant' => 'assets/img/Butter_croissant.jpg',
        'chicken sandwich' => 'assets/img/chicken_sandwich.jpg',
        'chocolate'        => 'assets/img/chocolate.jpg',
        'matcha latte'     => 'assets/img/matcha_latte.jpg',
    ];

    $nameKey = mb_strtolower(trim($product['name'] ?? ''), 'UTF-8');

    if (isset($explicitMap[$nameKey])) {
        $rel = $explicitMap[$nameKey];
        if (is_file(__DIR__ . '/' . $rel)) {
            return $basePath . '/' . $rel;
        }
    }

    if (!empty($product['image_url']) && strpos($product['image_url'], 'placeholder.png') === false) {
        $raw = preg_replace('#^/?richiamo-unimas/#', '', ltrim($product['image_url'], '/'));
        if (is_file(__DIR__ . '/' . $raw)) {
            return $basePath . '/' . $raw;
        }
    }

    $ascii = strtr($nameKey, [
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a',
        'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
        'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
        'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
        'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u',
        'ñ' => 'n', 'ç' => 'c',
    ]);
    $slug = preg_replace('/[^a-z0-9]+/', '_', $ascii);

    $bases = array_unique(array_filter([
        $slug,
        ucfirst($slug),
        str_replace('_', '', $slug),
    ]));

    foreach (['assets/img', 'assets/images', 'assets'] as $folder) {
        foreach ($bases as $base) {
            foreach (['jpg', 'jpeg', 'png', 'webp', 'JPG', 'JPEG', 'PNG', 'WEBP'] as $ext) {
                $rel = "{$folder}/{$base}.{$ext}";
                if (is_file(__DIR__ . '/' . $rel)) {
                    return $basePath . '/' . $rel;
                }
            }
        }
    }

    return '';
}

$category = $_GET['cat'] ?? 'All';
$search   = trim($_GET['q'] ?? '');

$sql = "SELECT * FROM products WHERE 1=1";
$params = [];

if ($category !== 'All') {
    $sql .= " AND category = ?";
    $params[] = $category;
}
if ($search !== '') {
    $sql .= " AND (name LIKE ? OR description LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}
$sql .= " ORDER BY is_available DESC, product_id ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

$categories = ['All', 'Coffee', 'Non-Coffee', 'Food', 'Offers'];
?>

<style>
  .thumb-fallback {
    width: 100%;
    height: 120px;
    background: #f6ebd8;
    color: #2c1a12;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 800;
    font-size: 1.15rem;
    margin-bottom: 8px;
  }
</style>

<div style="margin-bottom:12px;">
  <span class="badge-pill">UNIMAS Outlet &bull; Pickup in 15–20 mins</span>
</div>

<section class="hero-card">
  <h1>Your coffee break, sorted.</h1>
  <p>Order ahead between lectures and skip the counter queue at Richiamo UNIMAS.</p>
  <a href="<?= $basePath ?>/customer/menu.php" class="btn btn-primary">Explore Full Menu</a>
</section>

<form method="GET" action="index.php" class="search-box">
  <input type="text" name="q" placeholder="Search drinks or food..." value="<?= e($search) ?>">
  <button type="submit" class="btn btn-dark">Search</button>
</form>

<div class="category-row">
  <?php foreach ($categories as $cat): ?>
    <a href="index.php?cat=<?= urlencode($cat) ?>"
       class="cat-chip <?= $category === $cat ? 'active' : '' ?>">
      <?= e($cat) ?>
    </a>
  <?php endforeach; ?>
</div>

<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
  <h2 style="font-size:1.05rem;">Campus Favourites</h2>
  <a href="<?= $basePath ?>/customer/menu.php" style="font-size:0.82rem; color:var(--roast); font-weight:600;">View all</a>
</div>

<div class="product-grid">
  <?php if (empty($products)): ?>
    <p style="color:var(--text-muted); grid-column:1/-1;">No menu items matched your search.</p>
  <?php else: ?>
    <?php foreach ($products as $item): ?>
      <?php $imgSrc = resolveProductImage($item, $basePath); ?>
      <div class="product-card">
        <div>
          <?php if ($imgSrc !== ''): ?>
            <img src="<?= e($imgSrc) ?>" alt="<?= e($item['name']) ?>"
                 onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
            <div class="thumb-fallback" style="display:none;">Richiamo</div>
          <?php else: ?>
            <div class="thumb-fallback">Richiamo</div>
          <?php endif; ?>
          <div class="product-tag"><?= e($item['category']) ?></div>
          <div class="product-name"><?= e($item['name']) ?></div>
        </div>
        <div>
          <div class="product-price">RM <?= number_format((float)$item['price'], 2) ?></div>
          <?php if ((int)$item['is_available'] === 1): ?>
            <a href="<?= $basePath ?>/customer/menu.php?item=<?= (int)$item['product_id'] ?>"
               class="btn btn-dark btn-block" style="padding:8px; font-size:0.82rem;">
              Customise &amp; Add
            </a>
          <?php else: ?>
            <div class="sold-out-badge">Sold Out</div>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>