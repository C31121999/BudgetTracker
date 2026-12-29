<?php
require_once __DIR__ . '/auth.php';
$user = require_auth($conn);
$userId = (int) $user['id'];
$currency = $user['currency'] ?? 'USD';
$paydayDay = (int) ($user['payday_day'] ?? 1);

// Handle deletion (reverses envelope balance for expenses, deletes allocations for split income)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Invalid session token.');
        redirect('transactions.php');
    }

    $txId = (int) ($_POST['tx_id'] ?? 0);
    if ($txId > 0) {
        mysqli_begin_transaction($conn);
        try {
            $sel = mysqli_prepare($conn, 'SELECT id, envelope_id, type, amount, is_split FROM transactions WHERE id = ? AND user_id = ? LIMIT 1');
            mysqli_stmt_bind_param($sel, 'ii', $txId, $userId);
            mysqli_stmt_execute($sel);
            $tx = mysqli_fetch_assoc(mysqli_stmt_get_result($sel));
            mysqli_stmt_close($sel);

            if ($tx) {
                if ($tx['type'] === 'expense' && !empty($tx['envelope_id'])) {
                    $eid = (int) $tx['envelope_id'];
                    $amt = (float) $tx['amount'];
                    $restore = mysqli_prepare($conn, 'UPDATE envelopes SET balance = balance + ? WHERE id = ? AND user_id = ?');
                    mysqli_stmt_bind_param($restore, 'dii', $amt, $eid, $userId);
                    mysqli_stmt_execute($restore);
                    mysqli_stmt_close($restore);
                } elseif ($tx['type'] === 'income' && !empty($tx['is_split'])) {
                    // Roll back allocations created by this paycheck split
                    $allocs = mysqli_prepare($conn, 'SELECT envelope_id, amount FROM envelope_allocations WHERE transaction_id = ? AND user_id = ?');
                    mysqli_stmt_bind_param($allocs, 'ii', $txId, $userId);
                    mysqli_stmt_execute($allocs);
                    $res = mysqli_stmt_get_result($allocs);
                    $rollback = mysqli_prepare($conn, 'UPDATE envelopes SET balance = balance - ? WHERE id = ? AND user_id = ?');
                    while ($a = mysqli_fetch_assoc($res)) {
                        $aAmt = (float) $a['amount'];
                        $aEid = (int) $a['envelope_id'];
                        mysqli_stmt_bind_param($rollback, 'dii', $aAmt, $aEid, $userId);
                        mysqli_stmt_execute($rollback);
                    }
                    mysqli_stmt_close($rollback);
                    mysqli_stmt_close($allocs);

                    $delAlloc = mysqli_prepare($conn, 'DELETE FROM envelope_allocations WHERE transaction_id = ? AND user_id = ?');
                    mysqli_stmt_bind_param($delAlloc, 'ii', $txId, $userId);
                    mysqli_stmt_execute($delAlloc);
                    mysqli_stmt_close($delAlloc);
                }

                $del = mysqli_prepare($conn, 'DELETE FROM transactions WHERE id = ? AND user_id = ?');
                mysqli_stmt_bind_param($del, 'ii', $txId, $userId);
                mysqli_stmt_execute($del);
                mysqli_stmt_close($del);
            }

            mysqli_commit($conn);
            set_flash('info', 'Transaction deleted and envelope balance updated.');
        } catch (Exception $ex) {
            mysqli_rollback($conn);
            set_flash('danger', 'Could not delete transaction.');
        }
    }
    redirect('transactions.php');
}

$envelopes = get_user_envelopes($conn, $userId, $paydayDay, true);

// Filters
$search = trim((string) ($_GET['q'] ?? ''));
$typeFilter = in_array($_GET['type'] ?? '', ['income', 'expense', 'transfer'], true) ? $_GET['type'] : '';
$envFilter = isset($_GET['envelope_id']) && is_numeric($_GET['envelope_id']) ? (int) $_GET['envelope_id'] : 0;
$fromDate = trim((string) ($_GET['from'] ?? ''));
$toDate = trim((string) ($_GET['to'] ?? ''));

$where = ['t.user_id = ?'];
$types = 'i';
$params = [$userId];

if ($search !== '') {
    $where[] = '(t.payee LIKE ? OR t.category LIKE ? OR t.notes LIKE ?)';
    $like = '%' . $search . '%';
    $types .= 'sss';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if ($typeFilter !== '') {
    $where[] = 't.type = ?';
    $types .= 's';
    $params[] = $typeFilter;
}
if ($envFilter > 0) {
    $where[] = 't.envelope_id = ?';
    $types .= 'i';
    $params[] = $envFilter;
}
if ($fromDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) {
    $where[] = 't.date >= ?';
    $types .= 's';
    $params[] = $fromDate;
}
if ($toDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) {
    $where[] = 't.date <= ?';
    $types .= 's';
    $params[] = $toDate;
}

$sql = 'SELECT t.*, e.name AS envelope_name, e.color AS envelope_color
        FROM transactions t
        LEFT JOIN envelopes e ON e.id = t.envelope_id
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY t.date DESC, t.id DESC
        LIMIT 250';

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, $types, ...$params);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$transactions = [];
$sumIn = 0.0;
$sumOut = 0.0;
while ($row = mysqli_fetch_assoc($res)) {
    $transactions[] = $row;
    if ($row['type'] === 'income') $sumIn += (float) $row['amount'];
    if ($row['type'] === 'expense') $sumOut += (float) $row['amount'];
}
mysqli_stmt_close($stmt);

