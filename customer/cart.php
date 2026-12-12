<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
date_default_timezone_set('Asia/Kuching');
require_once __DIR__ . '/../includes/db.php';

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

// Handle cart actions BEFORE header.php outputs HTML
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

// If customer submitted a custom pickup time to checkout.php, save/match it in pickup_slots so slot_id is valid
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['proceed_to_checkout'])) {
    $mode       = $_POST['pickup_mode'] ?? 'custom';
    $customTime = trim($_POST['custom_pickup_time'] ?? '');
    $slotId     = isset($_POST['slot_id']) ? (int) $_POST['slot_id'] : 0;

    if ($mode === 'custom' && $customTime !== '') {
        // Normalize HH:MM to today's full datetime
        $ts = strtotime(date('Y-m-d') . ' ' . $customTime);
        if ($ts !== false) {
            $slotDatetime = date('Y-m-d H:i:s', $ts);
            $_SESSION['custom_pickup_time_label'] = date('d M Y, h:i A', $ts);

            try {
                $checkStmt = $pdo->prepare("SELECT slot_id FROM pickup_slots WHERE slot_time = ? LIMIT 1");
                $checkStmt->execute([$slotDatetime]);
                $existingSlotId = $checkStmt->fetchColumn();

                if ($existingSlotId) {
                    $slotId = (int) $existingSlotId;
                } else {
                    $insSlot = $pdo->prepare("INSERT INTO pickup_slots (slot_time, capacity) VALUES (?, 20)");
                    $insSlot->execute([$slotDatetime]);
                    $slotId = (int) $pdo->lastInsertId();
                }
            } catch (PDOException $e) {
                $slotId = $slotId > 0 ? $slotId : 1;
            }
        }
    } else {
        unset($_SESSION['custom_pickup_time_label']);
    }

    $_POST['slot_id'] = $slotId;
}

$pageTitle = 'Cart – Richiamo Coffee UNIMAS';
$activeNav = 'cart';
require_once __DIR__ . '/../includes/header.php';

$currentDateLabel = date('d M Y');
$currentTime24    = date('H:i');
$currentTime12    = date('h:i A');

$slotsStmt = $pdo->query("SELECT slot_id, slot_time, capacity FROM pickup_slots ORDER BY slot_time ASC");
$slots = $slotsStmt->fetchAll(PDO::FETCH_ASSOC);

$cartCount = 0;
$subtotal  = 0.0;
foreach ($_SESSION['cart'] as $item) {
    $cartCount += (int) ($item['quantity'] ?? 1);
    $subtotal  += (float) ($item['price'] ?? 0) * (int) ($item['quantity'] ?? 1);
}
?>

