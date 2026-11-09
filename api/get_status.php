<?php
// api/get_status.php
header('Content-Type: application/json');
require_once '../config/db.php';

try {
    // 1. Fetch Maintenance Mode Status
    $stmt = $pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'maintenance_mode'");
    $stmt->execute();
    $maintMode = $stmt->fetchColumn() ?: '0';

    // 2. Fetch Timing & State Machine Information
    $stmt = $pdo->query("SELECT setting_key, setting_value FROM system_settings WHERE setting_key IN ('current_phase_index', 'last_phase_change')");
    $settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

    $currentIndex = (int)($settings['current_phase_index'] ?? 0);
    $lastChange = (int)($settings['last_phase_change'] ?? time());
    $currentTime = time();

    $roads = ['Road A', 'Road B', 'Road C'];
    $currentActiveRoad = $roads[$currentIndex] ?? 'Road A';

    // Get density of active road to calculate phase duration
    $densityStmt = $pdo->prepare("SELECT congestion_level FROM traffic_status WHERE road_name = ?");
    $densityStmt->execute([$currentActiveRoad]);
    $density = $densityStmt->fetchColumn() ?: 'LOW';

    $greenDuration = ($density === 'HIGH') ? 10 : 5;
    $yellowDuration = 2;
    $totalPhaseDuration = $greenDuration + $yellowDuration;

    $elapsed = $currentTime - $lastChange;
    $remainingSeconds = max(0, $totalPhaseDuration - $elapsed);

    // 3. Fetch Active Traffic Signal States
    $trafficStmt = $pdo->query("SELECT road_name, current_phase, congestion_level FROM traffic_status ORDER BY road_name ASC");
    $trafficData = $trafficStmt->fetchAll(PDO::FETCH_ASSOC);

    // 4. Fetch Recent Security Audit Logs (Includes details and full timestamp)
    $logsStmt = $pdo->query("SELECT el.time_recorded, el.event_type, el.details, u.username 
                            FROM event_logs el 
                            LEFT JOIN users u ON el.user_id = u.user_id 
                            ORDER BY el.log_id DESC LIMIT 10");
    $logsData = $logsStmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        "status" => "SUCCESS",
        "maintenance_mode" => (int)$maintMode,
        "active_road" => $currentActiveRoad,
        "remaining_seconds" => $remainingSeconds,
        "traffic" => $trafficData,
        "logs" => $logsData
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(["status" => "ERROR", "message" => $e->getMessage()]);
}
?>