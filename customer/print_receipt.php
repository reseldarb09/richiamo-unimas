<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Asia/Kuching');

require_once __DIR__ . '/../includes/db.php';

$userId = (int)($_SESSION['user_id'] ?? 0);
$recentCodes = $_SESSION['recent_order_codes'] ?? [];

$orderCode = trim($_GET['code'] ?? '');

if ($orderCode === '') {
    die("Invalid order code.");
}

// Retrieve order and payment details
$stmt = $pdo->prepare("
    SELECT
        o.*,
        ps.slot_time,
        p.payment_method,
        p.payment_status,
        p.reference_no,
        p.paid_at
    FROM orders o
    LEFT JOIN pickup_slots ps ON o.slot_id = ps.slot_id
    LEFT JOIN payments p ON o.order_id = p.order_id
    WHERE o.order_code = ?
    AND p.payment_status = 'Paid'
    LIMIT 1
");

$stmt->execute([$orderCode]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    die("Paid order not found.");
}

// Check order ownership
$isOwner = $userId > 0 && (int)$order['user_id'] === $userId;

$isRecentOrder = is_array($recentCodes)
    && in_array($orderCode, $recentCodes, true);

if (!$isOwner && !$isRecentOrder) {
    http_response_code(403);
    die("You are not authorized to view this receipt.");
}

// Retrieve ordered products
$stmtItems = $pdo->prepare("
    SELECT
        oi.*,
        pr.name AS product_name
    FROM order_items oi
    JOIN products pr ON oi.product_id = pr.product_id
    WHERE oi.order_id = ?
");

$stmtItems->execute([$order['order_id']]);
$items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Receipt - <?= e($order['order_code']) ?></title>

<style>

body {
    font-family: Arial, sans-serif;
    background: #f5f1eb;
    color: #241306;
    padding: 25px;
}

.receipt {
    max-width: 650px;
    margin: auto;
    background: white;
    padding: 35px;
    border-radius: 12px;
    box-shadow: 0 5px 20px rgba(0,0,0,0.06);
}

.header {
    text-align: center;
    border-bottom: 2px dashed #8b5e3c;
    padding-bottom: 20px;
}

.header h1 {
    color: #6b4226;
    margin-bottom: 5px;
}

.success {
    color: #15803d;
    font-weight: bold;
}

.section {
    margin-top: 22px;
}

.info-row {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    padding: 9px 0;
    border-bottom: 1px solid #eee;
    font-size: 14px;
}

.items {
    width: 100%;
    border-collapse: collapse;
    margin-top: 12px;
}

.items th,
.items td {
    text-align: left;
    padding: 11px 5px;
    border-bottom: 1px solid #eee;
    font-size: 13px;
}

.items th:last-child,
.items td:last-child {
    text-align: right;
}

.item-specs {
    font-size: 11px;
    color: #786a5e;
    margin-top: 4px;
}

.total {
    display: flex;
    justify-content: space-between;
    font-size: 20px;
    font-weight: bold;
    color: #6b4226;
    padding-top: 18px;
    margin-top: 15px;
    border-top: 2px dashed #8b5e3c;
}

.footer {
    text-align: center;
    margin-top: 35px;
    font-size: 12px;
    color: #777;
}

.print-btn {
    display: block;
    margin: 25px auto;
    padding: 12px 25px;
    background: #6b4226;
    color: white;
    border: none;
    border-radius: 8px;
    cursor: pointer;
    font-weight: bold;
}

@media print {

    body {
        background: white;
        padding: 0;
    }

    .receipt {
        box-shadow: none;
        max-width: 100%;
        padding: 15px;
    }

    .print-btn {
        display: none;
    }

    @page {
        size: A4;
        margin: 15mm;
    }
}

</style>
</head>

<body>

<div class="receipt">

    <div class="header">

        <h1>RICHIAMO COFFEE</h1>

        <p>UNIMAS Coffee Bar</p>

        <h2>PAYMENT RECEIPT</h2>

        <div class="success">
            PAYMENT SUCCESSFUL
        </div>

    </div>

    <div class="section">

        <h3>Transaction Details</h3>

        <div class="info-row">
            <span>Order Code</span>
            <strong><?= e($order['order_code']) ?></strong>
        </div>

        <div class="info-row">
            <span>Order Date</span>
            <strong>
                <?= date('d M Y, h:i A', strtotime($order['created_at'])) ?>
            </strong>
        </div>

        <div class="info-row">
            <span>Reference Number</span>
            <strong><?= e($order['reference_no']) ?></strong>
        </div>

        <div class="info-row">
            <span>Payment Method</span>
            <strong><?= e($order['payment_method']) ?></strong>
        </div>

        <div class="info-row">
            <span>Payment Date</span>
            <strong>
                <?= !empty($order['paid_at'])
                    ? date('d M Y, h:i A', strtotime($order['paid_at']))
                    : 'N/A' ?>
            </strong>
        </div>

        <div class="info-row">
            <span>Payment Status</span>
            <strong style="color:#15803d;">PAID</strong>
        </div>

        <div class="info-row">
            <span>Pickup Time</span>
            <strong>
                <?= !empty($order['slot_time'])
                    ? date('d M Y, h:i A', strtotime($order['slot_time']))
                    : 'ASAP' ?>
            </strong>
        </div>

    </div>

    <div class="section">

        <h3>Ordered Items</h3>

        <table class="items">

            <thead>
                <tr>
                    <th>Item</th>
                    <th>Qty</th>
                    <th>Price</th>
                </tr>
            </thead>

            <tbody>

            <?php foreach ($items as $item):

                $quantity = (int)$item['quantity'];
                $subtotal = (float)$item['unit_price'] * $quantity;

                $specs = [];

                if (!empty($item['size']) && $item['size'] !== 'N/A') {
                    $specs[] = $item['size'];
                }

                if (!empty($item['temperature']) && $item['temperature'] !== 'N/A') {
                    $specs[] = $item['temperature'];
                }

                if (!empty($item['sweetness']) && $item['sweetness'] !== 'N/A') {
                    $specs[] = 'Sugar: ' . $item['sweetness'];
                }

            ?>

                <tr>

                    <td>
                        <strong><?= e($item['product_name']) ?></strong>

                        <?php if (!empty($specs)): ?>
                            <div class="item-specs">
                                <?= e(implode(' • ', $specs)) ?>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($item['special_notes'])): ?>
                            <div class="item-specs">
                                Note: <?= e($item['special_notes']) ?>
                            </div>
                        <?php endif; ?>
                    </td>

                    <td><?= $quantity ?></td>

                    <td>
                        RM <?= number_format($subtotal, 2) ?>
                    </td>

                </tr>

            <?php endforeach; ?>

            </tbody>

        </table>

    </div>

    <div class="total">

        <span>TOTAL PAID</span>

        <span>
            RM <?= number_format((float)$order['total_amount'], 2) ?>
        </span>

    </div>

    <div class="footer">

        <p><strong>Thank you for choosing Richiamo Coffee!</strong></p>

        <p>
            This is a computer-generated mock payment receipt.
        </p>

        <p>
            Please present your order code when collecting your order.
        </p>

    </div>

    <button class="print-btn" onclick="window.print()">
        Download / Print PDF Receipt
    </button>

</div>

</body>
</html>