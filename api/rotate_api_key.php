<?php
// api/rotate_api_key.php
// Administrator-only: Generate and activate a new M2M X-API-KEY in system_settings.
require_once __DIR__ . '/../config/security.php';
secure_session_start();

if (!is_admin()) {
    deny_rbac($pdo, 'rotate_api_key.php');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['status' => 'ERROR', 'message' => 'POST required.'], 405);
}
require_json_request();

$userId   = (int) $_SESSION['user_id'];
$username = (string) ($_SESSION['username'] ?? 'admin');

try {
    // Generate a cryptographically secure random key (e.g., ST_KEY_a8f92c...)
    $newKey = 'ST_KEY_' . bin2hex(random_bytes(16));

    $stmt = $pdo->prepare(
        "INSERT INTO system_settings (setting_key, setting_value) VALUES ('api_secret_key', ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)"
    );
    $stmt->execute([$newKey]);

    log_event(
        $pdo,
        $userId,
        'API_KEY_ROTATED',
        "Admin {$username} rotated the M2M X-API-KEY secret. Previous edge keys revoked."
    );

    json_response([
        'status'  => 'SUCCESS',
        'message' => 'New M2M API key generated and activated immediately.',
        'api_key' => $newKey,
    ]);

} catch (Throwable $e) {
    error_log('rotate_api_key.php error: ' . $e->getMessage());
    json_response(['status' => 'ERROR', 'message' => 'Internal server error.'], 500);
}