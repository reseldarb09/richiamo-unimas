<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
date_default_timezone_set('Asia/Kuching');
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

// Customers must log in before checkout, so every order has a name, phone and email
// for the receipt and order emails. Guests are sent to login and then back to the cart.
if (!isset($_SESSION['user_id'])) {
    flash('info', 'Please log in or create an account to check out. Your cart is saved.');
    redirect(BASE_PATH . '/customer/login.php?next=cart');
}
if (($_SESSION['role'] ?? '') !== 'customer') {
    redirect(homeForRole($_SESSION['role'] ?? ''));   // staff accounts do not place orders
}
$stmtMe = $pdo->prepare('SELECT full_name, email, phone FROM users WHERE user_id = ?');
$stmtMe->execute([(int) $_SESSION['user_id']]);
$customer = $stmtMe->fetch() ?: ['full_name' => $_SESSION['full_name'] ?? 'Customer', 'email' => '', 'phone' => ''];

if (!isset($_SESSION['cart']) or !is_array($_SESSION['cart']) or empty($_SESSION['cart'])) {
    header("Location: cart.php");
    exit;
}

// Preserve chosen pickup time from cart.php in session across page reloads/validation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['proceed_to_checkout'])) {
    $_SESSION['checkout_pickup_time'] = trim($_POST['custom_pickup_time'] ?? date('H:i'));
    $_SESSION['checkout_slot_id']     = (int) ($_POST['slot_id'] ?? 1);
}

$chosenTime24 = $_SESSION['checkout_pickup_time'] ?? date('H:i');
if (!preg_match('/^\d{2}:\d{2}$/', $chosenTime24)) {
    $chosenTime24 = date('H:i');
}
$pickupDatetimeStr = date('Y-m-d') . ' ' . $chosenTime24 . ':00';
$pickupDisplay     = date('d M Y, h:i A', strtotime($pickupDatetimeStr));

$subtotal = 0.0;
$itemCount = 0;
foreach ($_SESSION['cart'] as $item) {
    $qty = (int) ($item['quantity'] ?? 1);
    $subtotal += (float) ($item['price'] ?? 0) * $qty;
    $itemCount += $qty;
}

$errorMsg = '';

