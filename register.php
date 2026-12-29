<?php
require_once __DIR__ . '/auth.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

$error = '';
$name = '';
$email = '';
$currency = 'USD';
$preset = '50_30_20';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid session token. Please refresh and try again.';
    } else {
        $name = trim((string) ($_POST['name'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['password_confirm'] ?? '');
        $currency = array_key_exists($_POST['currency'] ?? '', currency_options()) ? $_POST['currency'] : 'USD';
        $preset = in_array($_POST['preset'] ?? '', ['50_30_20', '60_20_20', '70_20_10'], true)
            ? $_POST['preset']
            : '50_30_20';

        if ($name === '' || $email === '' || $password === '') {
            $error = 'Please fill in all required fields.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } elseif (strlen($password) < 6) {
            $error = 'Password must be at least 6 characters long.';
        } elseif ($password !== $confirm) {
            $error = 'Passwords do not match.';
        } else {
            $check = mysqli_prepare($conn, 'SELECT id FROM users WHERE email = ? LIMIT 1');
            mysqli_stmt_bind_param($check, 's', $email);
            mysqli_stmt_execute($check);
            $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($check));
            mysqli_stmt_close($check);

            if ($exists) {
                $error = 'An account with that email already exists.';
            } else {
                $hash = password_hash($password, PASSWORD_BCRYPT);
                $stmt = mysqli_prepare(
                    $conn,
                    'INSERT INTO users (name, email, password, currency) VALUES (?, ?, ?, ?)'
                );
                mysqli_stmt_bind_param($stmt, 'ssss', $name, $email, $hash, $currency);
                if (mysqli_stmt_execute($stmt)) {
                    $newUserId = (int) mysqli_insert_id($conn);
                    mysqli_stmt_close($stmt);

                    create_default_envelopes($conn, $newUserId, $preset);
                    login_user($newUserId);
                    set_flash('success', 'Account created! Your starter envelopes are ready to fund.');
                    redirect('dashboard.php');
                } else {
                    mysqli_stmt_close($stmt);
                    $error = 'Could not create your account. Please try again.';
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Account · <?php echo e(APP_NAME); ?></title>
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
            <h1>Start with a ready-made envelope blueprint.</h1>
            <p class="auth-lead">
                Pick a starter paycheck split rule when you join. You can tweak every envelope,
                percentage, icon, and savings target anytime.
            </p>
            <ul class="auth-features">
                <li><?php echo render_icon('check', 16); ?> 50 / 30 / 20 Balanced Rule (Needs / Wants / Savings)</li>
                <li><?php echo render_icon('check', 16); ?> 60 / 20 / 20 Essential-First + Debt Payoff</li>
                <li><?php echo render_icon('check', 16); ?> 70 / 20 / 10 Simple Minimalist Setup</li>
            </ul>
        </aside>

        <main class="auth-form-panel">
            <div class="auth-card">
                <h2>Create your account</h2>
                <p class="muted">Set up your smart envelope budget in under a minute.</p>

                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger"><?php echo e($error); ?></div>
                <?php endif; ?>

                <form method="POST" action="register.php" class="stack-form" novalidate>
                    <?php echo csrf_field(); ?>
                    <label class="field">
                        <span>Full name</span>
                        <input type="text" name="name" value="<?php echo e($name); ?>" placeholder="Alex Morgan" required autofocus>
                    </label>
                    <label class="field">
                        <span>Email address</span>
                        <input type="email" name="email" value="<?php echo e($email); ?>" placeholder="you@example.com" required>
                    </label>
                    <div class="grid-2">
                        <label class="field">
                            <span>Password</span>
                            <input type="password" name="password" placeholder="Min. 6 characters" required>
                        </label>
                        <label class="field">
                            <span>Confirm password</span>
                            <input type="password" name="password_confirm" placeholder="Repeat password" required>
                        </label>
                    </div>
                    <div class="grid-2">
                        <label class="field">
                            <span>Currency</span>
                            <select name="currency">
                                <?php foreach (currency_options() as $code => $label): ?>
                                    <option value="<?php echo e($code); ?>" <?php echo $currency === $code ? 'selected' : ''; ?>>
                                        <?php echo e($label); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="field">
                            <span>Starter Split Rule</span>
                            <select name="preset">
                                <option value="50_30_20" <?php echo $preset === '50_30_20' ? 'selected' : ''; ?>>50 / 30 / 20 Balanced</option>
                                <option value="60_20_20" <?php echo $preset === '60_20_20' ? 'selected' : ''; ?>>60 / 20 / 20 Essential-First</option>
                                <option value="70_20_10" <?php echo $preset === '70_20_10' ? 'selected' : ''; ?>>70 / 20 / 10 Simple</option>
                            </select>
                        </label>
                    </div>
                    <button type="submit" class="btn btn-primary btn-block">Create account</button>
                </form>

                <p class="auth-footer">
                    Already have an account? <a href="login.php">Sign in</a>
                </p>
            </div>
        </main>
    </div>
</body>
</html>
