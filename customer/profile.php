<?php
// Customer profile – view account details, edit name/phone, change password.
// Email is the login ID, so it is shown but cannot be edited here.

require_once __DIR__ . '/../includes/auth.php';
requireRole('customer');

$userId = (int)$_SESSION['user_id'];
$errors = [];

// Load the current account
function loadUser(PDO $pdo, int $id): array {
    $stmt = $pdo->prepare('SELECT user_id, full_name, email, phone, password_hash, created_at
                           FROM users WHERE user_id = ? LIMIT 1');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: [];
}
$user = loadUser($pdo, $userId);
$form = ['full_name' => $user['full_name'] ?? '', 'phone' => $user['phone'] ?? ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if (!csrf_valid()) {
        $errors['form'] = 'Your session expired. Please try again.';

    } elseif ($action === 'details') {
        // ---------- Update name and phone ----------
        $form['full_name'] = preg_replace('/\s+/', ' ', trim($_POST['full_name'] ?? ''));
        $form['phone']     = trim($_POST['phone'] ?? '');

        if (!isValidFullName($form['full_name'])) {
            $errors['full_name'] = 'Use letters and spaces only (2–100 characters).';
        }
        if (!isValidPhone($form['phone'])) {
            $errors['phone'] = 'Use a Malaysian mobile number, e.g. 012-3456789.';
        }
        if (empty($errors)) {
            $pdo->prepare('UPDATE users SET full_name = ?, phone = ? WHERE user_id = ?')
                ->execute([$form['full_name'], $form['phone'] === '' ? null : $form['phone'], $userId]);
            $_SESSION['full_name'] = $form['full_name'];
            flash('success', 'Your profile has been updated.');
            redirect('profile.php');
        }

    } elseif ($action === 'password') {
        // Change password
        $current = $_POST['current_password'] ?? '';
        $new     = $_POST['password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if (!password_verify($current, $user['password_hash'])) {
            $errors['current_password'] = 'Your current password is incorrect.';
        }
        if (!isValidPassword($new)) {
            $errors['password'] = 'Password must be 6–8 characters with 1 uppercase letter, 1 number, 1 special character and no spaces.';
        } elseif ($new === $current) {
            $errors['password'] = 'Choose a password different from your current one.';
        }
        if ($new !== $confirm) {
            $errors['confirm_password'] = 'Passwords do not match.';
        }
        if (empty($errors)) {
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE user_id = ?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), $userId]);
            session_regenerate_id(true);
            flash('success', 'Your password has been changed.');
            redirect('profile.php');
        }
    }
}

$pageTitle = 'My Profile – Richiamo Coffee UNIMAS';
$activeNav = 'profile';
require_once __DIR__ . '/../includes/header.php';

function fieldError(array $errors, string $field): string {
    return '<small class="field-error" data-for="' . $field . '">' . e($errors[$field] ?? '') . '</small>';
}
$memberSince = !empty($user['created_at']) ? date('j M Y', strtotime($user['created_at'])) : '-';
?>

<div style="margin-bottom:12px;">
  <span class="badge-pill">UNIMAS Outlet &bull; Member since <?= e($memberSince) ?></span>
</div>

<section class="hero-card">
  <h1>Hi, <?= e(explode(' ', $form['full_name'])[0] ?: 'there') ?></h1>
  <p>Manage your account details and password.</p>
</section>

<section class="panel-card">

  <?= showFlash() ?>
  <?php if (isset($errors['form'])): ?>
    <div class="alert-msg alert-error" role="alert"><?= e($errors['form']) ?></div>
  <?php endif; ?>

  <!-- Account details -->
  <form method="POST" action="profile.php" id="profileForm" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="details">
    <h2 class="section-title">Account details</h2>

    <div class="form-group">
      <label for="email">Email</label>
      <input type="email" id="email" class="form-control" value="<?= e($user['email'] ?? '') ?>" readonly>
      <small class="field-hint">Your email is your login ID and cannot be changed.</small>
    </div>

    <div class="form-group">
      <label for="full_name">Full name</label>
      <input type="text" id="full_name" name="full_name" class="form-control"
             value="<?= e($form['full_name']) ?>" maxlength="100" required>
      <?= fieldError($errors, 'full_name') ?>
    </div>

    <div class="form-group">
      <label for="phone">Phone number <span class="optional">(optional)</span></label>
      <input type="tel" id="phone" name="phone" class="form-control"
             value="<?= e($form['phone']) ?>" maxlength="12" placeholder="012-3456789">
      <?= fieldError($errors, 'phone') ?>
    </div>

    <button type="submit" class="btn btn-dark btn-block">Save Changes</button>
  </form>
</section>

<section class="panel-card">
  <!-- Change password -->
  <form method="POST" action="profile.php" id="passwordForm" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="password">
    <h2 class="section-title">Change password</h2>

    <div class="form-group">
      <label for="current_password">Current password</label>
      <div class="pw-wrap">
        <input type="password" id="current_password" name="current_password" class="form-control"
               autocomplete="current-password" required>
        <button type="button" class="pw-toggle" data-target="current_password" aria-label="Show password">Show</button>
      </div>
      <?= fieldError($errors, 'current_password') ?>
    </div>

    <div class="form-group">
      <label for="password">New password</label>
      <div class="pw-wrap">
        <input type="password" id="password" name="password" class="form-control"
               maxlength="8" autocomplete="new-password" required>
        <button type="button" class="pw-toggle" data-target="password" aria-label="Show password">Show</button>
      </div>
      <ul class="pw-rules" id="pwRules" aria-live="polite">
        <li data-rule="length">6–8 characters</li>
        <li data-rule="upper">1 uppercase letter</li>
        <li data-rule="number">1 number</li>
        <li data-rule="special">1 special character (e.g. @ # $ !)</li>
        <li data-rule="space">No spaces</li>
      </ul>
      <?= fieldError($errors, 'password') ?>
    </div>

    <div class="form-group">
      <label for="confirm_password">Confirm new password</label>
      <input type="password" id="confirm_password" name="confirm_password" class="form-control"
             maxlength="8" autocomplete="new-password" required>
      <?= fieldError($errors, 'confirm_password') ?>
    </div>

    <button type="submit" class="btn btn-outline btn-block">Update Password</button>
  </form>

  <a href="logout.php" class="btn btn-outline btn-block" style="margin-top:12px;">Log Out</a>
</section>

<script src="<?= $basePath ?>/assets/js/auth.js"></script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>