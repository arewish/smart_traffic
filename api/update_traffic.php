<?php
// C:\laragon\www\smart_traffic\api\update_traffic.php
header('Content-Type: application/json');
require_once '../config/db.php';

// 1. Security Check: Validate X-API-KEY Header
$headers = getallheaders();
$providedKey = $headers['X-API-KEY'] ?? $headers['x-api-key'] ?? $_SERVER['HTTP_X_API_KEY'] ?? null;

if ($providedKey !== API_SECRET_KEY) {
    // Log Cyberattack Scenario: Spoofing or Unauthorized API Tampering Attempt
    $logStmt = $pdo->prepare("INSERT INTO event_logs (user_id, event_type, details) VALUES (NULL, 'CRITICAL_SECURITY_ALERT', 'Unauthorized Traffic API Data Spoofing Attempt Blocked!')");
    $logStmt->execute();

    http_response_code(403);
    echo json_encode([
        "status" => "error", 
        "message" => "403 Forbidden: Invalid or missing X-API-KEY header!"
    ]);
    exit();
}

// 2. Process Traffic Updates from Authorized Machine (OpenCV / ESP32)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);

    $road_name = $input['road_name'] ?? null;
    $congestion_level = $input['congestion_level'] ?? null;
    $current_phase = $input['current_phase'] ?? null;

    if ($road_name) {
        try {
            if ($congestion_level && $current_phase) {
                $stmt = $pdo->prepare("UPDATE traffic_status SET congestion_level = ?, current_phase = ? WHERE road_name = ?");
                $stmt->execute([$congestion_level, $current_phase, $road_name]);
            } elseif ($congestion_level) {
                $stmt = $pdo->prepare("UPDATE traffic_status SET congestion_level = ? WHERE road_name = ?");
                $stmt->execute([$congestion_level, $road_name]);
            } elseif ($current_phase) {
                $stmt = $pdo->prepare("UPDATE traffic_status SET current_phase = ? WHERE road_name = ?");
                $stmt->execute([$current_phase, $road_name]);
            }

            echo json_encode([
                "status" => "success", 
                "message" => "Traffic status updated successfully for " . $road_name
            ]);
        } catch (PDOException $e) {
            echo json_encode(["status" => "error", "message" => $e->getMessage()]);
        }
    } else {
        echo json_encode(["status" => "error", "message" => "Missing road_name parameter"]);
    }
} else {
    echo json_encode(["status" => "error", "message" => "Invalid HTTP request method"]);
}
?>