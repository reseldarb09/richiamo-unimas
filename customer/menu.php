<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../includes/db.php';

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

function resolveProductImage(array $product): string {
    $explicitMap = [
        'caffè latte'      => 'assets/img/Caffe_Latte.jpg',
        'caffe latte'      => 'assets/img/Caffe_Latte.jpg',
        'americano'        => 'assets/img/Americano.jpg',
        'butter croissant' => 'assets/img/Butter_croissant.jpg',
        'chicken sandwich' => 'assets/img/chicken_sandwich.jpg',
        'chocolate'        => 'assets/img/chocolate.jpg',
        'matcha latte'     => 'assets/img/matcha_latte.jpg',
    ];

    $projectWebRoot = '/richiamo-unimas';
    $nameKey = mb_strtolower(trim($product['name'] ?? ''), 'UTF-8');

    if (isset($explicitMap[$nameKey])) {
        $rel = $explicitMap[$nameKey];
        if (is_file(__DIR__ . '/../' . $rel)) {
            return $projectWebRoot . '/' . $rel;
        }
    }

    if (!empty($product['image_url']) && strpos($product['image_url'], 'placeholder.png') === false) {
        $raw = ltrim($product['image_url'], '/');
        if (is_file(__DIR__ . '/../' . $raw)) {
            return $projectWebRoot . '/' . $raw;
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
                if (is_file(__DIR__ . '/../' . $rel)) {
                    return $projectWebRoot . '/' . $rel;
                }
            }
        }
    }

    return '';
}

// Handle Add or Edit Customized Product POST request BEFORE header.php outputs HTML
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_customized_product'])) {
    $productId = (int) ($_POST['product_id'] ?? 0);
    $qty       = max(1, (int) ($_POST['quantity'] ?? 1));
    $editKey   = trim($_POST['edit_cart_key'] ?? '');

    $stmt = $pdo->prepare("SELECT product_id, name, price, category, description, is_available FROM products WHERE product_id = ?");
    $stmt->execute([$productId]);
    $product = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($product && (int) $product['is_available'] === 1) {
        $basePrice = (float) $product['price'];
        $notes     = trim($_POST['special_instructions'] ?? '');
        $isFood    = ($product['category'] === 'Food');

        $optionsData = [
            'size'                 => 'Regular',
            'temperature'          => 'Iced',
            'sugar'                => '50%',
            'ice'                  => 'Normal ice',
            'milk'                 => 'Fresh milk',
            'extra_shot'           => false,
            'cream_topping'        => false,
            'special_instructions' => $notes,
        ];

        if ($isFood) {
            $unitPrice = $basePrice;
            $fullNote  = $notes !== '' ? "Note: {$notes}" : 'Standard preparation';
        } else {
            $size      = $_POST['size'] ?? 'Regular';
            $temp      = $_POST['temperature'] ?? 'Iced';
            $sugar     = $_POST['sugar_level'] ?? '50%';
            $ice       = $_POST['ice_level'] ?? 'Normal ice';
            $milk      = $_POST['milk'] ?? 'Fresh milk';
            $extraShot = !empty($_POST['extra_shot']);
            $creamTop  = !empty($_POST['cream_topping']);

            $validSizes = ['Regular', 'Large'];
            $validTemps = ['Hot', 'Iced'];
            $validSugar = ['0%', '25%', '50%', '75%', '100%'];
            $validIce   = ['No ice', 'Less ice', 'Normal ice', 'Extra ice'];
            $validMilk  = ['Fresh milk', 'Oat milk'];

            if (!in_array($size, $validSizes, true))   $size = 'Regular';
            if (!in_array($temp, $validTemps, true))   $temp = 'Iced';
            if (!in_array($sugar, $validSugar, true)) $sugar = '50%';
            if (!in_array($ice, $validIce, true))     $ice = 'Normal ice';
            if (!in_array($milk, $validMilk, true))   $milk = 'Fresh milk';

            $optionsData = [
                'size'                 => $size,
                'temperature'          => $temp,
                'sugar'                => $sugar,
                'ice'                  => $ice,
                'milk'                 => $milk,
                'extra_shot'           => $extraShot,
                'cream_topping'        => $creamTop,
                'special_instructions' => $notes,
            ];

            $unitPrice = $basePrice;
            $addons = [];
            if ($size === 'Large') {
                $unitPrice += 2.00;
            }
            if ($milk === 'Oat milk') {
                $unitPrice += 3.00;
            }
            if ($extraShot) {
                $unitPrice += 3.00;
                $addons[] = 'Extra espresso shot';
            }
            if ($creamTop) {
                $unitPrice += 2.00;
                $addons[] = 'Cream topping';
            }

            $summaryParts = [$size, $temp, "Sugar: {$sugar}", $ice, $milk];
            if (!empty($addons)) {
                $summaryParts[] = 'Add-ons: ' . implode(', ', $addons);
            }
            $customSummary = implode(' • ', $summaryParts);
            $fullNote      = $customSummary . ($notes !== '' ? " | Note: {$notes}" : '');
        }

        // If editing an existing cart line from cart.php, remove the old entry first
        if ($editKey !== '' && isset($_SESSION['cart'][$editKey])) {
            unset($_SESSION['cart'][$editKey]);
        }

        $cartKey = md5($productId . '|' . $fullNote . '|' . number_format($unitPrice, 2));

        if (isset($_SESSION['cart'][$cartKey])) {
            $_SESSION['cart'][$cartKey]['quantity'] += $qty;
        } else {
            $_SESSION['cart'][$cartKey] = [
                'cart_key'   => $cartKey,
                'product_id' => (int) $product['product_id'],
                'name'       => $product['name'],
                'price'      => round($unitPrice, 2),
                'category'   => $product['category'],
                'quantity'   => $qty,
                'note'       => $fullNote,
                'options'    => $optionsData,
            ];
        }
    }

    if ($editKey !== '') {
        header("Location: cart.php");
        exit;
    }

    $redirectCat = urlencode($_GET['cat'] ?? 'All');
    $redirectQ   = urlencode($_GET['q'] ?? '');
    header("Location: menu.php?cat={$redirectCat}&q={$redirectQ}");
    exit;
}

