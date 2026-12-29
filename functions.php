<?php
/**
 * PocketSplit - Core Helper Functions & Budget Engine
 */

/**
 * Escape HTML output safely.
 */
function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/**
 * Redirect and terminate script execution.
 */
function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

/**
 * Return currency symbol for a given ISO code.
 */
function currency_symbol(string $currency = 'USD'): string
{
    $symbols = [
        'USD' => '$',
        'EUR' => '€',
        'GBP' => '£',
        'LKR' => 'Rs ',
        'INR' => '₹',
        'AUD' => 'A$',
        'CAD' => 'C$',
        'JPY' => '¥',
    ];
    return $symbols[strtoupper($currency)] ?? '$';
}

/**
 * Format a numeric value as currency.
 */
function format_money(float $amount, string $currency = 'USD', bool $showSign = false): string
{
    $sym = currency_symbol($currency);
    $decimals = strtoupper($currency) === 'JPY' ? 0 : 2;
    $formatted = number_format(abs($amount), $decimals);
    if ($amount < 0) {
        return '-' . $sym . $formatted;
    }
    if ($showSign && $amount > 0) {
        return '+' . $sym . $formatted;
    }
    return $sym . $formatted;
}

/**
 * Validate and return a YYYY-MM-DD date string or fallback to today.
 */
function sanitize_date(?string $date): string
{
    $d = DateTime::createFromFormat('Y-m-d', (string) $date);
    if ($d && $d->format('Y-m-d') === $date) {
        return $date;
    }
    return date('Y-m-d');
}

/**
 * Compute start/end dates and progress of the current budget cycle based on user's payday.
 */
function get_budget_cycle(int $paydayDay = 1): array
{
    $paydayDay = max(1, min(28, $paydayDay));
    $today = new DateTime('today');
    $currentDay = (int) $today->format('j');

    $start = clone $today;
    if ($currentDay >= $paydayDay) {
        $start->setDate((int) $today->format('Y'), (int) $today->format('n'), $paydayDay);
    } else {
        $start->modify('first day of last month');
        $start->setDate((int) $start->format('Y'), (int) $start->format('n'), $paydayDay);
    }

    $end = clone $start;
    $end->modify('+1 month')->modify('-1 day');

    $totalDays = max(1, (int) $start->diff($end)->days + 1);
    $daysElapsed = max(1, (int) $start->diff($today)->days + 1);
    $daysLeft = max(0, (int) $today->diff($end)->days + 1);

    return [
        'start' => $start->format('Y-m-d'),
        'end' => $end->format('Y-m-d'),
        'label' => $start->format('M j') . ' – ' . $end->format('M j, Y'),
        'total_days' => $totalDays,
        'days_elapsed' => min($daysElapsed, $totalDays),
        'days_left' => $daysLeft,
        'progress_pct' => round(min(100, ($daysElapsed / $totalDays) * 100), 1),
    ];
}

/**
 * Create a balanced starter set of envelopes for a newly registered user (50/30/20 rule).
 */
function create_default_envelopes(mysqli $conn, int $userId, string $preset = '50_30_20'): void
{
    $presets = [
        '50_30_20' => [
            ['Housing & Rent', 'home', '#0f766e', 'needs', 1200.00, 30.00, 1],
            ['Groceries', 'cart', '#16a34a', 'needs', 450.00, 12.00, 2],
            ['Utilities & Bills', 'bolt', '#2563eb', 'needs', 250.00, 8.00, 3],
            ['Dining & Fun', 'utensils', '#ea580c', 'wants', 300.00, 15.00, 4],
            ['Transport', 'car', '#7c3aed', 'wants', 200.00, 10.00, 5],
            ['Personal Care', 'bag', '#db2777', 'wants', 150.00, 5.00, 6],
            ['Emergency Fund', 'shield', '#0d9488', 'savings', 500.00, 12.00, 7],
            ['Future Goals', 'target', '#059669', 'savings', 300.00, 8.00, 8],
        ],
        '60_20_20' => [
            ['Housing & Rent', 'home', '#0f766e', 'needs', 1200.00, 35.00, 1],
            ['Groceries & Essentials', 'cart', '#16a34a', 'needs', 500.00, 15.00, 2],
            ['Utilities & Bills', 'bolt', '#2563eb', 'needs', 300.00, 10.00, 3],
            ['Lifestyle & Fun', 'utensils', '#ea580c', 'wants', 350.00, 12.00, 4],
            ['Transport', 'car', '#7c3aed', 'wants', 220.00, 8.00, 5],
            ['Savings & Investing', 'target', '#059669', 'savings', 500.00, 15.00, 6],
            ['Debt Payoff', 'shield', '#dc2626', 'debt', 250.00, 5.00, 7],
        ],
        '70_20_10' => [
            ['Housing & Bills', 'home', '#0f766e', 'needs', 1400.00, 45.00, 1],
            ['Groceries & Transport', 'cart', '#16a34a', 'needs', 600.00, 25.00, 2],
            ['Personal & Fun', 'utensils', '#ea580c', 'wants', 300.00, 10.00, 3],
            ['Savings & Emergency', 'shield', '#0d9488', 'savings', 500.00, 20.00, 4],
        ],
    ];

    $rows = $presets[$preset] ?? $presets['50_30_20'];
    $stmt = mysqli_prepare(
        $conn,
        'INSERT INTO envelopes (user_id, name, icon, color, group_type, monthly_limit, split_percent, balance, sort_order)
         VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?)'
    );
    if (!$stmt) {
        return;
    }
    foreach ($rows as $row) {
        [$name, $icon, $color, $groupType, $limit, $pct, $order] = $row;
        mysqli_stmt_bind_param($stmt, 'issssddi', $userId, $name, $icon, $color, $groupType, $limit, $pct, $order);
        mysqli_stmt_execute($stmt);
    }
    mysqli_stmt_close($stmt);
}

