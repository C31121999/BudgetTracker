<?php
require_once __DIR__ . '/auth.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid session token. Please refresh and try again.';
    } else {
        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if ($email === '' || $password === '') {
            $error = 'Please enter both your email and password.';
        } else {
            $stmt = mysqli_prepare($conn, 'SELECT id, name, password FROM users WHERE email = ? LIMIT 1');
            mysqli_stmt_bind_param($stmt, 's', $email);
            mysqli_stmt_execute($stmt);
            $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if ($user && password_verify($password, $user['password'])) {
                login_user((int) $user['id']);
                set_flash('success', 'Welcome back, ' . $user['name'] . '!');
                redirect('dashboard.php');
            } else {
                $error = 'Invalid email or password.';
            }
        }
    }
}

$flashes = get_flashes();
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In · <?php echo e(APP_NAME); ?></title>
    <link rel="stylesheet" href="style.css">
    <script src="script.js" defer></script>
</head>
<body class="auth-body">
    <div class="auth-shell">
        <aside class="auth-brand-panel">
            <div class="brand-lockup">
                <span class="brand-mark"><?php echo render_icon('split', 22); ?></span>
                <span><?php echo e(APP_NAME); ?></span>
            </div>
            <h1>Give every paycheck a clear job before you spend a cent.</h1>
            <p class="auth-lead">
                Split income into smart spending envelopes, watch your live daily burn rate,
                and stay ahead of bills and savings goals in one calm workspace.
            </p>
            <ul class="auth-features">
                <li><?php echo render_icon('check', 16); ?> Auto-split paychecks using 50/30/20 or custom ratios</li>
                <li><?php echo render_icon('check', 16); ?> Real-time envelope burn rate & safe daily spend</li>
                <li><?php echo render_icon('check', 16); ?> Savings goal milestones & recurring bill reminders</li>
            </ul>
            <div class="demo-card">
                <div class="demo-card-title">Demo Account (after SQL import)</div>
                <div class="demo-card-row"><span>Email</span><code>demo@pocketsplit.local</code></div>
                <div class="demo-card-row"><span>Password</span><code>password123</code></div>
            </div>
        </aside>

        <main class="auth-form-panel">
            <div class="auth-card">
                <h2>Welcome back</h2>
                <p class="muted">Sign in to manage your envelopes and paychecks.</p>

                <?php foreach ($flashes as $flash): ?>
                    <div class="alert alert-<?php echo e($flash['type']); ?>"><?php echo e($flash['message']); ?></div>
                <?php endforeach; ?>

                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger"><?php echo e($error); ?></div>
                <?php endif; ?>

                <form method="POST" action="login.php" class="stack-form" novalidate>
                    <?php echo csrf_field(); ?>
                    <label class="field">
                        <span>Email address</span>
                        <input type="email" name="email" value="<?php echo e($email); ?>" placeholder="you@example.com" required autofocus>
                    </label>
                    <label class="field">
                        <span class="field-row">
                            <span>Password</span>
                            <a href="forgot_password.php" class="link-subtle">Forgot password?</a>
                        </span>
                        <input type="password" name="password" placeholder="Enter your password" required>
                    </label>
                    <button type="submit" class="btn btn-primary btn-block">Sign in</button>
                </form>

                <p class="auth-footer">
                    New to <?php echo e(APP_NAME); ?>? <a href="register.php">Create a free account</a>
                </p>
            </div>
        </main>
    </div>
</body>
</html>
