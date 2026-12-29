<?php
require_once __DIR__ . '/auth.php';
$user = require_auth($conn);
$userId = (int) $user['id'];
$currency = $user['currency'] ?? 'USD';
$paydayDay = (int) ($user['payday_day'] ?? 1);

$summary = get_dashboard_summary($conn, $userId, $paydayDay);
$cycle = $summary['cycle'];
$envelopes = $summary['envelopes'];

// Spending breakdown by envelope (current cycle)
$spendSegments = [];
$totalCycleSpent = 0.0;
foreach ($envelopes as $env) {
    if ($env['cycle_spent'] > 0) {
        $spendSegments[] = [
            'name' => $env['name'],
            'color' => $env['color'],
            'amount' => $env['cycle_spent'],
        ];
        $totalCycleSpent += $env['cycle_spent'];
    }
}
usort($spendSegments, fn($a, $b) => $b['amount'] <=> $a['amount']);

// Last 6 months cashflow (Income vs Expense)
$monthlyData = [];
for ($i = 5; $i >= 0; $i--) {
    $ym = date('Y-m', strtotime("first day of -$i month"));
    $monthlyData[$ym] = [
        'label' => date('M Y', strtotime($ym . '-01')),
        'income' => 0.0,
        'expense' => 0.0,
    ];
}

$startSix = date('Y-m-01', strtotime('first day of -5 month'));
$mStmt = mysqli_prepare(
    $conn,
    "SELECT DATE_FORMAT(date, '%Y-%m') AS ym, type, SUM(amount) AS total
     FROM transactions
     WHERE user_id = ? AND date >= ? AND type IN ('income', 'expense')
     GROUP BY ym, type"
);
mysqli_stmt_bind_param($mStmt, 'is', $userId, $startSix);
mysqli_stmt_execute($mStmt);
$mRes = mysqli_stmt_get_result($mStmt);
$maxBarVal = 1.0;
while ($r = mysqli_fetch_assoc($mRes)) {
    $ym = $r['ym'];
    if (isset($monthlyData[$ym])) {
        $val = (float) $r['total'];
        $monthlyData[$ym][$r['type']] = $val;
        if ($val > $maxBarVal) $maxBarVal = $val;
    }
}
mysqli_stmt_close($mStmt);

$pageTitle = 'Reports & Analytics';
$pageSubtitle = 'Spending breakdown, cashflow history, and envelope burn forecast';
$activeNav = 'reports';
include __DIR__ . '/header.php';
?>

<div class="mb-3 no-print" style="display:flex;justify-content:flex-end;gap:8px;">
    <a href="transactions.php?export=csv" class="btn btn-secondary btn-sm">Export CSV</a>
    <button type="button" class="btn btn-primary btn-sm" onclick="window.print()">Print Report</button>
</div>

<section class="grid-4 mb-3">
    <div class="kpi-card">
        <div class="kpi-label"><span>Cycle Income</span></div>
        <div class="kpi-value text-success"><?php echo e(format_money($summary['cycle_income'], $currency)); ?></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label"><span>Cycle Spent</span></div>
        <div class="kpi-value text-danger"><?php echo e(format_money($summary['cycle_expense'], $currency)); ?></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label"><span>Savings Rate</span></div>
        <div class="kpi-value"><?php echo e($summary['savings_rate']); ?>%</div>
        <div class="kpi-meta">Net: <?php echo e(format_money($summary['cycle_net'], $currency)); ?></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label"><span>Daily Burn Rate</span></div>
        <div class="kpi-value"><?php echo e(format_money($summary['daily_burn'], $currency)); ?></div>
        <div class="kpi-meta">Safe limit: <?php echo e(format_money($summary['safe_daily'], $currency)); ?>/day</div>
    </div>
</section>