// CSV Export
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="pocketsplit-transactions-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Date', 'Type', 'Payee', 'Envelope', 'Category', 'Amount', 'Notes']);
    foreach ($transactions as $t) {
        fputcsv($out, [
            $t['date'],
            $t['type'],
            $t['payee'] ?? '',
            $t['envelope_name'] ?? '',
            $t['category'] ?? '',
            number_format((float) $t['amount'], 2, '.', ''),
            $t['notes'] ?? '',
        ]);
    }
    fclose($out);
    exit;
}

$pageTitle = 'Transactions';
$pageSubtitle = 'Full ledger of paychecks, expenses, and envelope transfers';
$activeNav = 'transactions';
include __DIR__ . '/header.php';
?>

<section class="card mb-3">
    <form method="GET" action="transactions.php" class="filter-bar">
        <label class="field">
            <span>Search</span>
            <input type="text" name="q" value="<?php echo e($search); ?>" placeholder="Payee, category, note...">
        </label>
        <label class="field">
            <span>Type</span>
            <select name="type">
                <option value="">All types</option>
                <option value="income" <?php echo $typeFilter === 'income' ? 'selected' : ''; ?>>Income / Paychecks</option>
                <option value="expense" <?php echo $typeFilter === 'expense' ? 'selected' : ''; ?>>Expenses</option>
                <option value="transfer" <?php echo $typeFilter === 'transfer' ? 'selected' : ''; ?>>Transfers</option>
            </select>
        </label>
        <label class="field">
            <span>Envelope</span>
            <select name="envelope_id">
                <option value="">All envelopes</option>
                <?php foreach ($envelopes as $env): ?>
                    <option value="<?php echo (int) $env['id']; ?>" <?php echo $envFilter === (int) $env['id'] ? 'selected' : ''; ?>>
                        <?php echo e($env['name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="field">
            <span>From</span>
            <input type="date" name="from" value="<?php echo e($fromDate); ?>">
        </label>
        <label class="field">
            <span>To</span>
            <input type="date" name="to" value="<?php echo e($toDate); ?>">
        </label>
        <div style="display:flex;gap:8px;">
            <button type="submit" class="btn btn-primary btn-sm">Filter</button>
            <a href="transactions.php" class="btn btn-secondary btn-sm">Reset</a>
            <?php
            $exportQuery = array_merge($_GET, ['export' => 'csv']);
            ?>
            <a href="transactions.php?<?php echo e(http_build_query($exportQuery)); ?>" class="btn btn-secondary btn-sm">CSV</a>
        </div>
    </form>
</section>

<section class="grid-3 mb-3">
    <div class="kpi-card">
        <div class="kpi-label"><span>Filtered Income</span></div>
        <div class="kpi-value text-success"><?php echo e(format_money($sumIn, $currency)); ?></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label"><span>Filtered Expenses</span></div>
        <div class="kpi-value text-danger"><?php echo e(format_money($sumOut, $currency)); ?></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label"><span>Net Cashflow</span></div>
        <div class="kpi-value <?php echo ($sumIn - $sumOut) >= 0 ? 'text-success' : 'text-danger'; ?>">
            <?php echo e(format_money($sumIn - $sumOut, $currency, true)); ?>
        </div>
    </div>
</section>

<section class="card">
    <div class="card-header">
        <h2 class="card-title">Results (<?php echo count($transactions); ?>)</h2>
        <a href="add_transaction.php" class="btn btn-primary btn-sm">+ Add Entry</a>
    </div>

    <?php if (empty($transactions)): ?>
        <div class="empty-state">No transactions match your current filters.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Type</th>
                        <th>Payee / Notes</th>
                        <th>Envelope</th>
                        <th class="text-right">Amount</th>
                        <th class="text-right">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($transactions as $tx): ?>
                        <tr>
                            <td style="white-space:nowrap;" class="muted"><?php echo e(date('M j, Y', strtotime($tx['date']))); ?></td>
                            <td>
                                <?php if ($tx['type'] === 'income'): ?>
                                    <span class="badge badge-success">Income</span>
                                <?php elseif ($tx['type'] === 'expense'): ?>
                                    <span class="badge badge-danger">Expense</span>
                                <?php else: ?>
                                    <span class="badge badge-info">Transfer</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <strong><?php echo e($tx['payee'] ?: ($tx['category'] ?: 'Transaction')); ?></strong>
                                <?php if (!empty($tx['is_split'])): ?>
                                    <span class="badge badge-info" style="margin-left:4px;">Split</span>
                                <?php endif; ?>
                                <?php if (!empty($tx['notes'])): ?>
                                    <div class="muted" style="font-size:12px;"><?php echo e($tx['notes']); ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!empty($tx['envelope_name'])): ?>
                                    <span class="badge badge-neutral">
                                        <span class="split-dot" style="background:<?php echo e($tx['envelope_color']); ?>;margin:0;"></span>
                                        <?php echo e($tx['envelope_name']); ?>
                                    </span>
                                <?php else: ?>
                                    <span class="muted"><?php echo e($tx['category'] ?: 'All Envelopes'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-right" style="font-weight:700;white-space:nowrap;">
                                <?php if ($tx['type'] === 'income'): ?>
                                    <span class="text-success"><?php echo e(format_money((float) $tx['amount'], $currency, true)); ?></span>
                                <?php elseif ($tx['type'] === 'expense'): ?>
                                    <span class="text-danger">-<?php echo e(format_money((float) $tx['amount'], $currency)); ?></span>
                                <?php else: ?>
                                    <span><?php echo e(format_money((float) $tx['amount'], $currency)); ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-right">
                                <form method="POST" action="transactions.php" data-confirm="Delete this transaction and adjust its envelope balance?">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="tx_id" value="<?php echo (int) $tx['id']; ?>">
                                    <button type="submit" class="btn btn-danger btn-xs" title="Delete">
                                        <?php echo render_icon('trash', 14); ?>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php include __DIR__ . '/footer.php'; ?>
