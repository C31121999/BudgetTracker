<?php
require_once __DIR__ . '/auth.php';

$error = '';
$success = '';
$resetLink = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid session token. Please try again.';
    } else {
        $email = trim((string) ($_POST['email'] ?? ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } else {
            $stmt = mysqli_prepare($conn, 'SELECT id FROM users WHERE email = ? LIMIT 1');
            mysqli_stmt_bind_param($stmt, 's', $email);
            mysqli_stmt_execute($stmt);
            $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if ($user) {
                $token = bin2hex(random_bytes(24));
                $expires = date('Y-m-d H:i:s', time() + 3600);

                $del = mysqli_prepare($conn, 'DELETE FROM password_resets WHERE email = ?');
                mysqli_stmt_bind_param($del, 's', $email);
                mysqli_stmt_execute($del);
                mysqli_stmt_close($del);

                $ins = mysqli_prepare($conn, 'INSERT INTO password_resets (email, token, expires_at) VALUES (?, ?, ?)');
                mysqli_stmt_bind_param($ins, 'sss', $email, $token, $expires);
                mysqli_stmt_execute($ins);
                mysqli_stmt_close($ins);

                $resetLink = 'reset_password.php?token=' . urlencode($token);
            }

            $success = 'If an account matches that email, a password reset link has been generated (valid for 1 hour).';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password · <?php echo e(APP_NAME); ?></title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="auth-body">
    <div class="auth-single">
        <div class="auth-card">
            <div class="brand-lockup dark" style="margin-bottom:18px;">
                <span class="brand-mark"><?php echo render_icon('split', 20); ?></span>
                <span><?php echo e(APP_NAME); ?></span>
            </div>
            <h2>Reset your password</h2>
            <p class="muted">Enter your account email and we will generate a reset link.</p>

            <?php if ($error !== ''): ?>
                <div class="alert alert-danger"><?php echo e($error); ?></div>
            <?php endif; ?>

            <?php if ($success !== ''): ?>
                <div class="alert alert-success"><?php echo e($success); ?></div>
                <?php if ($resetLink !== ''): ?>
                    <div class="dev-reset-box">
                        <strong>Local Dev Mode:</strong> Email delivery is not configured on localhost. Use this link directly:<br>
                        <a href="<?php echo e($resetLink); ?>"><?php echo e($resetLink); ?></a>
                    </div>
                <?php endif; ?>
            <?php endif; ?>

            <form method="POST" action="forgot_password.php" class="stack-form">
                <?php echo csrf_field(); ?>
                <label class="field">
                    <span>Email address</span>
                    <input type="email" name="email" placeholder="you@example.com" required autofocus>
                </label>
                <button type="submit" class="btn btn-primary btn-block">Generate reset link</button>
            </form>

            <p class="auth-footer"><a href="login.php">Back to sign in</a></p>
        </div>
    </div>
</body>
</html>