/**
 * Fetch all active (or all) envelopes for a user with live current-cycle spending & burn-rate metrics.
 */
function get_user_envelopes(mysqli $conn, int $userId, int $paydayDay = 1, bool $includeArchived = false): array
{
    $cycle = get_budget_cycle($paydayDay);
    $archivedSql = $includeArchived ? '' : ' AND e.is_archived = 0';

    $sql = "SELECT
                e.*,
                COALESCE(SUM(CASE WHEN t.type = 'expense' AND t.date BETWEEN ? AND ? THEN t.amount ELSE 0 END), 0) AS cycle_spent,
                COALESCE((
                    SELECT SUM(a.amount)
                    FROM envelope_allocations a
                    WHERE a.envelope_id = e.id AND a.user_id = e.user_id AND DATE(a.allocated_at) BETWEEN ? AND ?
                ), 0) AS cycle_allocated
            FROM envelopes e
            LEFT JOIN transactions t ON t.envelope_id = e.id AND t.user_id = e.user_id
            WHERE e.user_id = ? {$archivedSql}
            GROUP BY e.id
            ORDER BY e.is_archived ASC, e.sort_order ASC, e.name ASC";

    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        return [];
    }
    mysqli_stmt_bind_param(
        $stmt,
        'ssssi',
        $cycle['start'],
        $cycle['end'],
        $cycle['start'],
        $cycle['end'],
        $userId
    );
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);

    $envelopes = [];
    while ($row = mysqli_fetch_assoc($res)) {
        $spent = (float) $row['cycle_spent'];
        $balance = (float) $row['balance'];
        $limit = (float) $row['monthly_limit'];
        $allocated = (float) $row['cycle_allocated'];

        $budgetBase = $allocated > 0 ? $allocated : $limit;
        $usedPct = $budgetBase > 0 ? round(($spent / $budgetBase) * 100, 1) : 0.0;
        $dailyBurn = $cycle['days_elapsed'] > 0 ? $spent / $cycle['days_elapsed'] : 0.0;
        $safeDaily = $cycle['days_left'] > 0 && $balance > 0 ? $balance / $cycle['days_left'] : 0.0;
        $projectedEnd = $spent + ($dailyBurn * $cycle['days_left']);

        if ($balance < 0 || ($budgetBase > 0 && $usedPct >= 100)) {
            $status = 'over';
            $statusLabel = 'Over Budget';
        } elseif ($usedPct >= 80 || ($budgetBase > 0 && $projectedEnd > $budgetBase * 1.1 && $spent > 0)) {
            $status = 'watch';
            $statusLabel = 'Watch Pace';
        } else {
            $status = 'track';
            $statusLabel = 'On Track';
        }

        $row['cycle_spent'] = $spent;
        $row['cycle_allocated'] = $allocated;
        $row['balance'] = $balance;
        $row['monthly_limit'] = $limit;
        $row['split_percent'] = (float) $row['split_percent'];
        $row['used_pct'] = min(100, $usedPct);
        $row['used_pct_raw'] = $usedPct;
        $row['daily_burn'] = $dailyBurn;
        $row['safe_daily'] = $safeDaily;
        $row['days_until_empty'] = ($dailyBurn > 0 && $balance > 0) ? (int) floor($balance / $dailyBurn) : null;
        $row['status'] = $status;
        $row['status_label'] = $statusLabel;

        $envelopes[] = $row;
    }
    mysqli_stmt_close($stmt);

    return $envelopes;
}

