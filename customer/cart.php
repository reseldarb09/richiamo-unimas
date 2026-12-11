<?php
session_start();
require_once __DIR__ . '/../includes/db.php';

if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action  = $_POST['action'] ?? '';
    $cartKey = $_POST['cart_key'] ?? '';

    if ($action === 'increase' && $cartKey !== '' && isset($_SESSION['cart'][$cartKey])) {
        $_SESSION['cart'][$cartKey]['quantity'] += 1;
    } elseif ($action === 'decrease' && $cartKey !== '' && isset($_SESSION['cart'][$cartKey])) {
        $_SESSION['cart'][$cartKey]['quantity'] -= 1;
        if ($_SESSION['cart'][$cartKey]['quantity'] <= 0) {
            unset($_SESSION['cart'][$cartKey]);
        }
    } elseif ($action === 'remove' && $cartKey !== '' && isset($_SESSION['cart'][$cartKey])) {
        unset($_SESSION['cart'][$cartKey]);
    } elseif ($action === 'update_note' && $cartKey !== '' && isset($_SESSION['cart'][$cartKey])) {
        $_SESSION['cart'][$cartKey]['note'] = trim($_POST['note'] ?? '');
    } elseif ($action === 'clear') {
        $_SESSION['cart'] = [];
    }

    header("Location: cart.php");
    exit;
}

// Fetch available pickup slots from pickup_slots table
$slotsStmt = $pdo->query("SELECT slot_id, slot_time, capacity FROM pickup_slots WHERE slot_time >= NOW() ORDER BY slot_time ASC");
$slots = $slotsStmt->fetchAll(PDO::FETCH_ASSOC);

