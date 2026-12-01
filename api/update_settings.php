<?php
// api/update_settings.php
// Administrator-only: Tune brute-force security policy and traffic green-phase durations.
require_once __DIR__ . '/../config/security.php';
secure_session_start();

if (!is_admin()) {
    deny_rbac($pdo, 'update_settings.php');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['status' => 'ERROR', 'message' => 'POST required.'], 405);
}
require_json_request();

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    json_response(['status' => 'ERROR', 'message' => 'Invalid JSON payload.'], 400);
}

$maxAttempts   = filter_var($input['lockout_max_attempts'] ?? null, FILTER_VALIDATE_INT);
$lockoutMins   = filter_var($input['lockout_minutes'] ?? null, FILTER_VALIDATE_INT);
$baseGreen     = filter_var($input['base_green_sec'] ?? null, FILTER_VALIDATE_INT);
$extendedGreen = filter_var($input['extended_green_sec'] ?? null, FILTER_VALIDATE_INT);

// Validate sensible bounds
if ($maxAttempts === false || $maxAttempts < 1 || $maxAttempts > 10) {
    json_response(['status' => 'ERROR', 'message' => 'Max login attempts must be between 1 and 10.'], 400);
}
if ($lockoutMins === false || $lockoutMins < 1 || $lockoutMins > 1440) {
    json_response(['status' => 'ERROR', 'message' => 'Lockout duration must be between 1 and 1440 minutes.'], 400);
}
if ($baseGreen === false || $baseGreen < 3 || $baseGreen > 60) {
    json_response(['status' => 'ERROR', 'message' => 'Base green duration must be between 3 and 60 seconds.'], 400);
}
if ($extendedGreen === false || $extendedGreen < $baseGreen || $extendedGreen > 120) {
    json_response(['status' => 'ERROR', 'message' => 'Extended green duration must be >= base green and <= 120 seconds.'], 400);
}

$userId   = (int) $_SESSION['user_id'];
$username = (string) ($_SESSION['username'] ?? 'admin');

try {
    $updates = [
        'lockout_max_attempts' => (string) $maxAttempts,
        'lockout_minutes'      => (string) $lockoutMins,
        'base_green_sec'       => (string) $baseGreen,
        'extended_green_sec'   => (string) $extendedGreen,
    ];

    $stmt = $pdo->prepare(
        "INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)"
    );

    foreach ($updates as $key => $val) {
        $stmt->execute([$key, $val]);
    }

    log_event(
        $pdo,
        $userId,
        'POLICY_UPDATED',
        "Admin {$username} updated policies: max_attempts={$maxAttempts}, lockout={$lockoutMins}m, base_green={$baseGreen}s, ext_green={$extendedGreen}s"
    );

    json_response(['status' => 'SUCCESS', 'message' => 'Security policy and traffic timings updated successfully.']);

} catch (Throwable $e) {
    error_log('update_settings.php error: ' . $e->getMessage());
    json_response(['status' => 'ERROR', 'message' => 'Internal server error.'], 500);
}