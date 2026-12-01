<?php
// api/reveal_api_key.php
// Administrator-only: return the active M2M API key ON REQUEST (for the "Copy Active Key" button).
// The dashboard's routine polling only ever receives a masked hint, never the full key.
require_once __DIR__ . '/../config/security.php';
secure_session_start();

if (!is_admin()) {
    deny_rbac($pdo, 'reveal_api_key.php');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['status' => 'ERROR', 'message' => 'POST required.'], 405);
}
require_json_request();

$userId   = (int) $_SESSION['user_id'];
$username = (string) ($_SESSION['username'] ?? 'admin');

try {
    $stmt = $pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'api_secret_key'");
    $stmt->execute();
    $key = (string) $stmt->fetchColumn();

    if ($key === '' && defined('API_SECRET_KEY')) {
        $key = (string) API_SECRET_KEY;   // same fallback the key check uses
    }
    if ($key === '') {
        json_response(['status' => 'ERROR', 'message' => 'No API key is configured.'], 404);
    }

    log_event($pdo, $userId, 'API_KEY_REVEALED', "Admin {$username} copied the active M2M X-API-KEY from the dashboard.");

    header('Cache-Control: no-store');
    json_response(['status' => 'SUCCESS', 'api_key' => $key]);

} catch (Throwable $e) {
    error_log('reveal_api_key.php error: ' . $e->getMessage());
    json_response(['status' => 'ERROR', 'message' => 'Internal server error.'], 500);
}
