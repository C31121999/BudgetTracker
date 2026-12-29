<?php
/**
 * PocketSplit - Authenticated Layout Header
 * Expects $user (from require_auth($conn)) and optional $pageTitle, $activeNav.
 */
$pageTitle = $pageTitle ?? 'Dashboard';
$activeNav = $activeNav ?? basename($_SERVER['PHP_SELF'], '.php');
$userTheme = ($user['theme'] ?? 'light') === 'dark' ? 'dark' : 'light';
$currencySym = currency_symbol($user['currency'] ?? 'USD');
$flashes = get_flashes();

$navItems = [
    ['slug' => 'dashboard',       'href' => 'dashboard.php',       'label' => 'Overview',        'icon' => 'grid'],
    ['slug' => 'envelopes',       'href' => 'envelopes.php',       'label' => 'Envelopes',       'icon' => 'wallet'],
    ['slug' => 'add_transaction', 'href' => 'add_transaction.php', 'label' => 'Paycheck & Add',  'icon' => 'split'],
    ['slug' => 'transactions',    'href' => 'transactions.php',    'label' => 'Transactions',    'icon' => 'list'],
    ['slug' => 'goals',           'href' => 'goals.php',           'label' => 'Savings Goals',   'icon' => 'target'],
    ['slug' => 'bills',           'href' => 'bills.php',           'label' => 'Upcoming Bills',  'icon' => 'calendar'],
    ['slug' => 'reports',         'href' => 'reports.php',         'label' => 'Reports',         'icon' => 'chart'],
];

$accountItems = [
    ['slug' => 'profile',  'href' => 'profile.php',  'label' => 'Profile',  'icon' => 'user'],
    ['slug' => 'settings', 'href' => 'settings.php', 'label' => 'Settings', 'icon' => 'settings'],
];
?>
<!DOCTYPE html>
<html lang="en" data-theme="<?php echo e($userTheme); ?>" data-currency="<?php echo e($currencySym); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo e($pageTitle); ?> · <?php echo e(APP_NAME); ?></title>
    <link rel="stylesheet" href="style.css">
    <script src="script.js" defer></script>
</head>
<body class="app-body">
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <div class="app-shell">
        <aside class="sidebar" id="appSidebar">
            <div class="sidebar-top">
                <a href="dashboard.php" class="brand-lockup dark">
                    <span class="brand-mark"><?php echo render_icon('split', 20); ?></span>
                    <span class="brand-text">
                        <strong><?php echo e(APP_NAME); ?></strong>
                        <small>Envelope Budget</small>
                    </span>
                </a>
            </div>

            <nav class="sidebar-nav" aria-label="Primary navigation">
                <div class="nav-label">Workspace</div>
                <?php foreach ($navItems as $item): ?>
                    <a href="<?php echo e($item['href']); ?>" class="nav-link <?php echo $activeNav === $item['slug'] ? 'active' : ''; ?>">
                        <?php echo render_icon($item['icon'], 18); ?>
                        <span><?php echo e($item['label']); ?></span>
                    </a>
                <?php endforeach; ?>

                <div class="nav-label" style="margin-top:20px;">Account</div>
                <?php foreach ($accountItems as $item): ?>
                    <a href="<?php echo e($item['href']); ?>" class="nav-link <?php echo $activeNav === $item['slug'] ? 'active' : ''; ?>">
                        <?php echo render_icon($item['icon'], 18); ?>
                        <span><?php echo e($item['label']); ?></span>
                    </a>
                <?php endforeach; ?>
            </nav>

            <div class="sidebar-footer">
                <div class="user-chip">
                    <div class="user-avatar"><?php echo e(strtoupper(substr($user['name'] ?? 'U', 0, 1))); ?></div>
                    <div class="user-meta">
                        <strong class="truncate"><?php echo e($user['name'] ?? 'User'); ?></strong>
                        <small class="truncate"><?php echo e($user['email'] ?? ''); ?></small>
                    </div>
                </div>
                <a href="logout.php" class="nav-link nav-logout" title="Sign out">
                    <?php echo render_icon('logout', 18); ?>
                    <span>Sign out</span>
                </a>
            </div>
        </aside>

        <div class="app-main">
            <header class="topbar">
                <div class="topbar-left">
                    <button type="button" class="icon-btn mobile-menu-btn" id="menuToggle" aria-label="Toggle menu">
                        <?php echo render_icon('menu', 20); ?>
                    </button>
                    <div>
                        <h1 class="page-title"><?php echo e($pageTitle); ?></h1>
                        <?php if (!empty($pageSubtitle)): ?>
                            <p class="page-subtitle"><?php echo e($pageSubtitle); ?></p>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="topbar-actions">
                    <?php
                    $currentReq = basename($_SERVER['PHP_SELF'] ?? 'dashboard.php');
                    if (!empty($_SERVER['QUERY_STRING'])) {
                        $currentReq .= '?' . $_SERVER['QUERY_STRING'];
                    }
                    ?>
                    <form method="POST" action="update_currency.php" class="currency-switcher-form" title="Change display currency">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="return_to" value="<?php echo e($currentReq); ?>">
                        <select name="currency" class="currency-select" aria-label="Change currency" onchange="this.form.submit()">
                            <?php foreach (currency_options() as $code => $label): ?>
                                <option value="<?php echo e($code); ?>" <?php echo strtoupper($user['currency'] ?? 'USD') === $code ? 'selected' : ''; ?>>
                                    <?php echo e($code . ' (' . trim(currency_symbol($code)) . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                    <button type="button" class="icon-btn" id="themeToggle" title="Toggle light/dark theme" aria-label="Toggle theme">
                        <span class="theme-icon-sun"><?php echo render_icon('sun', 18); ?></span>
                        <span class="theme-icon-moon"><?php echo render_icon('moon', 18); ?></span>
                    </button>
                    <a href="add_transaction.php?mode=income" class="btn btn-secondary btn-sm hide-sm">
                        <?php echo render_icon('split', 16); ?> Split Paycheck
                    </a>
                    <a href="add_transaction.php?mode=expense" class="btn btn-primary btn-sm">
                        <?php echo render_icon('plus', 16); ?> Add Expense
                    </a>
                </div>
            </header>

            <main class="content">
                <?php if (!empty($flashes)): ?>
                    <div class="flash-stack">
                        <?php foreach ($flashes as $flash): ?>
                            <div class="alert alert-<?php echo e($flash['type']); ?> flash-item" role="status">
                                <span><?php echo e($flash['message']); ?></span>
                                <button type="button" class="alert-close" aria-label="Dismiss">&times;</button>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