<style>
  .cart-panel {
    background: #ffffff;
    border: 1px solid #e6dfd3;
    border-radius: 14px;
    padding: 14px;
    margin-bottom: 14px;
  }
  .cart-item-row {
    border-bottom: 1px solid #eee6d8;
    padding: 12px 0;
  }
  .cart-item-row:first-of-type { padding-top: 2px; }
  .cart-item-row:last-of-type { border-bottom: none; padding-bottom: 2px; }
  .custom-badge {
    background: #f6ebd8;
    color: #3d2f24;
    font-size: 0.76rem;
    padding: 5px 8px;
    border-radius: 8px;
    margin: 6px 0 8px;
  }
  .note-row { display: flex; gap: 6px; margin-bottom: 8px; }
  .note-row input {
    flex: 1;
    border: 1px solid #dcd3c4;
    border-radius: 8px;
    padding: 6px 8px;
    font-size: 0.78rem;
  }
  .qty-controls {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-top: 6px;
  }
  .qty-stepper {
    display: inline-flex;
    align-items: center;
    border: 1px solid #dcd3c4;
    border-radius: 8px;
    overflow: hidden;
  }
  .qty-stepper button {
    border: none;
    background: #f6f3ed;
    width: 28px;
    height: 28px;
    font-weight: 700;
    cursor: pointer;
  }
  .qty-stepper span { padding: 0 10px; font-size: 0.82rem; font-weight: 700; }

  .time-mode-tabs {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 8px;
    margin-bottom: 12px;
  }
  .mode-btn {
    border: 1px solid #dcd3c4;
    background: #ffffff;
    color: #241306;
    border-radius: 10px;
    padding: 8px 10px;
    font-size: 0.8rem;
    font-weight: 600;
    cursor: pointer;
  }
  .mode-btn.active {
    background: #241306;
    color: #ffffff;
    border-color: #241306;
    font-weight: 700;
  }
  .custom-time-box {
    background: #faf7f2;
    border: 1px solid #e6dfd3;
    border-radius: 12px;
    padding: 12px;
    margin-bottom: 12px;
  }
  .time-input-row {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 8px;
  }
  .time-input {
    flex: 1;
    border: 1px solid #dcd3c4;
    border-radius: 10px;
    padding: 8px 10px;
    font-size: 0.9rem;
    font-weight: 700;
    color: #241306;
    background: #ffffff;
  }
  .quick-time-row {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
  }
  .quick-time-btn {
    border: 1px solid #dcd3c4;
    background: #ffffff;
    color: #241306;
    border-radius: 999px;
    padding: 4px 10px;
    font-size: 0.74rem;
    font-weight: 600;
    cursor: pointer;
  }
  .quick-time-btn:hover {
    background: #efe8da;
  }

  .summary-row {
    display: flex;
    justify-content: space-between;
    font-size: 0.85rem;
    margin-bottom: 8px;
  }
  .summary-total {
    display: flex;
    justify-content: space-between;
    font-size: 1rem;
    font-weight: 800;
    border-top: 1px solid #eee6d8;
    padding-top: 10px;
    margin: 10px 0 14px;
  }
  .btn-proceed {
    display: block;
    width: 100%;
    background: #241306;
    color: #ffffff;
    border: none;
    border-radius: 10px;
    padding: 12px 16px;
    font-size: 0.92rem;
    font-weight: 700;
    text-align: center;
    cursor: pointer;
    transition: background 0.15s ease;
  }
  .btn-proceed:hover {
    background: #3d210b;
  }
</style>

<div style="margin-bottom:12px;">
  <span class="badge-pill">UNIMAS Outlet &bull; Current Time: <?= e($currentDateLabel) ?>, <?= e($currentTime12) ?></span>
</div>

<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
  <h1 style="font-size:1.2rem;">Your Cart (<?= $cartCount ?>)</h1>
  <a href="<?= $basePath ?>/customer/menu.php" style="font-size:0.82rem; color:var(--roast); font-weight:600;">&larr; Menu</a>
</div>

<?php if (empty($_SESSION['cart'])): ?>
  <div class="cart-panel" style="text-align:center; padding:32px 16px;">
    <p style="color:var(--text-muted); font-size:0.88rem; margin-bottom:14px;">Your pickup cart is empty.</p>
    <a href="<?= $basePath ?>/customer/menu.php" class="btn btn-primary" style="display:inline-block; padding:10px 20px;">
      Explore Full Menu
    </a>
  </div>
