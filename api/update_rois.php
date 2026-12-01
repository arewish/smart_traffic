<?php
// api/update_rois.php
// Administrator-only: Save 4-corner polygon ROI coordinates and pixel thresholds.
require_once __DIR__ . '/../config/security.php';
secure_session_start();

if (!is_admin()) {
    deny_rbac($pdo, 'update_rois.php');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['status' => 'ERROR', 'message' => 'POST required.'], 405);
}
require_json_request();

$input  = json_decode(file_get_contents('php://input'), true);
$rois   = $input['rois'] ?? null;
$lowTh  = filter_var($input['low_threshold'] ?? 2000, FILTER_VALIDATE_INT, ['options' => ['min_range' => 100, 'max_range' => 100000]]);
$highTh = filter_var($input['high_threshold'] ?? 8000, FILTER_VALIDATE_INT, ['options' => ['min_range' => 500, 'max_range' => 200000]]);

$allowedRoads = ['Road A', 'Road B', 'Road C'];
if (!is_array($rois) || $lowTh === false || $highTh === false || $highTh <= $lowTh) {
    json_response(['status' => 'ERROR', 'message' => 'Invalid ROI polygon coordinates or pixel thresholds.'], 400);
}

$cleanRois = [];
foreach ($allowedRoads as $road) {
    if (!isset($rois[$road]) || !is_array($rois[$road]) || count($rois[$road]) !== 4) {
        json_response(['status' => 'ERROR', 'message' => "Expected 4 corner points for {$road}."], 400);
    }
    $pts = [];
    foreach ($rois[$road] as $pt) {
        if (!is_array($pt) || count($pt) !== 2) {
            json_response(['status' => 'ERROR', 'message' => "Invalid [x, y] point in {$road}."], 400);
        }
        $px = max(0, min(640, (int) $pt[0]));
        $py = max(0, min(480, (int) $pt[1]));
        $pts[] = [$px, $py];
    }
    // Reject collapsed or sliver-thin boxes (shoelace area + thickness estimate)
    $area = 0;
    $perimeter = 0;
    for ($i = 0; $i < 4; $i++) {
        $j = ($i + 1) % 4;
        $area += $pts[$i][0] * $pts[$j][1] - $pts[$j][0] * $pts[$i][1];
        $perimeter += hypot($pts[$j][0] - $pts[$i][0], $pts[$j][1] - $pts[$i][1]);
    }
    $area = abs($area) / 2;
    $thickness = $perimeter > 0 ? (2 * $area / $perimeter) : 0;   // roughly the shape's width
    if ($area < 400 || $thickness < 15) {
        json_response(['status' => 'ERROR', 'message' => "The {$road} box is too small, collapsed or too thin. Draw a larger area."], 400);
    }
    $cleanRois[$road] = $pts;
}

$adminId   = (int) $_SESSION['user_id'];
$adminName = (string) ($_SESSION['username'] ?? 'admin');

try {
    $upsert = $pdo->prepare(
        "INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)"
    );
    $upsert->execute(['roi_boxes', json_encode($cleanRois)]);
    $upsert->execute(['roi_low_threshold', (string) $lowTh]);
    $upsert->execute(['roi_high_threshold', (string) $highTh]);

    log_event(
        $pdo,
        $adminId,
        'ROI_CALIBRATED',
        "Admin {$adminName} updated 3-way junction quadrilateral ROI polygons (Low={$lowTh}px, High={$highTh}px)."
    );

    json_response([
        'status'  => 'SUCCESS',
        'message' => 'Quadrilateral ROI polygons & thresholds saved and synced.',
        'rois'    => $cleanRois,
    ]);
} catch (Throwable $e) {
    error_log('update_rois.php error: ' . $e->getMessage());
    json_response(['status' => 'ERROR', 'message' => 'Internal server error.'], 500);
}