/**
 * Calculate high-level dashboard metrics for the user's current cycle.
 */
function get_dashboard_summary(mysqli $conn, int $userId, int $paydayDay = 1): array
{
    $cycle = get_budget_cycle($paydayDay);

    $stmt = mysqli_prepare(
        $conn,
        "SELECT
            COALESCE(SUM(CASE WHEN type = 'income' AND date BETWEEN ? AND ? THEN amount ELSE 0 END), 0) AS cycle_income,
            COALESCE(SUM(CASE WHEN type = 'expense' AND date BETWEEN ? AND ? THEN amount ELSE 0 END), 0) AS cycle_expense
         FROM transactions
         WHERE user_id = ?"
    );
    mysqli_stmt_bind_param($stmt, 'ssssi', $cycle['start'], $cycle['end'], $cycle['start'], $cycle['end'], $userId);
    mysqli_stmt_execute($stmt);
    $totals = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: ['cycle_income' => 0, 'cycle_expense' => 0];
    mysqli_stmt_close($stmt);

    $envelopes = get_user_envelopes($conn, $userId, $paydayDay);
    $totalEnvelopeBalance = 0.0;
    $totalSplitPct = 0.0;
    $totalAllocatedCycle = 0.0;
    $atRiskCount = 0;

    foreach ($envelopes as $env) {
        $totalEnvelopeBalance += $env['balance'];
        $totalSplitPct += $env['split_percent'];
        $totalAllocatedCycle += $env['cycle_allocated'];
        if ($env['status'] !== 'track') {
            $atRiskCount++;
        }
    }

    // All-time unallocated pool (income - allocated)
    $unallocStmt = mysqli_prepare(
        $conn,
        "SELECT
            (SELECT COALESCE(SUM(amount), 0) FROM transactions WHERE user_id = ? AND type = 'income') -
            (SELECT COALESCE(SUM(amount), 0) FROM envelope_allocations WHERE user_id = ?) AS unallocated"
    );
    mysqli_stmt_bind_param($unallocStmt, 'ii', $userId, $userId);
    mysqli_stmt_execute($unallocStmt);
    $unallocRow = mysqli_fetch_assoc(mysqli_stmt_get_result($unallocStmt));
    mysqli_stmt_close($unallocStmt);

    $income = (float) $totals['cycle_income'];
    $expense = (float) $totals['cycle_expense'];
    $net = $income - $expense;
    $savingsRate = $income > 0 ? round(($net / $income) * 100, 1) : 0.0;
    $dailyBurn = $cycle['days_elapsed'] > 0 ? $expense / $cycle['days_elapsed'] : 0.0;
    $safeDaily = $cycle['days_left'] > 0 && $totalEnvelopeBalance > 0
        ? $totalEnvelopeBalance / $cycle['days_left']
        : 0.0;

    return [
        'cycle' => $cycle,
        'cycle_income' => $income,
        'cycle_expense' => $expense,
        'cycle_net' => $net,
        'cycle_allocated' => $totalAllocatedCycle,
        'envelope_balance' => $totalEnvelopeBalance,
        'unallocated' => max(0, (float) ($unallocRow['unallocated'] ?? 0)),
        'savings_rate' => $savingsRate,
        'daily_burn' => $dailyBurn,
        'safe_daily' => $safeDaily,
        'total_split_pct' => round($totalSplitPct, 1),
        'at_risk_count' => $atRiskCount,
        'envelopes' => $envelopes,
    ];
}

/**
 * Advance a recurring bill's next due date by its frequency.
 */
function next_bill_due_date(string $currentDate, string $frequency): string
{
    $dt = new DateTime(sanitize_date($currentDate));
    switch ($frequency) {
        case 'weekly':
            $dt->modify('+7 days');
            break;
        case 'yearly':
            $dt->modify('+1 year');
            break;
        case 'monthly':
        default:
            $dt->modify('+1 month');
            break;
    }
    return $dt->format('Y-m-d');
}

/**
 * Render clean inline SVG icons (zero external font/CDN dependencies).
 */
