<?php
// api/get_signals.php
// ESP32 endpoint ONLY. Requires X-API-KEY and returns just what the lights need:
// road name + phase + maintenance flag. The ROI/vision settings now live in
// get_vision_config.php so this reply stays small and the heartbeat stays honest.
require_once __DIR__ . '/../config/security.php';

if (!api_key_valid($pdo)) {
    $reason = (request_api_key() === '') ? 'key missing' : 'key invalid';
    try {
        log_security_alert($pdo, null, 'API_UNAUTHORIZED',
            "Unauthorized signal-status request blocked ({$reason}) from IP " . client_ip());
    } catch (Throwable $e) {
        error_log('get_signals.php alert logging failed: ' . $e->getMessage());
    }
    json_response(['status' => 'error', 'message' => '403 Forbidden: Invalid or missing X-API-KEY header!'], 403);
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_response(['status' => 'error', 'message' => 'GET required.'], 405);
}

try {
    // Heartbeat: unix time of the last authenticated ESP32 poll
    $beat = $pdo->prepare(
        "INSERT INTO system_settings (setting_key, setting_value) VALUES ('esp32_last_seen', ?)
         ON DUPLICATE KEY UPDATE setting_value = ?"
    );
    $now = (string) time();
    $beat->execute([$now, $now]);

    $modeStmt = $pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'maintenance_mode'");
    $modeStmt->execute();
    $maintMode = (int) $modeStmt->fetchColumn();

    $trafficStmt = $pdo->query('SELECT road_name, current_phase FROM traffic_status ORDER BY road_name ASC');

    json_response([
        'status'           => 'SUCCESS',
        'maintenance_mode' => $maintMode,
        'traffic'          => $trafficStmt->fetchAll(PDO::FETCH_ASSOC),
    ]);

} catch (Throwable $e) {
    error_log('get_signals.php error: ' . $e->getMessage());
    json_response(['status' => 'error', 'message' => 'Internal server error.'], 500);
}