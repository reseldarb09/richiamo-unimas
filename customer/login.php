<?php
// Login page – all roles (customer, barista, admin) sign in here.
// Security: prepared statements, password_verify(), CSRF token,
// account lock after 5 wrong passwords, session ID regenerated on login.

require_once __DIR__ . '/../includes/auth.php';

// Go straight to the right dashboard after logined in
if (isset($_SESSION['user_id'], $_SESSION['role'])) {
    redirect(homeForRole($_SESSION['role']));
}

$next  = $_GET['next'] ?? $_POST['next'] ?? '';
$email = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    $now      = date('Y-m-d H:i:s');

    if (!csrf_valid()) {
        $error = 'Your session expired. Please try again.';
    } elseif ($email === '' || $password === '') {
        $error = 'Please enter your email and password.';
    } else {
        $stmt = $pdo->prepare('SELECT user_id, full_name, password_hash, role, is_active,
                                      failed_attempts, locked_until
                               FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && $user['locked_until'] !== null && $user['locked_until'] > $now) {
            // Account is temporarily locked
            $until = date('g:i A', strtotime($user['locked_until']));
            $error = "Too many failed attempts. Please try again after $until.";

        } elseif ($user && password_verify($password, $user['password_hash'])) {
            if ((int)$user['is_active'] !== 1) {
                $error = 'This account has been deactivated. Please contact the outlet admin.';
            } else {
                // Success: reset the counter, start the session, send to dashboard
                $pdo->prepare('UPDATE users SET failed_attempts = 0, locked_until = NULL WHERE user_id = ?')
                    ->execute([$user['user_id']]);
                loginUser($user);
                redirect(safeNext($next) ?? homeForRole($user['role']));
            }

        } else {
            // Wrong email or password. Same message for both, so attackers
            // cannot tell which emails are registered.
            $error = 'Incorrect email or password.';

            if ($user) {
                $attempts = (int)$user['failed_attempts'] + 1;
                if ($attempts >= MAX_LOGIN_ATTEMPTS) {
                    $lockUntil = date('Y-m-d H:i:s', time() + LOCK_MINUTES * 60);
                    $pdo->prepare('UPDATE users SET failed_attempts = 0, locked_until = ? WHERE user_id = ?')
                        ->execute([$lockUntil, $user['user_id']]);
                    $error = 'Too many failed attempts. Your account is locked for ' . LOCK_MINUTES . ' minutes.';
                } else {
                    $pdo->prepare('UPDATE users SET failed_attempts = ? WHERE user_id = ?')
                        ->execute([$attempts, $user['user_id']]);
                }
            }
        }
    }
}

$pageTitle = 'Login – Richiamo Coffee UNIMAS';
$activeNav = 'profile';
require_once __DIR__ . '/../includes/header.php';
?>

<div style="margin-bottom:12px;">
  <span class="badge-pill">UNIMAS Outlet &bull; Customer Account</span>
</div>

<section class="hero-card">
  <h1>Welcome back</h1>
  <p>Log in, order ahead, and grab it on your way to class.</p>
</section>

<section class="panel-card">

  <?= showFlash() ?>
  <?php if ($error !== ''): ?>
    <div class="alert-msg alert-error" role="alert"><?= e($error) ?></div>
  <?php endif; ?>

  <form method="POST" action="login.php" id="loginForm" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="next" value="<?= e($next) ?>">

    <div class="form-group">
      <label for="email">Email</label>
      <input type="email" id="email" name="email" class="form-control"
             value="<?= e($email) ?>" placeholder="name@domain.com"
             autocomplete="email" required>
      <small class="field-error" data-for="email"></small>
    </div>

    <div class="form-group">
      <label for="password">Password</label>
      <div class="pw-wrap">
        <input type="password" id="password" name="password" class="form-control"
               autocomplete="current-password" required>
        <button type="button" class="pw-toggle" data-target="password"
                aria-label="Show password">Show</button>
      </div>
      <small class="field-error" data-for="password"></small>
    </div>

    <p class="forgot-link"><a href="forgot.php">Forgot password?</a></p>

    <button type="submit" class="btn btn-dark btn-block">Log In</button>
  </form>

  <p class="auth-switch">New to Richiamo?
    <a href="register.php<?= $next !== '' ? '?next=' . urlencode($next) : '' ?>">Create an account</a>
  </p>
  <div class="auth-footer">
    <a href="<?= $basePath ?>/index.php">&larr; Back to home</a>
    <a href="<?= $basePath ?>/barista/login.php">Staff sign in</a>
  </div>
</section>

<script src="<?= $basePath ?>/assets/js/auth.js"></script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
<style>
  .top-bar a[href$="/customer/login.php"] { display: none; }
</style>