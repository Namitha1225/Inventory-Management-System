<?php
require __DIR__ . '/config/db.php';

if (!empty($_SESSION['uid'])) {
    require __DIR__ . '/includes/auth_check.php';
    require_role('admin', 'staff');
    header('Location: ' . ($_SESSION['role'] === 'staff' ? 'staff_dashboard.php' : 'admin_dashboard.php'));
    exit;
}

$error = '';
$notice = $_SESSION['auth_flash'] ?? null;
unset($_SESSION['auth_flash']);
$submittedMode = (string)($_POST['action'] ?? '');
$activeMode = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? ($submittedMode === 'signup' ? 'signup' : 'signin')
    : (($_GET['mode'] ?? '') === 'signup' ? 'signup' : 'signin');
$loginInput = trim((string)($_POST['username'] ?? ''));
$signupUsername = trim((string)($_POST['username'] ?? ''));
$signupEmail = trim((string)($_POST['email'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string)($_POST['csrf'] ?? '');
    if (!in_array($submittedMode, ['signin', 'signup'], true)) {
        $error = 'Invalid request. Please try again.';
    } elseif (!isset($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $token)) {
        $error = 'Your session expired. Please try again.';
    } elseif ($submittedMode === 'signin') {
        $locked = ($_SESSION['fails'] ?? 0) >= 5 && time() - ($_SESSION['fail_at'] ?? 0) < 60;
        if ($locked) {
            $error = 'Too many attempts. Wait a minute and try again.';
        } else {
            $stmt = $pdo->prepare(
                'SELECT id, username, password_hash, role FROM users WHERE username = ? OR email = ? LIMIT 1'
            );
            $stmt->execute([$loginInput, $loginInput]);
            $user = $stmt->fetch();
            $hash = $user['password_hash'] ?? '$2y$10$abcdefghijklmnopqrstuuABCDEFGHIJKLMNOPQRSTUVWXYZ01234';

            if (password_verify((string)($_POST['password'] ?? ''), $hash) && $user) {
                session_regenerate_id(true);
                $_SESSION = [
                    'uid' => (int)$user['id'],
                    'uname' => $user['username'],
                    'role' => $user['role'],
                    'last' => time(),
                ];
                if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
                    $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                        ->execute([password_hash((string)$_POST['password'], PASSWORD_DEFAULT), $user['id']]);
                }
                header('Location: ' . ($user['role'] === 'staff' ? 'staff_dashboard.php' : 'admin_dashboard.php'));
                exit;
            }

            $_SESSION['fails'] = ($_SESSION['fails'] ?? 0) + 1;
            $_SESSION['fail_at'] = time();
            $error = 'Invalid username/email or password.';
        }
    } else {
        $email = trim((string)($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $confirmation = (string)($_POST['confirm_password'] ?? '');

        if (!preg_match('/\A[A-Za-z0-9._-]{3,60}\z/', $signupUsername)) {
            $error = 'Username must be 3-60 characters and use only letters, numbers, dots, underscores or hyphens.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
            $error = 'Enter a valid email address.';
        } elseif (strlen($password) < 10 || strlen($password) > 72) {
            $error = 'Password must be between 10 and 72 characters.';
        } elseif (!hash_equals($password, $confirmation)) {
            $error = 'Passwords do not match.';
        } else {
            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO users (username, email, password_hash, role) VALUES (?, ?, ?, ?)'
                );
                $stmt->execute([$signupUsername, $email, password_hash($password, PASSWORD_DEFAULT), 'staff']);
                $_SESSION['auth_flash'] = 'Account created successfully. Sign in to continue.';
                header('Location: login.php?mode=signin');
                exit;
            } catch (PDOException $ex) {
                if ($ex->getCode() === '23000') {
                    $error = 'That username or email address is already registered.';
                } else {
                    error_log($ex->getMessage());
                    $error = 'Could not create your account. Please try again.';
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#0f172a">
  <title>Welcome · Stockroom</title>
  <link rel="stylesheet" href="assets/css/style.css?v=4">
</head>
<body class="auth-page">
  <main class="auth-layout">
    <aside class="auth-aside">
      <a class="brand auth-brand" href="login.php"><span class="logo">S</span>Stockroom</a>
      <div class="auth-message">
        <p class="auth-eyebrow">INVENTORY, IN CONTROL</p>
        <h1>Everything in its right place.</h1>
        <p>Keep stock, activity, and your team moving together with one clear view of your inventory.</p>
      </div>
      <div class="auth-preview" aria-hidden="true">
        <div class="preview-head"><span>Stock overview</span><span class="preview-dot"></span></div>
        <div class="preview-metric"><span>Items tracked</span><strong>1,248</strong></div>
        <div class="preview-row"><span><i class="preview-swatch indigo"></i>In stock</span><b>892</b></div>
        <div class="preview-row"><span><i class="preview-swatch amber"></i>Needs attention</span><b>24</b></div>
        <div class="preview-bar"><span></span></div>
        <p class="preview-foot">A little more clarity, every day.</p>
      </div>
      <p class="auth-copyright">Stockroom Inventory Management</p>
    </aside>

    <section class="auth-main" aria-label="Account access">
      <div class="auth-card">
        <div class="auth-heading">
          <span class="auth-mobile-brand"><span class="logo">S</span>Stockroom</span>
          <h2>Welcome to Stockroom</h2>
          <p>Sign in or create a staff account to continue.</p>
        </div>

        <div class="auth-tabs" role="tablist" aria-label="Choose sign-in or sign-up">
          <button id="tab-signin" class="auth-tab <?= $activeMode === 'signin' ? 'active' : '' ?>" type="button" role="tab" aria-selected="<?= $activeMode === 'signin' ? 'true' : 'false' ?>" aria-controls="panel-signin" tabindex="<?= $activeMode === 'signin' ? '0' : '-1' ?>" data-auth-tab="signin">Sign in</button>
          <button id="tab-signup" class="auth-tab <?= $activeMode === 'signup' ? 'active' : '' ?>" type="button" role="tab" aria-selected="<?= $activeMode === 'signup' ? 'true' : 'false' ?>" aria-controls="panel-signup" tabindex="<?= $activeMode === 'signup' ? '0' : '-1' ?>" data-auth-tab="signup">Create account</button>
        </div>

        <section id="panel-signin" class="auth-panel" role="tabpanel" aria-labelledby="tab-signin" <?= $activeMode === 'signin' ? '' : 'hidden' ?>>
          <form method="post" action="login.php" class="auth-form">
            <input type="hidden" name="action" value="signin">
            <?= csrf_field() ?>
            <?php if ($activeMode === 'signin' && $error): ?><div class="flash error" role="alert"><?= e($error) ?></div><?php endif; ?>
            <?php if ($activeMode === 'signin' && $notice): ?><div class="flash success" role="status"><?= e($notice) ?></div><?php endif; ?>
            <label>Username or email
              <input name="username" autocomplete="username" required <?= $activeMode === 'signin' ? 'autofocus' : '' ?> value="<?= e($activeMode === 'signin' ? $loginInput : '') ?>" placeholder="you@company.com">
            </label>
            <label>Password
              <span class="password-field">
                <input id="login-password" type="password" name="password" autocomplete="current-password" required>
                <button class="password-toggle" type="button" data-password-toggle="login-password" aria-controls="login-password" aria-label="Show password" title="Show password">
                  <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/><path class="eye-slash" d="m3 3 18 18"/></svg>
                </button>
              </span>
            </label>
            <button class="btn primary auth-submit" type="submit">Sign in <span aria-hidden="true">→</span></button>
            <p class="auth-switch-hint">New to Stockroom? <button type="button" data-auth-tab="signup">Create an account</button></p>
          </form>
        </section>

        <section id="panel-signup" class="auth-panel" role="tabpanel" aria-labelledby="tab-signup" <?= $activeMode === 'signup' ? '' : 'hidden' ?>>
          <form method="post" action="login.php" class="auth-form">
            <input type="hidden" name="action" value="signup">
            <?= csrf_field() ?>
            <?php if ($activeMode === 'signup' && $error): ?><div class="flash error" role="alert"><?= e($error) ?></div><?php endif; ?>
            <p class="auth-role-note"><span aria-hidden="true">✓</span> New accounts are created with staff access.</p>
            <label>Username
              <input name="username" autocomplete="username" minlength="3" maxlength="60" pattern="[A-Za-z0-9._-]{3,60}" required <?= $activeMode === 'signup' ? 'autofocus' : '' ?> value="<?= e($activeMode === 'signup' ? $signupUsername : '') ?>" placeholder="Choose a username">
            </label>
            <label>Email
              <input type="email" name="email" autocomplete="email" maxlength="254" required value="<?= e($activeMode === 'signup' ? $signupEmail : '') ?>" placeholder="you@company.com">
            </label>
            <label>Password
              <span class="password-field">
                <input id="signup-password" type="password" name="password" autocomplete="new-password" minlength="10" maxlength="72" required>
                <button class="password-toggle" type="button" data-password-toggle="signup-password" aria-controls="signup-password" aria-label="Show password" title="Show password">
                  <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/><path class="eye-slash" d="m3 3 18 18"/></svg>
                </button>
              </span>
            </label>
            <label>Confirm password
              <span class="password-field">
                <input id="signup-confirm-password" type="password" name="confirm_password" autocomplete="new-password" minlength="10" maxlength="72" required>
                <button class="password-toggle" type="button" data-password-toggle="signup-confirm-password" aria-controls="signup-confirm-password" aria-label="Show password" title="Show password">
                  <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/><path class="eye-slash" d="m3 3 18 18"/></svg>
                </button>
              </span>
            </label>
            <button class="btn primary auth-submit" type="submit">Create staff account <span aria-hidden="true">→</span></button>
            <p class="auth-switch-hint">Already have an account? <button type="button" data-auth-tab="signin">Sign in</button></p>
          </form>
        </section>
        <p class="auth-security"><span aria-hidden="true">▣</span> Your account is protected with secure sign-in.</p>
      </div>
    </section>
  </main>
  <script src="assets/js/app.js?v=4" defer></script>
</body>
</html>
