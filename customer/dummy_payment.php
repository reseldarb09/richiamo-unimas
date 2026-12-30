<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
date_default_timezone_set('Asia/Kuching');
require_once __DIR__ . '/../includes/db.php';

$orderCode = trim($_GET['code'] ?? '');
if ($orderCode === '') {
    header("Location: cart.php");
    exit;
}

// Fetch order, pickup slot & pending payment details
$stmt = $pdo->prepare("
    SELECT o.*, ps.slot_time,
           p.payment_id, p.payment_method, p.reference_no, p.payment_status
    FROM orders o
    LEFT JOIN pickup_slots ps ON o.slot_id = ps.slot_id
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
        $justPaid = false;

        try {
            $pdo->beginTransaction();

            // Update payment method label with chosen sub-provider if provided
            $finalMethod = $provider !== '' ? "{$order['payment_method']} - {$provider}" : $order['payment_method'];

            $stmtUpdPay = $pdo->prepare("
                UPDATE payments
                SET payment_status = 'Paid',
                    payment_method = ?,
                    paid_at = NOW()
                WHERE payment_id = ? AND payment_status != 'Paid'
            ");
            $stmtUpdPay->execute([$finalMethod, $order['payment_id']]);
            $justPaid = ($stmtUpdPay->rowCount() === 1);

            $stmtUpdOrd = $pdo->prepare("
                UPDATE orders
                SET status = 'Confirmed'
                WHERE order_id = ?
            ");
            $stmtUpdOrd->execute([$order['order_id']]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            die("Payment processing failed. Please try again.");
        }

        // Send confirmation email ONLY if this request just marked the order as Paid
        if ($justPaid) {
            $guestName  = htmlspecialchars($order['guest_name'] ?? $order['customer_name'] ?? 'Customer', ENT_QUOTES, 'UTF-8');
            $guestPhone = htmlspecialchars($order['guest_phone'] ?? $order['customer_phone'] ?? '-', ENT_QUOTES, 'UTF-8');
            $orderCodeSafe = htmlspecialchars($order['order_code'], ENT_QUOTES, 'UTF-8');
            $paymentMethodSafe = htmlspecialchars($finalMethod, ENT_QUOTES, 'UTF-8');
            $pickupTime = !empty($order['slot_time'])
                ? date('d M Y, h:i A', strtotime($order['slot_time']))
                : 'ASAP';

            // Fetch ordered items for this order
            $stmtItems = $pdo->prepare("
                SELECT oi.*, pr.name AS product_name
                FROM order_items oi
                JOIN products pr ON oi.product_id = pr.product_id
                WHERE oi.order_id = ?
            ");
            $stmtItems->execute([$order['order_id']]);
            $orderItems = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

            // Build HTML table rows for each ordered item
            $itemRowsHtml = '';
            foreach ($orderItems as $item) {
                $qty       = (int) ($item['quantity'] ?? 1);
                $lineTotal = number_format((float) $item['unit_price'] * $qty, 2);
                $prodName  = htmlspecialchars($item['product_name'] ?? 'Item', ENT_QUOTES, 'UTF-8');

                $specs = [];
                if (($item['size'] ?? 'N/A') !== 'N/A') $specs[] = $item['size'];
                if (($item['temperature'] ?? 'N/A') !== 'N/A') $specs[] = $item['temperature'];
                if (($item['sweetness'] ?? 'N/A') !== 'N/A') $specs[] = 'Sugar: ' . $item['sweetness'];

                $metaLines = [];
                if (!empty($specs)) {
                    $metaLines[] = htmlspecialchars(implode(' • ', $specs), ENT_QUOTES, 'UTF-8');
                }
                if (!empty($item['special_notes'])) {
                    $metaLines[] = 'Note: ' . htmlspecialchars($item['special_notes'], ENT_QUOTES, 'UTF-8');
                }

                $subTextHtml = !empty($metaLines)
                    ? "<div style='font-size: 12px; color: #786a5e; margin-top: 2px;'>" . implode('<br>', $metaLines) . "</div>"
                    : '';

                $itemRowsHtml .= "
                <tr>
                    <td style='padding: 8px 6px; border-bottom: 1px dashed #e6dfd3; vertical-align: top;'>
                        <strong>{$qty}× {$prodName}</strong>
                        {$subTextHtml}
                    </td>
                    <td style='padding: 8px 6px; border-bottom: 1px dashed #e6dfd3; text-align: right; white-space: nowrap; vertical-align: top;'>
                        RM {$lineTotal}
                    </td>
                </tr>";
            }

            $totalPaidFormatted = number_format((float) $order['total_amount'], 2);

            $to      = 'v.fedillia@gmail.com';
            $subject = "Richiamo Coffee: Receipt for {$order['order_code']}";

            $htmlMsg = "
            <div style='font-family: Arial, sans-serif; color: #241306; max-width: 520px; line-height: 1.5; border: 1px solid #e6dfd3; border-radius: 12px; padding: 18px; background: #ffffff;'>
                <img src='cid:richiamo_logo' alt='Richiamo Coffee' style='width: 140px; height: auto; margin-bottom: 12px;'>
                <p style='margin-top: 0;'>E-mail sent from <strong>Richiamo Coffee</strong>.</p>
                <p>
                    <strong>Order Code:</strong> #{$orderCodeSafe}<br>
                    <strong>Customer's name:</strong> {$guestName}<br>
                    <strong>Customer's phone number:</strong> {$guestPhone}<br>
                    <strong>Payment Method:</strong> {$paymentMethodSafe} (Paid)
                </p>
                <p>
                    Thank you {$guestName} for ordering at Richiamo. Please wait while we are preparing your order.<br>
                    Your selected pick up slot time is <strong>{$pickupTime}</strong>. Please collect your order within 15 minutes.
                </p>

                <div style='background: #faf7f2; border: 1px solid #e6dfd3; border-radius: 10px; padding: 12px; margin-top: 14px;'>
                    <div style='font-weight: bold; font-size: 14px; border-bottom: 1px solid #e6dfd3; padding-bottom: 6px; margin-bottom: 6px;'>
                        Order Details
                    </div>
                    <table style='width: 100%; border-collapse: collapse; font-size: 13px; color: #241306;'>
                        <tbody>
                            {$itemRowsHtml}
                        </tbody>
                        <tfoot>
                            <tr>
                                <td style='padding: 10px 6px 2px; font-weight: bold; font-size: 15px;'>Total Paid</td>
                                <td style='padding: 10px 6px 2px; font-weight: bold; font-size: 15px; text-align: right; white-space: nowrap;'>RM {$totalPaidFormatted}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>";

            $boundary = md5(uniqid((string)time(), true));

            $headers  = "From: Richiamo Coffee <admin@richiamo.my>\r\n";
            $headers .= "Reply-To: v.fedillia@gmail.com \r\n"; // Edit test name here
            $headers .= "MIME-Version: 1.0\r\n";
            $headers .= "Content-Type: multipart/related; boundary=\"{$boundary}\"\r\n";

            // Part 1: HTML Body
            $body  = "--{$boundary}\r\n";
            $body .= "Content-Type: text/html; charset=UTF-8\r\n";
            $body .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
            $body .= $htmlMsg . "\r\n\r\n";

            // Part 2: Embedded JPEG Logo
            $logoPath = __DIR__ . '/../assets/img/richiamoLogo.jpeg';
            if (file_exists($logoPath)) {
                $logoData = chunk_split(base64_encode(file_get_contents($logoPath)));
                $body .= "--{$boundary}\r\n";
                $body .= "Content-Type: image/jpeg; name=\"richiamoLogo.jpeg\"\r\n";
                $body .= "Content-Transfer-Encoding: base64\r\n";
                $body .= "Content-ID: <richiamo_logo>\r\n";
                $body .= "Content-Disposition: inline; filename=\"richiamoLogo.jpeg\"\r\n\r\n";
                $body .= $logoData . "\r\n\r\n";
            }

            $body .= "--{$boundary}--";

            mail($to, $subject, $body, $headers);
        }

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

  .center-img {
    display: block;
    margin-left: auto;
    margin-right: auto;
    max-width: 100%;
    height: auto;
  }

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
    <div style="font-size:0.82rem; color:#6b5c4f;">Order <strong><?= e($order['order_code']) ?></strong> • <?= e($method) ?></div>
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