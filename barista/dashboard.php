<?php
require_once __DIR__ . '/../includes/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$isLocal  = in_array($_SERVER['HTTP_HOST'] ?? '', ['localhost', '127.0.0.1'], true);
$basePath = defined('BASE_PATH') ? BASE_PATH : ($isLocal ? '/richiamo-unimas' : '');

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'] ?? '', ['barista', 'admin'], true)) {
    header("Location: " . $basePath . "/barista/login.php");
    exit;
}

$flashSuccess = '';
$flashError = '';

// Handle POST Actions: Advance Status OR Simulate Sample Customer Order
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'advance_status') {
        $orderId = (int)($_POST['order_id'] ?? 0);
        $nextStatus = $_POST['next_status'] ?? '';
        $validStatuses = ['Pending Payment', 'Confirmed', 'Preparing', 'Ready for Pickup', 'Completed', 'Cancelled'];

        if ($orderId > 0 && in_array($nextStatus, $validStatuses, true)) {
            $stmt = $pdo->prepare("UPDATE orders SET status = ? WHERE order_id = ?");
            $stmt->execute([$nextStatus, $orderId]);

            // If confirming payment, also mark payment record as Paid
            if ($nextStatus === 'Confirmed') {
                $pdo->prepare("UPDATE payments SET payment_status = 'Paid', paid_at = NOW() WHERE order_id = ? AND payment_status = 'Pending'")
                    ->execute([$orderId]);
            }
            $flashSuccess = "Order updated to '{$nextStatus}'.";
        }
    } elseif ($action === 'simulate_order') {
        try {
            $pdo->beginTransaction();

            // Pick a customer user & first available pickup slot
            $custId = $pdo->query("SELECT user_id FROM users WHERE role = 'customer' LIMIT 1")->fetchColumn() ?: null;
            $slotId = $pdo->query("SELECT slot_id FROM pickup_slots ORDER BY slot_time ASC LIMIT 1")->fetchColumn();

            if (!$slotId) {
                $pdo->exec("INSERT INTO pickup_slots (slot_time, capacity) VALUES (DATE_ADD(NOW(), INTERVAL 30 MINUTE), 10)");
                $slotId = $pdo->lastInsertId();
            }

            $product = $pdo->query("SELECT product_id, price FROM products WHERE is_available = 1 ORDER BY RAND() LIMIT 1")->fetch();
            if ($product) {
                $orderCode = 'RC-' . random_int(1000, 9999);
                $total = (float)$product['price'];

                $stmtOrder = $pdo->prepare("INSERT INTO orders (order_code, user_id, slot_id, total_amount, status) VALUES (?, ?, ?, ?, 'Confirmed')");
                $stmtOrder->execute([$orderCode, $custId, $slotId, $total]);
                $newOrderId = (int)$pdo->lastInsertId();

                $stmtItem = $pdo->prepare("INSERT INTO order_items (order_id, product_id, quantity, unit_price, temperature, size, sweetness, special_notes) VALUES (?, ?, 1, ?, 'Iced', 'Regular', 'Less Sweet', 'Sample campus pickup order')");
                $stmtItem->execute([$newOrderId, $product['product_id'], $total]);

                $stmtPay = $pdo->prepare("INSERT INTO payments (order_id, payment_method, reference_no, amount, payment_status, paid_at) VALUES (?, 'E-Wallet', ?, ?, 'Paid', NOW())");
                $stmtPay->execute([$newOrderId, 'REF-' . time() . random_int(10, 99), $total]);

                $pdo->commit();
                $flashSuccess = "Simulated customer order #{$orderCode} added to Confirmed queue.";
            } else {
                $pdo->rollBack();
                $flashError = "No available products found to simulate an order.";
            }
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $flashError = "Could not simulate order: " . $e->getMessage();
        }
    }
}

// Filters
$search = trim($_GET['q'] ?? '');
$filter = $_GET['filter'] ?? 'all'; // all | active | urgent

// Fetch Orders with Customer, Slot, and Payment details
$sql = "
    SELECT o.*,
           COALESCE(u.full_name, 'Walk-in / Guest') AS customer_name,
           u.email AS customer_email,
           u.phone AS customer_phone,
           ps.slot_time,
           p.payment_method,
           p.payment_status,
           p.reference_no
    FROM orders o
    LEFT JOIN users u ON o.user_id = u.user_id
    LEFT JOIN pickup_slots ps ON o.slot_id = ps.slot_id
    LEFT JOIN payments p ON o.order_id = p.order_id
    WHERE o.status != 'Cancelled'
    ORDER BY ps.slot_time ASC, o.created_at ASC
