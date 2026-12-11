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
    header("Location: menu.php?cat={$redirectCat}&q={$redirectQ}#menu-section");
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

$isFiltered = ($category !== 'All' || $search !== '');
$sectionTitle = $isFiltered
    ? ($category === 'All' ? 'Matching Items' : $category)
    : 'Campus Favourites';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Richiamo Coffee — UNIMAS Campus Pickup</title>
    <style>
        :root {
            --bg-cream: #f6f3ed;
            --surface-white: #ffffff;
            --surface-cream-box: #efe8da;
            --ink-espresso: #241306;
            --ink-body: #3d2f24;
            --ink-muted: #786a5e;
            --border-warm: #e6dfd3;
            --accent-gold: #c8963e;
            --accent-gold-hover: #b6842f;
            --badge-cream: #efe4ce;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            background-color: var(--bg-cream);
            color: var(--ink-espresso);
            line-height: 1.45;
            padding-bottom: 84px;
        }
        a { text-decoration: none; color: inherit; }

        /* Top Header */
        .top-header {
            background: var(--surface-white);
            border-bottom: 1px solid var(--border-warm);
            padding: 16px 24px;
        }
        .top-header-inner {
            max-width: 920px;
            margin: 0 auto;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
        }
        .brand-title {
            font-size: 20px;
            font-weight: 800;
            letter-spacing: 0.02em;
            text-transform: uppercase;
            color: var(--ink-espresso);
            line-height: 1.15;
        }
        .brand-sub {
            font-size: 13px;
            color: var(--ink-muted);
            margin-top: 2px;
        }
        .login-pill {
            border: 1px solid var(--border-warm);
            background: var(--surface-white);
            color: var(--ink-espresso);
            padding: 8px 18px;
            border-radius: 999px;
            font-size: 14px;
            font-weight: 600;
            display: inline-block;
            transition: background 0.15s ease;
        }
        .login-pill:hover { background: var(--bg-cream); }

        /* Main Page Wrapper */
        .page-container {
            max-width: 920px;
            margin: 0 auto;
            padding: 20px 20px 28px;
        }

        /* Outlet Status Pill */
        .outlet-badge {
            display: inline-block;
            background: var(--badge-cream);
            color: var(--ink-espresso);
            font-size: 13px;
            font-weight: 600;
            padding: 7px 14px;
            border-radius: 999px;
            margin-bottom: 16px;
        }

        /* Dark Espresso Hero Card */
        .hero-card {
            background: var(--ink-espresso);
            color: var(--surface-white);
            border-radius: 20px;
            padding: 28px 26px;
            margin-bottom: 18px;
        }
        .hero-card h1 {
            font-size: 28px;
            font-weight: 800;
            line-height: 1.18;
            margin-bottom: 10px;
        }
        .hero-card p {
            font-size: 15px;
            color: #e6ddd3;
            max-width: 480px;
            margin-bottom: 22px;
        }
        .btn-explore {
            display: inline-block;
            background: var(--accent-gold);
            color: var(--ink-espresso);
            font-weight: 700;
            font-size: 15px;
            padding: 12px 22px;
            border-radius: 12px;
            transition: background 0.15s ease;
        }
        .btn-explore:hover { background: var(--accent-gold-hover); }

        /* Search Bar Row */
        .search-row {
            display: flex;
            gap: 10px;
            margin-bottom: 16px;
        }
        .search-box {
            flex: 1;
            background: var(--surface-white);
            border: 1px solid var(--border-warm);
            border-radius: 12px;
            padding: 12px 16px;
            font-size: 15px;
            color: var(--ink-espresso);
            outline: none;
        }
        .search-box::placeholder { color: #9c8f82; }
        .search-box:focus { border-color: var(--ink-espresso); }
        .btn-search {
            background: var(--ink-espresso);
            color: var(--surface-white);
            border: none;
            border-radius: 12px;
            padding: 12px 22px;
            font-size: 15px;
            font-weight: 700;
            cursor: pointer;
        }
        .btn-search:hover { background: #381e0b; }

        /* Category Pills */
        .category-pills {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 24px;
        }
        .pill-btn {
            background: var(--surface-white);
            color: var(--ink-espresso);
            border: 1px solid var(--border-warm);
            border-radius: 999px;
            padding: 8px 18px;
            font-size: 14px;
            font-weight: 600;
            display: inline-block;
            transition: all 0.15s ease;
        }
        .pill-btn.active {
            background: var(--ink-espresso);
            color: var(--surface-white);
            border-color: var(--ink-espresso);
        }

        /* Section Heading */
        .section-heading-row {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            margin-bottom: 16px;
            gap: 12px;
        }
        .section-heading {
            font-size: 20px;
            font-weight: 800;
            color: var(--ink-espresso);
        }
        .view-all-link {
            font-size: 14px;
            color: var(--ink-body);
            text-decoration: underline;
            text-underline-offset: 3px;
        }

        /* Product Cards Grid */
        .cards-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 16px;
        }
        @media (max-width: 680px) {
            .cards-grid { grid-template-columns: 1fr; }
        }
        .menu-card {
            background: var(--surface-white);
            border: 1px solid var(--border-warm);
            border-radius: 16px;
            padding: 14px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }
        .thumb-box {
            background: var(--surface-cream-box);
            border-radius: 12px;
            height: 152px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 14px;
            overflow: hidden;
            position: relative;
        }
        .thumb-wordmark {
            font-size: 32px;
            font-weight: 800;
            color: var(--ink-espresso);
            letter-spacing: -0.02em;
        }
        .sold-tag {
            position: absolute;
            top: 10px;
            right: 10px;
            background: #991b1b;
            color: #fff;
            font-size: 11px;
            font-weight: 700;
            padding: 3px 9px;
            border-radius: 999px;
        }
        .cat-label {
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            color: var(--ink-muted);
            margin-bottom: 4px;
        }
        .item-name {
            font-size: 18px;
            font-weight: 800;
            color: var(--ink-espresso);
            margin-bottom: 4px;
        }
        .item-price {
            font-size: 17px;
            font-weight: 800;
            color: var(--ink-espresso);
            margin-bottom: 14px;
        }
        .btn-customise {
            width: 100%;
            background: var(--ink-espresso);
            color: var(--surface-white);
            border: none;
            border-radius: 12px;
            padding: 12px 16px;
            font-size: 15px;
            font-weight: 700;
            cursor: pointer;
            transition: background 0.15s ease;
        }
        .btn-customise:hover { background: #381e0b; }
        .btn-customise:disabled {
            background: #9e9389;
            cursor: not-allowed;
        }

        /* Bottom Navigation Bar */
        .bottom-nav {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            background: var(--surface-white);
            border-top: 1px solid var(--border-warm);
            z-index: 900;
        }
        .bottom-nav-inner {
            max-width: 920px;
            margin: 0 auto;
            display: grid;
            grid-template-columns: repeat(5, 1fr);
            text-align: center;
        }
        .bottom-nav-item {
            padding: 12px 6px;
            font-size: 13px;
            font-weight: 500;
            color: var(--ink-muted);
            display: block;
        }
        .bottom-nav-item.active {
            color: var(--ink-espresso);
            font-weight: 800;
        }

        /* Customise Product Modal */
        .modal-backdrop {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(36, 19, 6, 0.52);
            z-index: 1000;
            align-items: center;
            justify-content: center;
            padding: 16px;
        }
        .modal-backdrop.open { display: flex; }
        .modal-dialog {
            background: var(--surface-white);
            border: 1px solid var(--border-warm);
            border-radius: 18px;
            width: 100%;
            max-width: 780px;
            max-height: 90vh;
            display: flex;
            flex-direction: column;
            overflow: hidden;
            box-shadow: 0 14px 36px rgba(36, 19, 6, 0.25);
        }
        .modal-header {
            padding: 16px 22px;
            border-bottom: 1px solid var(--border-warm);
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: var(--bg-cream);
            flex-shrink: 0;
        }
        .modal-title { font-size: 18px; font-weight: 800; color: var(--ink-espresso); }
        .modal-close {
            background: transparent;
            border: none;
            font-size: 24px;
            line-height: 1;
            cursor: pointer;
            color: var(--ink-espresso);
            padding: 2px 8px;
        }
        #customiseForm {
            display: flex;
            flex-direction: column;
            flex: 1 1 auto;
            min-height: 0;
            overflow: hidden;
        }
        .modal-body {
            padding: 22px;
            overflow-y: auto;
            -webkit-overflow-scrolling: touch;
            flex: 1 1 auto;
            min-height: 0;
            display: grid;
            grid-template-columns: 1fr 1.35fr;
            gap: 24px;
        }
        @media (max-width: 680px) {
            .modal-body { grid-template-columns: 1fr; padding: 16px; }
        }
        .modal-prod-name { font-size: 22px; font-weight: 800; margin-bottom: 6px; }
        .modal-prod-desc { font-size: 13px; color: var(--ink-muted); margin-bottom: 12px; }
        .modal-from-price { font-size: 16px; font-weight: 800; }

        .option-group { margin-bottom: 18px; }
        .option-label { font-size: 14px; font-weight: 700; margin-bottom: 8px; display: block; }
        .option-hint { font-size: 12px; color: var(--ink-muted); margin-top: 6px; }
        .choice-row { display: flex; flex-wrap: wrap; gap: 8px; }
        .choice-btn {
            border: 1px solid var(--border-warm);
            background: var(--surface-white);
            color: var(--ink-espresso);
            padding: 8px 14px;
            border-radius: 10px;
            font-size: 13px;
            cursor: pointer;
        }
        .choice-btn.selected {
            background: var(--ink-espresso);
            color: var(--surface-white);
            border-color: var(--ink-espresso);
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
        .checkbox-item input[type="checkbox"] { width: 17px; height: 17px; cursor: pointer; }
        .notes-textarea {
            width: 100%;
            min-height: 74px;
            border: 1px solid var(--border-warm);
            border-radius: 10px;
            padding: 10px 12px;
            font-size: 13px;
            font-family: inherit;
            color: var(--ink-espresso);
            resize: vertical;
        }

        .modal-sticky-footer {
            padding: 14px 22px 18px;
            border-top: 1px solid var(--border-warm);
            background: var(--surface-white);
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
            border: 1px solid var(--border-warm);
            border-radius: 10px;
            overflow: hidden;
        }
        .step-btn {
            width: 34px;
            height: 36px;
            border: none;
            background: var(--bg-cream);
            color: var(--ink-espresso);
            font-size: 16px;
            font-weight: 700;
            cursor: pointer;
        }
        .qty-display { min-width: 36px; text-align: center; font-size: 14px; font-weight: 700; }
        .computed-total { font-size: 17px; font-weight: 800; }
        .btn-submit-order {
            width: 100%;
            background: var(--ink-espresso);
            color: var(--surface-white);
            border: none;
            border-radius: 12px;
            padding: 13px 18px;
            font-size: 15px;
            font-weight: 700;
            cursor: pointer;
        }
        .btn-submit-order:hover { background: #381e0b; }
    </style>
</head>
<body>

<header class="top-header">
    <div class="top-header-inner">
        <div>
            <div class="brand-title">RICHIAMO COFFEE</div>
            <div class="brand-sub">UNIMAS Campus Pickup</div>
        </div>
        <a href="account.php" class="login-pill">Login</a>
    </div>
</header>

<main class="page-container">
    <div class="outlet-badge">UNIMAS Outlet &bull; Pickup in 15&ndash;20 mins</div>

    <section class="hero-card">
        <h1>Your coffee break, sorted.</h1>
        <p>Order ahead between lectures and skip the counter queue at Richiamo UNIMAS.</p>
        <a href="#menu-section" class="btn-explore">Explore Full Menu</a>
    </section>

    <form method="GET" action="menu.php#menu-section" class="search-row">
        <input type="hidden" name="cat" value="<?= htmlspecialchars($category) ?>">
        <input
            type="text"
            name="q"
            class="search-box"
            placeholder="Search drinks or food..."
            value="<?= htmlspecialchars($search) ?>"
        >
        <button type="submit" class="btn-search">Search</button>
    </form>

    <div class="category-pills">
        <?php foreach ($categories as $cat): ?>
            <a
                href="menu.php?cat=<?= urlencode($cat) ?>&q=<?= urlencode($search) ?>#menu-section"
                class="pill-btn <?= $category === $cat ? 'active' : '' ?>"
            >
                <?= htmlspecialchars($cat) ?>
            </a>
        <?php endforeach; ?>
    </div>

    <section id="menu-section">
        <div class="section-heading-row">
            <h2 class="section-heading"><?= htmlspecialchars($sectionTitle) ?></h2>
            <a href="menu.php?cat=All#menu-section" class="view-all-link">View all</a>
        </div>

        <?php if (empty($products)): ?>
            <div class="menu-card" style="text-align:center; padding: 32px;">
                <p style="color: var(--ink-muted); margin-bottom: 12px;">No items matched your search or category.</p>
                <a href="menu.php#menu-section" class="pill-btn active" style="display:inline-block;">Show All Items</a>
            </div>
        <?php else: ?>
            <div class="cards-grid">
                <?php foreach ($products as $product): ?>
                    <?php
                        $available = (int) $product['is_available'] === 1;
                        $pid       = (int) $product['product_id'];
                    ?>
                    <article class="menu-card">
                        <div>
                            <div class="thumb-box">
                                <span class="thumb-wordmark">Richiamo</span>
                                <?php if (!$available): ?>
                                    <span class="sold-tag">Unavailable</span>
                                <?php endif; ?>
                            </div>
                            <div class="cat-label"><?= htmlspecialchars($product['category']) ?></div>
                            <h3 class="item-name"><?= htmlspecialchars($product['name']) ?></h3>
                            <div class="item-price">RM <?= number_format((float) $product['price'], 2) ?></div>
                        </div>
                        <button
                            type="button"
                            class="btn-customise"
                            <?= $available ? '' : 'disabled' ?>
                            onclick='openCustomiseModal(<?= json_encode([
                                "product_id"  => $pid,
                                "name"        => $product["name"],
                                "description" => $product["description"] ?? "",
                                "category"    => $product["category"],
                                "price"       => (float) $product["price"]
                            ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                        >Customise &amp; Add</button>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</main>

<nav class="bottom-nav" aria-label="Primary">
    <div class="bottom-nav-inner">
        <a href="../index.php" class="bottom-nav-item">Home</a>
        <a href="menu.php" class="bottom-nav-item active">Menu</a>
        <a href="cart.php" class="bottom-nav-item">Cart (<?= $cartCount ?>)</a>
        <a href="orders.php" class="bottom-nav-item">Orders</a>
        <a href="account.php" class="bottom-nav-item">Profile</a>
    </div>
</nav>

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
                    <div id="modalProdName" class="modal-prod-name"></div>
                    <div id="modalProdDesc" class="modal-prod-desc"></div>
                    <div id="modalFromPrice" class="modal-from-price"></div>
                </div>

                <div>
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

                <button type="submit" class="btn-submit-order">Add to my order</button>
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