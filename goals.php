<?php
require_once __DIR__ . '/auth.php';
$user = require_auth($conn);
$userId = (int) $user['id'];
$currency = $user['currency'] ?? 'USD';
$paydayDay = (int) ($user['payday_day'] ?? 1);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Invalid session token.');
        redirect('goals.php');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $target = max(1, (float) ($_POST['target_amount'] ?? 0));
        $current = max(0, (float) ($_POST['current_amount'] ?? 0));
        $targetDate = !empty($_POST['target_date']) ? sanitize_date($_POST['target_date']) : null;
        $color = preg_match('/^#[0-9a-fA-F]{6}$/', $_POST['color'] ?? '') ? $_POST['color'] : '#0d9488';
        $envId = !empty($_POST['envelope_id']) ? (int) $_POST['envelope_id'] : null;
        $status = $current >= $target ? 'completed' : 'active';

        if ($name === '' || $target <= 0) {
            set_flash('danger', 'Please provide a goal name and positive target amount.');
        } else {
            $stmt = mysqli_prepare(
                $conn,
                'INSERT INTO savings_goals (user_id, envelope_id, name, target_amount, current_amount, target_date, color, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            mysqli_stmt_bind_param($stmt, 'iisddsss', $userId, $envId, $name, $target, $current, $targetDate, $color, $status);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            set_flash('success', "Savings goal \"{$name}\" created.");
        }
        redirect('goals.php');
    }

    if ($action === 'deposit') {
        $goalId = (int) ($_POST['goal_id'] ?? 0);
        $amount = max(0, (float) ($_POST['amount'] ?? 0));
        if ($goalId > 0 && $amount > 0) {
            $upd = mysqli_prepare(
                $conn,
                'UPDATE savings_goals
                 SET current_amount = current_amount + ?,
                     status = IF(current_amount + ? >= target_amount, "completed", "active")
                 WHERE id = ? AND user_id = ?'
            );
            mysqli_stmt_bind_param($upd, 'ddii', $amount, $amount, $goalId, $userId);
            mysqli_stmt_execute($upd);
            mysqli_stmt_close($upd);
            set_flash('success', 'Added ' . format_money($amount, $currency) . ' to your savings goal!');
        }
        redirect('goals.php');
    }

    if ($action === 'delete') {
        $goalId = (int) ($_POST['goal_id'] ?? 0);
        if ($goalId > 0) {
            $del = mysqli_prepare($conn, 'DELETE FROM savings_goals WHERE id = ? AND user_id = ?');
            mysqli_stmt_bind_param($del, 'ii', $goalId, $userId);
            mysqli_stmt_execute($del);
            mysqli_stmt_close($del);
            set_flash('info', 'Savings goal removed.');
        }
        redirect('goals.php');
    }
}

$envelopes = get_user_envelopes($conn, $userId, $paydayDay);

$stmt = mysqli_prepare(
    $conn,
    'SELECT g.*, e.name AS envelope_name
     FROM savings_goals g
     LEFT JOIN envelopes e ON e.id = g.envelope_id
     WHERE g.user_id = ?
     ORDER BY g.status ASC, g.target_date IS NULL, g.target_date ASC'
);
mysqli_stmt_bind_param($stmt, 'i', $userId);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$goals = [];
$totalTarget = 0.0;
$totalSaved = 0.0;
while ($row = mysqli_fetch_assoc($res)) {
    $goals[] = $row;
    $totalTarget += (float) $row['target_amount'];
    $totalSaved += (float) $row['current_amount'];
}
mysqli_stmt_close($stmt);

$pageTitle = 'Savings Goals';
$pageSubtitle = 'Track milestones and monthly contributions';
$activeNav = 'goals';
include __DIR__ . '/header.php';
?>

<section class="grid-3 mb-3">
    <div class="kpi-card kpi-accent">
        <div class="kpi-label"><span>Total Saved Across Goals</span></div>
        <div class="kpi-value"><?php echo e(format_money($totalSaved, $currency)); ?></div>
        <div class="kpi-meta">Target total: <?php echo e(format_money($totalTarget, $currency)); ?></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label"><span>Overall Progress</span></div>
        <?php $overallPct = $totalTarget > 0 ? min(100, round(($totalSaved / $totalTarget) * 100, 1)) : 0; ?>
        <div class="kpi-value text-success"><?php echo e($overallPct); ?>%</div>
        <div class="kpi-meta"><?php echo e(format_money(max(0, $totalTarget - $totalSaved), $currency)); ?> left to reach all goals</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label"><span>Active Goals</span></div>
        <div class="kpi-value"><?php echo count(array_filter($goals, fn($g) => $g['status'] === 'active')); ?></div>
        <div class="kpi-meta"><?php echo count(array_filter($goals, fn($g) => $g['status'] === 'completed')); ?> completed</div>
    </div>