";
$allOrders = $pdo->query($sql)->fetchAll();

// Fetch all order items grouped by order_id
$itemsByOrder = [];
if (!empty($allOrders)) {
    $orderIds = array_column($allOrders, 'order_id');
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
    $stmtItems = $pdo->prepare("
        SELECT oi.*, pr.name AS product_name, pr.category
        FROM order_items oi
        JOIN products pr ON oi.product_id = pr.product_id
        WHERE oi.order_id IN ($placeholders)
    ");
    $stmtItems->execute($orderIds);
    foreach ($stmtItems->fetchAll() as $item) {
        $itemsByOrder[$item['order_id']][] = $item;
    }
}

// Compute KPI counts across all non-cancelled orders
$kpiIncoming = 0;
$kpiPreparing = 0;
$kpiReady = 0;
$kpiCompleted = 0;

foreach ($allOrders as $ord) {
    if (in_array($ord['status'], ['Pending Payment', 'Confirmed'], true)) $kpiIncoming++;
    if ($ord['status'] === 'Preparing') $kpiPreparing++;
    if ($ord['status'] === 'Ready for Pickup') $kpiReady++;
    if ($ord['status'] === 'Completed') $kpiCompleted++;
}

// Group filtered orders into the 5 Kanban columns
$columns = [
    'Pending Payment'  => [],
    'Confirmed'        => [],
    'Preparing'        => [],
    'Ready for Pickup' => [],
    'Completed'        => [],
];

$nowTs = time();
foreach ($allOrders as $ord) {
    $slotTs = !empty($ord['slot_time']) ? strtotime($ord['slot_time']) : null;
    $isUrgent = $slotTs !== null && ($slotTs - $nowTs) <= 1800 && !in_array($ord['status'], ['Ready for Pickup', 'Completed'], true);
    $ord['is_urgent'] = $isUrgent;
    $ord['items'] = $itemsByOrder[$ord['order_id']] ?? [];

    // Apply search filter
    if ($search !== '') {
        $haystack = strtolower($ord['order_code'] . ' ' . $ord['customer_name']);
        if (strpos($haystack, strtolower($search)) === false) {
            continue;
        }
    }

    // Apply dropdown filter
    if ($filter === 'active' && $ord['status'] === 'Completed') {
        continue;
    }
    if ($filter === 'urgent' && !$isUrgent) {
        continue;
    }

    if (isset($columns[$ord['status']])) {
        $columns[$ord['status']][] = $ord;
    }
}

$wideLayout = true;
$pageTitle = 'Barista Dashboard · Richiamo Coffee UNIMAS';
require_once __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="<?= $basePath ?>/assets/css/barista.css">
<style>
  /* Full-viewport background across all screen sizes and scroll states */
  html, body {
    min-height: 100vh;
    width: 100%;
    margin: 0;
    background-color: var(--cream, #faf7f2) !important;
  }

  body > main,
  body > .container,
  body > .page-wrapper {
    max-width: 100% !important;
    width: 100% !important;
    padding: 0 !important;
    margin: 0 !important;
  }

  /* Full-bleed sidebar + main workspace layout */
  .barista-layout {
    display: grid;
    grid-template-columns: 240px minmax(0, 1fr);
    min-height: calc(100vh - 64px);
    width: 100%;
    max-width: 100% !important;
    background-color: var(--cream, #faf7f2);
    align-items: start;
  }

  .barista-sidebar {
    position: sticky;
    top: 0;
    min-height: 100vh;
    border-right: 1px solid var(--border, #e6dfd3);
    background: #ffffff;
    padding: 20px 16px;
    box-sizing: border-box;
  }

  /* Keep header, banner, and KPI cards aligned to the viewport width */
  .barista-main {
    min-width: 0;
    width: 100%;
    padding: 24px 28px 40px;
    box-sizing: border-box;
  }

  /* Contain horizontal scroll inside the 5-column Kanban board only */
  .kanban-board {
    display: grid;
    grid-template-columns: repeat(5, minmax(230px, 1fr));
    gap: 14px;
    width: 100%;
    overflow-x: auto;
    padding-bottom: 12px;
    align-items: start;
  }

  .kanban-col {
    min-width: 230px;
    background: #ffffff;
    border: 1px solid var(--border, #e6dfd3);
    border-radius: 14px;
    padding: 12px;
    box-sizing: border-box;
  }

  @media (max-width: 960px) {
    .barista-layout {
      grid-template-columns: 1fr;
    }
    .barista-sidebar {
      position: static;
      min-height: auto;
      border-right: none;
      border-bottom: 1px solid var(--border, #e6dfd3);
    }
    .barista-main {
      padding: 18px 16px 32px;
    }
  }
</style>

<div class="barista-layout">
  <!-- Left Sidebar -->
  <aside class="barista-sidebar">
    <div class="sidebar-label">Coffee Bar</div>
    <div class="sidebar-outlet">UNIMAS Campus Outlet</div>

    <nav class="sidebar-nav">
      <a href="<?= $basePath ?>/barista/dashboard.php" class="sidebar-link active">
        <span>Dashboard</span>
      </a>
      <a href="#live-queue" class="sidebar-link">
        <span>Live order queue</span>
        <span class="badge-pill"><?= $kpiIncoming + $kpiPreparing + $kpiReady ?></span>
      </a>
      <a href="<?= $basePath ?>/barista/availability.php" class="sidebar-link">
        <span>Availability</span>
      </a>
    </nav>

    <div class="outlet-status-box">
      <div class="outlet-status-title"><span class="status-dot"></span> Outlet is open</div>
      <p>Order faster.<br>Customise better.<br>Pick up easier.</p>
    </div>

    <a href="<?= $basePath ?>/barista/logout.php" class="btn btn-outline btn-block" style="font-size:0.82rem;">
      Leave barista workspace
    </a>
  </aside>

  <!-- Main Workspace -->
  <section class="barista-main">
    <div class="page-header-row">
      <div>
        <div class="page-kicker">Barista / Operations</div>
        <h1 class="page-title">Barista dashboard</h1>
        <div class="page-meta"><?= date('l, j F Y') ?> · Richiamo Coffee UNIMAS · Signed in as <?= e($_SESSION['full_name'] ?? 'Barista') ?></div>
      </div>
      <div style="display:flex; gap:8px; align-items:center;">
        <a href="<?= $basePath ?>/customer/menu.php" class="btn btn-outline" target="_blank">Preview Customer Menu ↗</a>
      </div>
    </div>

    <!-- Workspace Action Strip -->
    <div class="workspace-banner">
      <span><strong>Live Operations:</strong> Customer orders placed from checkout appear here in real time.</span>
      <form method="POST" style="margin:0;">
        <input type="hidden" name="action" value="simulate_order">
        <button type="submit" class="btn btn-primary" style="padding:6px 12px; font-size:0.82rem;">+ Simulate new order</button>
      </form>
    </div>

    <?php if ($flashSuccess): ?>
      <div class="alert-msg alert-success"><?= e($flashSuccess) ?></div>
    <?php endif; ?>
    <?php if ($flashError): ?>
      <div class="alert-msg alert-error"><?= e($flashError) ?></div>
    <?php endif; ?>

    <!-- KPI Cards -->
    <div class="kpi-grid">
      <div class="kpi-card">
        <div class="kpi-label">Incoming orders</div>
        <div class="kpi-value"><?= $kpiIncoming ?></div>
        <div class="kpi-sub">Pending &amp; confirmed</div>
      </div>
      <div class="kpi-card">
        <div class="kpi-label">Preparing</div>
        <div class="kpi-value"><?= $kpiPreparing ?></div>
        <div class="kpi-sub">At the coffee bar</div>
      </div>
      <div class="kpi-card">
        <div class="kpi-label">Ready for pickup</div>
        <div class="kpi-value"><?= $kpiReady ?></div>
        <div class="kpi-sub">Waiting for collection</div>
      </div>
      <div class="kpi-card">
        <div class="kpi-label">Completed</div>
        <div class="kpi-value"><?= $kpiCompleted ?></div>
        <div class="kpi-sub">Coffee moments made</div>
      </div>
    </div>

    <!-- Live Order Queue Toolbar -->
    <div id="live-queue" class="queue-toolbar">
      <div>
        <h2 style="font-size:1.15rem; font-weight:800; color:var(--espresso); display:inline-block;">Live order queue</h2>
        <span class="badge-pill" style="margin-left:6px;"><?= count($allOrders) ?></span>
        <div style="font-size:0.8rem; color:var(--text-muted);">Exact details. Every cup. Select a card to review customer order details.</div>
      </div>

      <form method="GET" class="queue-filters">
        <input type="text" name="q" value="<?= e($search) ?>" placeholder="Order # or customer...">
        <select name="filter" onchange="this.form.submit()">
          <option value="all" <?= $filter === 'all' ? 'selected' : '' ?>>All orders</option>
          <option value="active" <?= $filter === 'active' ? 'selected' : '' ?>>Active orders</option>
          <option value="urgent" <?= $filter === 'urgent' ? 'selected' : '' ?>>Urgent only</option>
        </select>
        <button type="submit" class="btn btn-dark" style="padding:8px 14px; font-size:0.84rem;">Filter</button>
        <?php if ($search !== '' || $filter !== 'all'): ?>
          <a href="<?= $basePath ?>/barista/dashboard.php" class="btn btn-outline" style="padding:8px 12px; font-size:0.84rem;">Reset</a>
        <?php endif; ?>
      </form>
    </div>

    <!-- 5-Column Kanban Order Queue -->
    <div class="kanban-board">
      <?php
      $nextActionMap = [
          'Pending Payment'  => ['next' => 'Confirmed',        'label' => 'Confirm order',     'btnClass' => 'btn-dark'],
          'Confirmed'        => ['next' => 'Preparing',        'label' => 'Start preparing',   'btnClass' => 'btn-dark'],
          'Preparing'        => ['next' => 'Ready for Pickup', 'label' => 'Mark as ready',     'btnClass' => 'btn-primary'],
          'Ready for Pickup' => ['next' => 'Completed',        'label' => 'Mark as completed', 'btnClass' => 'btn-dark'],
      ];

      foreach ($columns as $colTitle => $colOrders):
      ?>
        <div class="kanban-col">
          <div class="kanban-col-header">
            <span><?= e($colTitle) ?></span>
            <span class="col-count"><?= count($colOrders) ?></span>
          </div>

          <?php if (empty($colOrders)): ?>
            <div style="text-align:center; color:var(--text-muted); font-size:0.8rem; padding:24px 8px;">
              No orders in this stage
            </div>
          <?php else: ?>
            <?php foreach ($colOrders as $ord):
              $pickupFormatted = !empty($ord['slot_time']) ? date('h:i a', strtotime($ord['slot_time'])) : 'ASAP';
              $orderedFormatted = date('h:i a', strtotime($ord['created_at']));
              $orderJson = htmlspecialchars(json_encode([
                  'order_code'     => $ord['order_code'],
                  'customer_name'  => $ord['customer_name'],
                  'customer_email' => $ord['customer_email'] ?? 'N/A',
                  'customer_phone' => $ord['customer_phone'] ?? 'N/A',
                  'status'         => $ord['status'],
                  'pickup_time'    => !empty($ord['slot_time']) ? date('d M Y, h:i A', strtotime($ord['slot_time'])) : 'ASAP',
                  'ordered_at'     => date('d M Y, h:i A', strtotime($ord['created_at'])),
                  'total_amount'   => number_format((float)$ord['total_amount'], 2),
                  'payment_method' => $ord['payment_method'] ?? 'Pending',
                  'payment_status' => $ord['payment_status'] ?? 'Pending',
                  'reference_no'   => $ord['reference_no'] ?? '-',
                  'items'          => $ord['items'],
              ]), ENT_QUOTES, 'UTF-8');
            ?>
              <article class="order-card">
                <div class="order-card-top">
                  <div>
                    <div class="order-code">#<?= e($ord['order_code']) ?></div>
                    <div class="customer-name"><?= e($ord['customer_name']) ?></div>
                  </div>
                  <?php if ($ord['is_urgent']): ?>
                    <span class="badge-urgent">Due soon</span>
                  <?php elseif (($ord['payment_status'] ?? '') === 'Paid'): ?>
                    <span class="badge-paid">Paid</span>
                  <?php endif; ?>
                </div>

                <div class="order-time-box">
                  <div><strong>Pickup:</strong> <?= e($pickupFormatted) ?></div>
                  <div style="color:var(--text-muted); font-size:0.73rem;">Ordered <?= e($orderedFormatted) ?> · RM <?= number_format((float)$ord['total_amount'], 2) ?></div>
                </div>

                <?php foreach ($ord['items'] as $item): ?>
                  <div class="order-item-block">
                    <div class="order-item-title"><?= (int)$item['quantity'] ?>× <?= e($item['product_name']) ?></div>
                    <div class="spec-box">
                      <?php if ($item['size'] !== 'N/A'): ?>
                        <div>Size: <strong><?= e($item['size']) ?></strong></div>
                      <?php endif; ?>
                      <?php if ($item['temperature'] !== 'N/A'): ?>
                        <div>Temp: <strong><?= e($item['temperature']) ?></strong></div>
                      <?php endif; ?>
                      <?php if ($item['sweetness'] !== 'N/A'): ?>
                        <div>Sweetness: <strong><?= e($item['sweetness']) ?></strong></div>
                      <?php endif; ?>
                      <?php if ($item['size'] === 'N/A' && $item['temperature'] === 'N/A' && $item['sweetness'] === 'N/A'): ?>
                        <div>Prepared as standard</div>
                      <?php endif; ?>
                    </div>
                    <?php if (!empty($item['special_notes'])): ?>
                      <div class="notes-box">
                        <strong>Special instructions:</strong><br>
                        <?= e($item['special_notes']) ?>
                      </div>
                    <?php endif; ?>
                  </div>
                <?php endforeach; ?>

                <button type="button" class="details-link" onclick='openOrderModal(<?= $orderJson ?>)'>
                  View full details →
                </button>

                <?php if (isset($nextActionMap[$colTitle])):
                  $act = $nextActionMap[$colTitle];
                ?>
                  <form method="POST" style="margin-top:2px;">
                    <input type="hidden" name="action" value="advance_status">
                    <input type="hidden" name="order_id" value="<?= (int)$ord['order_id'] ?>">
                    <input type="hidden" name="next_status" value="<?= e($act['next']) ?>">
                    <button type="submit" class="btn <?= $act['btnClass'] ?> btn-block" style="padding:8px 10px; font-size:0.82rem;">
                      <?= e($act['label']) ?>
                    </button>
                  </form>
                <?php else: ?>
                  <div class="collected-tag">✓ Collected</div>
                <?php endif; ?>
              </article>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
</div>

<!-- Customer Order Details Modal -->
<div id="orderModal" class="modal-backdrop" onclick="if(event.target===this) closeOrderModal()">
  <div class="modal-card">
    <div class="modal-header">
      <div>
        <div class="page-kicker">Customer Order Details</div>
        <h3 id="modalOrderCode" style="font-size:1.2rem; color:var(--espresso);">#RC-0000</h3>
      </div>
      <button type="button" class="btn btn-outline" style="padding:4px 10px;" onclick="closeOrderModal()">✕</button>
    </div>

    <div id="modalBody" style="font-size:0.88rem; line-height:1.6;"></div>
  </div>
</div>

<script>
function openOrderModal(order) {
  document.getElementById('modalOrderCode').textContent = '#' + order.order_code + ' · ' + order.status;

  let itemsHtml = '';
  order.items.forEach(function(item) {
    let specs = [];
    if (item.size && item.size !== 'N/A') specs.push('Size: ' + item.size);
    if (item.temperature && item.temperature !== 'N/A') specs.push('Temp: ' + item.temperature);
    if (item.sweetness && item.sweetness !== 'N/A') specs.push('Sweetness: ' + item.sweetness);

    itemsHtml += `
      <div style="padding:10px; border:1px solid var(--border); border-radius:10px; margin-bottom:8px; background:var(--cream);">
        <div style="display:flex; justify-content:space-between; font-weight:700;">
          <span>${item.quantity}× ${escapeHtml(item.product_name)}</span>
          <span>RM ${(parseFloat(item.unit_price) * parseInt(item.quantity)).toFixed(2)}</span>
        </div>
        <div style="font-size:0.8rem; color:var(--text-muted);">${specs.length ? specs.join(' · ') : 'Prepared as standard'}</div>
        ${item.special_notes ? `<div class="notes-box"><strong>Note:</strong> ${escapeHtml(item.special_notes)}</div>` : ''}
      </div>
    `;
  });

  document.getElementById('modalBody').innerHTML = `
    <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px; margin-bottom:14px; background:var(--cream); padding:12px; border-radius:10px;">
      <div><strong>Customer:</strong><br>${escapeHtml(order.customer_name)}</div>
      <div><strong>Pickup Slot:</strong><br>${escapeHtml(order.pickup_time)}</div>
      <div><strong>Contact:</strong><br>${escapeHtml(order.customer_email)}<br>${escapeHtml(order.customer_phone)}</div>
      <div><strong>Payment:</strong><br>${escapeHtml(order.payment_method)} (${escapeHtml(order.payment_status)})<br><span style="font-size:0.75rem; color:var(--text-muted);">${escapeHtml(order.reference_no)}</span></div>
    </div>
    <div style="font-weight:800; margin-bottom:6px; color:var(--espresso);">Order Items</div>
    ${itemsHtml}
    <div style="display:flex; justify-content:space-between; font-size:1rem; font-weight:800; padding-top:10px; border-top:1px solid var(--border); color:var(--espresso);">
      <span>Total Amount</span>
      <span>RM ${order.total_amount}</span>
    </div>
  `;

  document.getElementById('orderModal').classList.add('open');
}

function closeOrderModal() {
  document.getElementById('orderModal').classList.remove('open');
}

function escapeHtml(str) {
  if (!str) return '';
  return String(str)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>