$cartCount = 0;
$subtotal  = 0.0;
foreach ($_SESSION['cart'] as $item) {
    $cartCount += (int) $item['quantity'];
    $subtotal  += (float) $item['price'] * (int) $item['quantity'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Order — Richiamo Coffee UNIMAS</title>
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
        .order-btn {
            border: 1px solid #2b2b2b;
            padding: 8px 14px;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            font-size: 14px;
            background: #fff;
            font-weight: 600;
        }
        .order-badge {
            background: #2b2b2b;
            color: #fff;
            padding: 2px 8px;
            font-size: 12px;
        }

        .container { max-width: 1120px; margin: 0 auto; padding: 28px 24px 60px; }
        .page-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
        }
        .eyebrow {
            font-size: 11px;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: #666;
            font-weight: 600;
        }
        h1 { font-size: 24px; font-weight: 700; }
        .back-link { font-size: 14px; color: #333; border: 1px solid #ccc; padding: 8px 14px; background: #fff; }

        .cart-layout {
            display: grid;
            grid-template-columns: 1.6fr 1fr;
            gap: 24px;
            align-items: start;
        }
        @media (max-width: 820px) {
            .cart-layout { grid-template-columns: 1fr; }
        }

        .panel {
            background: #fff;
            border: 1px solid #dcdcdc;
            padding: 24px;
        }
        .panel h2 { font-size: 17px; font-weight: 700; margin-bottom: 16px; }

        .cart-item {
            border-bottom: 1px solid #eee;
            padding: 16px 0;
            display: flex;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
        }
        .cart-item:first-of-type { padding-top: 0; }
        .cart-item:last-of-type { border-bottom: none; padding-bottom: 0; }
        .item-title { font-weight: 700; font-size: 15px; }
        .item-meta { font-size: 13px; color: #666; margin-bottom: 6px; }
        .item-custom { font-size: 12px; color: #444; background: #f5f5f5; padding: 6px 10px; margin-bottom: 8px; }
        .note-form { display: flex; gap: 6px; margin-top: 6px; }
        .note-input {
            border: 1px solid #d4d4d4;
            padding: 6px 10px;
            font-size: 12px;
            width: 240px;
        }
        .btn-small {
            border: 1px solid #ccc;
            background: #f5f5f5;
            padding: 5px 10px;
            font-size: 12px;
            cursor: pointer;
        }

        .item-controls {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            justify-content: space-between;
            gap: 10px;
        }
        .qty-box { display: inline-flex; align-items: center; border: 1px solid #ccc; }
        .qty-btn {
            border: none;
            background: #f5f5f5;
            padding: 4px 10px;
            cursor: pointer;
            font-weight: 700;
        }
        .qty-val { padding: 4px 12px; font-size: 13px; }
        .item-total { font-weight: 700; font-size: 14px; }

        .summary-row {
            display: flex;
            justify-content: space-between;
            font-size: 14px;
            margin-bottom: 12px;
            color: #444;
        }
        .summary-total {
            display: flex;
            justify-content: space-between;
            font-size: 17px;
            font-weight: 700;
            border-top: 1px solid #e0e0e0;
            padding-top: 14px;
            margin-top: 14px;
            margin-bottom: 20px;
        }
        .form-group { margin-bottom: 16px; }
        .form-group label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 6px; }
        .form-select {
            width: 100%;
            border: 1px solid #ccc;
            padding: 10px;
            font-size: 14px;
            background: #fff;
        }
        .btn-checkout {
            width: 100%;
            background: #2b2b2b;
            color: #fff;
            border: none;
            padding: 13px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
        }
        .btn-checkout:hover { background: #111; }
    </style>
</head>
<body>

<header class="navbar">
    <div class="brand">Richiamo Coffee UNIMAS</div>
    <nav class="nav-links">
        <a href="../index.php">Home</a>
        <a href="menu.php">Menu</a>
        <a href="orders.php">My Orders</a>
        <a href="account.php">Account</a>
    </nav>
    <a href="cart.php" class="order-btn">
        <span>&#128717; My order</span>
        <span class="order-badge"><?= $cartCount ?></span>
    </a>
</header>

<main class="container">
    <div class="page-top">
        <div>
            <div class="eyebrow">CUSTOMER / CHECKOUT</div>
            <h1>My order (<?= $cartCount ?> <?= $cartCount === 1 ? 'item' : 'items' ?>)</h1>
        </div>
        <a href="menu.php" class="back-link">&larr; Continue browsing</a>
    </div>

    <?php if (empty($_SESSION['cart'])): ?>
        <div class="panel" style="text-align:center; padding: 48px 24px;">
            <p style="color:#666; margin-bottom: 16px;">Your order bag is currently empty.</p>
            <a href="menu.php" class="btn-checkout" style="display:inline-block; width:auto; padding: 12px 24px;">Browse Menu</a>
        </div>
    <?php else: ?>
        <div class="cart-layout">
            <div class="panel">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
                    <h2 style="margin:0;">Selected items</h2>
                    <form method="POST" action="cart.php">
                        <input type="hidden" name="action" value="clear">
                        <button type="submit" class="btn-small">Clear all</button>
                    </form>
                </div>

                <?php foreach ($_SESSION['cart'] as $key => $item): ?>
                    <div class="cart-item">
                        <div>
                            <div class="item-title"><?= htmlspecialchars($item['name']) ?></div>
                            <div class="item-meta">
                                <?= htmlspecialchars($item['category']) ?> &bull; RM <?= number_format((float) $item['price'], 2) ?> each
                            </div>
                            <?php if (!empty($item['note'])): ?>
                                <div class="item-custom"><?= htmlspecialchars($item['note']) ?></div>
                            <?php endif; ?>
                            <form method="POST" action="cart.php" class="note-form">
                                <input type="hidden" name="action" value="update_note">
                                <input type="hidden" name="cart_key" value="<?= htmlspecialchars($key) ?>">
                                <input
                                    type="text"
                                    name="note"
                                    class="note-input"
                                    placeholder="Update customisation / note"
                                    value="<?= htmlspecialchars($item['note'] ?? '') ?>"
                                >
                                <button type="submit" class="btn-small">Save</button>
                            </form>
                        </div>

                        <div class="item-controls">
                            <span class="item-total">RM <?= number_format((float) $item['price'] * (int) $item['quantity'], 2) ?></span>
                            <div style="display:flex; gap:8px; align-items:center;">
                                <div class="qty-box">
                                    <form method="POST" action="cart.php" style="display:inline;">
                                        <input type="hidden" name="action" value="decrease">
                                        <input type="hidden" name="cart_key" value="<?= htmlspecialchars($key) ?>">
                                        <button type="submit" class="qty-btn">&minus;</button>
                                    </form>
                                    <span class="qty-val"><?= (int) $item['quantity'] ?></span>
                                    <form method="POST" action="cart.php" style="display:inline;">
                                        <input type="hidden" name="action" value="increase">
                                        <input type="hidden" name="cart_key" value="<?= htmlspecialchars($key) ?>">
                                        <button type="submit" class="qty-btn">+</button>
                                    </form>
                                </div>
                                <form method="POST" action="cart.php" style="display:inline;">
                                    <input type="hidden" name="action" value="remove">
                                    <input type="hidden" name="cart_key" value="<?= htmlspecialchars($key) ?>">
                                    <button type="submit" class="btn-small">Remove</button>
                                </form>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="panel">
                <h2>Pickup &amp; Summary</h2>
                <form method="POST" action="checkout.php">
                    <div class="form-group">
                        <label for="slot_id">Self-pickup slot</label>
                        <select id="slot_id" name="slot_id" class="form-select" required>
                            <?php if (empty($slots)): ?>
                                <option value="">No upcoming pickup slots available</option>
                            <?php else: ?>
                                <?php foreach ($slots as $slot): ?>
                                    <option value="<?= (int) $slot['slot_id'] ?>">
                                        <?= date('d M Y, h:i A', strtotime($slot['slot_time'])) ?> (<?= (int) $slot['capacity'] ?> left)
                                    </option>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </select>
                    </div>

                    <div class="summary-row">
                        <span>Outlet</span>
                        <span>Richiamo Coffee UNIMAS</span>
                    </div>
                    <div class="summary-row">
                        <span>Order type</span>
                        <span>Self-pickup only</span>
                    </div>
                    <div class="summary-row">
                        <span>Subtotal</span>
                        <span>RM <?= number_format($subtotal, 2) ?></span>
                    </div>

                    <div class="summary-total">
                        <span>Total</span>
                        <span>RM <?= number_format($subtotal, 2) ?></span>
                    </div>

                    <button type="submit" class="btn-checkout" <?= empty($slots) ? 'disabled' : '' ?>>
                        Proceed to Payment &rarr;
                    </button>
                </form>
            </div>
        </div>
    <?php endif; ?>
</main>

</body>
</html>