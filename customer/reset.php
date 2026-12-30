<?php
// Forgot password – step 2: set a new password using the link from forgot.php.

require_once __DIR__ . '/../includes/auth.php';

$token  = $_GET['token'] ?? $_POST['token'] ?? '';
$errors = [];
$user   = false;

// Find the account this token belongs to (still valid, not expired)
if (preg_match('/^[a-f0-9]{64}$/', $token)) {
    $stmt = $pdo->prepare('SELECT user_id, full_name FROM users
                           WHERE reset_token_hash = ? AND reset_expires > ? AND is_active = 1 LIMIT 1');
    $stmt->execute([hash('sha256', $token), date('Y-m-d H:i:s')]);
    $user = $stmt->fetch();
}

if ($user && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';

    if (!csrf_valid()) {
        $errors['form'] = 'Your session expired. Please try again.';
    }
    if (!isValidPassword($password)) {
        $errors['password'] = 'Password must be 6–8 characters with 1 uppercase letter, 1 number, 1 special character and no spaces.';
    }
    if ($password !== $confirm) {
        $errors['confirm_password'] = 'Passwords do not match.';
    }

    if (empty($errors)) {
        // Save the new password, use up the token, and unlock the account
        $pdo->prepare('UPDATE users SET password_hash = ?, reset_token_hash = NULL, reset_expires = NULL,
                              failed_attempts = 0, locked_until = NULL
                       WHERE user_id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $user['user_id']]);
        flash('success', 'Your password has been reset. Please log in with your new password.');
        redirect('login.php');
    }
}

$pageTitle = 'Reset Password – Richiamo Coffee UNIMAS';
$activeNav = 'profile';
require_once __DIR__ . '/../includes/header.php';
?>

<div style="margin-bottom:12px;">
  <span class="badge-pill">UNIMAS Outlet &bull; Customer Account</span>
</div>

<section class="hero-card">
  <h1>Set a new password</h1>
  <p>Choose a password you have not used here before.</p>
</section>

<section class="panel-card">

  <?php if (!$user): ?>
    <div class="alert-msg alert-error" role="alert">This reset link is invalid or has expired.</div>
    <a href="forgot.php" class="btn btn-dark btn-block">Request a New Link</a>

  <?php else: ?>
    <p class="panel-intro">Hi <?= e($user['full_name']) ?>, enter your new password below.</p>
    <?php if (isset($errors['form'])): ?>
      <div class="alert-msg alert-error" role="alert"><?= e($errors['form']) ?></div>
    <?php endif; ?>

    <form method="POST" action="reset.php" id="resetForm" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="token" value="<?= e($token) ?>">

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
        <small class="field-error" data-for="password"><?= e($errors['password'] ?? '') ?></small>
      </div>

      <div class="form-group">
        <label for="confirm_password">Confirm new password</label>
        <input type="password" id="confirm_password" name="confirm_password" class="form-control"
               maxlength="8" autocomplete="new-password" required>
        <small class="field-error" data-for="confirm_password"><?= e($errors['confirm_password'] ?? '') ?></small>
      </div>

      <button type="submit" class="btn btn-dark btn-block">Reset Password</button>
    </form>
  <?php endif; ?>
</section>

<script src="<?= $basePath ?>/assets/js/auth.js"></script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>