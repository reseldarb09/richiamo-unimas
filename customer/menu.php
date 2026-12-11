<?php
session_start();
require_once __DIR__ . '/../includes/db.php';

if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

// Handle Add to Cart POST request from Customise Product modal
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_customized_product'])) {
    $productId = (int) ($_POST['product_id'] ?? 0);
    $qty       = max(1, (int) ($_POST['quantity'] ?? 1));

    $stmt = $pdo->prepare("SELECT product_id, name, price, category, description, is_available FROM products WHERE product_id = ?");
    $stmt->execute([$productId]);
    $product = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($product && (int) $product['is_available'] === 1) {
        $basePrice = (float) $product['price'];
        $notes     = trim($_POST['special_instructions'] ?? '');
        $isFood    = ($product['category'] === 'Food');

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
                'note'       => $fullNote
            ];
        }
    }

    $redirectCat = urlencode($_GET['cat'] ?? 'All');
    $redirectQ   = urlencode($_GET['q'] ?? '');
    header("Location: menu.php?cat={$redirectCat}&q={$redirectQ}#browse-menu");
    exit;
}

// Total items in cart
$cartCount = 0;
foreach ($_SESSION['cart'] as $item) {
    $cartCount += (int) $item['quantity'];
}

$categories = ['All', 'Coffee', 'Non-Coffee', 'Food', 'Offers'];
$category   = $_GET['cat'] ?? 'All';
if (!in_array($category, $categories, true)) {
    $category = 'All';
}
$search = trim($_GET['q'] ?? '');

$sql = "SELECT product_id, category, name, description, price, image_url, is_available FROM products WHERE 1=1";
$params = [];

if ($category !== 'All') {
    $sql .= " AND category = ?";
    $params[] = $category;
}

if ($search !== '') {
    $sql .= " AND (name LIKE ? OR description LIKE ?)";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
}

