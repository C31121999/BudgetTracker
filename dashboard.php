<?php
require_once __DIR__ . '/auth.php';
$user = require_auth($conn);
$userId = (int) $user['id'];
$currency = $user['currency'] ?? 'USD';
$paydayDay = (int) ($user['payday_day'] ?? 1);

$summary = get_dashboard_summary($conn, $userId, $paydayDay);
$cycle = $summary['cycle'];
$envelopes = $summary['envelopes'];

// Upcoming active bills (next 5)
$billsStmt = mysqli_prepare(
    $conn,
    "SELECT b.*, e.name AS envelope_name, e.color AS envelope_color
     FROM recurring_bills b
     LEFT JOIN envelopes e ON e.id = b.envelope_id
     WHERE b.user_id = ? AND b.is_active = 1
     ORDER BY b.next_due_date ASC
     LIMIT 5"
);
mysqli_stmt_bind_param($billsStmt, 'i', $userId);
mysqli_stmt_execute($billsStmt);
$billsRes = mysqli_stmt_get_result($billsStmt);
$upcomingBills = [];
while ($b = mysqli_fetch_assoc($billsRes)) {
    $upcomingBills[] = $b;
}
mysqli_stmt_close($billsStmt);

// Active savings goals (top 3)
$goalsStmt = mysqli_prepare(
    $conn,
    "SELECT * FROM savings_goals
     WHERE user_id = ? AND status = 'active'
     ORDER BY target_date IS NULL, target_date ASC, created_at DESC
     LIMIT 3"
);
mysqli_stmt_bind_param($goalsStmt, 'i', $userId);
mysqli_stmt_execute($goalsStmt);
$goalsRes = mysqli_stmt_get_result($goalsStmt);
$goals = [];
while ($g = mysqli_fetch_assoc($goalsRes)) {
    $goals[] = $g;
}
mysqli_stmt_close($goalsStmt);

// Recent transactions (last 6)
$txStmt = mysqli_prepare(
    $conn,
    "SELECT t.*, e.name AS envelope_name, e.color AS envelope_color
     FROM transactions t
     LEFT JOIN envelopes e ON e.id = t.envelope_id
     WHERE t.user_id = ?
     ORDER BY t.date DESC, t.id DESC
     LIMIT 6"
);
mysqli_stmt_bind_param($txStmt, 'i', $userId);
mysqli_stmt_execute($txStmt);
$txRes = mysqli_stmt_get_result($txStmt);
$recentTx = [];
while ($t = mysqli_fetch_assoc($txRes)) {
    $recentTx[] = $t;
}
mysqli_stmt_close($txStmt);

$pageTitle = 'Overview';
$pageSubtitle = 'Smart Envelope & Paycheck Allocator';
$activeNav = 'dashboard';
include __DIR__ . '/header.php';
?>

<!-- Budget Cycle Strip -->
<section class="cycle-strip">
    <div>
        <div class="muted" style="font-size:12px;font-weight:600;">Current Budget Cycle</div>
        <div style="font-size:15px;font-weight:700;"><?php echo e($cycle['label']); ?></div>
    </div>
    <div class="cycle-progress-wrap">
        <div class="cycle-progress-label">
            <span>Day <?php echo (int) $cycle['days_elapsed']; ?> of <?php echo (int) $cycle['total_days']; ?></span>
            <span><strong><?php echo (int) $cycle['days_left']; ?></strong> days remaining</span>
        </div>
        <div class="progress">
            <div class="progress-bar" style="width: <?php echo e($cycle['progress_pct']); ?>%;"></div>
        </div>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;">
        <?php if ($summary['at_risk_count'] > 0): ?>
            <span class="badge badge-warning"><?php echo (int) $summary['at_risk_count']; ?> envelope(s) need attention</span>
        <?php else: ?>
            <span class="badge badge-success">All envelopes on track</span>
        <?php endif; ?>
        <?php if (abs($summary['total_split_pct'] - 100) >= 0.1): ?>
            <a href="envelopes.php" class="badge badge-info">Split total: <?php echo e($summary['total_split_pct']); ?>%</a>
        <?php endif; ?>
    </div>
</section>