</section>

<div class="grid-main">
    <section>
        <?php if (empty($goals)): ?>
            <div class="card empty-state">No savings goals yet. Create one using the form!</div>
        <?php else: ?>
            <div class="grid-2">
                <?php foreach ($goals as $g):
                    $target = max(0.01, (float) $g['target_amount']);
                    $saved = (float) $g['current_amount'];
                    $remaining = max(0, $target - $saved);
                    $pct = min(100, round(($saved / $target) * 100, 1));
                    $monthlyNeeded = null;
                    if (!empty($g['target_date']) && $remaining > 0) {
                        $days = max(1, (int) ((strtotime($g['target_date']) - strtotime(date('Y-m-d'))) / 86400));
                        $months = max(1, $days / 30.44);
                        $monthlyNeeded = $remaining / $months;
                    }
                ?>
                    <div class="goal-card">
                        <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;">
                            <div>
                                <div style="font-weight:700;font-size:15px;"><?php echo e($g['name']); ?></div>
                                <div class="muted" style="font-size:12px;">
                                    <?php if (!empty($g['target_date'])): ?>
                                        Target: <?php echo e(date('M j, Y', strtotime($g['target_date']))); ?>
                                    <?php else: ?>
                                        No deadline
                                    <?php endif; ?>
                                    <?php if (!empty($g['envelope_name'])): ?>
                                        · <?php echo e($g['envelope_name']); ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <span class="badge <?php echo $g['status'] === 'completed' ? 'badge-success' : 'badge-info'; ?>">
                                <?php echo $g['status'] === 'completed' ? 'Completed' : $pct . '%'; ?>
                            </span>
                        </div>

                        <div>
                            <div class="progress progress-lg">
                                <div class="progress-bar" style="width:<?php echo e($pct); ?>%;background:<?php echo e($g['color']); ?>;"></div>
                            </div>
                            <div style="display:flex;justify-content:space-between;font-size:12.5px;margin-top:6px;">
                                <strong><?php echo e(format_money($saved, $currency)); ?></strong>
                                <span class="muted">of <?php echo e(format_money($target, $currency)); ?></span>
                            </div>
                        </div>

                        <?php if ($monthlyNeeded !== null): ?>
                            <div class="muted" style="font-size:12px;">
                                Save ~<strong><?php echo e(format_money($monthlyNeeded, $currency)); ?>/mo</strong> to hit target on time.
                            </div>
                        <?php endif; ?>

                        <div style="display:flex;gap:8px;align-items:center;padding-top:8px;border-top:1px solid var(--border);">
                            <form method="POST" action="goals.php" class="inline-form-row" style="flex:1;">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="deposit">
                                <input type="hidden" name="goal_id" value="<?php echo (int) $g['id']; ?>">
                                <input type="number" name="amount" step="0.01" min="0.01" placeholder="Deposit" required>
                                <button type="submit" class="btn btn-success btn-xs">+ Add</button>
                            </form>
                            <form method="POST" action="goals.php" data-confirm="Remove goal '<?php echo e($g['name']); ?>'?">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="goal_id" value="<?php echo (int) $g['id']; ?>">
                                <button type="submit" class="btn btn-danger btn-xs"><?php echo render_icon('trash', 14); ?></button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="card" style="align-self:start;">
        <h2 class="card-title mb-2">New Savings Goal</h2>
        <form method="POST" action="goals.php" class="stack-form">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="create">
            <label class="field">
                <span>Goal Name</span>
                <input type="text" name="name" placeholder="e.g. Emergency Fund, Vacation" required>
            </label>
            <div class="grid-2">
                <label class="field">
                    <span>Target Amount</span>
                    <input type="number" name="target_amount" step="0.01" min="1" placeholder="5000.00" required>
                </label>
                <label class="field">
                    <span>Already Saved</span>
                    <input type="number" name="current_amount" step="0.01" min="0" value="0">
                </label>
            </div>
            <div class="grid-2">
                <label class="field">
                    <span>Target Date</span>
                    <input type="date" name="target_date">
                </label>
                <label class="field">
                    <span>Color</span>
                    <input type="color" name="color" value="#0d9488">
                </label>
            </div>
            <label class="field">
                <span>Linked Envelope (optional)</span>
                <select name="envelope_id">
                    <option value="">None</option>
                    <?php foreach ($envelopes as $env): ?>
                        <option value="<?php echo (int) $env['id']; ?>"><?php echo e($env['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button type="submit" class="btn btn-primary btn-block">Create Goal</button>
        </form>
    </section>
</div>

<?php include __DIR__ . '/footer.php'; ?>
