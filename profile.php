<?php
require_once __DIR__ . '/auth.php';
$user = require_auth($conn);
$userId = (int) $user['id'];

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid session token.';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'profile') {
            $name = trim((string) ($_POST['name'] ?? ''));
            $email = trim((string) ($_POST['email'] ?? ''));
            if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = 'Please enter a valid name and email address.';
            } else {
                $stmt = mysqli_prepare($conn, 'UPDATE users SET name = ?, email = ? WHERE id = ?');
                mysqli_stmt_bind_param($stmt, 'ssi', $name, $email, $userId);
                if (mysqli_stmt_execute($stmt)) {
                    mysqli_stmt_close($stmt);
                    set_flash('success', 'Profile details updated.');
                    redirect('profile.php');
                } else {
                    mysqli_stmt_close($stmt);
                    $error = 'Could not update email (it may already be in use).';
                }
            }
        }

        if ($action === 'password') {
            $current = (string) ($_POST['current_password'] ?? '');
            $new = (string) ($_POST['new_password'] ?? '');
            $confirm = (string) ($_POST['confirm_password'] ?? '');

            $pwStmt = mysqli_prepare($conn, 'SELECT password FROM users WHERE id = ? LIMIT 1');
            mysqli_stmt_bind_param($pwStmt, 'i', $userId);
            mysqli_stmt_execute($pwStmt);
            $pwRow = mysqli_fetch_assoc(mysqli_stmt_get_result($pwStmt));
            mysqli_stmt_close($pwStmt);

            if (!$pwRow || !password_verify($current, $pwRow['password'])) {
                $error = 'Your current password is incorrect.';
            } elseif (strlen($new) < 6) {
                $error = 'New password must be at least 6 characters.';
            } elseif ($new !== $confirm) {
                $error = 'New passwords do not match.';
            } else {
                $hash = password_hash($new, PASSWORD_BCRYPT);
                $upd = mysqli_prepare($conn, 'UPDATE users SET password = ? WHERE id = ?');
                mysqli_stmt_bind_param($upd, 'si', $hash, $userId);
                mysqli_stmt_execute($upd);
                mysqli_stmt_close($upd);
                set_flash('success', 'Password changed successfully.');
                redirect('profile.php');
            }
        }
    }
}

$pageTitle = 'Profile';
$pageSubtitle = 'Manage your account details and password';
$activeNav = 'profile';
include __DIR__ . '/header.php';
?>

<?php if ($error !== ''): ?>
    <div class="alert alert-danger mb-2"><?php echo e($error); ?></div>
<?php endif; ?>

<div class="grid-2">
    <section class="card">
        <h2 class="card-title mb-2">Account Information</h2>
        <form method="POST" action="profile.php" class="stack-form">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="profile">
            <label class="field">
                <span>Full Name</span>
                <input type="text" name="name" value="<?php echo e($user['name']); ?>" required>
            </label>
            <label class="field">
                <span>Email Address</span>
                <input type="email" name="email" value="<?php echo e($user['email']); ?>" required>
            </label>
            <div class="muted" style="font-size:12px;">
                Member since <?php echo e(date('F j, Y', strtotime($user['created_at']))); ?>
            </div>
            <button type="submit" class="btn btn-primary">Save Profile</button>
        </form>
    </section>

    <section class="card">
        <h2 class="card-title mb-2">Change Password</h2>
        <form method="POST" action="profile.php" class="stack-form">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="password">
            <label class="field">
                <span>Current Password</span>
                <input type="password" name="current_password" required>
            </label>
            <label class="field">
                <span>New Password</span>
                <input type="password" name="new_password" placeholder="Min. 6 characters" required>
            </label>
            <label class="field">
                <span>Confirm New Password</span>
                <input type="password" name="confirm_password" required>
            </label>
            <button type="submit" class="btn btn-secondary">Update Password</button>
        </form>
    </section>
</div>

<?php include __DIR__ . '/footer.php'; ?>
