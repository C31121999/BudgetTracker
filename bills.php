<?php
require_once __DIR__ . '/auth.php';
$user = require_auth($conn);
$userId = (int) $user['id'];
$currency = $user['currency'] ?? 'USD';
$paydayDay = (int) ($user['payday_day'] ?? 1);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Invalid session token.');
        redirect('bills.php');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $amount = max(0, (float) ($_POST['amount'] ?? 0));
        $frequency = in_array($_POST['frequency'] ?? '', ['weekly', 'monthly', 'yearly'], true) ? $_POST['frequency'] : 'monthly';
        $nextDue = sanitize_date($_POST['next_due_date'] ?? null);
        $dueDay = (int) date('j', strtotime($nextDue));
        $envId = !empty($_POST['envelope_id']) ? (int) $_POST['envelope_id'] : null;

        if ($name === '' || $amount <= 0) {
            set_flash('danger', 'Bill name and amount are required.');
        } else {
            $stmt = mysqli_prepare(
                $conn,
                'INSERT INTO recurring_bills (user_id, envelope_id, name, amount, due_day, frequency, next_due_date)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            mysqli_stmt_bind_param($stmt, 'iisdiss', $userId, $envId, $name, $amount, $dueDay, $frequency, $nextDue);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            set_flash('success', "Recurring bill \"{$name}\" added.");
        }
        redirect('bills.php');
    }

    if ($action === 'pay') {
        $billId = (int) ($_POST['bill_id'] ?? 0);
        mysqli_begin_transaction($conn);
        try {
            $sel = mysqli_prepare($conn, 'SELECT * FROM recurring_bills WHERE id = ? AND user_id = ? LIMIT 1');
            mysqli_stmt_bind_param($sel, 'ii', $billId, $userId);
            mysqli_stmt_execute($sel);
            $bill = mysqli_fetch_assoc(mysqli_stmt_get_result($sel));
            mysqli_stmt_close($sel);

            if ($bill) {
                $today = date('Y-m-d');
                $amt = (float) $bill['amount'];
                $envId = !empty($bill['envelope_id']) ? (int) $bill['envelope_id'] : null;
                $cat = 'Recurring Bill';
                $note = 'Paid ' . $bill['frequency'] . ' bill: ' . $bill['name'];

                $ins = mysqli_prepare(
                    $conn,
                    'INSERT INTO transactions (user_id, envelope_id, type, category, payee, amount, date, notes, is_split)
                     VALUES (?, ?, "expense", ?, ?, ?, ?, ?, 0)'
                );
                mysqli_stmt_bind_param($ins, 'iissdss', $userId, $envId, $cat, $bill['name'], $amt, $today, $note);
                mysqli_stmt_execute($ins);
                mysqli_stmt_close($ins);

                if ($envId !== null) {
                    $updEnv = mysqli_prepare($conn, 'UPDATE envelopes SET balance = balance - ? WHERE id = ? AND user_id = ?');
                    mysqli_stmt_bind_param($updEnv, 'dii', $amt, $envId, $userId);
                    mysqli_stmt_execute($updEnv);
                    mysqli_stmt_close($updEnv);
                }

                $nextDue = next_bill_due_date($bill['next_due_date'], $bill['frequency']);
                $updBill = mysqli_prepare(
                    $conn,
                    'UPDATE recurring_bills SET next_due_date = ?, last_paid_date = ? WHERE id = ? AND user_id = ?'
                );
                mysqli_stmt_bind_param($updBill, 'ssii', $nextDue, $today, $billId, $userId);
                mysqli_stmt_execute($updBill);
                mysqli_stmt_close($updBill);

                mysqli_commit($conn);
                set_flash('success', "Marked \"{$bill['name']}\" paid (" . format_money($amt, $currency) . '). Next due: ' . date('M j, Y', strtotime($nextDue)) . '.');
            } else {
                mysqli_rollback($conn);
            }
        } catch (Exception $ex) {
            mysqli_rollback($conn);
            set_flash('danger', 'Could not mark bill as paid.');
        }
        redirect('bills.php');
    }

    if ($action === 'delete') {
        $billId = (int) ($_POST['bill_id'] ?? 0);
        if ($billId > 0) {
            $del = mysqli_prepare($conn, 'DELETE FROM recurring_bills WHERE id = ? AND user_id = ?');
            mysqli_stmt_bind_param($del, 'ii', $billId, $userId);
            mysqli_stmt_execute($del);
            mysqli_stmt_close($del);
            set_flash('info', 'Recurring bill removed.');
        }
        redirect('bills.php');
    }
}

$envelopes = get_user_envelopes($conn, $userId, $paydayDay);

$stmt = mysqli_prepare(
    $conn,
    'SELECT b.*, e.name AS envelope_name, e.color AS envelope_color
     FROM recurring_bills b
     LEFT JOIN envelopes e ON e.id = b.envelope_id
     WHERE b.user_id = ?
     ORDER BY b.next_due_date ASC'
);
mysqli_stmt_bind_param($stmt, 'i', $userId);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$bills = [];
$monthlyTotal = 0.0;
$overdueCount = 0;
$todayStr = date('Y-m-d');
while ($row = mysqli_fetch_assoc($res)) {
    $bills[] = $row;
    if ($row['next_due_date'] < $todayStr) $overdueCount++;
    if ($row['frequency'] === 'monthly') $monthlyTotal += (float) $row['amount'];
    elseif ($row['frequency'] === 'weekly') $monthlyTotal += (float) $row['amount'] * 4.33;
    elseif ($row['frequency'] === 'yearly') $monthlyTotal += (float) $row['amount'] / 12;
}
mysqli_stmt_close($stmt);

