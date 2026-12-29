<?php
require_once __DIR__ . '/auth.php';
$user = require_auth($conn);
$userId = (int) $user['id'];
$currency = $user['currency'] ?? 'USD';
$paydayDay = (int) ($user['payday_day'] ?? 1);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Invalid session token.');
        redirect('envelopes.php');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $icon = array_key_exists($_POST['icon'] ?? '', envelope_icon_options()) ? $_POST['icon'] : 'wallet';
        $color = preg_match('/^#[0-9a-fA-F]{6}$/', $_POST['color'] ?? '') ? $_POST['color'] : '#0f766e';
        $groupType = in_array($_POST['group_type'] ?? '', ['needs', 'wants', 'savings', 'debt'], true) ? $_POST['group_type'] : 'needs';
        $limit = max(0, (float) ($_POST['monthly_limit'] ?? 0));
        $splitPct = max(0, min(100, (float) ($_POST['split_percent'] ?? 0)));
        $initialBalance = max(0, (float) ($_POST['balance'] ?? 0));

        if ($name === '') {
            set_flash('danger', 'Envelope name is required.');
        } else {
            $stmt = mysqli_prepare(
                $conn,
                'INSERT INTO envelopes (user_id, name, icon, color, group_type, monthly_limit, split_percent, balance, sort_order)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 99)'
            );
            mysqli_stmt_bind_param($stmt, 'issssddd', $userId, $name, $icon, $color, $groupType, $limit, $splitPct, $initialBalance);
            mysqli_stmt_execute($stmt);
            $newEnvId = (int) mysqli_insert_id($conn);
            mysqli_stmt_close($stmt);

            if ($initialBalance > 0) {
                $alloc = mysqli_prepare(
                    $conn,
                    'INSERT INTO envelope_allocations (user_id, envelope_id, amount, note) VALUES (?, ?, ?, ?)'
                );
                $note = 'Opening envelope balance';
                mysqli_stmt_bind_param($alloc, 'iids', $userId, $newEnvId, $initialBalance, $note);
                mysqli_stmt_execute($alloc);
                mysqli_stmt_close($alloc);
            }

            set_flash('success', "Envelope \"{$name}\" created.");
        }
        redirect('envelopes.php');
    }

    if ($action === 'update') {
        $envId = (int) ($_POST['envelope_id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $icon = array_key_exists($_POST['icon'] ?? '', envelope_icon_options()) ? $_POST['icon'] : 'wallet';
        $color = preg_match('/^#[0-9a-fA-F]{6}$/', $_POST['color'] ?? '') ? $_POST['color'] : '#0f766e';
        $groupType = in_array($_POST['group_type'] ?? '', ['needs', 'wants', 'savings', 'debt'], true) ? $_POST['group_type'] : 'needs';
        $limit = max(0, (float) ($_POST['monthly_limit'] ?? 0));
        $splitPct = max(0, min(100, (float) ($_POST['split_percent'] ?? 0)));

        if ($envId > 0 && $name !== '') {
            $stmt = mysqli_prepare(
                $conn,
                'UPDATE envelopes
                 SET name = ?, icon = ?, color = ?, group_type = ?, monthly_limit = ?, split_percent = ?
                 WHERE id = ? AND user_id = ?'
            );
            mysqli_stmt_bind_param($stmt, 'ssssddii', $name, $icon, $color, $groupType, $limit, $splitPct, $envId, $userId);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            set_flash('success', "Envelope \"{$name}\" updated.");
        }
        redirect('envelopes.php');
    }

    if ($action === 'topup') {
        $envId = (int) ($_POST['envelope_id'] ?? 0);
        $amount = (float) ($_POST['amount'] ?? 0);
        if ($envId > 0 && $amount > 0) {
            $upd = mysqli_prepare($conn, 'UPDATE envelopes SET balance = balance + ? WHERE id = ? AND user_id = ?');
            mysqli_stmt_bind_param($upd, 'dii', $amount, $envId, $userId);
            mysqli_stmt_execute($upd);
            $affected = mysqli_stmt_affected_rows($upd);
            mysqli_stmt_close($upd);

            if ($affected > 0) {
                $alloc = mysqli_prepare(
                    $conn,
                    'INSERT INTO envelope_allocations (user_id, envelope_id, amount, note) VALUES (?, ?, ?, ?)'
                );
                $note = 'Manual top-up';
                mysqli_stmt_bind_param($alloc, 'iids', $userId, $envId, $amount, $note);
                mysqli_stmt_execute($alloc);
                mysqli_stmt_close($alloc);
                set_flash('success', 'Added ' . format_money($amount, $currency) . ' to envelope.');
            }
        }
        redirect('envelopes.php');
    }

    if ($action === 'delete') {
        $envId = (int) ($_POST['envelope_id'] ?? 0);
        if ($envId > 0) {
            $del = mysqli_prepare($conn, 'DELETE FROM envelopes WHERE id = ? AND user_id = ?');
            mysqli_stmt_bind_param($del, 'ii', $envId, $userId);
            mysqli_stmt_execute($del);
            mysqli_stmt_close($del);
            set_flash('info', 'Envelope removed.');
        }
        redirect('envelopes.php');
    }
}

$envelopes = get_user_envelopes($conn, $userId, $paydayDay);
$totalSplitPct = 0.0;
$groupTotals = ['needs' => 0.0, 'wants' => 0.0, 'savings' => 0.0, 'debt' => 0.0];
foreach ($envelopes as $env) {
    $totalSplitPct += $env['split_percent'];
    $groupTotals[$env['group_type']] = ($groupTotals[$env['group_type']] ?? 0) + $env['split_percent'];
}

$editEnv = null;
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $editId = (int) $_GET['edit'];
    foreach ($envelopes as $env) {
        if ((int) $env['id'] === $editId) {
            $editEnv = $env;
            break;
        }
    }
}

