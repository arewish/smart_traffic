<?php
// api/get_status.php
require_once __DIR__ . '/../config/security.php';
secure_session_start();

if (!is_logged_in()) {
    json_response(['status' => 'ERROR', 'message' => 'Authentication required.'], 401);
}

try {
    // 1. Fetch System Settings (Mode, Lockout, Cycle State, Dynamic Policies)
    $stmt = $pdo->query(
        "SELECT setting_key, setting_value FROM system_settings
          WHERE setting_key IN (
              'maintenance_mode', 'manual_locked', 'current_phase_index', 'last_phase_change',
              'esp32_last_seen', 'lockout_max_attempts', 'lockout_minutes',
              'base_green_sec', 'extended_green_sec', 'api_secret_key',
              'roi_boxes', 'roi_low_threshold', 'roi_high_threshold'
          )"
    );
    $settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

    $maintMode     = (int) ($settings['maintenance_mode'] ?? 0);
    $manualLocked  = (int) ($settings['manual_locked'] ?? 0);
    $currentIndex  = (int) ($settings['current_phase_index'] ?? 0);
    $lastChange    = (int) ($settings['last_phase_change'] ?? time());
    $esp32LastSeen = (int) ($settings['esp32_last_seen'] ?? 0);
    $baseGreen     = max(3, (int) ($settings['base_green_sec'] ?? 5));
    $extendedGreen = max(3, (int) ($settings['extended_green_sec'] ?? 10));
    $currentTime   = time();

    $roads = ['Road A', 'Road B', 'Road C'];
    $currentActiveRoad = $roads[$currentIndex] ?? 'Road A';

    $densityStmt = $pdo->prepare('SELECT congestion_level FROM traffic_status WHERE road_name = ?');
    $densityStmt->execute([$currentActiveRoad]);
    $density = $densityStmt->fetchColumn() ?: 'LOW';

    $greenDuration      = ($density === 'HIGH') ? $extendedGreen : $baseGreen;
    $yellowDuration     = 2;
    $totalPhaseDuration = $greenDuration + $yellowDuration;

    $elapsed          = $currentTime - $lastChange;
    $remainingSeconds = max(0, $totalPhaseDuration - $elapsed);

    // 2. Fetch Active Traffic Signal States
    $trafficStmt = $pdo->query('SELECT road_name, current_phase, congestion_level FROM traffic_status ORDER BY road_name ASC');
    $trafficData = $trafficStmt->fetchAll(PDO::FETCH_ASSOC);

    // 3. Fetch Recent Security Audit Logs
    $logsStmt = $pdo->query(
        'SELECT el.time_recorded, el.event_type, el.details, u.username
           FROM event_logs el
           LEFT JOIN users u ON el.user_id = u.user_id
          ORDER BY el.log_id DESC LIMIT 25'
    );
    $logsData = $logsStmt->fetchAll(PDO::FETCH_ASSOC);

    // 3b. Threat banner state, worked out over the WHOLE log (not just the 25 rows above),
    //     so a flood of ordinary events can no longer push an alert out of view.
    $lastAlertId = (int) $pdo->query("SELECT COALESCE(MAX(log_id), 0) FROM event_logs WHERE event_type = 'CRITICAL_SECURITY_ALERT'")->fetchColumn();
    $lastAckId   = (int) $pdo->query("SELECT COALESCE(MAX(log_id), 0) FROM event_logs WHERE event_type = 'ALERT_ACKNOWLEDGED'")->fetchColumn();
    $threatActive = ($lastAlertId > $lastAckId);

    // 4. Locked Accounts Queue (Administrator-only)
    $lockedUsers = [];
    if (is_admin()) {
        $lockStmt = $pdo->query(
            "SELECT u.user_id, u.username, u.full_name, r.role_name,
                    u.failed_attempts, u.is_admin_locked,
                    GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), u.lockout_time)) AS lock_seconds
               FROM users u
               JOIN roles r ON u.role_id = r.role_id
              WHERE u.is_admin_locked = 1 OR u.failed_attempts > 0
              ORDER BY u.is_admin_locked DESC, u.username ASC"
        );
        $lockedUsers = $lockStmt->fetchAll(PDO::FETCH_ASSOC);
    }

    $policies = null;
    if (is_admin()) {
        // The full API key is never sent in routine polling; only a masked hint.
        // The real key is returned by reveal_api_key.php when the Administrator asks for it.
        $fullKey = (string) ($settings['api_secret_key'] ?? '');
        $keyHint = ($fullKey !== '') ? (substr($fullKey, 0, 7) . '********' . substr($fullKey, -4)) : '';

        $policies = [
            'lockout_max_attempts' => (int) ($settings['lockout_max_attempts'] ?? 3),
            'lockout_minutes'      => (int) ($settings['lockout_minutes'] ?? 5),
            'base_green_sec'       => $baseGreen,
            'extended_green_sec'   => $extendedGreen,
            'api_key_hint'         => $keyHint,
            'roi_boxes'          => json_decode($settings['roi_boxes'] ?? '{"Road A":[40,180,150,150],"Road B":[245,60,150,150],"Road C":[450,180,150,150]}', true),
            'roi_low_threshold'  => (int) ($settings['roi_low_threshold'] ?? 2000),
            'roi_high_threshold' => (int) ($settings['roi_high_threshold'] ?? 8000),
        ];
    }

    json_response([
        'status'            => 'SUCCESS',
        'maintenance_mode'  => $maintMode,
        'manual_locked'     => $manualLocked,
        'esp32_online'      => ($esp32LastSeen > 0 && ($currentTime - $esp32LastSeen) <= 10),
        'active_road'       => $currentActiveRoad,
        'remaining_seconds' => $remainingSeconds,
        'traffic'           => $trafficData,
        'logs'              => $logsData,
        'threat_active'     => $threatActive,
        'policies'          => $policies,
        'locked_users'      => $lockedUsers,
    ]);

} catch (Throwable $e) {
    error_log('get_status.php error: ' . $e->getMessage());
    json_response(['status' => 'ERROR', 'message' => 'Internal server error.'], 500);
}