$pageTitle = 'Upcoming Bills';
$pageSubtitle = 'Recurring payments & 1-click envelope deduction';
$activeNav = 'bills';
include __DIR__ . '/header.php';
?>

<section class="grid-3 mb-3">
    <div class="kpi-card">
        <div class="kpi-label"><span>Est. Monthly Bills</span></div>
        <div class="kpi-value"><?php echo e(format_money($monthlyTotal, $currency)); ?></div>
        <div class="kpi-meta">Normalized from all frequencies</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label"><span>Scheduled Bills</span></div>
        <div class="kpi-value"><?php echo count($bills); ?></div>
        <div class="kpi-meta">Auto-tracked recurring items</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label"><span>Overdue</span></div>
        <div class="kpi-value <?php echo $overdueCount > 0 ? 'text-danger' : 'text-success'; ?>"><?php echo $overdueCount; ?></div>
        <div class="kpi-meta"><?php echo $overdueCount > 0 ? 'Click Pay to settle & reschedule' : 'All caught up!'; ?></div>
    </div>
</section>

<div class="grid-main">
    <section class="card">
        <h2 class="card-title mb-2">All Recurring Bills</h2>
        <?php if (empty($bills)): ?>
            <div class="empty-state">No recurring bills added yet.</div>
        <?php else: ?>
            <div class="item-list">
                <?php foreach ($bills as $b):
                    $isOverdue = $b['next_due_date'] < $todayStr;
                    $daysDiff = (int) ((strtotime($b['next_due_date']) - strtotime($todayStr)) / 86400);
                ?>
                    <div class="item-row" style="flex-wrap:wrap;">
                        <div class="item-main">
                            <div class="item-title">
                                <?php echo e($b['name']); ?>
                                <span class="badge badge-neutral" style="margin-left:6px;"><?php echo e(ucfirst($b['frequency'])); ?></span>
                                <?php if ($isOverdue): ?>
                                    <span class="badge badge-danger">Overdue</span>
                                <?php elseif ($daysDiff <= 7): ?>
                                    <span class="badge badge-warning">Due soon</span>
                                <?php endif; ?>
                            </div>
                            <div class="item-meta">
                                Next due: <strong><?php echo e(date('M j, Y', strtotime($b['next_due_date']))); ?></strong>
                                <?php if (!empty($b['envelope_name'])): ?>
                                    · From <span style="font-weight:600;color:<?php echo e($b['envelope_color']); ?>;"><?php echo e($b['envelope_name']); ?></span>
                                <?php endif; ?>
                                <?php if (!empty($b['last_paid_date'])): ?>
                                    · Last paid <?php echo e(date('M j', strtotime($b['last_paid_date']))); ?>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div style="display:flex;align-items:center;gap:8px;">
                            <strong style="font-size:15px;"><?php echo e(format_money((float) $b['amount'], $currency)); ?></strong>
                            <form method="POST" action="bills.php" style="margin:0;">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="pay">
                                <input type="hidden" name="bill_id" value="<?php echo (int) $b['id']; ?>">
                                <button type="submit" class="btn btn-success btn-xs">Mark Paid</button>
                            </form>
                            <form method="POST" action="bills.php" data-confirm="Delete recurring bill '<?php echo e($b['name']); ?>'?">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="bill_id" value="<?php echo (int) $b['id']; ?>">
                                <button type="submit" class="btn btn-danger btn-xs"><?php echo render_icon('trash', 14); ?></button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="card" style="align-self:start;">
        <h2 class="card-title mb-2">Add Recurring Bill</h2>
        <form method="POST" action="bills.php" class="stack-form">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="create">
            <label class="field">
                <span>Bill / Subscription Name</span>
                <input type="text" name="name" placeholder="e.g. Internet, Rent, Spotify" required>
            </label>
            <div class="grid-2">
                <label class="field">
                    <span>Amount</span>
                    <input type="number" name="amount" step="0.01" min="0.01" placeholder="49.99" required>
                </label>
                <label class="field">
                    <span>Frequency</span>
                    <select name="frequency">
                        <option value="monthly">Monthly</option>
                        <option value="weekly">Weekly</option>
                        <option value="yearly">Yearly</option>
                    </select>
                </label>
            </div>
            <label class="field">
                <span>Next Due Date</span>
                <input type="date" name="next_due_date" value="<?php echo e(date('Y-m-d', strtotime('+7 days'))); ?>" required>
            </label>
            <label class="field">
                <span>Deduct from Envelope</span>
                <select name="envelope_id">
                    <option value="">No linked envelope</option>
                    <?php foreach ($envelopes as $env): ?>
                        <option value="<?php echo (int) $env['id']; ?>"><?php echo e($env['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button type="submit" class="btn btn-primary btn-block">Add Bill</button>
        </form>
    </section>
</div>

<?php include __DIR__ . '/footer.php'; ?>
