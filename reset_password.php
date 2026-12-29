<?php
require_once __DIR__ . '/auth.php';

$token = trim((string) ($_GET['token'] ?? $_POST['token'] ?? ''));
$error = '';
$validRow = null;

if ($token !== '') {
    $stmt = mysqli_prepare(
        $conn,
        'SELECT id, email, expires_at FROM password_resets WHERE token = ? AND expires_at > NOW() LIMIT 1'
    );
    mysqli_stmt_bind_param($stmt, 's', $token);
    mysqli_stmt_execute($stmt);
    $validRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $validRow) {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid session token. Please try again.';
    } else {
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['password_confirm'] ?? '');

        if (strlen($password) < 6) {
            $error = 'Password must be at least 6 characters long.';
        } elseif ($password !== $confirm) {
            $error = 'Passwords do not match.';
        } else {
            $hash = password_hash($password, PASSWORD_BCRYPT);
            $upd = mysqli_prepare($conn, 'UPDATE users SET password = ? WHERE email = ?');
            mysqli_stmt_bind_param($upd, 'ss', $hash, $validRow['email']);
            mysqli_stmt_execute($upd);
            mysqli_stmt_close($upd);

            $del = mysqli_prepare($conn, 'DELETE FROM password_resets WHERE email = ?');
            mysqli_stmt_bind_param($del, 's', $validRow['email']);
            mysqli_stmt_execute($del);
            mysqli_stmt_close($del);

            set_flash('success', 'Password updated! You can now sign in with your new password.');
            redirect('login.php');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Choose New Password · <?php echo e(APP_NAME); ?></title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="auth-body">
    <div class="auth-single">
        <div class="auth-card">
            <h2>Choose a new password</h2>
            <?php if (!$validRow): ?>
                <div class="alert alert-danger">This reset link is invalid or has expired.</div>
                <p class="auth-footer"><a href="forgot_password.php">Request a new reset link</a></p>
            <?php else: ?>
                <p class="muted">Setting a new password for <strong><?php echo e($validRow['email']); ?></strong>.</p>
                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger"><?php echo e($error); ?></div>
                <?php endif; ?>
                <form method="POST" action="reset_password.php" class="stack-form">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="token" value="<?php echo e($token); ?>">
                    <label class="field">
                        <span>New password</span>
                        <input type="password" name="password" placeholder="Min. 6 characters" required autofocus>
                    </label>
                    <label class="field">
                        <span>Confirm new password</span>
                        <input type="password" name="password_confirm" placeholder="Repeat password" required>
                    </label>
                    <button type="submit" class="btn btn-primary btn-block">Update password</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
