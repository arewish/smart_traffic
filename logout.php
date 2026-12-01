<?php
// logout.php
require_once __DIR__ . '/config/security.php';
secure_session_start();

if (is_logged_in()) {
    try {
        log_event($pdo, (int) $_SESSION['user_id'], 'LOGOUT',
            'User ' . ($_SESSION['username'] ?? 'unknown') . ' logged out');
    } catch (Throwable $e) {
        error_log('logout.php logging failed: ' . $e->getMessage());
    }
}

// Clear session data, expire the cookie, destroy the session
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}
session_destroy();

header('Location: login.php');
exit();