<?php
// api/update_traffic.php
// Machine-to-machine endpoint for the OpenCV pipeline. Requires the X-API-KEY header.
require_once __DIR__ . '/../config/security.php';

// 1. Authenticate the machine. A bad or missing key is blocked AND recorded as an attack.
if (!api_key_valid($pdo)) {
    $reason = (request_api_key() === '') ? 'key missing' : 'key invalid';
    try {
        // Same alert from the same IP is written at most once a minute (no log flooding).
        // The key the caller supplied is never written to the log.
        log_security_alert($pdo, null, 'API_SPOOFING',
            "Unauthorized Traffic API Data Spoofing Attempt Blocked ({$reason}) from IP " . client_ip());
    } catch (Throwable $e) {
        error_log('update_traffic.php alert logging failed: ' . $e->getMessage());
    }
    json_response(['status' => 'error', 'message' => '403 Forbidden: Invalid or missing X-API-KEY header!'], 403);
}

// 2. Only POST is accepted
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['status' => 'error', 'message' => 'Invalid HTTP request method'], 405);
}

// 3. Validate the payload against fixed lists (no free-form values reach the database)
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    json_response(['status' => 'error', 'message' => 'Request body must be a JSON object'], 400);
}

$roads  = ['Road A', 'Road B', 'Road C'];
$levels = ['LOW', 'MEDIUM', 'HIGH'];
$phases = ['RED', 'YELLOW', 'GREEN'];

$road  = $input['road_name'] ?? null;
$level = $input['congestion_level'] ?? null;
$phase = $input['current_phase'] ?? null;

if (!is_string($road) || !in_array($road, $roads, true)) {
    json_response(['status' => 'error', 'message' => 'Missing or invalid road_name parameter'], 400);
}
if ($level !== null && (!is_string($level) || !in_array($level, $levels, true))) {
    json_response(['status' => 'error', 'message' => 'Invalid congestion_level (use LOW, MEDIUM or HIGH)'], 400);
}
if ($phase !== null && (!is_string($phase) || !in_array($phase, $phases, true))) {
    json_response(['status' => 'error', 'message' => 'Invalid current_phase (use RED, YELLOW or GREEN)'], 400);
}
if ($level === null && $phase === null) {
    json_response(['status' => 'error', 'message' => 'Nothing to update: send congestion_level and/or current_phase'], 400);
}

// 4. Update only the fields that were sent
try {
    $stmt = $pdo->prepare(
        'UPDATE traffic_status
            SET congestion_level = COALESCE(?, congestion_level),
                current_phase    = COALESCE(?, current_phase)
          WHERE road_name = ?'
    );
    $stmt->execute([$level, $phase, $road]);

    json_response(['status' => 'success', 'message' => 'Traffic status updated successfully for ' . $road]);

} catch (Throwable $e) {
    error_log('update_traffic.php error: ' . $e->getMessage());
    json_response(['status' => 'error', 'message' => 'Internal server error'], 500);
}