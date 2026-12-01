<?php
// api/emergency_lockout.php
// Administrator-only: Master fail-safe switch to lock/unlock manual signal controls system-wide.
require_once __DIR__ . '/../config/security.php';
secure_session_start();

if (!is_admin()) {
    deny_rbac($pdo, 'emergency_lockout.php');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['status' => 'ERROR', 'message' => 'POST required.'], 405);
}
require_json_request();

$input  = json_decode(file_get_contents('php://input'), true);
$engage = !empty($input['lock']);

$adminId   = (int) $_SESSION['user_id'];
$adminName = (string) ($_SESSION['username'] ?? 'admin');

try {
    if ($engage) {
        // 1. Engage master manual lockout
        $pdo->prepare(
            "INSERT INTO system_settings (setting_key, setting_value) VALUES ('manual_locked', '1')
             ON DUPLICATE KEY UPDATE setting_value = '1'"
        )->execute();

        // 2. Force junction back into safe Automatic Mode immediately
        $pdo->prepare("UPDATE system_settings SET setting_value = '0' WHERE setting_key = 'maintenance_mode'")->execute();
        $pdo->prepare("UPDATE system_settings SET setting_value = ? WHERE setting_key = 'last_phase_change'")
            ->execute([(string) time()]);

                // A deliberate Administrator action, not an attack: logged as its own event, no attack banner.
        log_event(
            $pdo,
            $adminId,
            'EMERGENCY_LOCKOUT',
            "Administrator {$adminName} engaged Emergency System Lockout. Manual controls revoked and Automatic Mode forced."
        );

        json_response([
            'status'  => 'SUCCESS',
            'message' => 'Emergency System Lockout ENGAGED. Junction forced to Automatic Mode.',
        ]);
    } else {
        $pdo->prepare(
            "INSERT INTO system_settings (setting_key, setting_value) VALUES ('manual_locked', '0')
             ON DUPLICATE KEY UPDATE setting_value = '0'"
        )->execute();

        log_event(
            $pdo,
            $adminId,
            'LOCKOUT_RELEASED',
            "Administrator {$adminName} released Emergency System Lockout. Operator manual controls restored."
        );

        json_response([
            'status'  => 'SUCCESS',
            'message' => 'Emergency System Lockout RELEASED. Operator controls restored.',
        ]);
    }

} catch (Throwable $e) {
    error_log('emergency_lockout.php error: ' . $e->getMessage());
    json_response(['status' => 'ERROR', 'message' => 'Internal server error.'], 500);
}