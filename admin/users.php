<?php

// Admin – Users & Roles (UC-15, FR-04.7)
// - Customers tab: read-only, searchable list of registered members
// - Staff tab: create Barista/Admin accounts, change role, activate/deactivate
// Only Admin can open this page. An admin can never deactivate or demote themselves.

require_once __DIR__ . '/../includes/auth.php';
requireRole('admin');

$adminId = (int)$_SESSION['user_id'];
$tab     = ($_GET['tab'] ?? 'customers') === 'staff' ? 'staff' : 'customers';
$search  = trim($_GET['q'] ?? '');
$errors  = [];
$new     = ['full_name' => '', 'email' => '', 'role' => 'barista'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $target = (int)($_POST['user_id'] ?? 0);
    $back   = 'users.php?tab=' . (($_POST['tab'] ?? '') === 'staff' ? 'staff' : 'customers');

    if (!csrf_valid()) {
        flash('error', 'Your session expired. Please try again.');
        redirect($back);
    }

    if ($action === 'create_staff') {
        // Create a Barista or Admin account
        $tab = 'staff';
        $new['full_name'] = preg_replace('/\s+/', ' ', trim($_POST['full_name'] ?? ''));
        $new['email']     = strtolower(trim($_POST['email'] ?? ''));
        $new['role']      = $_POST['role'] ?? '';
        $password         = $_POST['password'] ?? '';

        if (!isValidFullName($new['full_name'])) {
            $errors['full_name'] = 'Use letters and spaces only.';
        }
        if (!filter_var($new['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Enter a valid email address.';
        } else {
            $check = $pdo->prepare('SELECT 1 FROM users WHERE email = ? LIMIT 1');
            $check->execute([$new['email']]);
            if ($check->fetch()) $errors['email'] = 'This email is already registered.';
        }
        if (!in_array($new['role'], ['barista', 'admin'], true)) {
            $errors['role'] = 'Choose Barista or Admin.';
        }
        if (!isValidPassword($password)) {
            $errors['password'] = '6–8 characters, 1 uppercase, 1 number, 1 special character, no spaces.';
        }

        if (empty($errors)) {
            $pdo->prepare('INSERT INTO users (full_name, email, password_hash, role, consent_at) VALUES (?, ?, ?, ?, ?)')
                ->execute([$new['full_name'], $new['email'], password_hash($password, PASSWORD_DEFAULT),
                           $new['role'], date('Y-m-d H:i:s')]);
            flash('success', ucfirst($new['role']) . ' account created for ' . $new['full_name'] . '. Share the temporary password with them privately.');
            redirect('users.php?tab=staff');
        }

    } elseif (in_array($action, ['change_role', 'toggle_active'], true)) {
        // Change role / activate / deactivate
        if ($target === $adminId) {
            flash('error', 'You cannot change or deactivate your own account.');
            redirect($back);
        }
        $stmt = $pdo->prepare('SELECT user_id, full_name, role, is_active FROM users WHERE user_id = ?');
        $stmt->execute([$target]);
        $u = $stmt->fetch();

        if (!$u) {
            flash('error', 'User not found.');
        } elseif ($action === 'change_role') {
            $role = $_POST['role'] ?? '';
            if ($u['role'] === 'customer' || !in_array($role, ['barista', 'admin'], true)) {
                flash('error', 'Only staff roles (Barista / Admin) can be changed here.');
            } else {
                $pdo->prepare('UPDATE users SET role = ? WHERE user_id = ?')->execute([$role, $target]);
                flash('success', $u['full_name'] . ' is now ' . ucfirst($role) . '.');
            }
        } else {
            $active = (int)$u['is_active'] === 1 ? 0 : 1;
            $pdo->prepare('UPDATE users SET is_active = ? WHERE user_id = ?')->execute([$active, $target]);
            flash('success', $u['full_name'] . ($active ? ' has been reactivated.' : ' has been deactivated and can no longer log in.'));
        }
        redirect($back);
    }
}

// Load the list for the current tab 
if ($tab === 'customers') {
    $sql = "SELECT u.user_id, u.full_name, u.email, u.phone, u.is_active, u.created_at,
                   (SELECT COUNT(*) FROM orders o WHERE o.user_id = u.user_id) AS order_count
            FROM users u WHERE u.role = 'customer'";
} else {
    $sql = "SELECT u.user_id, u.full_name, u.email, u.role, u.is_active, u.created_at
            FROM users u WHERE u.role IN ('barista', 'admin')";
}
$params = [];
if ($search !== '') {
    $sql .= ' AND (u.full_name LIKE ? OR u.email LIKE ?)';
    $params = ["%$search%", "%$search%"];
}
$sql .= ' ORDER BY u.created_at DESC, u.user_id DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$counts = $pdo->query("SELECT
        SUM(CASE WHEN role = 'customer' THEN 1 ELSE 0 END) AS customers,
        SUM(CASE WHEN role IN ('barista','admin') THEN 1 ELSE 0 END) AS staff
    FROM users")->fetch();

// Same Management sidebar layout as M6's admin pages (admin/_analytics.php)
require_once __DIR__ . '/_analytics.php';
pageStart('Users & Roles', 'users');
$wideLayout = true;          // used by footer.php (no customer bottom nav)
$basePath   = BASE_PATH;
?>

<?= showFlash() ?>

<div class="tabs" role="tablist">
  <a href="users.php?tab=customers" class="tab <?= $tab === 'customers' ? 'active' : '' ?>">
    Customers (<?= (int)$counts['customers'] ?>)</a>
  <a href="users.php?tab=staff" class="tab <?= $tab === 'staff' ? 'active' : '' ?>">
    Staff (<?= (int)$counts['staff'] ?>)</a>
</div>

<form method="GET" action="users.php" class="search-box" style="max-width:420px;">
  <input type="hidden" name="tab" value="<?= e($tab) ?>">
  <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search by name or email...">
  <button type="submit" class="btn btn-dark">Search</button>
</form>

<?php if ($tab === 'staff'): ?>
  <!-- Create staff account -->
  <details class="panel-card add-staff" <?= !empty($errors) ? 'open' : '' ?>>
    <summary>+ Add staff account</summary>
    <form method="POST" action="users.php?tab=staff" id="staffForm" class="grid-form" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create_staff">
      <input type="hidden" name="tab" value="staff">
      <div class="form-group">
        <label for="full_name">Full name</label>
        <input type="text" id="full_name" name="full_name" class="form-control" value="<?= e($new['full_name']) ?>" required>
        <small class="field-error" data-for="full_name"><?= e($errors['full_name'] ?? '') ?></small>
      </div>
      <div class="form-group">
        <label for="email">Email</label>
        <input type="email" id="email" name="email" class="form-control" value="<?= e($new['email']) ?>" required>
        <small class="field-error" data-for="email"><?= e($errors['email'] ?? '') ?></small>
      </div>
      <div class="form-group">
        <label for="role">Role</label>
        <select id="role" name="role" class="form-control">
          <option value="barista" <?= $new['role'] === 'barista' ? 'selected' : '' ?>>Barista</option>
          <option value="admin" <?= $new['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
        </select>
        <small class="field-error" data-for="role"><?= e($errors['role'] ?? '') ?></small>
      </div>
      <div class="form-group">
        <label for="password">Temporary password</label>
        <div class="pw-wrap">
          <input type="password" id="password" name="password" class="form-control" maxlength="8" required>
          <button type="button" class="pw-toggle" data-target="password" aria-label="Show password">Show</button>
        </div>
        <small class="field-error" data-for="password"><?= e($errors['password'] ?? '') ?></small>
      </div>
      <div class="grid-form-actions">
        <button type="submit" class="btn btn-dark">Create Account</button>
      </div>
    </form>
  </details>
<?php endif; ?>

<div class="table-wrap">
  <table class="data-table">
    <thead>
      <tr>
        <th>Name</th>
        <th>Email</th>
        <?php if ($tab === 'customers'): ?>
          <th>Phone</th><th>Orders</th>
        <?php else: ?>
          <th>Role</th>
        <?php endif; ?>
        <th>Joined</th>
        <th>Status</th>
        <th>Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($rows)): ?>
        <tr><td colspan="7" class="empty-row">No <?= $tab === 'staff' ? 'staff' : 'customers' ?> found.</td></tr>
      <?php endif; ?>

      <?php foreach ($rows as $r): $isSelf = (int)$r['user_id'] === $adminId; ?>
        <tr>
          <td data-label="Name"><span><?= e($r['full_name']) ?><?= $isSelf ? ' <span class="you-tag">You</span>' : '' ?></span></td>
          <td data-label="Email"><?= e($r['email']) ?></td>

          <?php if ($tab === 'customers'): ?>
            <td data-label="Phone"><?= e($r['phone'] ?: '-') ?></td>
            <td data-label="Orders"><?= (int)$r['order_count'] ?></td>
          <?php else: ?>
            <td data-label="Role">
              <?php if ($isSelf): ?>
                <?= e(ucfirst($r['role'])) ?>
              <?php else: ?>
                <form method="POST" action="users.php" class="inline-form">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="change_role">
                  <input type="hidden" name="tab" value="staff">
                  <input type="hidden" name="user_id" value="<?= (int)$r['user_id'] ?>">
                  <select name="role" class="form-control form-control-sm" onchange="this.form.submit()"
                          aria-label="Role for <?= e($r['full_name']) ?>">
                    <option value="barista" <?= $r['role'] === 'barista' ? 'selected' : '' ?>>Barista</option>
                    <option value="admin" <?= $r['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
                  </select>
                </form>
              <?php endif; ?>
            </td>
          <?php endif; ?>

          <td data-label="Joined"><?= e(date('j M Y', strtotime($r['created_at']))) ?></td>
          <td data-label="Status">
            <span class="status-pill <?= (int)$r['is_active'] === 1 ? 'is-active' : 'is-inactive' ?>">
              <?= (int)$r['is_active'] === 1 ? 'Active' : 'Deactivated' ?>
            </span>
          </td>
          <td data-label="Actions" class="actions-cell<?= $isSelf ? ' is-self' : '' ?>">
            <?php if ($isSelf): ?>
              <span class="field-hint">-</span>
            <?php else: ?>
              <form method="POST" action="users.php" class="inline-form"
                    onsubmit="return confirm('<?= (int)$r['is_active'] === 1 ? 'Deactivate' : 'Reactivate' ?> this account?');">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="toggle_active">
                <input type="hidden" name="tab" value="<?= e($tab) ?>">
                <input type="hidden" name="user_id" value="<?= (int)$r['user_id'] ?>">
                <button type="submit" class="btn btn-outline btn-sm">
                  <?= (int)$r['is_active'] === 1 ? 'Deactivate' : 'Reactivate' ?>
                </button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

</section></div><!-- closes pageStart() layout -->

<script src="<?= $basePath ?>/assets/js/auth.js"></script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>