<!-- KPI Cards -->
<section class="grid-4 mb-3">
    <div class="kpi-card kpi-accent">
        <div class="kpi-label">
            <span>Total in Envelopes</span>
            <?php echo render_icon('wallet', 17); ?>
        </div>
        <div class="kpi-value"><?php echo e(format_money($summary['envelope_balance'], $currency)); ?></div>
        <div class="kpi-meta">
            <?php if ($summary['unallocated'] > 0.01): ?>
                + <?php echo e(format_money($summary['unallocated'], $currency)); ?> unallocated
            <?php else: ?>
                100% assigned to buckets
            <?php endif; ?>
        </div>
    </div>

    <div class="kpi-card">
        <div class="kpi-label">
            <span>Safe Daily Spend</span>
            <?php echo render_icon('sparkle', 17); ?>
        </div>
        <div class="kpi-value"><?php echo e(format_money($summary['safe_daily'], $currency)); ?></div>
        <div class="kpi-meta">Current burn: <?php echo e(format_money($summary['daily_burn'], $currency)); ?>/day</div>
    </div>

    <div class="kpi-card">
        <div class="kpi-label">
            <span>Cycle Income</span>
            <?php echo render_icon('split', 17); ?>
        </div>
        <div class="kpi-value text-success"><?php echo e(format_money($summary['cycle_income'], $currency)); ?></div>
        <div class="kpi-meta">Savings rate: <strong><?php echo e($summary['savings_rate']); ?>%</strong></div>
    </div>

    <div class="kpi-card">
        <div class="kpi-label">
            <span>Cycle Spent</span>
            <?php echo render_icon('chart', 17); ?>
        </div>
        <div class="kpi-value text-danger"><?php echo e(format_money($summary['cycle_expense'], $currency)); ?></div>
        <div class="kpi-meta">Net left: <?php echo e(format_money($summary['cycle_net'], $currency)); ?></div>
    </div>
</section>

<!-- Envelopes Grid -->
<section class="card mb-3">
    <div class="card-header">
        <div>
            <h2 class="card-title">Your Spending Envelopes</h2>
            <p class="muted" style="margin:2px 0 0;font-size:12.5px;">Live balance, paycheck split %, and monthly burn pace.</p>
        </div>
        <div style="display:flex;gap:8px;">
            <a href="envelopes.php" class="btn btn-secondary btn-sm">Manage Envelopes</a>
            <a href="add_transaction.php?mode=income" class="btn btn-primary btn-sm">Split Paycheck</a>
        </div>
    </div>

    <?php if (empty($envelopes)): ?>
        <div class="empty-state">
            <p>You don't have any envelopes yet.</p>
            <a href="envelopes.php" class="btn btn-primary btn-sm">Create your first envelope</a>
        </div>
    <?php else: ?>
        <div class="envelope-grid">
            <?php foreach ($envelopes as $env): ?>
                <div class="env-card">
                    <div class="env-head">
                        <div class="env-title-wrap">
                            <span class="env-icon" style="background: <?php echo e($env['color']); ?>;">
                                <?php echo render_icon($env['icon'], 18); ?>
                            </span>
                            <div style="min-width:0;">
                                <div class="env-name"><?php echo e($env['name']); ?></div>
                                <div class="env-sub">
                                    <?php echo e(group_label($env['group_type'])); ?> · <?php echo e(rtrim(rtrim(number_format($env['split_percent'], 1), '0'), '.')); ?>% split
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
                            Spent <?php echo e(format_money($env['cycle_spent'], $currency)); ?>
                        </span>
                    </div>

                    <div class="progress">
                        <div class="progress-bar <?php echo e($env['status']); ?>" style="width: <?php echo e($env['used_pct']); ?>%;"></div>
                    </div>

                    <div class="env-meta-row">
                        <span>Burn: <?php echo e(format_money($env['daily_burn'], $currency)); ?>/d</span>
                        <span>
                            <?php if ($env['days_until_empty'] !== null): ?>
                                ~<?php echo (int) $env['days_until_empty']; ?>d left at pace
                            <?php else: ?>
                                Safe: <?php echo e(format_money($env['safe_daily'], $currency)); ?>/d
                            <?php endif; ?>
                        </span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<!-- Main Split Section: Recent Transactions + Bills & Goals -->
