<?php
header('Content-Type: application/json');
session_start();
require_once '../config/db.php';

// Normalize role detection across session keys
$userRole = $_SESSION['role_name'] ?? $_SESSION['role'] ?? '';

// RBAC Check: Ensure user is authenticated and possesses Administrator privilege
if (!isset($_SESSION['user_id']) || $userRole !== 'Administrator') {
    http_response_code(403);
    echo json_encode(["status" => "ERROR", "message" => "Unauthorized access."]);
    exit();
}

$input = json_decode(file_get_contents('php://input'), true);
$action = $input['action'] ?? '';

try {
    if ($action === 'ENABLE_MANUAL') {
        // Activate Manual Mode in system settings
        $stmt = $pdo->prepare("UPDATE system_settings SET setting_value = '1' WHERE setting_key = 'maintenance_mode'");
        $stmt->execute();

        // 1. Log Manual Maintenance Mode Activation
        $log = $pdo->prepare("INSERT INTO event_logs (user_id, event_type, details) VALUES (?, 'WARNING', 'Manual Maintenance Control Activated')");
        $log->execute([$_SESSION['user_id']]);

        echo json_encode(["status" => "SUCCESS", "message" => "Manual override active."]);
    } 
    elseif ($action === 'DISABLE_MANUAL') {
        // Deactivate Manual Mode / Resume Automatic Cycling
        $stmt = $pdo->prepare("UPDATE system_settings SET setting_value = '0' WHERE setting_key = 'maintenance_mode'");
        $stmt->execute();

        // 2. Log Automated Control Resumed
        $log = $pdo->prepare("INSERT INTO event_logs (user_id, event_type, details) VALUES (?, 'INFO', 'Automated Control Resumed')");
        $log->execute([$_SESSION['user_id']]);

        echo json_encode(["status" => "SUCCESS", "message" => "Automatic cycling resumed."]);
    }
    elseif ($action === 'SET_PHASE') {
        // Apply manual signal override to a specific junction road
        $road = $input['road_name'] ?? '';
        $phase = $input['current_phase'] ?? '';

        if (!empty($road) && !empty($phase)) {
            $stmt = $pdo->prepare("UPDATE traffic_status SET current_phase = ? WHERE road_name = ?");
            $stmt->execute([$phase, $road]);

            // 3. Log Specific Manual Override Command
            $logDetails = "Manual override applied: " . $road . " set to " . $phase;
            $log = $pdo->prepare("INSERT INTO event_logs (user_id, event_type, details) VALUES (?, 'Manual Override', ?)");
            $log->execute([$_SESSION['user_id'], $logDetails]);

            echo json_encode(["status" => "SUCCESS", "message" => "$road manually set to $phase"]);
        } else {
            echo json_encode(["status" => "ERROR", "message" => "Missing road_name or current_phase parameters."]);
        }
    } else {
        echo json_encode(["status" => "ERROR", "message" => "Invalid action specified."]);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(["status" => "ERROR", "message" => $e->getMessage()]);
}
?>