<?php else: ?>
  <div class="cart-panel">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
      <h2 style="font-size:0.98rem;">Selected Items</h2>
      <form method="POST" action="cart.php">
        <input type="hidden" name="action" value="clear">
        <button type="submit" class="cat-chip" style="padding:4px 10px; font-size:0.75rem; cursor:pointer;">Clear all</button>
      </form>
    </div>

    <?php foreach ($_SESSION['cart'] as $key => $item): ?>
      <div class="cart-item-row">
        <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:8px;">
          <div>
            <div class="product-tag"><?= e($item['category']) ?></div>
            <div class="product-name"><?= e($item['name']) ?></div>
            <div style="font-size:0.78rem; color:var(--text-muted);">RM <?= number_format((float)$item['price'], 2) ?> each</div>
          </div>
          <div class="product-price">
            RM <?= number_format((float)$item['price'] * (int)$item['quantity'], 2) ?>
          </div>
        </div>

        <?php if (!empty($item['note'])): ?>
          <div class="custom-badge"><?= e($item['note']) ?></div>
        <?php endif; ?>

        <form method="POST" action="cart.php" class="note-row">
          <input type="hidden" name="action" value="update_note">
          <input type="hidden" name="cart_key" value="<?= e($key) ?>">
          <input type="text" name="note" placeholder="Update customisation / note" value="<?= e($item['note'] ?? '') ?>">
          <button type="submit" class="cat-chip" style="padding:5px 10px; font-size:0.75rem; cursor:pointer;">Save</button>
        </form>

        <div class="qty-controls">
          <div class="qty-stepper">
            <form method="POST" action="cart.php" style="display:inline;">
              <input type="hidden" name="action" value="decrease">
              <input type="hidden" name="cart_key" value="<?= e($key) ?>">
              <button type="submit">&minus;</button>
            </form>
            <span><?= (int)$item['quantity'] ?></span>
            <form method="POST" action="cart.php" style="display:inline;">
              <input type="hidden" name="action" value="increase">
              <input type="hidden" name="cart_key" value="<?= e($key) ?>">
              <button type="submit">+</button>
            </form>
          </div>

          <form method="POST" action="cart.php" style="display:inline;">
            <input type="hidden" name="action" value="remove">
            <input type="hidden" name="cart_key" value="<?= e($key) ?>">
            <button type="submit" class="cat-chip" style="padding:4px 10px; font-size:0.75rem; cursor:pointer;">Remove</button>
          </form>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="cart-panel">
    <h2 style="font-size:0.98rem; margin-bottom:10px;">Pickup Summary</h2>
    <form id="proceedPaymentForm" method="POST" action="checkout.php">
      <input type="hidden" name="proceed_to_checkout" value="1">
      <input type="hidden" id="pickupMode" name="pickup_mode" value="custom">

      <span style="display:block; font-size:0.82rem; font-weight:700; margin-bottom:6px;">Choose Pickup Time</span>
      <div class="time-mode-tabs">
        <button type="button" id="btnCustomTime" class="mode-btn active" onclick="setPickupMode('custom')">
          Custom Time (Now+)
        </button>
        <button type="button" id="btnSlotTime" class="mode-btn" onclick="setPickupMode('slot')">
          Saved Slots
        </button>
      </div>

      <div id="customTimeBox" class="custom-time-box">
        <label for="customPickupTime" style="display:block; font-size:0.78rem; font-weight:700; margin-bottom:6px;">
          Pick Time Today (<?= e($currentDateLabel) ?>)
        </label>
        <div class="time-input-row">
          <input
            type="time"
            id="customPickupTime"
            name="custom_pickup_time"
            class="time-input"
            value="<?= e($currentTime24) ?>"
          >
        </div>
        <div class="quick-time-row">
          <button type="button" class="quick-time-btn" onclick="setRelativeTime(0)">Now (<?= e($currentTime12) ?>)</button>
          <button type="button" class="quick-time-btn" onclick="setRelativeTime(15)">+15 mins</button>
          <button type="button" class="quick-time-btn" onclick="setRelativeTime(30)">+30 mins</button>
          <button type="button" class="quick-time-btn" onclick="setRelativeTime(60)">+1 hour</button>
        </div>
      </div>

      <div id="slotSelectBox" style="display:none; margin-bottom:12px;">
        <label for="slot_id" style="display:block; font-size:0.78rem; font-weight:700; margin-bottom:6px;">Select Pickup Slot</label>
        <select id="slot_id" name="slot_id"
                style="width:100%; border:1px solid #dcd3c4; border-radius:10px; padding:9px 10px; font-size:0.84rem; background:#fff;">
          <?php if (!empty($slots)): ?>
            <?php foreach ($slots as $slot): ?>
              <option value="<?= (int)$slot['slot_id'] ?>">
                <?= date('d M Y, h:i A', strtotime($slot['slot_time'])) ?> (<?= (int)$slot['capacity'] ?> left)
              </option>
            <?php endforeach; ?>
          <?php else: ?>
            <option value="1">UNIMAS Outlet — Next Available</option>
          <?php endif; ?>
        </select>
      </div>

      <div class="summary-row"><span>Outlet</span><span>Richiamo UNIMAS</span></div>
      <div class="summary-row">
        <span>Selected Pickup</span>
        <span id="selectedPickupPreview"><?= e($currentDateLabel) ?>, <?= e($currentTime12) ?></span>
      </div>
      <div class="summary-row"><span>Subtotal</span><span>RM <?= number_format($subtotal, 2) ?></span></div>

      <div class="summary-total">
        <span>Total</span>
        <span>RM <?= number_format($subtotal, 2) ?></span>
      </div>

      <button type="submit" id="proceedPaymentBtn" class="btn-proceed">
        Proceed to Payment &rarr;
      </button>
    </form>
  </div>
