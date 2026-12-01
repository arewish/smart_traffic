<?php
// api/maintenance_control.php
// Operator-only: Automatic/Manual mode switch and manual signal override (Administrators govern, they do not drive the lights).
require_once __DIR__ . '/../config/security.php';
secure_session_start();

const ROADS   = ['Road A', 'Road B', 'Road C'];
const PHASES  = ['RED', 'YELLOW', 'GREEN'];
const ACTIONS = ['ENABLE_MANUAL', 'DISABLE_MANUAL', 'SET_PHASE'];

// Safety interlock: refuse GREEN/YELLOW on one road while another road is GREEN/YELLOW.
// Set to false if you want the old behaviour (any phase on any road at any time).
const ENFORCE_CONFLICT_INTERLOCK = true;

// Read the request body first (no side effects) so a refused attempt can name the action it tried
$input  = json_decode(file_get_contents('php://input'), true);
$input  = is_array($input) ? $input : [];
$action = (isset($input['action']) && is_string($input['action'])) ? $input['action'] : '';
$label  = in_array($action, ACTIONS, true) ? $action : 'unknown action';

if (!can_operate_signals($pdo)) {
    // A genuine Operator blocked only by the Emergency Lockout is not an attack:
    // refuse with 403 and write a quiet audit row instead of a [RBAC_VIOLATION] alert.
    if (is_operator()) {
        $opId = (int) $_SESSION['user_id'];
        $recent = $pdo->prepare(
            "SELECT COUNT(*) FROM event_logs
              WHERE user_id = ? AND event_type = 'OVERRIDE_BLOCKED'
                AND time_recorded >= NOW() - INTERVAL 60 SECOND"
        );
        $recent->execute([$opId]);
        if ((int) $recent->fetchColumn() === 0) {
            log_event($pdo, $opId, 'OVERRIDE_BLOCKED',
                'Operator ' . ($_SESSION['username'] ?? 'unknown') . " tried {$label} while Emergency System Lockout is engaged.");
        }
        json_response(['status' => 'ERROR', 'message' => 'Emergency System Lockout is engaged. Manual controls are disabled.'], 403);
    }
    deny_operator_control($pdo, "maintenance_control.php ({$label})");
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['status' => 'ERROR', 'message' => 'POST required.'], 405);
}
require_json_request();

$userId   = (int) $_SESSION['user_id'];
$username = (string) ($_SESSION['username'] ?? 'unknown');

try {
    $modeStmt = $pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'maintenance_mode'");
    $modeStmt->execute();
    $manualActive = ((string) $modeStmt->fetchColumn() === '1');

    if ($action === 'ENABLE_MANUAL') {
        if (!$manualActive) {
            $pdo->prepare("UPDATE system_settings SET setting_value = '1' WHERE setting_key = 'maintenance_mode'")->execute();
            log_event($pdo, $userId, 'MODE_MANUAL', "Manual maintenance control activated by {$username}");
        }
        json_response(['status' => 'SUCCESS', 'message' => 'Manual override active.']);
    }

    if ($action === 'DISABLE_MANUAL') {
        if ($manualActive) {
            $pdo->prepare("UPDATE system_settings SET setting_value = '0' WHERE setting_key = 'maintenance_mode'")->execute();
            // Restart the timer so the cycle resumes cleanly instead of jumping straight to the next road
            $pdo->prepare("UPDATE system_settings SET setting_value = ? WHERE setting_key = 'last_phase_change'")
                ->execute([(string) time()]);
            log_event($pdo, $userId, 'MODE_AUTOMATIC', "Automated control resumed by {$username}");
        }
        json_response(['status' => 'SUCCESS', 'message' => 'Automatic cycling resumed.']);
    }

    if ($action === 'SET_PHASE') {
        $road  = $input['road_name'] ?? '';
        $phase = $input['current_phase'] ?? '';

        if (!is_string($road) || !in_array($road, ROADS, true) || !is_string($phase) || !in_array($phase, PHASES, true)) {
            json_response(['status' => 'ERROR', 'message' => 'Invalid road_name or current_phase.'], 400);
        }
        if (!$manualActive) {
            json_response(['status' => 'ERROR', 'message' => 'Switch to Manual mode before overriding signals.'], 409);
        }

        if (ENFORCE_CONFLICT_INTERLOCK && $phase !== 'RED') {
            $conflictStmt = $pdo->prepare(
                "SELECT road_name, current_phase FROM traffic_status
                  WHERE road_name <> ? AND current_phase IN ('GREEN', 'YELLOW') LIMIT 1"
            );
            $conflictStmt->execute([$road]);
            $conflict = $conflictStmt->fetch();

            if ($conflict) {
                log_event($pdo, $userId, 'SIGNAL_OVERRIDE',
                    "[REJECTED] {$road} to {$phase} blocked: {$conflict['road_name']} is {$conflict['current_phase']}");
                json_response([
                    'status'  => 'ERROR',
                    'message' => "Conflict blocked: {$conflict['road_name']} is currently {$conflict['current_phase']}. Set it to RED first.",
                ], 409);
            }
        }

        $pdo->prepare('UPDATE traffic_status SET current_phase = ? WHERE road_name = ?')->execute([$phase, $road]);
        log_event($pdo, $userId, 'SIGNAL_OVERRIDE', "Manual override applied: {$road} set to {$phase}");

        json_response(['status' => 'SUCCESS', 'message' => "{$road} manually set to {$phase}"]);
    }

    json_response(['status' => 'ERROR', 'message' => 'Invalid action specified.'], 400);

} catch (Throwable $e) {
    error_log('maintenance_control.php error: ' . $e->getMessage());
    json_response(['status' => 'ERROR', 'message' => 'Internal server error.'], 500);
}