function render_icon(string $name, int $size = 18): string
{
    $icons = [
        'home' => '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20h14V9.5"/>',
        'cart' => '<circle cx="9" cy="20" r="1.5"/><circle cx="17" cy="20" r="1.5"/><path d="M3 4h2l2.4 11h11l2-8H6.2"/>',
        'bolt' => '<path d="M13 2 4 14h7l-1 8 10-12h-7l0-8z"/>',
        'utensils' => '<path d="M6 3v7a2 2 0 0 0 4 0V3M8 10v11M16 3v18M16 3c2 2 3 5 3 8h-3"/>',
        'car' => '<path d="M5 16l1.5-6h11L19 16"/><rect x="3" y="13" width="18" height="6" rx="2"/><circle cx="7" cy="19" r="1.5"/><circle cx="17" cy="19" r="1.5"/>',
        'bag' => '<path d="M6 8h12l1 12H5L6 8z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/>',
        'shield' => '<path d="M12 3l8 3.5v5.5c0 4.5-3.2 8.2-8 9.5-4.8-1.3-8-5-8-9.5V6.5L12 3z"/>',
        'target' => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1.5"/>',
        'wallet' => '<rect x="3" y="6" width="18" height="13" rx="2"/><path d="M16 12h2"/><path d="M3 9h18"/>',
        'split' => '<path d="M12 3v6M12 9l-6 6v6M12 9l6 6v6"/><path d="M4 19l2 2 2-2M16 19l2 2 2-2"/>',
        'chart' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
        'list' => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.6 1.6 0 0 0 .3 1.8l.1.1-2 2-.1-.1a1.6 1.6 0 0 0-1.8-.3 1.6 1.6 0 0 0-1 1.5v.2h-2.8v-.2a1.6 1.6 0 0 0-1-1.5 1.6 1.6 0 0 0-1.8.3l-.1.1-2-2 .1-.1a1.6 1.6 0 0 0 .3-1.8 1.6 1.6 0 0 0-1.5-1H4v-2.8h.2a1.6 1.6 0 0 0 1.5-1 1.6 1.6 0 0 0-.3-1.8l-.1-.1 2-2 .1.1a1.6 1.6 0 0 0 1.8.3h.1a1.6 1.6 0 0 0 1-1.5V4h2.8v.2a1.6 1.6 0 0 0 1 1.5 1.6 1.6 0 0 0 1.8-.3l.1-.1 2 2-.1.1a1.6 1.6 0 0 0-.3 1.8v.1a1.6 1.6 0 0 0 1.5 1h.2v2.8h-.2a1.6 1.6 0 0 0-1.5 1z"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-6.5 8-6.5s8 2.5 8 6.5"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5M21 12H9"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'grid' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
        'moon' => '<path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/>',
        'menu' => '<path d="M3 6h18M3 12h18M3 18h18"/>',
        'check' => '<path d="M5 13l4 4L19 7"/>',
        'trash' => '<path d="M3 6h18M8 6V4h8v2M6 6l1 14h10l1-14"/>',
        'edit' => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
        'arrow_right' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'sparkle' => '<path d="M12 3l2.2 5.8L20 11l-5.8 2.2L12 19l-2.2-5.8L4 11l5.8-2.2L12 3z"/>',
    ];
    $path = $icons[$name] ?? $icons['wallet'];
    return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $path . '</svg>';
}

/**
 * Group label lookup for envelopes.
 */
function group_label(string $group): string
{
    $labels = [
        'needs' => 'Needs',
        'wants' => 'Wants',
        'savings' => 'Savings',
        'debt' => 'Debt',
    ];
    return $labels[$group] ?? ucfirst($group);
}

/**
 * Available envelope icon options.
 */
function envelope_icon_options(): array
{
    return [
        'home' => 'Home',
        'cart' => 'Groceries',
        'bolt' => 'Utilities',
        'utensils' => 'Dining',
        'car' => 'Transport',
        'bag' => 'Shopping',
        'shield' => 'Emergency',
        'target' => 'Goal',
        'wallet' => 'General',
        'calendar' => 'Bills',
    ];
}

/**
 * Available currency options.
 */
function currency_options(): array
{
    return [
        'USD' => 'USD ($) - US Dollar',
        'EUR' => 'EUR (€) - Euro',
        'GBP' => 'GBP (£) - British Pound',
        'LKR' => 'LKR (Rs) - Sri Lankan Rupee',
        'INR' => 'INR (₹) - Indian Rupee',
        'AUD' => 'AUD (A$) - Australian Dollar',
        'CAD' => 'CAD (C$) - Canadian Dollar',
        'JPY' => 'JPY (¥) - Japanese Yen',
    ];
}
