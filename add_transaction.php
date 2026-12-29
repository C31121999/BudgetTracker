<?php
require_once __DIR__ . '/auth.php';
$user = require_auth($conn);
$userId = (int) $user['id'];
$currency = $user['currency'] ?? 'USD';
$paydayDay = (int) ($user['payday_day'] ?? 1);

$mode = $_GET['mode'] ?? 'income';
if (!in_array($mode, ['income', 'expense', 'transfer'], true)) {
    $mode = 'income';
}

$envelopes = get_user_envelopes($conn, $userId, $paydayDay);
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid session token. Please refresh and try again.';
    } else {
        $mode = in_array($_POST['mode'] ?? '', ['income', 'expense', 'transfer'], true) ? $_POST['mode'] : 'income';
        $amount = round((float) ($_POST['amount'] ?? 0), 2);
        $date = sanitize_date($_POST['date'] ?? null);
        $payee = trim((string) ($_POST['payee'] ?? ''));
        $notes = trim((string) ($_POST['notes'] ?? ''));

        if ($amount <= 0) {
            $error = 'Please enter an amount greater than zero.';
        } elseif ($mode === 'income') {
            $autoSplit = isset($_POST['auto_split']);
            $splitPcts = $_POST['split_pct'] ?? [];
            $category = trim((string) ($_POST['category'] ?? 'Paycheck')) ?: 'Paycheck';

            mysqli_begin_transaction($conn);
            try {
                $isSplitFlag = $autoSplit && !empty($envelopes) ? 1 : 0;
                $ins = mysqli_prepare(
                    $conn,
                    'INSERT INTO transactions (user_id, envelope_id, type, category, payee, amount, date, notes, is_split)
                     VALUES (?, NULL, "income", ?, ?, ?, ?, ?, ?)'
                );
                mysqli_stmt_bind_param($ins, 'issdssi', $userId, $category, $payee, $amount, $date, $notes, $isSplitFlag);
                if (!mysqli_stmt_execute($ins)) {
                    throw new Exception('Could not save income transaction.');
                }
                $txId = (int) mysqli_insert_id($conn);
                mysqli_stmt_close($ins);

                $allocatedTotal = 0.0;
                if ($autoSplit && !empty($envelopes)) {
                    $allocStmt = mysqli_prepare(
                        $conn,
                        'INSERT INTO envelope_allocations (user_id, transaction_id, envelope_id, amount, note, allocated_at)
                         VALUES (?, ?, ?, ?, ?, ?)'
                    );
                    $updEnv = mysqli_prepare(
                        $conn,
                        'UPDATE envelopes SET balance = balance + ? WHERE id = ? AND user_id = ?'
                    );
                    $allocTimestamp = $date . ' ' . date('H:i:s');

                    foreach ($envelopes as $env) {
                        $eid = (int) $env['id'];
                        $pct = isset($splitPcts[$eid]) ? max(0, (float) $splitPcts[$eid]) : $env['split_percent'];
                        $share = round(($amount * $pct) / 100, 2);
                        if ($share <= 0) {
                            continue;
                        }
                        if ($allocatedTotal + $share > $amount + 0.01) {
                            $share = round(max(0, $amount - $allocatedTotal), 2);
                        }
                        if ($share <= 0) {
                            continue;
                        }

                        $noteText = 'Paycheck split (' . rtrim(rtrim(number_format($pct, 1), '0'), '.') . '%)';
                        mysqli_stmt_bind_param($allocStmt, 'iiidss', $userId, $txId, $eid, $share, $noteText, $allocTimestamp);
                        mysqli_stmt_execute($allocStmt);

                        mysqli_stmt_bind_param($updEnv, 'dii', $share, $eid, $userId);
                        mysqli_stmt_execute($updEnv);

                        $allocatedTotal += $share;
                    }
                    mysqli_stmt_close($allocStmt);
                    mysqli_stmt_close($updEnv);
                }

                mysqli_commit($conn);
                $msg = $autoSplit
                    ? 'Paycheck of ' . format_money($amount, $currency) . ' recorded and split (' . format_money($allocatedTotal, $currency) . ' allocated to envelopes).'
                    : 'Income of ' . format_money($amount, $currency) . ' recorded.';
                set_flash('success', $msg);
                redirect('dashboard.php');
            } catch (Exception $ex) {
                mysqli_rollback($conn);
                $error = $ex->getMessage();
            }
        } elseif ($mode === 'expense') {
            $envId = (int) ($_POST['envelope_id'] ?? 0);
            $envName = 'General';
            $validEnv = false;
            foreach ($envelopes as $env) {
                if ((int) $env['id'] === $envId) {
                    $envName = $env['name'];
                    $validEnv = true;
                    break;
                }
            }

            if (!$validEnv && !empty($envelopes)) {
                $error = 'Please choose an envelope for this expense.';
            } else {
                $envParam = $validEnv ? $envId : null;
                mysqli_begin_transaction($conn);
                try {
                    $ins = mysqli_prepare(
                        $conn,
                        'INSERT INTO transactions (user_id, envelope_id, type, category, payee, amount, date, notes, is_split)
                         VALUES (?, ?, "expense", ?, ?, ?, ?, ?, 0)'
                    );
                    mysqli_stmt_bind_param($ins, 'iissdss', $userId, $envParam, $envName, $payee, $amount, $date, $notes);
                    if (!mysqli_stmt_execute($ins)) {
                        throw new Exception('Could not save expense.');
                    }
                    mysqli_stmt_close($ins);

                    if ($validEnv) {
                        $upd = mysqli_prepare($conn, 'UPDATE envelopes SET balance = balance - ? WHERE id = ? AND user_id = ?');
                        mysqli_stmt_bind_param($upd, 'dii', $amount, $envId, $userId);
                        mysqli_stmt_execute($upd);
                        mysqli_stmt_close($upd);
                    }

                    mysqli_commit($conn);
                    set_flash('success', 'Expense of ' . format_money($amount, $currency) . ' deducted from ' . $envName . '.');
                    redirect('dashboard.php');
                } catch (Exception $ex) {
                    mysqli_rollback($conn);
                    $error = $ex->getMessage();
                }
            }
        } elseif ($mode === 'transfer') {
            $fromId = (int) ($_POST['from_envelope_id'] ?? 0);
            $toId = (int) ($_POST['to_envelope_id'] ?? 0);
            $fromName = '';
            $toName = '';
            foreach ($envelopes as $env) {
                if ((int) $env['id'] === $fromId) $fromName = $env['name'];
                if ((int) $env['id'] === $toId) $toName = $env['name'];
            }

            if ($fromId === 0 || $toId === 0 || $fromId === $toId || $fromName === '' || $toName === '') {
                $error = 'Please choose two different valid envelopes.';
            } else {
                mysqli_begin_transaction($conn);
                try {
                    $sub = mysqli_prepare($conn, 'UPDATE envelopes SET balance = balance - ? WHERE id = ? AND user_id = ?');
                    mysqli_stmt_bind_param($sub, 'dii', $amount, $fromId, $userId);
                    mysqli_stmt_execute($sub);
                    mysqli_stmt_close($sub);

                    $add = mysqli_prepare($conn, 'UPDATE envelopes SET balance = balance + ? WHERE id = ? AND user_id = ?');
                    mysqli_stmt_bind_param($add, 'dii', $amount, $toId, $userId);
                    mysqli_stmt_execute($add);
                    mysqli_stmt_close($add);

                    $txPayee = $fromName . ' → ' . $toName;
                    $cat = 'Envelope Transfer';
                    $ins = mysqli_prepare(
                        $conn,
                        'INSERT INTO transactions (user_id, envelope_id, type, category, payee, amount, date, notes, is_split)
                         VALUES (?, ?, "transfer", ?, ?, ?, ?, ?, 0)'
                    );
                    mysqli_stmt_bind_param($ins, 'iissdss', $userId, $toId, $cat, $txPayee, $amount, $date, $notes);
                    mysqli_stmt_execute($ins);
                    mysqli_stmt_close($ins);

                    mysqli_commit($conn);
                    set_flash('success', 'Moved ' . format_money($amount, $currency) . " from {$fromName} to {$toName}.");
                    redirect('envelopes.php');
                } catch (Exception $ex) {
                    mysqli_rollback($conn);
                    $error = $ex->getMessage();
                }
            }
        }
    }
}