<div class="grid-2 mb-3">
    <!-- Pure SVG Donut Chart -->
    <section class="card">
        <h2 class="card-title mb-2">Spending by Envelope (Current Cycle)</h2>
        <?php if ($totalCycleSpent <= 0): ?>
            <div class="empty-state">No expenses recorded in this budget cycle yet.</div>
        <?php else: ?>
            <div class="chart-row">
                <div class="donut-wrap">
                    <svg viewBox="0 0 180 180" width="180" height="180" aria-label="Spending donut chart">
                        <?php
                        $r = 68;
                        $circ = 2 * M_PI * $r;
                        $offset = 0;
                        foreach ($spendSegments as $seg):
                            $fraction = $seg['amount'] / $totalCycleSpent;
                            $dash = $fraction * $circ;
                        ?>
                            <circle
                                cx="90" cy="90" r="<?php echo $r; ?>"
                                fill="none"
                                stroke="<?php echo e($seg['color']); ?>"
                                stroke-width="24"
                                stroke-dasharray="<?php echo number_format($dash, 2, '.', ''); ?> <?php echo number_format($circ, 2, '.', ''); ?>"
                                stroke-dashoffset="<?php echo number_format(-$offset, 2, '.', ''); ?>"
                                transform="rotate(-90 90 90)"
                            />
                        <?php
                            $offset += $dash;
                        endforeach;
                        ?>
                    </svg>
                    <div class="donut-center">
                        <strong><?php echo e(format_money($totalCycleSpent, $currency)); ?></strong>
                        <small>Total spent</small>
                    </div>
                </div>

                <div class="legend-list">
                    <?php foreach ($spendSegments as $seg):
                        $pct = round(($seg['amount'] / $totalCycleSpent) * 100, 1);
                    ?>
                        <div class="legend-item">
                            <span style="display:flex;align-items:center;gap:8px;min-width:0;">
                                <span class="split-dot" style="background:<?php echo e($seg['color']); ?>;margin:0;"></span>
                                <span class="truncate"><?php echo e($seg['name']); ?></span>
                            </span>
                            <span style="white-space:nowrap;">
                                <strong><?php echo e(format_money($seg['amount'], $currency)); ?></strong>
                                <span class="muted">(<?php echo e($pct); ?>%)</span>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </section>

    <!-- 6-Month Cashflow Bar Chart -->
    <section class="card">
        <div class="card-header">
            <h2 class="card-title">6-Month Cashflow</h2>
            <span class="muted" style="font-size:12px;">
                <span class="split-dot" style="background:#0f766e;"></span>Income &nbsp;
                <span class="split-dot" style="background:#ea580c;"></span>Expense
            </span>
        </div>
        <div class="bar-chart">
            <?php foreach ($monthlyData as $m):
                $inPct = round(($m['income'] / $maxBarVal) * 100, 1);
                $exPct = round(($m['expense'] / $maxBarVal) * 100, 1);
            ?>
                <div class="bar-group">
                    <div class="bar-group-head">
                        <span><?php echo e($m['label']); ?></span>
                        <span class="muted">
                            <?php echo e(format_money($m['income'], $currency)); ?> in · <?php echo e(format_money($m['expense'], $currency)); ?> out
                        </span>
                    </div>
                    <div class="bar-pair">
                        <div class="bar-track"><div class="bar-fill-income" style="width:<?php echo e($inPct); ?>%;"></div></div>
                        <div class="bar-track"><div class="bar-fill-expense" style="width:<?php echo e($exPct); ?>%;"></div></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
</div>

<!-- Envelope Burn-Rate Forecast Table -->
<section class="card">
    <h2 class="card-title mb-2">Envelope Burn-Rate Forecast</h2>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Envelope</th>
                    <th class="text-right">Split %</th>
                    <th class="text-right">Cycle Spent</th>
                    <th class="text-right">Balance Left</th>
                    <th class="text-right">Daily Burn</th>
                    <th class="text-right">Safe Daily</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($envelopes as $env): ?>
                    <tr>
                        <td>
                            <span style="display:inline-flex;align-items:center;gap:8px;font-weight:600;">
                                <span class="split-dot" style="background:<?php echo e($env['color']); ?>;margin:0;"></span>
                                <?php echo e($env['name']); ?>
                            </span>
                        </td>
                        <td class="text-right"><?php echo e(rtrim(rtrim(number_format($env['split_percent'], 1), '0'), '.')); ?>%</td>
                        <td class="text-right"><?php echo e(format_money($env['cycle_spent'], $currency)); ?></td>
                        <td class="text-right" style="font-weight:700;"><?php echo e(format_money($env['balance'], $currency)); ?></td>
                        <td class="text-right muted"><?php echo e(format_money($env['daily_burn'], $currency)); ?>/d</td>
                        <td class="text-right"><?php echo e(format_money($env['safe_daily'], $currency)); ?>/d</td>
                        <td><span class="badge badge-<?php echo e($env['status']); ?>"><?php echo e($env['status_label']); ?></span></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php include __DIR__ . '/footer.php'; ?>
