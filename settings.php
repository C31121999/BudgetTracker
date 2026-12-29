<?php
require_once __DIR__ . '/auth.php';
$user = require_auth($conn);
$userId = (int) $user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Invalid session token.');
        redirect('settings.php');
    }

    $currency = array_key_exists($_POST['currency'] ?? '', currency_options()) ? $_POST['currency'] : 'USD';
    $theme = ($_POST['theme'] ?? 'light') === 'dark' ? 'dark' : 'light';
    $notifications = isset($_POST['notifications']) ? 1 : 0;
    $paydayDay = max(1, min(28, (int) ($_POST['payday_day'] ?? 1)));
    $incomeGoal = max(0, (float) ($_POST['monthly_income_goal'] ?? 0));

    $stmt = mysqli_prepare(
        $conn,
        'UPDATE users SET currency = ?, theme = ?, notifications = ?, payday_day = ?, monthly_income_goal = ? WHERE id = ?'
    );
    mysqli_stmt_bind_param($stmt, 'ssiidi', $currency, $theme, $notifications, $paydayDay, $incomeGoal, $userId);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    set_flash('success', 'Preferences saved successfully.');
    redirect('settings.php');
}

$pageTitle = 'Settings';
$pageSubtitle = 'Customize currency, payday cycle, theme, and alerts';
$activeNav = 'settings';
include __DIR__ . '/header.php';
?>

<section class="card" style="max-width:640px;">
    <h2 class="card-title mb-2">Budget Preferences</h2>
    <form method="POST" action="settings.php" class="stack-form">
        <?php echo csrf_field(); ?>

        <div class="grid-2">
            <label class="field">
                <span>Currency</span>
                <select name="currency">
                    <?php foreach (currency_options() as $code => $label): ?>
                        <option value="<?php echo e($code); ?>" <?php echo ($user['currency'] ?? 'USD') === $code ? 'selected' : ''; ?>>
                            <?php echo e($label); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>

            <label class="field">
                <span>Default Theme</span>
                <select name="theme">
                    <option value="light" <?php echo ($user['theme'] ?? 'light') === 'light' ? 'selected' : ''; ?>>Light Mode</option>
                    <option value="dark" <?php echo ($user['theme'] ?? 'light') === 'dark' ? 'selected' : ''; ?>>Dark Mode</option>
                </select>
            </label>
        </div>

        <div class="grid-2">
            <label class="field">
                <span>Monthly Payday (Cycle Start Day)</span>
                <input type="number" name="payday_day" min="1" max="28" value="<?php echo (int) ($user['payday_day'] ?? 1); ?>" required>
                <small>Day 1–28 when your budget cycle resets.</small>
            </label>

            <label class="field">
                <span>Expected Monthly Income</span>
                <input type="number" name="monthly_income_goal" step="0.01" min="0" value="<?php echo e($user['monthly_income_goal'] ?? '0'); ?>">
                <small>Used to pre-fill the Paycheck Splitter.</small>
            </label>
        </div>

        <label class="checkbox-row">
            <input type="checkbox" name="notifications" value="1" <?php echo !empty($user['notifications']) ? 'checked' : ''; ?>>
            <span>Enable burn-rate & upcoming bill alerts on the dashboard</span>
        </label>

        <button type="submit" class="btn btn-primary">Save Settings</button>
    </form>
</section>

<?php include __DIR__ . '/footer.php'; ?>
