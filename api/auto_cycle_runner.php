<?php
// C:\laragon\www\smart_traffic\api\auto_cycle_runner.php
// CLI only: this script is an endless loop. If a browser could start it, anyone could tie up the web server.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This script can only be run from the command line.');
}
require_once __DIR__ . '/../config/db.php';

// Prevent script timeout for CLI background execution
set_time_limit(0);
ignore_user_abort(true);

echo "Starting Autonomous Traffic Light Engine...\n";

while (true) {
    try {
        // 1. Check if Maintenance Mode is active
        $stmt = $pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'maintenance_mode'");
        $stmt->execute();
        $maintMode = $stmt->fetchColumn();

        // 2. Run Automatic State Machine when Maintenance Mode is OFF (0)
        if ($maintMode == '0') {
            runAutomaticCycle($pdo);
        }
    } catch (Exception $e) {
        echo "Error in cycle loop: " . $e->getMessage() . "\n";
    }

    // Sleep for 1 second per timing tick
    sleep(1);
}

function runAutomaticCycle($pdo) {
    // Retrieve timing state and configurable green durations from database
    $stmt = $pdo->query(
        "SELECT setting_key, setting_value FROM system_settings
          WHERE setting_key IN ('current_phase_index', 'last_phase_change', 'base_green_sec', 'extended_green_sec')"
    );
    $settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

    $currentIndex  = (int)($settings['current_phase_index'] ?? 0);
    $lastChange    = (int)($settings['last_phase_change'] ?? time());
    $baseGreen     = max(3, (int)($settings['base_green_sec'] ?? 5));
    $extendedGreen = max($baseGreen, (int)($settings['extended_green_sec'] ?? 10));
    $currentTime   = time();

    $roads = ['Road A', 'Road B', 'Road C'];
    $currentActiveRoad = $roads[$currentIndex];

    // Fetch camera density for active road
    $stmt = $pdo->prepare("SELECT congestion_level FROM traffic_status WHERE road_name = ?");
    $stmt->execute([$currentActiveRoad]);
    $density = $stmt->fetchColumn() ?: 'LOW';

    // Base Green duration + Dynamic extension for HIGH density
    $greenDuration = ($density === 'HIGH') ? $extendedGreen : $baseGreen;
    $yellowDuration = 2;
    $totalPhaseDuration = $greenDuration + $yellowDuration;

    $elapsed = $currentTime - $lastChange;

    // Advance to next road phase if duration expired
    if ($elapsed >= $totalPhaseDuration) {
        $nextIndex = ($currentIndex + 1) % count($roads);

        $upd1 = $pdo->prepare("UPDATE system_settings SET setting_value = ? WHERE setting_key = 'current_phase_index'");
        $upd1->execute([$nextIndex]);

        $upd2 = $pdo->prepare("UPDATE system_settings SET setting_value = ? WHERE setting_key = 'last_phase_change'");
        $upd2->execute([$currentTime]);

        $currentIndex = $nextIndex;
        $elapsed = 0;
    }

    // Update traffic signal states across all 3 roads
    foreach ($roads as $index => $roadName) {
        if ($index === $currentIndex) {
            $phase = ($elapsed >= $greenDuration) ? 'YELLOW' : 'GREEN';
        } else {
            $phase = 'RED';
        }

        $updStatus = $pdo->prepare("UPDATE traffic_status SET current_phase = ? WHERE road_name = ?");
        $updStatus->execute([$phase, $roadName]);
    }
}
?>