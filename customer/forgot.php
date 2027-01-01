<?php
// Forgot password – step 1: ask for the email and create a one-time reset link.
// The link is valid for 30 minutes and can only be used once.
//  Only a hash of the token is stored, so a leaked database cannot be used to reset passwords.

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/mailer.php';

if (isset($_SESSION['user_id'])) {
    redirect(homeForRole($_SESSION['role']));
}

$email    = '';
$error    = '';
$sent     = false;
$demoLink = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim($_POST['email'] ?? ''));

    if (!csrf_valid()) {
        $error = 'Your session expired. Please try again.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        $stmt = $pdo->prepare('SELECT user_id, full_name FROM users WHERE email = ? AND is_active = 1 LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user) {
            $token   = bin2hex(random_bytes(32));                 // goes in the link
            $expires = date('Y-m-d H:i:s', time() + 30 * 60);
            $pdo->prepare('UPDATE users SET reset_token_hash = ?, reset_expires = ? WHERE user_id = ?')
                ->execute([hash('sha256', $token), $expires, $user['user_id']]);

            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $link   = $scheme . '://' . $_SERVER['HTTP_HOST'] . BASE_PATH . '/customer/reset.php?token=' . $token;

            // Send the link by email (includes/mailer.php).
            $mailed = sendEmail($email, $user['full_name'], 'Reset your Richiamo password',
                "Hi {$user['full_name']},\n\n"
                . "We received a request to reset your Richiamo Coffee UNIMAS password.\n"
                . "Click this link to choose a new one (valid for 30 minutes, one use only):\n\n"
                . "$link\n\n"
                . "If you did not ask for this, ignore this email. Your password stays the same.");

            // If email is not set up or fails, show the link on screen
            // ONLY when running locally on XAMPP, for testing.
            if (!$mailed && (in_array($_SERVER['HTTP_HOST'] ?? '', ['localhost', '127.0.0.1'], true)
                      || str_starts_with($_SERVER['HTTP_HOST'] ?? '', '127.0.0.1:')
                      || str_starts_with($_SERVER['HTTP_HOST'] ?? '', 'localhost:'))) {
                $demoLink = $link;
            }
        }
        // Same message whether or not the email exists, so nobody can check which emails are registered
        $sent = true;
    }
}

$pageTitle = 'Forgot Password – Richiamo Coffee UNIMAS';
$activeNav = 'profile';
require_once __DIR__ . '/../includes/header.php';
?>

<div style="margin-bottom:12px;">
  <span class="badge-pill">UNIMAS Outlet &bull; Customer Account</span>
</div>

<section class="hero-card">
  <h1>Forgot your password?</h1>
  <p>We will send a one-time link to reset it. The link works for 30 minutes.</p>
</section>

<section class="panel-card">

  <?php if ($sent): ?>
    <div class="alert-msg alert-success" role="status">
      If <?= e($email) ?> is registered, a reset link has been sent. The link expires in 30 minutes.
    </div>
    <?php if ($demoLink !== ''): ?>
      <div class="alert-msg alert-info">
        <strong>Local testing only:</strong> the email could not be sent (is mail_config.php set up?), so here is the link:<br>
        <a href="<?= e($demoLink) ?>" style="word-break:break-all;">Reset password</a>
      </div>
    <?php endif; ?>
    <a href="login.php" class="btn btn-dark btn-block">Back to Login</a>

  <?php else: ?>
    <p class="panel-intro">Enter the email you registered with.</p>
    <?php if ($error !== ''): ?>
      <div class="alert-msg alert-error" role="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="POST" action="forgot.php" novalidate>
      <?= csrf_field() ?>
      <div class="form-group">
        <label for="email">Email</label>
        <input type="email" id="email" name="email" class="form-control"
               value="<?= e($email) ?>" placeholder="name@domain.com" required>
      </div>
      <button type="submit" class="btn btn-dark btn-block">Send Reset Link</button>
    </form>
    <p class="auth-switch"><a href="login.php">Back to login</a></p>
  <?php endif; ?>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>