$pageTitle = 'Menu – Richiamo Coffee UNIMAS';
$activeNav = 'menu';
require_once __DIR__ . '/../includes/header.php';

$categories = ['All', 'Coffee', 'Non-Coffee', 'Food', 'Offers'];
$category   = $_GET['cat'] ?? 'All';
if (!in_array($category, $categories, true)) {
    $category = 'All';
}
$search      = trim($_GET['q'] ?? '');
$autoOpenId  = isset($_GET['item']) ? (int) $_GET['item'] : 0;
$editCartKey = trim($_GET['edit_key'] ?? '');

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

// Determine if modal should auto-open (either from cart Edit button or index.php ?item=ID)
$autoOpenProduct = null;
$editCartPayload = null;

if ($editCartKey !== '' && isset($_SESSION['cart'][$editCartKey])) {
    $cartLine = $_SESSION['cart'][$editCartKey];
    $itemStmt = $pdo->prepare("SELECT product_id, name, description, category, price, is_available FROM products WHERE product_id = ?");
    $itemStmt->execute([(int) $cartLine['product_id']]);
    $found = $itemStmt->fetch(PDO::FETCH_ASSOC);

    if ($found && (int) $found['is_available'] === 1) {
        $autoOpenProduct = [
            'product_id'  => (int) $found['product_id'],
            'name'        => $found['name'],
            'description' => $found['description'] ?? '',
            'category'    => $found['category'],
            'price'       => (float) $found['price'],
        ];
        $editCartPayload = [
            'edit_key' => $editCartKey,
            'quantity' => (int) ($cartLine['quantity'] ?? 1),
            'options'  => $cartLine['options'] ?? [
                'size'                 => 'Regular',
                'temperature'          => 'Iced',
                'sugar'                => '50%',
                'ice'                  => 'Normal ice',
                'milk'                 => 'Fresh milk',
                'extra_shot'           => false,
                'cream_topping'        => false,
                'special_instructions' => '',
            ],
        ];
    }
} elseif ($autoOpenId > 0) {
    $itemStmt = $pdo->prepare("SELECT product_id, name, description, category, price, is_available FROM products WHERE product_id = ?");
    $itemStmt->execute([$autoOpenId]);
    $found = $itemStmt->fetch(PDO::FETCH_ASSOC);
    if ($found && (int) $found['is_available'] === 1) {
        $autoOpenProduct = [
            'product_id'  => (int) $found['product_id'],
            'name'        => $found['name'],
            'description' => $found['description'] ?? '',
            'category'    => $found['category'],
            'price'       => (float) $found['price'],
        ];
    }
}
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
  .modal-backdrop {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(36, 19, 6, 0.55);
    z-index: 1000;
    align-items: center;
    justify-content: center;
    padding: 14px;
  }
  .modal-backdrop.open { display: flex; }
  .modal-dialog {
    background: #ffffff;
    border-radius: 16px;
    width: 100%;
    max-width: 440px;
    max-height: 88vh;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    box-shadow: 0 14px 36px rgba(36, 19, 6, 0.28);
  }
  .modal-header {
    padding: 14px 18px;
    border-bottom: 1px solid #e6dfd3;
    display: flex;
    align-items: center;
    justify-content: space-between;
    background: #f6f3ed;
    flex-shrink: 0;
  }
  .modal-title { font-size: 1rem; font-weight: 800; margin: 0; }
  .modal-close {
    background: transparent;
    border: none;
    font-size: 22px;
    line-height: 1;
    cursor: pointer;
    padding: 2px 6px;
  }
  #customiseForm {
    display: flex;
    flex-direction: column;
    flex: 1 1 auto;
    min-height: 0;
    overflow: hidden;
  }
  .modal-body {
    padding: 16px 18px;
    overflow-y: auto;
    -webkit-overflow-scrolling: touch;
    flex: 1 1 auto;
    min-height: 0;
  }
  .modal-prod-head {
    padding-bottom: 12px;
    margin-bottom: 14px;
    border-bottom: 1px solid #eee6d8;
  }
  .modal-prod-name { font-size: 1.15rem; font-weight: 800; margin-bottom: 4px; }
  .modal-prod-desc { font-size: 0.82rem; color: var(--text-muted, #786a5e); margin-bottom: 6px; }
  .modal-from-price { font-size: 0.95rem; font-weight: 800; }

  .option-group { margin-bottom: 14px; }
  .option-label { font-size: 0.85rem; font-weight: 700; margin-bottom: 6px; display: block; }
  .option-hint { font-size: 0.75rem; color: var(--text-muted, #786a5e); margin-top: 4px; }
  .choice-row { display: flex; flex-wrap: wrap; gap: 6px; }
  .choice-btn {
    border: 1px solid #dcd3c4;
    background: #ffffff;
    color: #241306;
    padding: 6px 12px;
    border-radius: 10px;
    font-size: 0.8rem;
    cursor: pointer;
  }
  .choice-btn.selected {
    background: #241306;
    color: #ffffff;
    border-color: #241306;
    font-weight: 700;
  }
  .checkbox-item {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 0.84rem;
    margin-bottom: 8px;
    cursor: pointer;
  }
  .notes-textarea {
    width: 100%;
    min-height: 64px;
    border: 1px solid #dcd3c4;
    border-radius: 10px;
    padding: 8px 10px;
    font-size: 0.82rem;
    font-family: inherit;
    resize: vertical;
  }
  .modal-sticky-footer {
    padding: 12px 18px 16px;
    border-top: 1px solid #e6dfd3;
    background: #ffffff;
    flex-shrink: 0;
  }
  .modal-footer-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 10px;
  }
  .qty-stepper {
    display: inline-flex;
    align-items: center;
    border: 1px solid #dcd3c4;
    border-radius: 10px;
    overflow: hidden;
  }
  .step-btn {
    width: 32px;
    height: 32px;
    border: none;
    background: #f6f3ed;
    font-size: 15px;
    font-weight: 700;
    cursor: pointer;
  }
  .qty-display { min-width: 32px; text-align: center; font-size: 0.88rem; font-weight: 700; }
  .computed-total { font-size: 1rem; font-weight: 800; }
</style>

<div style="margin-bottom:12px;">
  <span class="badge-pill">UNIMAS Outlet &bull; Pickup in 15–20 mins</span>
</div>

<div style="margin-bottom:12px;">
  <h1 style="font-size:1.25rem; margin-bottom:2px;">Full Menu</h1>
  <p style="font-size:0.84rem; color:var(--text-muted);">Tap Customise &amp; Add to build your self-pickup order.</p>
</div>

<form method="GET" action="menu.php" class="search-box">
  <input type="hidden" name="cat" value="<?= e($category) ?>">
  <input type="text" name="q" placeholder="Search drinks or food..." value="<?= e($search) ?>">
  <button type="submit" class="btn btn-dark">Search</button>
</form>

<div class="category-row">
  <?php foreach ($categories as $cat): ?>
    <a href="menu.php?cat=<?= urlencode($cat) ?>&q=<?= urlencode($search) ?>"
       class="cat-chip <?= $category === $cat ? 'active' : '' ?>">
      <?= e($cat) ?>
    </a>
  <?php endforeach; ?>
</div>

<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
  <h2 style="font-size:1.05rem;"><?= $category === 'All' ? 'All Products' : e($category) ?> (<?= count($products) ?>)</h2>
  <?php if ($category !== 'All' || $search !== ''): ?>
    <a href="menu.php" style="font-size:0.82rem; color:var(--roast); font-weight:600;">Reset</a>
  <?php endif; ?>
</div>

<div class="product-grid">
  <?php if (empty($products)): ?>
    <p style="color:var(--text-muted); grid-column:1/-1;">No menu items matched your search.</p>
  <?php else: ?>
    <?php foreach ($products as $item): ?>
      <?php $imgSrc = resolveProductImage($item); ?>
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
            <button
              type="button"
              class="btn btn-dark btn-block"
              style="padding:8px; font-size:0.82rem;"
              onclick='openCustomiseModal(<?= json_encode([
                "product_id"  => (int)$item["product_id"],
                "name"        => $item["name"],
                "description" => $item["description"] ?? "",
                "category"    => $item["category"],
                "price"       => (float)$item["price"]
              ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
            >
              Customise &amp; Add
            </button>
          <?php else: ?>
            <div class="sold-out-badge">Sold Out</div>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</div>

<!-- Customise Product Modal -->
<div id="customiseModal" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
  <div class="modal-dialog">
    <div class="modal-header">
      <h2 id="modalTitle" class="modal-title">Customise product</h2>
      <button type="button" class="modal-close" aria-label="Close" onclick="closeCustomiseModal()">&times;</button>
    </div>

    <form method="POST" action="menu.php?cat=<?= urlencode($category) ?>&q=<?= urlencode($search) ?>" id="customiseForm">
      <input type="hidden" name="add_customized_product" value="1">
      <input type="hidden" name="edit_cart_key" id="editCartKeyInput" value="">
      <input type="hidden" name="product_id" id="modalProductId" value="">
      <input type="hidden" name="size" id="inputSize" value="Regular">
      <input type="hidden" name="temperature" id="inputTemperature" value="Iced">
      <input type="hidden" name="sugar_level" id="inputSugar" value="50%">
      <input type="hidden" name="ice_level" id="inputIce" value="Normal ice">
      <input type="hidden" name="milk" id="inputMilk" value="Fresh milk">
      <input type="hidden" name="quantity" id="inputQuantity" value="1">

      <div class="modal-body">
        <div class="modal-prod-head">
          <div id="modalProdName" class="modal-prod-name"></div>
          <div id="modalProdDesc" class="modal-prod-desc"></div>
          <div id="modalFromPrice" class="modal-from-price"></div>
        </div>

        <div id="drinkOptionsGroup">
          <div class="option-group">
            <span class="option-label">Size</span>
            <div class="choice-row" data-target="inputSize" data-group="size">
              <button type="button" class="choice-btn selected" data-value="Regular">Regular</button>
              <button type="button" class="choice-btn" data-value="Large">Large</button>
            </div>
            <div class="option-hint">Large + RM 2.00</div>
          </div>

          <div class="option-group">
            <span class="option-label">Temperature</span>
            <div class="choice-row" data-target="inputTemperature" data-group="temperature">
              <button type="button" class="choice-btn" data-value="Hot">Hot</button>
              <button type="button" class="choice-btn selected" data-value="Iced">Iced</button>
            </div>
          </div>

          <div class="option-group">
            <span class="option-label">Sugar level</span>
            <div class="choice-row" data-target="inputSugar" data-group="sugar">
              <button type="button" class="choice-btn" data-value="0%">0%</button>
              <button type="button" class="choice-btn" data-value="25%">25%</button>
              <button type="button" class="choice-btn selected" data-value="50%">50%</button>
              <button type="button" class="choice-btn" data-value="75%">75%</button>
              <button type="button" class="choice-btn" data-value="100%">100%</button>
            </div>
          </div>

          <div class="option-group">
            <span class="option-label">Ice level</span>
            <div class="choice-row" data-target="inputIce" data-group="ice">
              <button type="button" class="choice-btn" data-value="No ice">No ice</button>
              <button type="button" class="choice-btn" data-value="Less ice">Less ice</button>
              <button type="button" class="choice-btn selected" data-value="Normal ice">Normal ice</button>
              <button type="button" class="choice-btn" data-value="Extra ice">Extra ice</button>
            </div>
          </div>

          <div class="option-group">
            <span class="option-label">Milk</span>
            <div class="choice-row" data-target="inputMilk" data-group="milk">
              <button type="button" class="choice-btn selected" data-value="Fresh milk">Fresh milk</button>
              <button type="button" class="choice-btn" data-value="Oat milk">Oat milk</button>
            </div>
            <div class="option-hint">Oat milk + RM 3.00</div>
          </div>

          <div class="option-group">
            <label class="checkbox-item">
              <input type="checkbox" id="chkExtraShot" name="extra_shot" value="1">
              <span>Extra espresso shot (+ RM 3.00)</span>
            </label>
            <label class="checkbox-item">
              <input type="checkbox" id="chkCreamTop" name="cream_topping" value="1">
              <span>Cream topping (+ RM 2.00)</span>
            </label>
          </div>
        </div>

        <div class="option-group" style="margin-bottom:0;">
          <label for="specialInstructions" class="option-label">Special instructions</label>
          <textarea
            id="specialInstructions"
            name="special_instructions"
            class="notes-textarea"
            placeholder="Anything we should know?"
          ></textarea>
        </div>
      </div>

      <div class="modal-sticky-footer">
        <div class="modal-footer-bar">
          <div class="qty-stepper">
            <button type="button" class="step-btn" onclick="changeQty(-1)">&minus;</button>
            <span id="qtyText" class="qty-display">1</span>
            <button type="button" class="step-btn" onclick="changeQty(1)">+</button>
          </div>
          <div id="computedTotal" class="computed-total">RM 10.90</div>
        </div>
        <button type="submit" id="modalSubmitBtn" class="btn btn-dark btn-block" style="padding:11px; font-size:0.9rem;">
          Add to my order
        </button>
      </div>
    </form>
  </div>
</div>

<script>
  let basePrice  = 0;
  let quantity   = 1;
  let isFoodItem = false;

  function openCustomiseModal(product, editData = null) {
    basePrice  = parseFloat(product.price) || 0;
    isFoodItem = (product.category === 'Food');

    document.getElementById('modalProductId').value = product.product_id;
    document.getElementById('modalProdName').textContent = product.name;
    document.getElementById('modalProdDesc').textContent = product.description;
    document.getElementById('modalFromPrice').textContent = 'From RM ' + basePrice.toFixed(2);

    const opts = (editData && editData.options) ? editData.options : {};
    setChoiceGroup('size', opts.size || 'Regular', 'inputSize');
    setChoiceGroup('temperature', opts.temperature || 'Iced', 'inputTemperature');
    setChoiceGroup('sugar', opts.sugar || '50%', 'inputSugar');
    setChoiceGroup('ice', opts.ice || 'Normal ice', 'inputIce');
    setChoiceGroup('milk', opts.milk || 'Fresh milk', 'inputMilk');

    document.getElementById('chkExtraShot').checked = Boolean(opts.extra_shot);
    document.getElementById('chkCreamTop').checked  = Boolean(opts.cream_topping);
    document.getElementById('drinkOptionsGroup').style.display = isFoodItem ? 'none' : 'block';

    document.getElementById('specialInstructions').value = opts.special_instructions || '';

    quantity = (editData && editData.quantity) ? Math.max(1, parseInt(editData.quantity, 10)) : 1;
    document.getElementById('qtyText').textContent = quantity;
    document.getElementById('inputQuantity').value = quantity;

    const editInput = document.getElementById('editCartKeyInput');
    const titleEl   = document.getElementById('modalTitle');
    const submitBtn = document.getElementById('modalSubmitBtn');

    if (editData && editData.edit_key) {
      editInput.value       = editData.edit_key;
      titleEl.textContent   = 'Edit customisation';
      submitBtn.textContent = 'Update & Save to Cart';
    } else {
      editInput.value       = '';
      titleEl.textContent   = 'Customise product';
      submitBtn.textContent = 'Add to my order';
    }

    updateModalTotal();
    document.getElementById('customiseModal').classList.add('open');
    const modalBody = document.querySelector('#customiseModal .modal-body');
    if (modalBody) modalBody.scrollTop = 0;
  }

  function closeCustomiseModal() {
    document.getElementById('customiseModal').classList.remove('open');
  }

  function setChoiceGroup(groupName, value, hiddenInputId) {
    const group = document.querySelector(`.choice-row[data-group="${groupName}"]`);
    if (!group) return;
    group.querySelectorAll('.choice-btn').forEach(btn => {
      btn.classList.toggle('selected', btn.dataset.value === value);
    });
    document.getElementById(hiddenInputId).value = value;
  }

  document.querySelectorAll('.choice-row .choice-btn').forEach(btn => {
    btn.addEventListener('click', function () {
      const row = this.closest('.choice-row');
      row.querySelectorAll('.choice-btn').forEach(b => b.classList.remove('selected'));
      this.classList.add('selected');
      document.getElementById(row.dataset.target).value = this.dataset.value;
      updateModalTotal();
    });
  });

  document.getElementById('chkExtraShot').addEventListener('change', updateModalTotal);
  document.getElementById('chkCreamTop').addEventListener('change', updateModalTotal);

  function changeQty(delta) {
    quantity = Math.max(1, quantity + delta);
    document.getElementById('qtyText').textContent = quantity;
    document.getElementById('inputQuantity').value = quantity;
    updateModalTotal();
  }

  function updateModalTotal() {
    let unit = basePrice;
    if (!isFoodItem) {
      if (document.getElementById('inputSize').value === 'Large') unit += 2.00;
      if (document.getElementById('inputMilk').value === 'Oat milk') unit += 3.00;
      if (document.getElementById('chkExtraShot').checked) unit += 3.00;
      if (document.getElementById('chkCreamTop').checked) unit += 2.00;
    }
    document.getElementById('computedTotal').textContent = 'RM ' + (unit * quantity).toFixed(2);
  }

  document.getElementById('customiseModal').addEventListener('click', function (e) {
    if (e.target === this) closeCustomiseModal();
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closeCustomiseModal();
  });

  <?php if ($autoOpenProduct): ?>
  window.addEventListener('DOMContentLoaded', function () {
    openCustomiseModal(
      <?= json_encode($autoOpenProduct, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
      <?= json_encode($editCartPayload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>
    );
  });
  <?php endif; ?>
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>