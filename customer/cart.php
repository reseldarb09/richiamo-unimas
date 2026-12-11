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
    <title>Cart — Richiamo Coffee UNIMAS</title>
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
        .brand-sub { font-size: 13px; color: var(--ink-muted); margin-top: 2px; }
        .pill-btn {
            border: 1px solid var(--border-warm);
            background: var(--surface-white);
            color: var(--ink-espresso);
            padding: 8px 16px;
            border-radius: 999px;
            font-size: 13px;
            font-weight: 600;
            display: inline-block;
            cursor: pointer;
        }
        .pill-btn:hover { background: var(--bg-cream); }

        .page-container {
            max-width: 920px;
            margin: 0 auto;
            padding: 20px 20px 28px;
        }
        .outlet-badge {
            display: inline-block;
            background: var(--badge-cream);
            color: var(--ink-espresso);
            font-size: 13px;
            font-weight: 600;
            padding: 7px 14px;
            border-radius: 999px;
            margin-bottom: 14px;
        }
        .page-title-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 18px;
            gap: 12px;
            flex-wrap: wrap;
        }
        .page-title-row h1 { font-size: 24px; font-weight: 800; }

        .cart-grid {
            display: grid;
            grid-template-columns: 1.55fr 1fr;
            gap: 18px;
            align-items: start;
        }
        @media (max-width: 780px) {
            .cart-grid { grid-template-columns: 1fr; }
        }

        .card-panel {
            background: var(--surface-white);
            border: 1px solid var(--border-warm);
            border-radius: 16px;
            padding: 20px;
        }
        .panel-head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 14px;
        }
        .panel-head h2 { font-size: 18px; font-weight: 800; }

        .cart-row {
            border-top: 1px solid var(--border-warm);
            padding: 16px 0;
            display: flex;
            justify-content: space-between;
            gap: 14px;
            flex-wrap: wrap;
        }
        .cart-row:first-of-type { border-top: none; padding-top: 4px; }
        .item-cat {
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            color: var(--ink-muted);
        }
        .item-name { font-size: 17px; font-weight: 800; margin: 2px 0; }
        .item-unit { font-size: 13px; color: var(--ink-muted); margin-bottom: 8px; }
        .custom-chip {
            background: var(--surface-cream-box);
            color: var(--ink-body);
            font-size: 12px;
            padding: 6px 10px;
            border-radius: 10px;
            margin-bottom: 8px;
        }
        .note-form { display: flex; gap: 8px; flex-wrap: wrap; }
        .note-input {
            border: 1px solid var(--border-warm);
            border-radius: 10px;
            padding: 7px 12px;
            font-size: 12px;
            color: var(--ink-espresso);
            background: var(--surface-white);
            width: 220px;
        }

        .item-right {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            justify-content: space-between;
            gap: 10px;
        }
        .item-subtotal { font-size: 16px; font-weight: 800; }
        .qty-box {
            display: inline-flex;
            align-items: center;
            border: 1px solid var(--border-warm);
            border-radius: 10px;
            overflow: hidden;
        }
        .qty-btn {
            border: none;
            background: var(--bg-cream);
            color: var(--ink-espresso);
            width: 30px;
            height: 30px;
            font-size: 15px;
            font-weight: 700;
            cursor: pointer;
        }
        .qty-val { padding: 0 12px; font-size: 13px; font-weight: 700; }

        .field-label {
            display: block;
            font-size: 13px;
            font-weight: 700;
            margin-bottom: 6px;
            color: var(--ink-espresso);
        }
        .slot-select {
            width: 100%;
            border: 1px solid var(--border-warm);
            border-radius: 12px;
            padding: 11px 14px;
            font-size: 14px;
            color: var(--ink-espresso);
            background: var(--surface-white);
            margin-bottom: 16px;
        }
        .summary-line {
            display: flex;
            justify-content: space-between;
            font-size: 14px;
            color: var(--ink-body);
            margin-bottom: 10px;
        }
        .summary-total {
            display: flex;
            justify-content: space-between;
            font-size: 18px;
            font-weight: 800;
            border-top: 1px solid var(--border-warm);
            padding-top: 14px;
            margin-top: 12px;
            margin-bottom: 18px;
        }
        .btn-primary-dark {
            width: 100%;
            background: var(--ink-espresso);
            color: var(--surface-white);
            border: none;
            border-radius: 12px;
            padding: 13px 16px;
            font-size: 15px;
            font-weight: 700;
            cursor: pointer;
            display: inline-block;
            text-align: center;
        }
        .btn-primary-dark:hover { background: #381e0b; }
        .btn-primary-dark:disabled { background: #9e9389; cursor: not-allowed; }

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
    </style>
</head>
<body>

<header class="top-header">
    <div class="top-header-inner">
        <div>
            <div class="brand-title">RICHIAMO COFFEE</div>
            <div class="brand-sub">UNIMAS Campus Pickup</div>
        </div>
        <a href="account.php" class="pill-btn">Login</a>
    </div>
</header>

<main class="page-container">
    <div class="outlet-badge">UNIMAS Outlet &bull; Pickup in 15&ndash;20 mins</div>

    <div class="page-title-row">
        <h1>Your Cart (<?= $cartCount ?>)</h1>
        <a href="menu.php#menu-section" class="pill-btn">&larr; Back to Menu</a>
    </div>

    <?php if (empty($_SESSION['cart'])): ?>
        <div class="card-panel" style="text-align:center; padding: 44px 20px;">
            <p style="color: var(--ink-muted); font-size: 15px; margin-bottom: 18px;">Your pickup cart is empty.</p>
            <a href="menu.php#menu-section" class="btn-primary-dark" style="width:auto; padding: 12px 24px;">Explore Menu</a>
        </div>
    <?php else: ?>
        <div class="cart-grid">
            <div class="card-panel">
                <div class="panel-head">
                    <h2>Selected Items</h2>
                    <form method="POST" action="cart.php">
                        <input type="hidden" name="action" value="clear">
                        <button type="submit" class="pill-btn">Clear all</button>
                    </form>
                </div>

                <?php foreach ($_SESSION['cart'] as $key => $item): ?>
                    <div class="cart-row">
                        <div>
                            <div class="item-cat"><?= htmlspecialchars($item['category']) ?></div>
                            <div class="item-name"><?= htmlspecialchars($item['name']) ?></div>
                            <div class="item-unit">RM <?= number_format((float) $item['price'], 2) ?> each</div>

                            <?php if (!empty($item['note'])): ?>
                                <div class="custom-chip"><?= htmlspecialchars($item['note']) ?></div>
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
                                <button type="submit" class="pill-btn">Save</button>
                            </form>
                        </div>

                        <div class="item-right">
                            <span class="item-subtotal">RM <?= number_format((float) $item['price'] * (int) $item['quantity'], 2) ?></span>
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
                                    <button type="submit" class="pill-btn">Remove</button>
                                </form>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="card-panel">
                <h2 style="font-size: 18px; font-weight: 800; margin-bottom: 14px;">Pickup Summary</h2>
                <form method="POST" action="checkout.php">
                    <label for="slot_id" class="field-label">Select Pickup Slot</label>
                    <select id="slot_id" name="slot_id" class="slot-select" required>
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

                    <div class="summary-line">
                        <span>Outlet</span>
                        <span>Richiamo UNIMAS</span>
                    </div>
                    <div class="summary-line">
                        <span>Pickup Window</span>
                        <span>15&ndash;20 mins</span>
                    </div>
                    <div class="summary-line">
                        <span>Subtotal</span>
                        <span>RM <?= number_format($subtotal, 2) ?></span>
                    </div>

                    <div class="summary-total">
                        <span>Total</span>
                        <span>RM <?= number_format($subtotal, 2) ?></span>
                    </div>

                    <button type="submit" class="btn-primary-dark" <?= empty($slots) ? 'disabled' : '' ?>>
                        Proceed to Payment &rarr;
                    </button>
                </form>
            </div>
        </div>
    <?php endif; ?>
</main>

<nav class="bottom-nav" aria-label="Primary">
    <div class="bottom-nav-inner">
        <a href="../index.php" class="bottom-nav-item">Home</a>
        <a href="menu.php" class="bottom-nav-item">Menu</a>
        <a href="cart.php" class="bottom-nav-item active">Cart (<?= $cartCount ?>)</a>
        <a href="orders.php" class="bottom-nav-item">Orders</a>
        <a href="account.php" class="bottom-nav-item">Profile</a>
    </div>
</nav>

</body>
</html>