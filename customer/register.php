<?php
// Customer registration.
// Every rule is checked in JavaScript (instant feedback) AND here in PHP
// (because JavaScript can be switched off or bypassed).

require_once __DIR__ . '/../includes/auth.php';

if (isset($_SESSION['user_id'])) {
    redirect(homeForRole($_SESSION['role']));
}

$next   = $_GET['next'] ?? $_POST['next'] ?? '';
$old    = ['full_name' => '', 'email' => '', 'phone' => ''];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['full_name'] = preg_replace('/\s+/', ' ', trim($_POST['full_name'] ?? ''));
    $old['email']     = strtolower(trim($_POST['email'] ?? ''));
    $old['phone']     = trim($_POST['phone'] ?? '');
    $password         = $_POST['password'] ?? '';
    $confirm          = $_POST['confirm_password'] ?? '';
    $consent          = isset($_POST['consent']);

    if (!csrf_valid()) {
        $errors['form'] = 'Your session expired. Please try again.';
    }
    if (!isValidFullName($old['full_name'])) {
        $errors['full_name'] = 'Use letters and spaces only (2–100 characters).';
    }
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || strlen($old['email']) > 120) {
        $errors['email'] = 'Please enter a valid email address.';
    }
    if (!isValidPhone($old['phone'])) {
        $errors['phone'] = 'Use a Malaysian mobile number, e.g. 012-3456789.';
    }
    if (!isValidPassword($password)) {
        $errors['password'] = 'Password must be 6–8 characters with 1 uppercase letter, 1 number, 1 special character and no spaces.';
    }
    if ($password !== $confirm) {
        $errors['confirm_password'] = 'Passwords do not match.';
    }
    if (!$consent) {
        $errors['consent'] = 'Please agree to the privacy notice to continue.';
    }

    // Email must not already be registered
    if (!isset($errors['email'])) {
        $check = $pdo->prepare('SELECT 1 FROM users WHERE email = ? LIMIT 1');
        $check->execute([$old['email']]);
        if ($check->fetch()) {
            $errors['email'] = 'This email is already registered. Please log in instead.';
        }
    }

    if (empty($errors)) {
        $stmt = $pdo->prepare('INSERT INTO users (full_name, email, phone, password_hash, role, consent_at)
                               VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->execute([
            $old['full_name'],
            $old['email'],
            $old['phone'] === '' ? null : $old['phone'],
            password_hash($password, PASSWORD_DEFAULT),   // never store the real password
            'customer',                                   // public sign-ups are always customers
            date('Y-m-d H:i:s'),
        ]);

        // Log the new customer in straight away
        loginUser([
            'user_id'   => $pdo->lastInsertId(),
            'role'      => 'customer',
            'full_name' => $old['full_name'],
        ]);
        flash('success', 'Welcome, ' . $old['full_name'] . '! Your account has been created.');
        redirect(safeNext($next) ?? homeForRole('customer'));
    }
}

$pageTitle = 'Register – Richiamo Coffee UNIMAS';
$activeNav = 'profile';
require_once __DIR__ . '/../includes/header.php';

// Small helper: print the error under a field, if any
function fieldError(array $errors, string $field): string {
    $msg = $errors[$field] ?? '';
    return '<small class="field-error" data-for="' . $field . '">' . e($msg) . '</small>';
}
?>

<div style="margin-bottom:12px;">
  <span class="badge-pill">UNIMAS Outlet &bull; Customer Account</span>
</div>

<section class="hero-card">
  <h1>Create your account</h1>
  <p>Register once, then pre-order your coffee in seconds.</p>
</section>

<section class="panel-card">

  <?php if ($next === 'cart'): ?>
    <div class="alert-msg alert-info">Please register or log in to check out your order.</div>
  <?php endif; ?>
  <?php if (isset($errors['form'])): ?>
    <div class="alert-msg alert-error" role="alert"><?= e($errors['form']) ?></div>
  <?php elseif (!empty($errors)): ?>
    <div class="alert-msg alert-error" role="alert">Please fix the highlighted fields below.</div>
  <?php endif; ?>

  <form method="POST" action="register.php" id="registerForm" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="next" value="<?= e($next) ?>">

    <div class="form-group">
      <label for="full_name">Full name</label>
      <input type="text" id="full_name" name="full_name" class="form-control"
             value="<?= e($old['full_name']) ?>" maxlength="100"
             placeholder="Your Name" autocomplete="name" required>
      <?= fieldError($errors, 'full_name') ?>
    </div>

    <div class="form-group">
      <label for="email">Email</label>
      <input type="email" id="email" name="email" class="form-control"
             value="<?= e($old['email']) ?>" maxlength="120"
             placeholder="name@domain.com" autocomplete="email" required>
      <?= fieldError($errors, 'email') ?>
    </div>

    <div class="form-group">
      <label for="phone">Phone number <span class="optional">(optional)</span></label>
      <input type="tel" id="phone" name="phone" class="form-control"
             value="<?= e($old['phone']) ?>" maxlength="12"
             placeholder="012-3456789" autocomplete="tel">
      <?= fieldError($errors, 'phone') ?>
    </div>

    <div class="form-group">
      <label for="password">Password</label>
      <div class="pw-wrap">
        <input type="password" id="password" name="password" class="form-control"
               maxlength="8" autocomplete="new-password" required>
        <button type="button" class="pw-toggle" data-target="password"
                aria-label="Show password">Show</button>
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
      <label for="confirm_password">Confirm password</label>
      <input type="password" id="confirm_password" name="confirm_password" class="form-control"
             maxlength="8" autocomplete="new-password" required>
      <?= fieldError($errors, 'confirm_password') ?>
    </div>

    <div class="form-group">
      <label class="checkbox-row">
        <input type="checkbox" name="consent" id="consent" <?= isset($_POST['consent']) ? 'checked' : '' ?>>
        <span>I agree that Richiamo Coffee UNIMAS may use my name, email and phone number
          to process my orders, in line with the Personal Data Protection Act 2010.</span>
      </label>
      <?= fieldError($errors, 'consent') ?>
    </div>

    <button type="submit" class="btn btn-dark btn-block">Create Account</button>
  </form>

  <p class="auth-switch">Already have an account?
    <a href="login.php<?= $next !== '' ? '?next=' . urlencode($next) : '' ?>">Log in</a>
  </p>
</section>

<script src="<?= $basePath ?>/assets/js/auth.js"></script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>