$pageTitle = 'Envelopes';
$pageSubtitle = 'Configure spending buckets and paycheck split percentages';
$activeNav = 'envelopes';
include __DIR__ . '/header.php';
?>

<!-- Split Allocation Summary -->
<section class="grid-4 mb-3">
    <div class="kpi-card">
        <div class="kpi-label"><span>Total Split Rule</span></div>
        <div class="kpi-value <?php echo abs($totalSplitPct - 100) < 0.1 ? 'text-success' : 'text-warning'; ?>">
            <?php echo e(round($totalSplitPct, 1)); ?>%
        </div>
        <div class="kpi-meta">
            <?php echo abs($totalSplitPct - 100) < 0.1 ? 'Perfectly balanced to 100%' : 'Aim for 100% across envelopes'; ?>
        </div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label"><span>Needs Allocation</span></div>
        <div class="kpi-value"><?php echo e(round($groupTotals['needs'], 1)); ?>%</div>
        <div class="kpi-meta">Housing, groceries, utilities</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label"><span>Wants Allocation</span></div>
        <div class="kpi-value"><?php echo e(round($groupTotals['wants'], 1)); ?>%</div>
        <div class="kpi-meta">Dining, transport, lifestyle</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label"><span>Savings & Debt</span></div>
        <div class="kpi-value text-success"><?php echo e(round($groupTotals['savings'] + $groupTotals['debt'], 1)); ?>%</div>
        <div class="kpi-meta">Future goals & payoff</div>
    </div>
</section>

