<?php
/**
 * PocketSplit - Quick Currency Switcher Endpoint
 */
require_once __DIR__ . '/auth.php';
$user = require_auth($conn);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('dashboard.php');
}

if (!verify_csrf($_POST['csrf_token'] ?? null)) {
    set_flash('danger', 'Invalid session token. Please try again.');
    redirect('dashboard.php');
}

$options = currency_options();
$newCurrency = strtoupper(trim((string) ($_POST['currency'] ?? '')));

if (!array_key_exists($newCurrency, $options)) {
    set_flash('danger', 'Selected currency is not supported.');
} else {
    $userId = (int) $user['id'];
    $stmt = mysqli_prepare($conn, 'UPDATE users SET currency = ? WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'si', $newCurrency, $userId);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    set_flash('success', 'Currency updated to ' . $newCurrency . ' (' . trim(currency_symbol($newCurrency)) . ').');
}

// Redirect safely back to a local page
$returnTo = trim((string) ($_POST['return_to'] ?? ''));
if ($returnTo !== '' && preg_match('/^[a-zA-Z0-9_]+\.php(\?.*)?$/', $returnTo)) {
    redirect($returnTo);
}

redirect('dashboard.php');
