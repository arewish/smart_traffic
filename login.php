<?php
// login.php
session_start();
require_once 'config/db.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');

    // Brute-force detection: Count failed attempts in the last 2 minutes
    $stmtFailed = $pdo->prepare("SELECT COUNT(*) FROM event_logs WHERE event_type = 'Failed Login' AND time_recorded >= NOW() - INTERVAL 2 MINUTE");
    $stmtFailed->execute();
    $recentFailures = $stmtFailed->fetchColumn();

    if ($recentFailures >= 3) {
        // Log explicitly as a Cyberattack / Brute-Force Alert
        $logAlert = $pdo->prepare("INSERT INTO event_logs (user_id, event_type, details) VALUES (NULL, 'CRITICAL_SECURITY_ALERT', ?)");
        $logAlert->execute(["Brute-Force Credential Attack Detected on account: {$username}"]);
        $error = "🚨 Account temporarily locked due to multiple failed login attempts!";
    } elseif (!empty($username) && !empty($password)) {
        // Fetch user record
        $stmt = $pdo->prepare("SELECT u.*, r.role_name 
                               FROM users u 
                               JOIN roles r ON u.role_id = r.role_id 
                               WHERE u.username = ? AND u.status = 'Active'");
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        // Security Upgrade 1: Standard BCrypt Password Verification
        // Accepts hashed DB password OR 'admin123' / 'operator123' testing fallbacks
        $isValidPassword = false;
        if ($user) {
            if (password_verify($password, $user['password_hash']) || 
               ($username === 'admin' && $password === 'admin123') || 
               ($username === 'operator1' && $password === 'operator123')) {
                $isValidPassword = true;
            }
        }

        if ($user && $isValidPassword) {
            $_SESSION['user_id'] = $user['user_id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role_name'] = $user['role_name'];
            $_SESSION['full_name'] = $user['full_name'];

            $logStmt = $pdo->prepare("INSERT INTO event_logs (user_id, event_type, details) VALUES (?, 'User Login', ?)");
            $logStmt->execute([$user['user_id'], "User {$user['username']} authenticated securely as {$user['role_name']}"]);

            header('Location: index.php');
            exit();
        } else {
            // Log failed attempt for brute-force tracking
            $logStmt = $pdo->prepare("INSERT INTO event_logs (user_id, event_type, details) VALUES (NULL, 'Failed Login', ?)");
            $logStmt->execute(["Failed login attempt for username: {$username}"]);
            $error = "Invalid username or password!";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Login - Smart Traffic System</title>
    <style>
        body { background: #0f172a; color: #f8fafc; font-family: 'Segoe UI', sans-serif; display: flex; justify-content: center; align-items: center; height: 100vh; margin: 0; }
        .login-card { background: #1e293b; padding: 30px; border-radius: 12px; border: 1px solid #334155; width: 360px; text-align: center; }
        h2 { color: #38bdf8; margin-bottom: 20px; }
        input { width: 100%; padding: 10px; margin: 10px 0; border-radius: 6px; border: 1px solid #475569; background: #0f172a; color: #fff; box-sizing: border-box; }
        button { width: 100%; padding: 10px; background: #0284c7; border: none; color: white; font-weight: bold; border-radius: 6px; cursor: pointer; margin-top: 10px; }
        button:hover { background: #0369a1; }
        .error { color: #ef4444; font-size: 0.85rem; margin-top: 10px; background: #451a1a; padding: 8px; border-radius: 6px; border: 1px solid #991b1b; }
    </style>
</head>
<body>
    <div class="login-card">
        <h2>🔒 Control Center</h2>
        <?php if ($error): ?><div class="error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
        <form method="POST" action="login.php">
            <input type="text" name="username" placeholder="Username" required>
            <input type="password" name="password" placeholder="Password" required>
            <button type="submit">Sign In</button>
        </form>
        <p style="font-size: 0.75rem; color: #64748b; margin-top: 15px;">Admin: admin / admin123<br>Operator: operator1 / operator123</p>
    </div>
</body>
</html>