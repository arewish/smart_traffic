<?php
// api/get_vision_config.php
// Camera (vision pipeline) endpoint ONLY. Requires X-API-KEY.
// Returns the saved ROI polygons and density thresholds.
// It deliberately does NOT write the ESP32 heartbeat, so the camera polling this
// can never make the dashboard think the ESP32 is online.
require_once __DIR__ . '/../config/security.php';

if (!api_key_valid($pdo)) {
    $reason = (request_api_key() === '') ? 'key missing' : 'key invalid';
    try {
        log_security_alert($pdo, null, 'API_UNAUTHORIZED',
            "Unauthorized vision-config request blocked ({$reason}) from IP " . client_ip());
    } catch (Throwable $e) {
        error_log('get_vision_config.php alert logging failed: ' . $e->getMessage());
    }
    json_response(['status' => 'error', 'message' => '403 Forbidden: Invalid or missing X-API-KEY header!'], 403);
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_response(['status' => 'error', 'message' => 'GET required.'], 405);
}

try {
    $stmt = $pdo->query(
        "SELECT setting_key, setting_value FROM system_settings
         WHERE setting_key IN ('roi_boxes', 'roi_low_threshold', 'roi_high_threshold')"
    );
    $settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

    // Only used if nothing has been saved yet (same 4-corner format the editor saves)
    $defaultRois = [
        'Road A' => [[40, 180], [190, 180], [190, 330], [40, 330]],
        'Road B' => [[245, 60], [395, 60], [395, 210], [245, 210]],
        'Road C' => [[450, 180], [600, 180], [600, 330], [450, 330]],
    ];
    $decodedRois = json_decode($settings['roi_boxes'] ?? '', true);

    json_response([
        'status'             => 'SUCCESS',
        'roi_boxes'          => is_array($decodedRois) ? $decodedRois : $defaultRois,
        'roi_low_threshold'  => (int) ($settings['roi_low_threshold'] ?? 2000),
        'roi_high_threshold' => (int) ($settings['roi_high_threshold'] ?? 8000),
    ]);

} catch (Throwable $e) {
    error_log('get_vision_config.php error: ' . $e->getMessage());
    json_response(['status' => 'error', 'message' => 'Internal server error.'], 500);
}