$pageTitle = 'Paycheck & Add';
$pageSubtitle = 'Split income into envelopes, log an expense, or move funds';
$activeNav = 'add_transaction';
include __DIR__ . '/header.php';
?>

<div class="tabs">
    <a href="add_transaction.php?mode=income" class="tab-btn <?php echo $mode === 'income' ? 'active' : ''; ?>">
        Split Paycheck
    </a>
    <a href="add_transaction.php?mode=expense" class="tab-btn <?php echo $mode === 'expense' ? 'active' : ''; ?>">
        Log Expense
    </a>
    <a href="add_transaction.php?mode=transfer" class="tab-btn <?php echo $mode === 'transfer' ? 'active' : ''; ?>">
        Move Between Envelopes
    </a>
</div>

<?php if ($error !== ''): ?>
    <div class="alert alert-danger mb-2"><?php echo e($error); ?></div>
<?php endif; ?>

<?php if ($mode === 'income'): ?>
    <form method="POST" action="add_transaction.php?mode=income" class="grid-main">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="mode" value="income">

        <div class="card stack-form" style="align-self:start;">
            <h2 class="card-title">Paycheck / Income Details</h2>

            <label class="field">
                <span>Amount Received</span>
                <input type="number" id="paycheckAmount" name="amount" step="0.01" min="0.01" placeholder="e.g. 3200.00" value="<?php echo e($user['monthly_income_goal'] > 0 ? $user['monthly_income_goal'] : ''); ?>" required autofocus>
            </label>

            <?php if ((float) $user['monthly_income_goal'] > 0): ?>
                <div style="display:flex;gap:6px;flex-wrap:wrap;">
                    <button type="button" class="btn btn-secondary btn-xs" data-fill-amount="<?php echo e($user['monthly_income_goal']); ?>">
                        Monthly goal (<?php echo e(format_money((float) $user['monthly_income_goal'], $currency)); ?>)
                    </button>
                    <button type="button" class="btn btn-secondary btn-xs" data-fill-amount="<?php echo e(round((float) $user['monthly_income_goal'] / 2, 2)); ?>">
                        Half (Bi-weekly)
                    </button>
                </div>
            <?php endif; ?>

            <div class="grid-2">
                <label class="field">
                    <span>Source / Payee</span>
                    <input type="text" name="payee" placeholder="Employer Payroll">
                </label>
                <label class="field">
                    <span>Category</span>
                    <input type="text" name="category" value="Paycheck">
                </label>
            </div>

            <label class="field">
                <span>Date Received</span>
                <input type="date" name="date" value="<?php echo e(date('Y-m-d')); ?>" required>
            </label>

            <label class="field">
                <span>Notes (optional)</span>
                <textarea name="notes" rows="2" placeholder="Bonus, salary, side project..."></textarea>
            </label>

            <label class="checkbox-row">
                <input type="checkbox" name="auto_split" value="1" checked>
                <span>Automatically split into my envelopes using the percentages on the right</span>
            </label>

            <button type="submit" class="btn btn-primary btn-block">Save & Split Paycheck</button>
        </div>

        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Live Split Preview</h2>
                    <p class="muted" style="margin:2px 0 0;font-size:12.5px;">Tweak percentages for this paycheck only (won't overwrite defaults).</p>
                </div>
                <a href="envelopes.php" class="link-subtle">Edit defaults</a>
            </div>

            <?php if (empty($envelopes)): ?>
                <div class="empty-state">No envelopes yet. Create envelopes to enable auto-splitting.</div>
            <?php else: ?>
                <div class="split-list">
                    <?php foreach ($envelopes as $env): ?>
                        <div class="split-row">
                            <div style="min-width:0;">
                                <div class="truncate" style="font-weight:600;font-size:13.5px;">
                                    <span class="split-dot" style="background:<?php echo e($env['color']); ?>;"></span>
                                    <?php echo e($env['name']); ?>
                                </div>
                                <div class="muted" style="font-size:11.5px;"><?php echo e(group_label($env['group_type'])); ?> · Balance: <?php echo e(format_money($env['balance'], $currency)); ?></div>
                            </div>
                            <input type="number" class="split-pct-input" data-target="share-<?php echo (int) $env['id']; ?>" name="split_pct[<?php echo (int) $env['id']; ?>]" step="0.1" min="0" max="100" value="<?php echo e($env['split_percent']); ?>" aria-label="<?php echo e($env['name']); ?> percent">
                            <div id="share-<?php echo (int) $env['id']; ?>" class="text-right" style="font-weight:700;font-size:13.5px;">$0.00</div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="split-total-bar">
                    <span>Total Split</span>
                    <span>
                        <span id="splitPctTotal">100%</span>
                        &nbsp;·&nbsp;
                        <span id="splitCashTotal">$0.00</span>
                    </span>
                </div>
            <?php endif; ?>
        </div>
    </form>

<?php elseif ($mode === 'expense'): ?>
    <div class="card" style="max-width:560px;">
        <h2 class="card-title mb-2">Log an Expense</h2>
        <form method="POST" action="add_transaction.php?mode=expense" class="stack-form">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="mode" value="expense">

            <label class="field">
                <span>Envelope</span>
                <select name="envelope_id" required>
                    <option value="">Choose an envelope...</option>
                    <?php foreach ($envelopes as $env): ?>
                        <option value="<?php echo (int) $env['id']; ?>">
                            <?php echo e($env['name']); ?> (<?php echo e(format_money($env['balance'], $currency)); ?> left)
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>

            <div class="grid-2">
                <label class="field">
                    <span>Amount Spent</span>
                    <input type="number" name="amount" step="0.01" min="0.01" placeholder="0.00" required autofocus>
                </label>
                <label class="field">
                    <span>Date</span>
                    <input type="date" name="date" value="<?php echo e(date('Y-m-d')); ?>" required>
                </label>
            </div>

            <label class="field">
                <span>Merchant / Payee</span>
                <input type="text" name="payee" placeholder="e.g. Fresh Market, Coffee Shop" required>
            </label>

            <label class="field">
                <span>Notes (optional)</span>
                <textarea name="notes" rows="2" placeholder="What was this purchase for?"></textarea>
            </label>

            <button type="submit" class="btn btn-primary btn-block">Deduct from Envelope</button>
        </form>
    </div>

<?php else: ?>
    <div class="card" style="max-width:560px;">
        <h2 class="card-title mb-2">Move Funds Between Envelopes</h2>
        <form method="POST" action="add_transaction.php?mode=transfer" class="stack-form">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="mode" value="transfer">

            <div class="grid-2">
                <label class="field">
                    <span>From Envelope</span>
                    <select name="from_envelope_id" required>
                        <option value="">Select source...</option>
                        <?php foreach ($envelopes as $env): ?>
                            <option value="<?php echo (int) $env['id']; ?>">
                                <?php echo e($env['name']); ?> (<?php echo e(format_money($env['balance'], $currency)); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <label class="field">
                    <span>To Envelope</span>
                    <select name="to_envelope_id" required>
                        <option value="">Select destination...</option>
                        <?php foreach ($envelopes as $env): ?>
                            <option value="<?php echo (int) $env['id']; ?>">
                                <?php echo e($env['name']); ?> (<?php echo e(format_money($env['balance'], $currency)); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>

            <div class="grid-2">
                <label class="field">
                    <span>Amount to Move</span>
                    <input type="number" name="amount" step="0.01" min="0.01" placeholder="0.00" required>
                </label>
                <label class="field">
                    <span>Date</span>
                    <input type="date" name="date" value="<?php echo e(date('Y-m-d')); ?>" required>
                </label>
            </div>

            <label class="field">
                <span>Reason / Note</span>
                <input type="text" name="notes" placeholder="e.g. Cover extra groceries this week">
            </label>

            <button type="submit" class="btn btn-primary btn-block">Transfer Funds</button>
        </form>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/footer.php'; ?>
