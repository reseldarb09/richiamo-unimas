<?php
require_once __DIR__ . '/../includes/db.php';

if (isset($_SESSION['user_id']) && in_array($_SESSION['role'] ?? '', ['barista', 'admin'], true)) {
    header("Location: " . BASE_PATH . "/barista/dashboard.php");
    exit;
}

$error = '';
$emailInput = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $emailInput = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($emailInput === '' || $password === '') {
        $error = 'Please enter both email address and password.';
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? AND role IN ('barista', 'admin') LIMIT 1");
        $stmt->execute([$emailInput]);
        $user = $stmt->fetch();

        if (!$user || (int)$user['is_active'] !== 1) {
            $error = 'Invalid barista credentials or inactive account.';
        } elseif (!empty($user['locked_until']) && strtotime($user['locked_until']) > time()) {
            $error = 'Account temporarily locked due to failed attempts. Try again later.';
        } elseif (password_verify($password, $user['password_hash'])) {
            // Reset failed attempts & set session
            $pdo->prepare("UPDATE users SET failed_attempts = 0, locked_until = NULL WHERE user_id = ?")
                ->execute([$user['user_id']]);

            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$user['user_id'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['role'] = $user['role'];

            header("Location: " . BASE_PATH . "/barista/dashboard.php");
            exit;
        } else {
            $attempts = (int)$user['failed_attempts'] + 1;
            $lockedUntil = $attempts >= 5 ? date('Y-m-d H:i:s', strtotime('+15 minutes')) : null;
            $pdo->prepare("UPDATE users SET failed_attempts = ?, locked_until = ? WHERE user_id = ?")
                ->execute([$attempts, $lockedUntil, $user['user_id']]);
            $error = 'Incorrect password. Please try again.';
        }
    }
}

$pageTitle = 'Barista Sign In · Richiamo Coffee UNIMAS';
require_once __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="<?= $basePath ?>/assets/css/barista.css">

<div class="hero-card" style="margin-top: 10px;">
  <div style="font-size:0.75rem; text-transform:uppercase; letter-spacing:0.6px; opacity:0.85;">Barista Workspace</div>
  <h1>Welcome back · Barista</h1>
  <p>Sign in with your Richiamo UNIMAS staff account to manage the live order queue and menu availability.</p>
</div>

<div class="panel-card">
  <?php if ($error): ?>
    <div class="alert-msg alert-error"><?= e($error) ?></div>
  <?php endif; ?>

  <form method="POST" action="">
    <div style="margin-bottom: 14px;">
      <label for="email" style="display:block; font-weight:700; font-size:0.85rem; margin-bottom:5px;">Email address</label>
      <input type="email" id="email" name="email" required value="<?= e($emailInput) ?>"
             placeholder="barista@richiamo.my"
             style="width:100%; padding:10px 12px; border:1px solid var(--border); border-radius:10px; font-size:0.9rem;">
    </div>

    <div style="margin-bottom: 16px;">
      <label for="password" style="display:block; font-weight:700; font-size:0.85rem; margin-bottom:5px;">Password</label>
      <input type="password" id="password" name="password" required
             placeholder="Enter your password"
             style="width:100%; padding:10px 12px; border:1px solid var(--border); border-radius:10px; font-size:0.9rem;">
    </div>

    <button type="submit" class="btn btn-dark btn-block">Enter Barista Workspace</button>
  </form>

  <div style="margin-top: 14px; padding-top: 12px; border-top: 1px dashed var(--border); display:flex; justify-content:space-between; align-items:center; font-size:0.8rem;">
    <a href="<?= $basePath ?>/index.php" style="color:var(--text-muted); text-decoration:none;">← Back to Customer Site</a>
    <button type="button" class="details-link" onclick="document.getElementById('email').value='barista@richiamo.my';">
      Use barista@richiamo.my
    </button>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