<section class="grid-main">
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Recent Activity</h2>
            <a href="transactions.php" class="link-subtle">View all →</a>
        </div>
        <?php if (empty($recentTx)): ?>
            <div class="empty-state">
                <p>No transactions recorded yet. Split your first paycheck to get started!</p>
                <a href="add_transaction.php?mode=income" class="btn btn-primary btn-sm">Split Paycheck</a>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Payee / Note</th>
                            <th>Envelope</th>
                            <th class="text-right">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentTx as $tx): ?>
                            <tr>
                                <td class="muted" style="white-space:nowrap;"><?php echo e(date('M j', strtotime($tx['date']))); ?></td>
                                <td>
                                    <strong><?php echo e($tx['payee'] ?: ($tx['category'] ?: ucfirst($tx['type']))); ?></strong>
                                    <?php if (!empty($tx['is_split'])): ?>
                                        <span class="badge badge-info" style="margin-left:4px;">Auto-Split</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($tx['envelope_name'])): ?>
                                        <span class="badge badge-neutral">
                                            <span class="split-dot" style="background:<?php echo e($tx['envelope_color']); ?>;margin:0;"></span>
                                            <?php echo e($tx['envelope_name']); ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="muted"><?php echo e($tx['category'] ?: '—'); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-right" style="font-weight:700;white-space:nowrap;">
                                    <?php if ($tx['type'] === 'income'): ?>
                                        <span class="text-success"><?php echo e(format_money((float) $tx['amount'], $currency, true)); ?></span>
                                    <?php elseif ($tx['type'] === 'expense'): ?>
                                        <span class="text-danger">-<?php echo e(format_money((float) $tx['amount'], $currency)); ?></span>
                                    <?php else: ?>
                                        <span class="muted"><?php echo e(format_money((float) $tx['amount'], $currency)); ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div style="display:flex;flex-direction:column;gap:18px;">
        <!-- Upcoming Bills -->
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Upcoming Bills</h2>
                <a href="bills.php" class="link-subtle">Manage →</a>
            </div>
            <?php if (empty($upcomingBills)): ?>
                <p class="muted" style="margin:0;font-size:13px;">No upcoming bills scheduled.</p>
            <?php else: ?>
                <div class="item-list">
                    <?php
                    $todayStr = date('Y-m-d');
                    foreach ($upcomingBills as $bill):
                        $isOverdue = $bill['next_due_date'] < $todayStr;
                        $daysDiff = (int) ((strtotime($bill['next_due_date']) - strtotime($todayStr)) / 86400);
                    ?>
                        <div class="item-row">
                            <div class="item-main">
                                <div class="item-title"><?php echo e($bill['name']); ?></div>
                                <div class="item-meta">
                                    <?php if ($isOverdue): ?>
                                        <span class="text-danger" style="font-weight:600;">Overdue · <?php echo e(date('M j', strtotime($bill['next_due_date']))); ?></span>
                                    <?php elseif ($daysDiff === 0): ?>
                                        <span class="text-warning" style="font-weight:600;">Due today</span>
                                    <?php else: ?>
                                        Due <?php echo e(date('M j', strtotime($bill['next_due_date']))); ?> (<?php echo $daysDiff; ?>d)
                                    <?php endif; ?>
                                    <?php if (!empty($bill['envelope_name'])): ?>
                                        · <?php echo e($bill['envelope_name']); ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div style="display:flex;align-items:center;gap:8px;">
                                <strong><?php echo e(format_money((float) $bill['amount'], $currency)); ?></strong>
                                <form method="POST" action="bills.php" style="margin:0;">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="pay">
                                    <input type="hidden" name="bill_id" value="<?php echo (int) $bill['id']; ?>">
                                    <button type="submit" class="btn btn-success btn-xs">Pay</button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Savings Goals -->
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Savings Goals</h2>
                <a href="goals.php" class="link-subtle">View all →</a>
            </div>
            <?php if (empty($goals)): ?>
                <p class="muted" style="margin:0;font-size:13px;">No active goals yet. Set a target to stay motivated!</p>
            <?php else: ?>
                <div style="display:flex;flex-direction:column;gap:14px;">
                    <?php foreach ($goals as $goal):
                        $target = max(0.01, (float) $goal['target_amount']);
                        $pct = min(100, round(((float) $goal['current_amount'] / $target) * 100, 1));
                    ?>
                        <div>
                            <div style="display:flex;justify-content:space-between;font-size:13px;margin-bottom:5px;">
                                <strong><?php echo e($goal['name']); ?></strong>
                                <span class="muted"><?php echo e($pct); ?>%</span>
                            </div>
                            <div class="progress">
                                <div class="progress-bar" style="width:<?php echo e($pct); ?>%;background:<?php echo e($goal['color']); ?>;"></div>
                            </div>
                            <div style="display:flex;justify-content:space-between;font-size:11.5px;color:var(--text-muted);margin-top:4px;">
                                <span><?php echo e(format_money((float) $goal['current_amount'], $currency)); ?> saved</span>
                                <span>Goal: <?php echo e(format_money((float) $goal['target_amount'], $currency)); ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php include __DIR__ . '/footer.php'; ?>
