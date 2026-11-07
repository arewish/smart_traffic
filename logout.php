<?php
// logout.php
session_start();
require_once 'config/db.php';

if (isset($_SESSION['user_id'])) {
    $logStmt = $pdo->prepare("INSERT INTO event_logs (user_id, event_type, details) VALUES (?, 'User Logout', ?)");
    $logStmt->execute([$_SESSION['user_id'], "User {$_SESSION['username']} logged out"]);
}

session_destroy();
header('Location: login.php');
exit();
?>