$sql .= " ORDER BY is_available DESC, product_id ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Menu — Richiamo Coffee UNIMAS</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            background-color: #f9f9f9;
            color: #1f1f1f;
            line-height: 1.5;
        }
        a { text-decoration: none; color: inherit; }

        .navbar {
            background: #ffffff;
            border-bottom: 1px solid #e0e0e0;
            padding: 16px 40px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
        }
        .brand { font-weight: 700; font-size: 16px; }
        .nav-links { display: flex; gap: 28px; font-size: 14px; color: #555; }
        .nav-links a.active {
            color: #111;
            font-weight: 600;
            border-bottom: 2px solid #111;
            padding-bottom: 18px;
            margin-bottom: -18px;
        }
        .order-btn {
            border: 1px solid #ccc;
            padding: 8px 14px;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            font-size: 14px;
            background: #fff;
        }
        .order-badge {
            background: #2b2b2b;
            color: #fff;
            padding: 2px 8px;
            font-size: 12px;
            font-weight: 600;
        }

        .container { max-width: 1120px; margin: 0 auto; padding: 20px 24px 60px; }

        .status-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 13px;
            color: #555;
            margin-bottom: 20px;
            flex-wrap: wrap;
            gap: 10px;
        }
        .status-left, .status-right { display: flex; align-items: center; gap: 12px; }
        .pill { background: #efefef; padding: 3px 10px; font-size: 12px; color: #444; }

        .hero-box {
            background: #ffffff;
            border: 1px solid #dcdcdc;
            padding: 32px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 24px;
            margin-bottom: 36px;
            flex-wrap: wrap;
        }
        .hero-text { max-width: 440px; }
        .eyebrow {
            font-size: 11px;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: #666;
            font-weight: 600;
            margin-bottom: 8px;
        }
        .hero-text h1 { font-size: 26px; font-weight: 700; margin-bottom: 10px; }
        .hero-text p { font-size: 14px; color: #555; margin-bottom: 20px; }
        .btn-dark {
            display: inline-block;
            background: #2b2b2b;
            color: #fff;
            padding: 12px 20px;
            font-size: 14px;
            font-weight: 600;
        }
        .steps-row { display: flex; gap: 12px; flex-wrap: wrap; }
        .step-card {
            border: 1px dashed #ccc;
            background: #fafafa;
            padding: 16px;
            width: 125px;
            font-size: 13px;
        }
        .step-num { font-weight: 700; margin-bottom: 8px; color: #222; }

        .menu-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            margin-bottom: 20px;
            flex-wrap: wrap;
            gap: 16px;
        }
        .menu-header h2 { font-size: 22px; font-weight: 700; }
        .menu-header p { font-size: 13px; color: #666; }
        .search-form { display: flex; }
        .search-input {
            border: 1px solid #ccc;
            padding: 10px 14px;
            width: 280px;
            font-size: 14px;
            background: #fff;
        }

        .category-tabs {
            display: flex;
            gap: 10px;
            margin-bottom: 28px;
            flex-wrap: wrap;
        }
        .cat-tab {
            border: 1px solid #d4d4d4;
            background: #fff;
            padding: 10px 18px;
            font-size: 13px;
            color: #333;
        }
        .cat-tab.active {
            background: #2b2b2b;
            color: #fff;
            border-color: #2b2b2b;
            font-weight: 600;
        }

        .section-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 16px;
        }
        .section-bar h3 { font-size: 17px; font-weight: 700; }
        .section-bar span.count { font-weight: 400; color: #666; font-size: 14px; margin-left: 4px; }
        .section-bar .note { font-size: 13px; color: #666; }

        .product-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 18px;
        }
        @media (max-width: 768px) {
            .product-grid { grid-template-columns: 1fr; }
        }
        .product-card {
            background: #fff;
            border: 1px solid #dcdcdc;
            padding: 20px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            min-height: 155px;
        }
        .avail-badge {
            font-size: 12px;
            color: #555;
            display: flex;
            align-items: center;
            gap: 6px;
            margin-bottom: 8px;
        }
        .avail-dot {
            width: 7px;
            height: 7px;
            background: #666;
            display: inline-block;
        }
        .avail-dot.sold-out { background: #b91c1c; }
        .product-name { font-size: 16px; font-weight: 700; margin-bottom: 4px; }
        .product-desc { font-size: 13px; color: #666; margin-bottom: 18px; }
        .card-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .price { font-size: 15px; font-weight: 700; }
        .btn-add {
            border: 1px solid #ccc;
            background: #f5f5f5;
            padding: 8px 18px;
            font-size: 13px;
            cursor: pointer;
        }
        .btn-add:hover { background: #e8e8e8; }
        .btn-add:disabled { opacity: 0.5; cursor: not-allowed; }

        /* Customise Product Modal */
        .modal-backdrop {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.45);
            z-index: 1000;
            align-items: center;
            justify-content: center;
            padding: 16px;
            overflow-y: auto;
        }
        .modal-backdrop.open { display: flex; }
        .modal-dialog {
            background: #ffffff;
            border: 1px solid #cfcfcf;
            width: 100%;
            max-width: 780px;
            max-height: 90vh;
            display: flex;
            flex-direction: column;
            box-shadow: 0 12px 32px rgba(0, 0, 0, 0.22);
            overflow: hidden;
        }
        .modal-header {
            padding: 16px 24px;
            border-bottom: 1px solid #e2e2e2;
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: #fafafa;
            flex-shrink: 0;
        }
        .modal-title { font-size: 18px; font-weight: 700; }
        .modal-close {
            background: transparent;
            border: none;
            font-size: 22px;
            line-height: 1;
            cursor: pointer;
            color: #444;
            padding: 4px 8px;
        }
        #customiseForm {
            display: flex;
            flex-direction: column;
            flex: 1 1 auto;
            min-height: 0;
            overflow: hidden;
        }
        .modal-body {
            padding: 24px;
            overflow-y: auto;
            -webkit-overflow-scrolling: touch;
            flex: 1 1 auto;
            min-height: 0;
            display: grid;
            grid-template-columns: 1fr 1.35fr;
            gap: 28px;
        }
        @media (max-width: 680px) {
            .modal-body { grid-template-columns: 1fr; padding: 18px; }
        }
        .modal-product-name { font-size: 22px; font-weight: 700; margin-bottom: 6px; }
        .modal-product-desc { font-size: 13px; color: #666; margin-bottom: 14px; }
        .modal-from-price { font-size: 16px; font-weight: 700; color: #1f1f1f; }

        .option-group { margin-bottom: 18px; }
        .option-label { font-size: 14px; font-weight: 700; margin-bottom: 8px; display: block; }
        .option-hint { font-size: 12px; color: #666; margin-top: 6px; }
        .choice-row { display: flex; flex-wrap: wrap; gap: 8px; }
        .choice-btn {
            border: 1px solid #c8c8c8;
            background: #ffffff;
            color: #222;
            padding: 8px 14px;
            font-size: 13px;
            cursor: pointer;
        }
        .choice-btn.selected {
            background: #d9d9d9;
            border-color: #222;
            font-weight: 700;
        }

        .checkbox-item {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 14px;
            margin-bottom: 10px;
            cursor: pointer;
        }
        .checkbox-item input[type="checkbox"] {
            width: 17px;
            height: 17px;
            cursor: pointer;
        }

        .notes-textarea {
            width: 100%;
            min-height: 72px;
            border: 1px solid #c8c8c8;
            padding: 10px 12px;
            font-size: 13px;
            font-family: inherit;
            resize: vertical;
        }

        .modal-sticky-footer {
            padding: 14px 24px 18px;
            border-top: 1px solid #e2e2e2;
            background: #ffffff;
            flex-shrink: 0;
        }
        .modal-footer-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            margin-bottom: 12px;
        }
        .qty-stepper {
            display: inline-flex;
            align-items: center;
            border: 1px solid #c8c8c8;
            background: #fff;
        }
        .step-btn {
            width: 34px;
            height: 36px;
            border: none;
            background: #f5f5f5;
            font-size: 16px;
            cursor: pointer;
        }
        .qty-display {
            min-width: 36px;
            text-align: center;
            font-size: 14px;
            font-weight: 600;
        }
        .computed-total { font-size: 17px; font-weight: 700; }
        .btn-submit-order {
            width: 100%;
            background: #2b2b2b;
            color: #ffffff;
            border: none;
            padding: 13px 18px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }
        .btn-submit-order:hover { background: #141414; }
    </style>
</head>
<body>

<header class="navbar">
    <div class="brand">Richiamo Coffee UNIMAS</div>
    <nav class="nav-links">
        <a href="../index.php">Home</a>
        <a href="menu.php" class="active">Menu</a>
        <a href="orders.php">My Orders</a>
        <a href="account.php">Account</a>
    </nav>
    <a href="cart.php" class="order-btn">
        <span>&#128717; My order</span>
        <span class="order-badge"><?= $cartCount ?></span>
    </a>
</header>

<main class="container">
    <div class="status-bar">
        <div class="status-left">
            <span>&#128205; <strong>Richiamo Coffee UNIMAS</strong></span>
            <span class="pill">Open now</span>
        </div>
        <div class="status-right">
            <span>&#128338; Ready in 10–15 min</span>
            <span>&bull;</span>
            <span>Self-pickup only</span>
        </div>
    </div>

    <section class="hero-box">
        <div class="hero-text">
            <div class="eyebrow">CUSTOMER / ORDERING</div>
            <h1>Order for self-pickup</h1>
            <p>Browse the menu, customise your items, and choose a pickup time.</p>
            <a href="#browse-menu" class="btn-dark">Browse menu &rarr;</a>
        </div>
        <div class="steps-row">
            <div class="step-card">
                <div class="step-num">01</div>
                <div>Choose items</div>
            </div>
            <div class="step-card">
                <div class="step-num">02</div>
                <div>Customise &amp; pay</div>
            </div>
            <div class="step-card">
                <div class="step-num">03</div>
                <div>Pick up your order</div>
            </div>
        </div>
    </section>

    <section id="browse-menu">
        <div class="menu-header">
            <div>
                <div class="eyebrow">MENU</div>
                <h2>Browse menu</h2>
                <p>Select a category or search for a product.</p>
            </div>
            <form method="GET" action="menu.php#browse-menu" class="search-form">
                <input type="hidden" name="cat" value="<?= htmlspecialchars($category) ?>">
                <input
                    type="text"
                    name="q"
                    class="search-input"
                    placeholder="Search products..."
                    value="<?= htmlspecialchars($search) ?>"
                >
            </form>
        </div>

        <div class="category-tabs">
            <?php foreach ($categories as $cat): ?>
                <a
                    href="menu.php?cat=<?= urlencode($cat) ?>&q=<?= urlencode($search) ?>#browse-menu"
                    class="cat-tab <?= $category === $cat ? 'active' : '' ?>"
                >
                    <?= htmlspecialchars($cat) ?>
                </a>
            <?php endforeach; ?>
        </div>

        <div class="section-bar">
            <h3>
                <?= $category === 'All' ? 'All products' : htmlspecialchars($category) ?>
                <span class="count">(<?= count($products) ?>)</span>
            </h3>
            <span class="note">Self-pickup only</span>
        </div>

        <?php if (empty($products)): ?>
            <p style="color:#666; padding: 24px 0;">No products matched your filter.</p>
        <?php else: ?>
            <div class="product-grid">
                <?php foreach ($products as $product): ?>
                    <?php
                        $available = (int) $product['is_available'] === 1;
                        $pid       = (int) $product['product_id'];
                    ?>
                    <div class="product-card">
                        <div>
                            <div class="avail-badge">
                                <span class="avail-dot <?= $available ? '' : 'sold-out' ?>"></span>
                                <span><?= $available ? 'Available' : 'Unavailable' ?></span>
                            </div>
                            <div class="product-name"><?= htmlspecialchars($product['name']) ?></div>
                            <div class="product-desc"><?= htmlspecialchars($product['description'] ?? '') ?></div>
                        </div>
                        <div class="card-footer">
                            <span class="price">RM <?= number_format((float) $product['price'], 2) ?></span>
                            <button
                                type="button"
                                class="btn-add"
                                <?= $available ? '' : 'disabled' ?>
                                onclick='openCustomiseModal(<?= json_encode([
                                    "product_id"  => $pid,
                                    "name"        => $product["name"],
                                    "description" => $product["description"] ?? "",
                                    "category"    => $product["category"],
                                    "price"       => (float) $product["price"]
                                ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                            >Add</button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</main>

<!-- Customise Product Modal -->
<div id="customiseModal" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
    <div class="modal-dialog">
        <div class="modal-header">
            <h2 id="modalTitle" class="modal-title">Customise product</h2>
            <button type="button" class="modal-close" aria-label="Close" onclick="closeCustomiseModal()">&times;</button>
        </div>

        <form method="POST" action="menu.php?cat=<?= urlencode($category) ?>&q=<?= urlencode($search) ?>" id="customiseForm">
            <input type="hidden" name="add_customized_product" value="1">
            <input type="hidden" name="product_id" id="modalProductId" value="">
            <input type="hidden" name="size" id="inputSize" value="Regular">
            <input type="hidden" name="temperature" id="inputTemperature" value="Iced">
            <input type="hidden" name="sugar_level" id="inputSugar" value="50%">
            <input type="hidden" name="ice_level" id="inputIce" value="Normal ice">
            <input type="hidden" name="milk" id="inputMilk" value="Fresh milk">
            <input type="hidden" name="quantity" id="inputQuantity" value="1">

            <div class="modal-body">
                <div>
                    <div id="modalProdName" class="modal-product-name"></div>
                    <div id="modalProdDesc" class="modal-product-desc"></div>
                    <div id="modalFromPrice" class="modal-from-price"></div>
                </div>

                <div>
                    <div id="drinkOptionsGroup">
                        <!-- Size -->
                        <div class="option-group">
                            <span class="option-label">Size</span>
                            <div class="choice-row" data-target="inputSize" data-group="size">
                                <button type="button" class="choice-btn selected" data-value="Regular">Regular</button>
                                <button type="button" class="choice-btn" data-value="Large">Large</button>
                            </div>
                            <div class="option-hint">Large + RM 2.00</div>
                        </div>

                        <!-- Temperature -->
                        <div class="option-group">
                            <span class="option-label">Temperature</span>
                            <div class="choice-row" data-target="inputTemperature" data-group="temperature">
                                <button type="button" class="choice-btn" data-value="Hot">Hot</button>
                                <button type="button" class="choice-btn selected" data-value="Iced">Iced</button>
                            </div>
                        </div>

                        <!-- Sugar level -->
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

                        <!-- Ice level -->
                        <div class="option-group">
                            <span class="option-label">Ice level</span>
                            <div class="choice-row" data-target="inputIce" data-group="ice">
                                <button type="button" class="choice-btn" data-value="No ice">No ice</button>
                                <button type="button" class="choice-btn" data-value="Less ice">Less ice</button>
                                <button type="button" class="choice-btn selected" data-value="Normal ice">Normal ice</button>
                                <button type="button" class="choice-btn" data-value="Extra ice">Extra ice</button>
                            </div>
                        </div>

                        <!-- Milk -->
                        <div class="option-group">
                            <span class="option-label">Milk</span>
                            <div class="choice-row" data-target="inputMilk" data-group="milk">
                                <button type="button" class="choice-btn selected" data-value="Fresh milk">Fresh milk</button>
                                <button type="button" class="choice-btn" data-value="Oat milk">Oat milk</button>
                            </div>
                            <div class="option-hint">Oat milk + RM 3.00</div>
                        </div>

                        <!-- Add-ons -->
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

                    <!-- Special instructions -->
                    <div class="option-group">
                        <label for="specialInstructions" class="option-label">Special instructions</label>
                        <textarea
                            id="specialInstructions"
                            name="special_instructions"
                            class="notes-textarea"
                            placeholder="Anything we should know?"
                        ></textarea>
                    </div>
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

                <button type="submit" class="btn-submit-order">
                    <span>Add to my order</span>
                    <span>&#128717;</span>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    let basePrice  = 0;
    let quantity   = 1;
    let isFoodItem = false;

    function openCustomiseModal(product) {
        basePrice  = parseFloat(product.price) || 0;
        quantity   = 1;
        isFoodItem = (product.category === 'Food');

        document.getElementById('modalProductId').value = product.product_id;
        document.getElementById('modalProdName').textContent = product.name;
        document.getElementById('modalProdDesc').textContent = product.description;
        document.getElementById('modalFromPrice').textContent = 'From RM ' + basePrice.toFixed(2);

        setChoiceGroup('size', 'Regular', 'inputSize');
        setChoiceGroup('temperature', 'Iced', 'inputTemperature');
        setChoiceGroup('sugar', '50%', 'inputSugar');
        setChoiceGroup('ice', 'Normal ice', 'inputIce');
        setChoiceGroup('milk', 'Fresh milk', 'inputMilk');

        document.getElementById('chkExtraShot').checked = false;
        document.getElementById('chkCreamTop').checked = false;
        document.getElementById('drinkOptionsGroup').style.display = isFoodItem ? 'none' : 'block';

        document.getElementById('specialInstructions').value = '';
        document.getElementById('qtyText').textContent = '1';
        document.getElementById('inputQuantity').value = '1';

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
            if (document.getElementById('inputSize').value === 'Large') {
                unit += 2.00;
            }
            if (document.getElementById('inputMilk').value === 'Oat milk') {
                unit += 3.00;
            }
            if (document.getElementById('chkExtraShot').checked) {
                unit += 3.00;
            }
            if (document.getElementById('chkCreamTop').checked) {
                unit += 2.00;
            }
        }
        const total = unit * quantity;
        document.getElementById('computedTotal').textContent = 'RM ' + total.toFixed(2);
    }

    document.getElementById('customiseModal').addEventListener('click', function (e) {
        if (e.target === this) closeCustomiseModal();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closeCustomiseModal();
    });
</script>

</body>
</html>