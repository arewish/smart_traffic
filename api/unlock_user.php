<?php
// api/unlock_user.php
// Administrator-only: Approve and unlock a brute-force locked user account.
require_once __DIR__ . '/../config/security.php';
secure_session_start();

if (!is_admin()) {
    deny_rbac($pdo, 'unlock_user.php');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['status' => 'ERROR', 'message' => 'POST required.'], 405);
}
require_json_request();

$input        = json_decode(file_get_contents('php://input'), true);
$targetUserId = filter_var($input['user_id'] ?? null, FILTER_VALIDATE_INT);

if ($targetUserId === false || $targetUserId <= 0) {
    json_response(['status' => 'ERROR', 'message' => 'Invalid target user_id.'], 400);
}

$adminId   = (int) $_SESSION['user_id'];
$adminName = (string) ($_SESSION['username'] ?? 'admin');

try {
    $userStmt = $pdo->prepare('SELECT username FROM users WHERE user_id = ?');
    $userStmt->execute([$targetUserId]);
    $targetUsername = $userStmt->fetchColumn();

    if (!$targetUsername) {
        json_response(['status' => 'ERROR', 'message' => 'Target user not found.'], 404);
    }

    $unlock = $pdo->prepare(
        'UPDATE users
            SET failed_attempts = 0,
                lockout_time    = NULL,
                is_admin_locked = 0
          WHERE user_id = ?'
    );
    $unlock->execute([$targetUserId]);

    log_event(
        $pdo,
        $adminId,
        'ACCOUNT_UNLOCKED',
        "Administrator {$adminName} approved and unlocked account '{$targetUsername}'"
    );

    json_response([
        'status'  => 'SUCCESS',
        'message' => "Account '{$targetUsername}' approved and unlocked.",
    ]);

} catch (Throwable $e) {
    error_log('unlock_user.php error: ' . $e->getMessage());
    json_response(['status' => 'ERROR', 'message' => 'Internal server error.'], 500);
}