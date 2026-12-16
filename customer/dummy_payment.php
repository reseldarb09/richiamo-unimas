<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
date_default_timezone_set('Asia/Kuching');
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/mailer.php';

$orderCode = trim($_GET['code'] ?? '');
if ($orderCode === '') {
    header("Location: cart.php");
    exit;
}

// Fetch order & pending payment details
$stmt = $pdo->prepare("
    SELECT o.order_id, o.order_code, o.total_amount, o.status AS order_status,
           p.payment_id, p.payment_method, p.reference_no, p.payment_status
    FROM orders o
    JOIN payments p ON o.order_id = p.order_id
    WHERE o.order_code = ?
    LIMIT 1
");
$stmt->execute([$orderCode]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    die("Order not found.");
}

// If already paid, go straight to receipt/tracking
if ($order['payment_status'] === 'Paid') {
    header("Location: order.php?code=" . urlencode($orderCode));
    exit;
}

// Handle Simulated Gateway Response
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['gateway_action'])) {
    $action   = $_POST['gateway_action']; // 'approve' or 'fail'
    $provider = trim($_POST['provider_detail'] ?? ''); // e.g. 'Maybank2u' or 'Touch n Go'

    if ($action === 'approve') {
        $pdo->beginTransaction();

        // Update payment method label with chosen sub-provider if provided
        $finalMethod = $provider !== '' ? "{$order['payment_method']} - {$provider}" : $order['payment_method'];

        $stmtUpdPay = $pdo->prepare("
            UPDATE payments
            SET payment_status = 'Paid',
                payment_method = ?,
                paid_at = NOW()
            WHERE payment_id = ?
        ");
        $stmtUpdPay->execute([$finalMethod, $order['payment_id']]);

        $stmtUpdOrd = $pdo->prepare("
            UPDATE orders
            SET status = 'Confirmed'
            WHERE order_id = ?
        ");
        $stmtUpdOrd->execute([$order['order_id']]);

        $pdo->commit();

        header("Location: order.php?code=" . urlencode($orderCode) . "&paid=1");
        exit;
    } else {
        // Mark payment as Failed (Order remains Pending Payment so user can retry)
        $stmtFail = $pdo->prepare("UPDATE payments SET payment_status = 'Failed' WHERE payment_id = ?");
        $stmtFail->execute([$order['payment_id']]);

        header("Location: dummy_payment.php?code=" . urlencode($orderCode) . "&error=declined");
        exit;
    }
}

$method = $order['payment_method'];
$pageTitle = 'Sandbox Payment Gateway – Richiamo Coffee';
require_once __DIR__ . '/../includes/header.php';
?>

<style>
  .gw-card {
    max-width: 440px;
    margin: 16px auto;
    background: #ffffff;
    border: 1px solid #e6dfd3;
    border-radius: 16px;
    padding: 18px;
    box-shadow: 0 6px 20px rgba(36, 19, 6, 0.06);
  }
  .gw-badge {
    display: inline-block;
    background: #fef3c7;
    color: #92400e;
    font-size: 0.72rem;
    font-weight: 700;
    padding: 3px 8px;
    border-radius: 6px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
  }
  .gw-amount {
    font-size: 1.6rem;
    font-weight: 800;
    color: #241306;
    margin: 6px 0;
  }
  .gw-input, .gw-select {
    width: 100%;
    border: 1px solid #dcd3c4;
    border-radius: 10px;
    padding: 10px 12px;
    font-size: 0.88rem;
    margin-top: 5px;
    margin-bottom: 12px;
  }
  .qr-mock {
    width: 140px;
    height: 140px;
    margin: 12px auto;
    border: 2px dashed #241306;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 0.78rem;
    font-weight: 700;
    text-align: center;
    background: #faf7f2;
    color: #241306;
  }
  .btn-approve {
    width: 100%;
    background: #15803d;
    color: #fff;
    border: none;
    border-radius: 10px;
    padding: 12px;
    font-weight: 700;
    font-size: 0.9rem;
    cursor: pointer;
    margin-bottom: 8px;
  }
  .btn-fail {
    width: 100%;
    background: #fee2e2;
    color: #991b1b;
    border: 1px solid #fecaca;
    border-radius: 10px;
    padding: 10px;
    font-weight: 600;
    font-size: 0.84rem;
    cursor: pointer;
  }
</style>

<div class="gw-card">
  <div style="display:flex; justify-content:space-between; align-items:center;">
    <span class="gw-badge">Test Sandbox Mode</span>
    <span style="font-size:0.78rem; color:#6b5c4f;">Ref: <?= e($order['reference_no']) ?></span>
  </div>

  <div style="margin-top:10px; border-bottom:1px solid #eee6d8; padding-bottom:10px;">
    <div style="font-size:0.82rem; color:#6b5c4f;">Order <strong><?= e($order['order_code']) ?></strong> &bull; <?= e($method) ?></div>
    <div class="gw-amount">RM <?= number_format((float)$order['total_amount'], 2) ?></div>
  </div>

  <?php if (isset($_GET['error']) && $_GET['error'] === 'declined'): ?>
    <div style="background:#fee2e2; color:#991b1b; padding:10px; border-radius:8px; font-size:0.82rem; margin:12px 0;">
      Simulated payment failed or was cancelled. You may retry below.
    </div>
  <?php endif; ?>

  <form method="POST" action="dummy_payment.php?code=<?= urlencode($orderCode) ?>" style="margin-top:14px;">

    <?php if ($method === 'E-Wallet'): ?>
      <!-- E-WALLET MOCK UI -->
      <label style="font-size:0.82rem; font-weight:700;">Select E-Wallet Provider</label>
      <select name="provider_detail" class="gw-select">
        <option value="Touch 'n Go eWallet">Touch 'n Go eWallet</option>
        <option value="S Pay Global (Sarawak Pay)">S Pay Global (Sarawak Pay)</option>
        <option value="GrabPay">GrabPay</option>
        <option value="DuitNow QR">DuitNow QR</option>
      </select>
      <div class="qr-mock">
        [ SIMULATED QR ]<br>Scan or Click Approve
      </div>

    <?php elseif ($method === 'Online Banking (FPX)'): ?>
      <!-- FPX BANKING MOCK UI -->
      <label style="font-size:0.82rem; font-weight:700;">Select FPX Bank</label>
      <select name="provider_detail" class="gw-select">
        <option value="Maybank2u">Maybank2u</option>
        <option value="CIMB Clicks">CIMB Clicks</option>
        <option value="Bank Islam">Bank Islam</option>
        <option value="Public Bank">Public Bank</option>
        <option value="RHB Now">RHB Now</option>
      </select>
      <div style="background:#faf7f2; padding:10px; border-radius:8px; font-size:0.8rem; margin-bottom:12px;">
        <strong>Mock FPX Login:</strong> You will be authenticated automatically as <em>student_test@unimas.my</em>.
      </div>

    <?php elseif ($method === 'Debit / Credit Card'): ?>
      <!-- CARD MOCK UI -->
      <input type="hidden" name="provider_detail" value="Visa •••• 4242">
      <label style="font-size:0.82rem; font-weight:700;">Test Card Number</label>
      <input type="text" class="gw-input" value="4242 4242 4242 4242" readonly>

      <div style="display:flex; gap:10px;">
        <div style="flex:1;">
          <label style="font-size:0.82rem; font-weight:700;">Expiry</label>
          <input type="text" class="gw-input" value="12/28" readonly>
        </div>
        <div style="flex:1;">
          <label style="font-size:0.82rem; font-weight:700;">CVV</label>
          <input type="text" class="gw-input" value="123" readonly>
        </div>
      </div>
    <?php endif; ?>

    <button type="submit" name="gateway_action" value="approve" class="btn-approve">
      Simulate Successful Payment
    </button>
    <button type="submit" name="gateway_action" value="fail" class="btn-fail">
      Simulate Failed / Cancelled Payment
    </button>
  </form>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>