<?php endif; ?>

<script>
  const dateLabel = <?= json_encode($currentDateLabel) ?>;
  const nowParts  = <?= json_encode(explode(':', $currentTime24)) ?>;

  function format12Hour(hhmm) {
    if (!hhmm || !hhmm.includes(':')) return '';
    let [h, m] = hhmm.split(':').map(Number);
    if (Number.isNaN(h) || Number.isNaN(m)) return '';
    const ampm = h >= 12 ? 'PM' : 'AM';
    const h12  = h % 12 === 0 ? 12 : h % 12;
    const mm   = String(m).padStart(2, '0');
    return `${dateLabel}, ${String(h12).padStart(2, '0')}:${mm} ${ampm}`;
  }

  function setPickupMode(mode) {
    const modeInput   = document.getElementById('pickupMode');
    const customBox   = document.getElementById('customTimeBox');
    const slotBox     = document.getElementById('slotSelectBox');
    const btnCustom   = document.getElementById('btnCustomTime');
    const btnSlot     = document.getElementById('btnSlotTime');
    const timeInput   = document.getElementById('customPickupTime');
    const slotSelect  = document.getElementById('slot_id');
    const preview     = document.getElementById('selectedPickupPreview');

    modeInput.value = mode;
    if (mode === 'custom') {
      customBox.style.display = 'block';
      slotBox.style.display   = 'none';
      btnCustom.classList.add('active');
      btnSlot.classList.remove('active');
      if (preview && timeInput) {
        preview.textContent = format12Hour(timeInput.value);
      }
    } else {
      customBox.style.display = 'none';
      slotBox.style.display   = 'block';
      btnCustom.classList.remove('active');
      btnSlot.classList.add('active');
      if (preview && slotSelect && slotSelect.selectedIndex >= 0) {
        preview.textContent = slotSelect.options[slotSelect.selectedIndex].text;
      }
    }
  }

  function setRelativeTime(addMinutes) {
    const base = new Date();
    base.setHours(parseInt(nowParts[0], 10) || 0, parseInt(nowParts[1], 10) || 0, 0, 0);
    base.setMinutes(base.getMinutes() + addMinutes);

    const hh = String(base.getHours()).padStart(2, '0');
    const mm = String(base.getMinutes()).padStart(2, '0');
    const val = `${hh}:${mm}`;

    const timeInput = document.getElementById('customPickupTime');
    const preview   = document.getElementById('selectedPickupPreview');
    if (timeInput) timeInput.value = val;
    if (preview) preview.textContent = format12Hour(val);
    setPickupMode('custom');
  }

  const timeInputEl = document.getElementById('customPickupTime');
  if (timeInputEl) {
    timeInputEl.addEventListener('change', function () {
      const preview = document.getElementById('selectedPickupPreview');
      if (preview) preview.textContent = format12Hour(this.value);
    });
  }

  const slotSelectEl = document.getElementById('slot_id');
  if (slotSelectEl) {
    slotSelectEl.addEventListener('change', function () {
      const preview = document.getElementById('selectedPickupPreview');
      if (preview && this.selectedIndex >= 0) {
        preview.textContent = this.options[this.selectedIndex].text;
      }
    });
  }
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>