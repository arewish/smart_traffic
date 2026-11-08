<?php
// C:\laragon\www\smart_traffic\api\acknowledge_alert.php
session_start();
header('Content-Type: application/json');
require_once '../config/db.php';

// Enforce Role-Based Access Control (RBAC) - Admins only
if (!isset($_SESSION['user_id']) || ($_SESSION['role_name'] ?? $_SESSION['role'] ?? '') !== 'Administrator') {
    echo json_encode(['status' => 'ERROR', 'message' => 'Unauthorized access. Administrator privileges required.']);
    exit();
}

try {
    $userId = $_SESSION['user_id'];
    $username = $_SESSION['username'] ?? $_SESSION['full_name'] ?? 'Admin';

    // Log the acknowledgement event to event_logs for audit non-repudiation
    $stmt = $pdo->prepare("
        INSERT INTO event_logs (user_id, event_type, details, time_recorded) 
        VALUES (:user_id, 'ALERT_ACKNOWLEDGED', :details, NOW())
    ");
    
    $stmt->execute([
        'user_id' => $userId,
        'details' => "Security alert acknowledged and dismissed by Administrator: {$username}"
    ]);

    echo json_encode([
        'status' => 'SUCCESS',
        'message' => 'Security alert successfully acknowledged.'
    ]);
} catch (PDOException $e) {
    echo json_encode([
        'status' => 'ERROR',
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>