// Handle Final Payment Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_payment'])) {
    $paymentMethod = trim($_POST['payment_method'] ?? 'E-Wallet');
    $validMethods  = ['E-Wallet', 'Online Banking (FPX)', 'Debit / Credit Card', 'Pay at Counter'];
    if (!in_array($paymentMethod, $validMethods, true)) {
        $paymentMethod = 'E-Wallet';
    }

    $guestName  = trim($_POST['guest_name'] ?? '');
    $guestPhone = trim($_POST['guest_phone'] ?? '');
    $userId     = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;

    if (!$userId && $guestName === '') {
        $errorMsg = 'Please enter your name for pickup call-out.';
    } else {
        try {
            $pdo->beginTransaction();

            // 1. Find or create matching pickup_slots row for today's chosen time
            $stmtSlot = $pdo->prepare("SELECT slot_id FROM pickup_slots WHERE slot_time = ? LIMIT 1");
            $stmtSlot->execute([$pickupDatetimeStr]);
            $slotId = $stmtSlot->fetchColumn();

            if (!$slotId) {
                $stmtNewSlot = $pdo->prepare("INSERT INTO pickup_slots (slot_time, capacity) VALUES (?, 15)");
                $stmtNewSlot->execute([$pickupDatetimeStr]);
                $slotId = (int) $pdo->lastInsertId();
            } else {
                $slotId = (int) $slotId;
            }

            // 2. Generate unique order code & insert into orders
            $orderCode   = 'RC-' . random_int(1000, 9999);
            $orderStatus = ($paymentMethod === 'Pay at Counter') ? 'Pending Payment' : 'Confirmed';

            $stmtOrder = $pdo->prepare("
                INSERT INTO orders (order_code, user_id, slot_id, total_amount, status)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmtOrder->execute([$orderCode, $userId, $slotId, round($subtotal, 2), $orderStatus]);
            $orderId = (int) $pdo->lastInsertId();

            // 3. Insert each cart line into order_items
            $stmtItem = $pdo->prepare("
                INSERT INTO order_items (order_id, product_id, quantity, unit_price, temperature, size, sweetness, special_notes)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");

            foreach ($_SESSION['cart'] as $line) {
                $isFood = (($line['category'] ?? '') === 'Food');
                $opts   = $line['options'] ?? [];

                $size      = $isFood ? 'N/A' : ($opts['size'] ?? 'Regular');
                $temp      = $isFood ? 'N/A' : ($opts['temperature'] ?? 'Iced');
                $sweetness = $isFood ? 'N/A' : ($opts['sugar'] ?? '50%');

                // Combine extra drink options + customer notes for barista visibility
                $noteParts = [];
                if (!$isFood) {
                    if (!empty($opts['ice']) && $opts['ice'] !== 'Normal ice') {
                        $noteParts[] = $opts['ice'];
                    }
                    if (!empty($opts['milk']) && $opts['milk'] !== 'Fresh milk') {
                        $noteParts[] = $opts['milk'];
                    }
                    if (!empty($opts['extra_shot'])) {
                        $noteParts[] = 'Extra shot';
                    }
                    if (!empty($opts['cream_topping'])) {
                        $noteParts[] = 'Cream topping';
                    }
                }
                $rawInstr = trim($opts['special_instructions'] ?? '');
                if ($rawInstr !== '') {
                    $noteParts[] = $rawInstr;
                }
                if (!$userId && $guestName !== '') {
                    $contact = $guestPhone !== '' ? " ({$guestPhone})" : '';
                    $noteParts[] = "Pickup for: {$guestName}{$contact}";
                }

                $finalNotes = !empty($noteParts) ? implode(' | ', $noteParts) : null;

                $stmtItem->execute([
                    $orderId,
                    (int) $line['product_id'],
                    (int) ($line['quantity'] ?? 1),
                    round((float) $line['price'], 2),
                    $temp,
                    $size,
                    $sweetness,
                    $finalNotes,
                ]);
            }

            // 4. Insert payment record
            $payStatus = 'Pending';
            $paidAt = null;
            $refNo     = 'REF-' . date('YmdHis') . '-' . random_int(10, 99);

            $stmtPay = $pdo->prepare("
                INSERT INTO payments (order_id, payment_method, reference_no, amount, payment_status, paid_at)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmtPay->execute([$orderId, $paymentMethod, $refNo, round($subtotal, 2), $payStatus, $paidAt]);

            $pdo->commit();

            // Save order code in session so guest or logged-in user can track it on order.php
            if (!isset($_SESSION['recent_order_codes']) or !is_array($_SESSION['recent_order_codes'])) {
                $_SESSION['recent_order_codes'] = [];
            }
            array_unshift($_SESSION['recent_order_codes'], $orderCode);

            // Clear cart & temporary checkout pickup session
            $_SESSION['cart'] = [];
            unset($_SESSION['checkout_pickup_time'], $_SESSION['checkout_slot_id']);

            if ($paymentMethod === 'Pay at Counter') {
               header("Location: order.php?code=" . urlencode($orderCode));
            } else {
              header("Location: dummy_payment.php?code=" . urlencode($orderCode));
            }
            exit;
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errorMsg = 'Could not complete order: ' . $e->getMessage();
        }
    }
}

$pageTitle = 'Checkout – Richiamo Coffee UNIMAS';
$activeNav = 'cart';
require_once __DIR__ . '/../includes/header.php';
?>

<style>
  .checkout-panel {
    background: #ffffff;
    border: 1px solid #e6dfd3;
    border-radius: 14px;
    padding: 14px;
    margin-bottom: 14px;
  }
  .pay-option {
    display: flex;
    align-items: center;
    gap: 10px;
    border: 1px solid #dcd3c4;
    border-radius: 10px;
    padding: 10px 12px;
    margin-bottom: 8px;
    cursor: pointer;
    font-size: 0.86rem;
    font-weight: 600;
  }
  .pay-option:has(input:checked) {
    border-color: #241306;
    background: #faf7f2;
  }
  .field-input {
    width: 100%;
    border: 1px solid #dcd3c4;
    border-radius: 10px;
    padding: 9px 11px;
    font-size: 0.85rem;
    margin-top: 4px;
    margin-bottom: 10px;
  }
  .summary-line {
    display: flex;
    justify-content: space-between;
    font-size: 0.84rem;
    padding: 6px 0;
    border-bottom: 1px dashed #eee6d8;
  }
  .summary-line:last-child {
    border-bottom: none;
  }
</style>

<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
  <h1 style="font-size:1.2rem;">Confirm &amp; Pay</h1>
  <a href="<?= $basePath ?>/customer/cart.php" style="font-size:0.82rem; color:var(--roast); font-weight:600;">&larr; Edit Cart</a>
</div>

<?php if ($errorMsg !== ''): ?>
  <div style="background:#fee2e2; color:#991b1b; border:1px solid #fecaca; border-radius:10px; padding:10px 12px; font-size:0.84rem; margin-bottom:12px;">
    <?= e($errorMsg) ?>
  </div>
<?php endif; ?>

<form method="POST" action="checkout.php">
  <input type="hidden" name="confirm_payment" value="1">

  <div class="checkout-panel">
    <h2 style="font-size:0.96rem; margin-bottom:8px;">Pickup Details</h2>
    <div style="background:#faf7f2; border-radius:10px; padding:10px; font-size:0.84rem; margin-bottom:10px;">
      <div><strong>Outlet:</strong> Richiamo Coffee UNIMAS</div>
      <div><strong>Pickup Time:</strong> <?= e($pickupDisplay) ?></div>
    </div>

    <div style="font-size:0.84rem; color:#3d2f24;">
      Ordering as <strong><?= e($customer['full_name']) ?></strong><br>
      <span style="color:#7a6a5c;">Your receipt and order updates go to <?= e($customer['email']) ?>.</span>
    </div>
  </div>

  <div class="checkout-panel">
    <h2 style="font-size:0.96rem; margin-bottom:8px;">Payment Method</h2>

    <label class="pay-option">
      <input type="radio" name="payment_method" value="E-Wallet" checked>
      <span>E-Wallet (Touch 'n Go / Sarawak Pay / GrabPay)</span>
    </label>
    <label class="pay-option">
      <input type="radio" name="payment_method" value="Online Banking (FPX)">
      <span>Online Banking (FPX)</span>
    </label>
    <label class="pay-option">
      <input type="radio" name="payment_method" value="Debit / Credit Card">
      <span>Debit / Credit Card</span>
    </label>
    <label class="pay-option" style="margin-bottom:0;">
      <input type="radio" name="payment_method" value="Pay at Counter">
      <span>Pay at Counter upon Pickup</span>
    </label>
  </div>

  <div class="checkout-panel">
    <h2 style="font-size:0.96rem; margin-bottom:8px;">Order Summary (<?= $itemCount ?> items)</h2>

    <?php foreach ($_SESSION['cart'] as $item): ?>
      <div class="summary-line">
        <div>
          <strong><?= (int)$item['quantity'] ?>&times; <?= e($item['name']) ?></strong>
          <?php if (!empty($item['note'])): ?>
            <div style="font-size:0.74rem; color:var(--text-muted);"><?= e($item['note']) ?></div>
          <?php endif; ?>
        </div>
        <div style="font-weight:700;">
          RM <?= number_format((float)$item['price'] * (int)$item['quantity'], 2) ?>
        </div>
      </div>
    <?php endforeach; ?>

    <div style="display:flex; justify-content:space-between; font-size:1rem; font-weight:800; border-top:1px solid #eee6d8; padding-top:10px; margin-top:8px;">
      <span>Total Payable</span>
      <span>RM <?= number_format($subtotal, 2) ?></span>
    </div>
  </div>

  <button type="submit" class="btn btn-dark btn-block" style="padding:12px 16px; font-size:0.92rem;">
    Place Order &amp; Pay RM <?= number_format($subtotal, 2) ?>
  </button>
</form>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>