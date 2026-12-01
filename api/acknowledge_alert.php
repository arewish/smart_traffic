<?php
// api/acknowledge_alert.php
// Administrator-only: dismiss the red alert banner and record ALERT_ACKNOWLEDGED.
require_once __DIR__ . '/../config/security.php';
secure_session_start();

// RBAC: refused attempts are logged as [RBAC_VIOLATION] and answered with 401/403
if (!is_admin()) {
    deny_rbac($pdo, 'acknowledge_alert.php');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['status' => 'ERROR', 'message' => 'POST required.'], 405);
}
require_json_request();

try {
    $username = (string) ($_SESSION['username'] ?? 'Admin');

    // Audit entry for non-repudiation
    log_event($pdo, (int) $_SESSION['user_id'], 'ALERT_ACKNOWLEDGED',
        "Security alert acknowledged and dismissed by Administrator: {$username}");

    json_response(['status' => 'SUCCESS', 'message' => 'Security alert successfully acknowledged.']);

} catch (Throwable $e) {
    error_log('acknowledge_alert.php error: ' . $e->getMessage());
    json_response(['status' => 'ERROR', 'message' => 'Internal server error.'], 500);
}