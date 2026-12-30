<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
date_default_timezone_set('Asia/Kuching');
require_once __DIR__ . '/../includes/db.php';

$pageTitle = 'My Orders – Richiamo Coffee UNIMAS';
$activeNav = 'orders';
require_once __DIR__ . '/../includes/header.php';

$userId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
$recentCodes = $_SESSION['recent_order_codes'] ?? [];
if (!is_array($recentCodes)) {
    $recentCodes = [];
}

$highlightCode = trim($_GET['code'] ?? '');
if ($highlightCode !== '' && !in_array($highlightCode, $recentCodes, true)) {
    array_unshift($recentCodes, $highlightCode);
    $_SESSION['recent_order_codes'] = array_slice($recentCodes, 0, 10);
}

// Fetch orders belonging to logged-in user OR placed in current browser session
$orders = [];
try {
    if ($userId > 0 && !empty($recentCodes)) {
        $placeholders = implode(',', array_fill(0, count($recentCodes), '?'));
        $sql = "
            SELECT o.*, ps.slot_time, p.payment_method, p.payment_status, p.reference_no
            FROM orders o
            LEFT JOIN pickup_slots ps ON o.slot_id = ps.slot_id
            LEFT JOIN payments p ON o.order_id = p.order_id
            WHERE o.user_id = ? OR o.order_code IN ($placeholders)
            ORDER BY o.created_at DESC
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute(array_merge([$userId], $recentCodes));
        $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($userId > 0) {
        $stmt = $pdo->prepare("
            SELECT o.*, ps.slot_time, p.payment_method, p.payment_status, p.reference_no
            FROM orders o
            LEFT JOIN pickup_slots ps ON o.slot_id = ps.slot_id
            LEFT JOIN payments p ON o.order_id = p.order_id
            WHERE o.user_id = ?
            ORDER BY o.created_at DESC
        ");
        $stmt->execute([$userId]);
        $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } elseif (!empty($recentCodes)) {
        $placeholders = implode(',', array_fill(0, count($recentCodes), '?'));
        $stmt = $pdo->prepare("
            SELECT o.*, ps.slot_time, p.payment_method, p.payment_status, p.reference_no
            FROM orders o
            LEFT JOIN pickup_slots ps ON o.slot_id = ps.slot_id
            LEFT JOIN payments p ON o.order_id = p.order_id
            WHERE o.order_code IN ($placeholders)
            ORDER BY o.created_at DESC
        ");
        $stmt->execute($recentCodes);
        $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (PDOException $e) {
    $orders = [];
}

// Fetch line items for displayed orders
$itemsByOrder = [];
if (!empty($orders)) {
    $orderIds = array_column($orders, 'order_id');
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
    $stmtItems = $pdo->prepare("
        SELECT oi.*, pr.name AS product_name, pr.category
        FROM order_items oi
        JOIN products pr ON oi.product_id = pr.product_id
        WHERE oi.order_id IN ($placeholders)
    ");
    $stmtItems->execute($orderIds);
    foreach ($stmtItems->fetchAll(PDO::FETCH_ASSOC) as $item) {
        $itemsByOrder[$item['order_id']][] = $item;
    }
}

$steps = ['Confirmed', 'Preparing', 'Ready for Pickup', 'Completed'];
?>

<style>
  .order-card {
    background: #ffffff;
    border: 1px solid #e6dfd3;
    border-radius: 14px;
    padding: 14px;
    margin-bottom: 14px;
  }
  .order-card.highlighted {
    border: 2px solid #241306;
    box-shadow: 0 6px 18px rgba(36, 19, 6, 0.08);
  }
  .order-head {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 8px;
    padding-bottom: 10px;
    border-bottom: 1px solid #eee6d8;
    margin-bottom: 10px;
  }
  .order-code {
    font-size: 1.05rem;
    font-weight: 800;
    color: #241306;
  }
  .status-pill {
    display: inline-block;
    padding: 4px 10px;
    border-radius: 999px;
    font-size: 0.74rem;
    font-weight: 700;
    background: #f6ebd8;
    color: #241306;
  }
  .status-pill.ready {
    background: #dcfce7;
    color: #166534;
  }
  .status-pill.completed {
    background: #e5e7eb;
    color: #374151;
  }
  .status-pill.cancelled {
    background: #fee2e2;
    color: #991b1b;
  }
  .tracker-bar {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 4px;
    margin: 10px 0 12px;
  }
  .tracker-step {
    text-align: center;
    font-size: 0.68rem;
    font-weight: 700;
    color: #9ca3af;
  }
  .tracker-step .bar {
    height: 6px;
    border-radius: 999px;
    background: #e6dfd3;
    margin-bottom: 4px;
  }
  .tracker-step.done {
    color: #241306;
  }
  .tracker-step.done .bar {
    background: #241306;
  }
  .tracker-step.ready-step.done .bar {
    background: #16a34a;
  }
  .order-meta-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 8px;
    background: #faf7f2;
    border-radius: 10px;
    padding: 10px;
    font-size: 0.78rem;
    margin-bottom: 10px;
  }
  .order-item-line {
    padding: 8px 0;
    border-bottom: 1px dashed #eee6d8;
    font-size: 0.84rem;
  }
  .order-item-line:last-child {
    border-bottom: none;
  }
  .item-specs {
    font-size: 0.75rem;
    color: #786a5e;
    margin-top: 2px;
  }
</style>

<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
  <div>
    <h1 style="font-size:1.2rem; margin-bottom:2px;">My Pickup Orders</h1>
    <p style="font-size:0.8rem; color:var(--text-muted);">Live status updates from UNIMAS Coffee Bar</p>
  </div>
  <div style="display:flex; gap:6px;">
    <a href="<?= $basePath ?>/customer/order.php" class="cat-chip" style="padding:5px 10px; font-size:0.76rem;">&#8635; Refresh</a>
    <a href="<?= $basePath ?>/customer/menu.php" class="cat-chip active" style="padding:5px 10px; font-size:0.76rem;">+ Order</a>
  </div>
</div>

<?php if ($highlightCode !== ''): ?>
  <div style="background:#dcfce7; color:#166534; border:1px solid #bbf7d0; border-radius:12px; padding:10px 12px; font-size:0.84rem; font-weight:600; margin-bottom:12px;">
    Order <strong>#<?= e($highlightCode) ?></strong> sent to the barista queue! Show this order code at the UNIMAS counter upon pickup.
  </div>
<?php endif; ?>

<?php if (empty($orders)): ?>
  <div class="order-card" style="text-align:center; padding:32px 16px;">
    <p style="color:var(--text-muted); font-size:0.88rem; margin-bottom:14px;">You have no pickup orders yet.</p>
    <a href="<?= $basePath ?>/customer/menu.php" class="btn btn-primary" style="display:inline-block; padding:10px 20px;">
      Browse Menu
    </a>
  </div>
<?php else: ?>
  <?php foreach ($orders as $ord):
    $status = $ord['status'] ?? 'Confirmed';
    $currentStepIndex = array_search($status, $steps, true);
    if ($status === 'Pending Payment') {
        $currentStepIndex = -1;
    }

    $pillClass = '';
    if ($status === 'Ready for Pickup') $pillClass = 'ready';
    elseif ($status === 'Completed') $pillClass = 'completed';
    elseif ($status === 'Cancelled') $pillClass = 'cancelled';

    $pickupDisplay = !empty($ord['slot_time']) ? date('d M Y, h:i A', strtotime($ord['slot_time'])) : 'ASAP';
    $isHighlighted = ($highlightCode !== '' && $ord['order_code'] === $highlightCode);
    $ordItems = $itemsByOrder[$ord['order_id']] ?? [];
  ?>
    <article class="order-card <?= $isHighlighted ? 'highlighted' : '' ?>">
      <div class="order-head">
        <div>
          <div class="order-code">#<?= e($ord['order_code']) ?></div>
          <div style="font-size:0.75rem; color:var(--text-muted);">
            Placed <?= date('d M Y, h:i A', strtotime($ord['created_at'])) ?>
          </div>
        </div>
        <span class="status-pill <?= $pillClass ?>"><?= e($status) ?></span>
      </div>

      <?php if ($status !== 'Cancelled'): ?>
        <div class="tracker-bar">
          <?php foreach ($steps as $idx => $stepLabel):
            $isDone = ($currentStepIndex !== false && $idx <= $currentStepIndex);
            $isReadyStep = ($stepLabel === 'Ready for Pickup');
          ?>
            <div class="tracker-step <?= $isDone ? 'done' : '' ?> <?= $isReadyStep ? 'ready-step' : '' ?>">
              <div class="bar"></div>
              <span><?= $stepLabel === 'Ready for Pickup' ? 'Ready' : e($stepLabel) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <div class="order-meta-grid">
        <div>
          <span style="color:var(--text-muted);">Pickup Time</span><br>
          <strong><?= e($pickupDisplay) ?></strong>
        </div>
        <div>
          <span style="color:var(--text-muted);">Payment</span><br>
          <strong><?= e($ord['payment_method'] ?? 'Online') ?> (<?= e($ord['payment_status'] ?? 'Paid') ?>)</strong>
        </div>
      </div>

      <div>
        <?php foreach ($ordItems as $item):
          $specs = [];
          if (($item['size'] ?? 'N/A') !== 'N/A') $specs[] = $item['size'];
          if (($item['temperature'] ?? 'N/A') !== 'N/A') $specs[] = $item['temperature'];
          if (($item['sweetness'] ?? 'N/A') !== 'N/A') $specs[] = 'Sugar: ' . $item['sweetness'];
        ?>
          <div class="order-item-line">
            <div style="display:flex; justify-content:space-between; font-weight:700;">
              <span><?= (int)$item['quantity'] ?>&times; <?= e($item['product_name']) ?></span>
              <span>RM <?= number_format((float)$item['unit_price'] * (int)$item['quantity'], 2) ?></span>
            </div>
            <?php if (!empty($specs)): ?>
              <div class="item-specs"><?= e(implode(' &bull; ', $specs)) ?></div>
            <?php endif; ?>
            <?php if (!empty($item['special_notes'])): ?>
              <div class="item-specs" style="color:#3d2f24;">Note: <?= e($item['special_notes']) ?></div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>

      <div style="display:flex; justify-content:space-between; font-weight:800; font-size:0.95rem; padding-top:10px; border-top:1px solid #eee6d8; margin-top:8px;">
        <span>Total Paid</span>
        <span>RM <?= number_format((float)$ord['total_amount'], 2) ?></span>
      </div>
      <?php if (($ord['payment_status'] ?? '') === 'Paid'): ?>

    <div style="margin-top:12px;">

        <a
            href="<?= $basePath ?>/customer/print_receipt.php?code=<?= urlencode($ord['order_code']) ?>"
            target="_blank"
            class="btn btn-primary"
            style="
                display:block;
                text-align:center;
                padding:10px;
                border-radius:9px;
                font-size:0.84rem;
            "
        >
            <i class="fas fa-file-pdf"></i>
            Download / Print Receipt
        </a>

    </div>

<?php endif; ?>
    </article>
  <?php endforeach; ?>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>