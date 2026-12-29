<?php
/**
 * PocketSplit - Authentication, Session & CSRF Helpers
 */

if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => $isHttps,
    ]);
    session_start();
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';

/**
 * Check whether a user session is active.
 */
function is_logged_in(): bool
{
    return !empty($_SESSION['user_id']) && is_numeric($_SESSION['user_id']);
}

/**
 * Fetch the currently authenticated user row from the database.
 */
function current_user(mysqli $conn, bool $refresh = false): ?array
{
    static $cached = null;
    if (!is_logged_in()) {
        return null;
    }
    if ($cached !== null && !$refresh) {
        return $cached;
    }

    $uid = (int) $_SESSION['user_id'];
    $stmt = mysqli_prepare(
        $conn,
        'SELECT id, name, email, currency, theme, notifications, payday_day, monthly_income_goal, created_at
         FROM users WHERE id = ? LIMIT 1'
    );
    if (!$stmt) {
        return null;
    }
    mysqli_stmt_bind_param($stmt, 'i', $uid);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $user = $res ? mysqli_fetch_assoc($res) : null;
    mysqli_stmt_close($stmt);

    if (!$user) {
        // Session references a deleted user
        logout_user();
        return null;
    }

    $cached = $user;
    return $cached;
}

/**
 * Require authentication on protected pages.
 */
function require_auth(mysqli $conn): array
{
    $user = current_user($conn);
    if (!$user) {
        set_flash('warning', 'Please sign in to access your budget workspace.');
        redirect('login.php');
    }
    return $user;
}

/**
 * Log a user in safely with session ID regeneration.
 */
function login_user(int $userId): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
}

/**
 * Log out and destroy session completely.
 */
function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
}

/**
 * Generate or return the session CSRF token.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Output a hidden CSRF form input.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Verify a submitted CSRF token.
 */
function verify_csrf(?string $token): bool
{
    return !empty($token) && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Store a flash notification for the next request.
 */
function set_flash(string $type, string $message): void
{
    if (!isset($_SESSION['flashes'])) {
        $_SESSION['flashes'] = [];
    }
    $_SESSION['flashes'][] = ['type' => $type, 'message' => $message];
}

/**
 * Retrieve and clear all queued flash notifications.
 */
function get_flashes(): array
{
    $flashes = $_SESSION['flashes'] ?? [];
    unset($_SESSION['flashes']);
    return $flashes;
}