<div class="grid-main">
    <!-- Envelopes List -->
    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Active Envelopes (<?php echo count($envelopes); ?>)</h2>
            <a href="add_transaction.php?mode=income" class="btn btn-primary btn-sm">Run Paycheck Split</a>
        </div>

        <?php if (empty($envelopes)): ?>
            <div class="empty-state">Create your first envelope using the form on the right.</div>
        <?php else: ?>
            <div class="envelope-grid">
                <?php foreach ($envelopes as $env): ?>
                    <div class="env-card">
                        <div class="env-head">
                            <div class="env-title-wrap">
                                <span class="env-icon" style="background:<?php echo e($env['color']); ?>;">
                                    <?php echo render_icon($env['icon'], 18); ?>
                                </span>
                                <div style="min-width:0;">
                                    <div class="env-name"><?php echo e($env['name']); ?></div>
                                    <div class="env-sub">
                                        <?php echo e(group_label($env['group_type'])); ?> · <strong><?php echo e(rtrim(rtrim(number_format($env['split_percent'], 1), '0'), '.')); ?>%</strong>
                                    </div>
                                </div>
                            </div>
                            <span class="badge badge-<?php echo e($env['status']); ?>"><?php echo e($env['status_label']); ?></span>
                        </div>

                        <div class="env-amounts">
                            <span class="env-balance <?php echo $env['balance'] < 0 ? 'text-danger' : ''; ?>">
                                <?php echo e(format_money($env['balance'], $currency)); ?>
                            </span>
                            <span class="muted" style="font-size:12px;">
                                Limit: <?php echo e(format_money($env['monthly_limit'], $currency)); ?>
                            </span>
                        </div>

                        <div class="progress">
                            <div class="progress-bar <?php echo e($env['status']); ?>" style="width:<?php echo e($env['used_pct']); ?>%;"></div>
                        </div>

                        <div class="env-meta-row">
                            <span>Spent: <?php echo e(format_money($env['cycle_spent'], $currency)); ?></span>
                            <span>Safe/day: <?php echo e(format_money($env['safe_daily'], $currency)); ?></span>
                        </div>

                        <form method="POST" action="envelopes.php" class="inline-form-row">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="topup">
                            <input type="hidden" name="envelope_id" value="<?php echo (int) $env['id']; ?>">
                            <input type="number" name="amount" step="0.01" min="0.01" placeholder="Add funds" required>
                            <button type="submit" class="btn btn-secondary btn-xs">+ Fund</button>
                        </form>

                        <div class="env-actions">
                            <a href="envelopes.php?edit=<?php echo (int) $env['id']; ?>" class="btn btn-ghost btn-xs">
                                <?php echo render_icon('edit', 14); ?> Edit
                            </a>
                            <form method="POST" action="envelopes.php" data-confirm="Delete envelope '<?php echo e($env['name']); ?>'? Past transactions will be kept." style="margin-left:auto;">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="envelope_id" value="<?php echo (int) $env['id']; ?>">
                                <button type="submit" class="btn btn-danger btn-xs">
                                    <?php echo render_icon('trash', 14); ?> Delete
                                </button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- Create / Edit Form -->
    <section class="card" style="align-self:start;">
        <div class="card-header">
            <h2 class="card-title"><?php echo $editEnv ? 'Edit Envelope' : 'New Envelope'; ?></h2>
            <?php if ($editEnv): ?>
                <a href="envelopes.php" class="link-subtle">Cancel</a>
            <?php endif; ?>
        </div>

        <form method="POST" action="envelopes.php" class="stack-form">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="<?php echo $editEnv ? 'update' : 'create'; ?>">
            <?php if ($editEnv): ?>
                <input type="hidden" name="envelope_id" value="<?php echo (int) $editEnv['id']; ?>">
            <?php endif; ?>

            <label class="field">
                <span>Envelope Name</span>
                <input type="text" name="name" value="<?php echo e($editEnv['name'] ?? ''); ?>" placeholder="e.g. Groceries, Travel, Rent" required>
            </label>

            <div class="grid-2">
                <label class="field">
                    <span>Bucket Group</span>
                    <select name="group_type">
                        <?php foreach (['needs' => 'Needs', 'wants' => 'Wants', 'savings' => 'Savings', 'debt' => 'Debt'] as $val => $label): ?>
                            <option value="<?php echo e($val); ?>" <?php echo ($editEnv['group_type'] ?? 'needs') === $val ? 'selected' : ''; ?>>
                                <?php echo e($label); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <label class="field">
                    <span>Icon</span>
                    <select name="icon">
                        <?php foreach (envelope_icon_options() as $val => $label): ?>
                            <option value="<?php echo e($val); ?>" <?php echo ($editEnv['icon'] ?? 'wallet') === $val ? 'selected' : ''; ?>>
                                <?php echo e($label); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>

            <div class="grid-2">
                <label class="field">
                    <span>Paycheck Split (%)</span>
                    <input type="number" name="split_percent" step="0.1" min="0" max="100" value="<?php echo e($editEnv['split_percent'] ?? '10'); ?>" required>
                </label>

                <label class="field">
                    <span>Monthly Limit</span>
                    <input type="number" name="monthly_limit" step="0.01" min="0" value="<?php echo e($editEnv['monthly_limit'] ?? '0'); ?>">
                </label>
            </div>

            <div class="grid-2">
                <label class="field">
                    <span>Accent Color</span>
                    <input type="color" name="color" value="<?php echo e($editEnv['color'] ?? '#0f766e'); ?>">
                </label>

                <?php if (!$editEnv): ?>
                    <label class="field">
                        <span>Opening Balance</span>
                        <input type="number" name="balance" step="0.01" min="0" value="0">
                    </label>
                <?php endif; ?>
            </div>

            <button type="submit" class="btn btn-primary btn-block">
                <?php echo $editEnv ? 'Save Changes' : 'Create Envelope'; ?>
            </button>
        </form>
    </section>
</div>

<?php include __DIR__ . '/footer.php'; ?>
