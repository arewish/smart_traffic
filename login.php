<?php
// login.php
require_once __DIR__ . '/config/security.php';
secure_session_start();

// ---- Load dynamic lockout policy from system_settings ----
const FAILURE_DECAY_MINUTES = 15;

$policyStmt = $pdo->query(
    "SELECT setting_key, setting_value FROM system_settings
      WHERE setting_key IN ('lockout_max_attempts', 'lockout_minutes')"
);
$policyMap          = $policyStmt->fetchAll(PDO::FETCH_KEY_PAIR);
$lockoutMaxAttempts = max(1, (int) ($policyMap['lockout_max_attempts'] ?? 3));
$lockoutMinutes     = max(1, (int) ($policyMap['lockout_minutes'] ?? 5));

if (is_logged_in()) {
    header('Location: index.php');
    exit();
}

$error             = '';
$remainingLockSecs = 0;
$pendingApproval   = false;
$needsApproval     = false;   // true only when an Administrator must unlock this account

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = trim((string) ($_POST['password'] ?? ''));
    $ip       = client_ip();

    try {
        if ($username === '' || $password === '') {
            $error = 'Please enter both username and password.';

        } elseif (!mb_check_encoding($username, 'UTF-8') || !mb_check_encoding($password, 'UTF-8')) {
            $error = 'Invalid username or password!';

        } else {
            $logName = mb_substr($username, 0, 50, 'UTF-8');

            $stmt = $pdo->prepare(
                "SELECT u.user_id, u.username, u.password_hash, u.full_name,
                        u.failed_attempts, u.is_admin_locked,
                        (u.lockout_time IS NOT NULL AND u.lockout_time > NOW()) AS timer_active,
                        GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), u.lockout_time)) AS lock_seconds,
                        r.role_name
                   FROM users u
                   JOIN roles r ON u.role_id = r.role_id
                  WHERE u.username = ? AND u.status = 'Active'"
            );
            $stmt->execute([$username]);
            $user = $stmt->fetch();

            if (!$user) {
                password_verify($password, password_hash('timing-equaliser', PASSWORD_BCRYPT));
                log_event($pdo, null, 'LOGIN_FAILED',
                    "Failed login attempt for unknown or inactive account: {$logName} from IP {$ip}");
                $error = 'Invalid username or password!';

            } elseif ((int) $user['timer_active'] === 1) {
                // Cooldown timer is still counting down
                $remainingLockSecs = (int) $user['lock_seconds'];
                $needsApproval = ((int) $user['is_admin_locked'] === 1 && $user['role_name'] !== 'Administrator');
                $error = "🚨 Account locked due to repeated failed logins. Cooldown timer remaining:";

            } elseif (password_verify($password, $user['password_hash'])) {
                // Credentials are valid — check if Administrator approval is still pending
                // Administrators are never stuck waiting for approval: their lock is the timer only.
                if ((int) $user['is_admin_locked'] === 1 && $user['role_name'] !== 'Administrator') {
                    $pendingApproval = true;
                    log_event($pdo, (int) $user['user_id'], 'LOGIN_PENDING_APPROVAL',
                        "Locked user '{$user['username']}' entered valid credentials from IP {$ip}; awaiting Administrator approval.");
                    // Deliberately does not say the password was correct
                    $error = "⏳ Your account is locked and needs Administrator approval before you can sign in. Please contact an Administrator.";
                } else {
                    // ---- Full Authentication Success ----
                    session_regenerate_id(true);
                    $_SESSION['user_id']   = (int) $user['user_id'];
                    $_SESSION['username']  = $user['username'];
                    $_SESSION['role_name'] = $user['role_name'];
                    $_SESSION['full_name'] = $user['full_name'];

                    $reset = $pdo->prepare('UPDATE users SET failed_attempts = 0, lockout_time = NULL, is_admin_locked = 0 WHERE user_id = ?');
                    $reset->execute([(int) $user['user_id']]);

                    log_event($pdo, (int) $user['user_id'], 'LOGIN_SUCCESS',
                        "User {$user['username']} authenticated securely as {$user['role_name']} from IP {$ip}");

                    header('Location: index.php');
                    exit();
                }

            } else {
                // ---- Wrong password for a real account ----
                $recent = $pdo->prepare(
                    "SELECT COUNT(*) FROM event_logs
                      WHERE user_id = ? AND event_type = 'LOGIN_FAILED'
                        AND time_recorded >= NOW() - INTERVAL " . FAILURE_DECAY_MINUTES . " MINUTE"
                );
                $recent->execute([(int) $user['user_id']]);
                $hasRecentFailure = ((int) $recent->fetchColumn()) > 0;

                $bump = $pdo->prepare('UPDATE users SET failed_attempts = IF(? = 1, failed_attempts + 1, 1) WHERE user_id = ?');
                $bump->execute([$hasRecentFailure ? 1 : 0, (int) $user['user_id']]);

                $count = $pdo->prepare('SELECT failed_attempts FROM users WHERE user_id = ?');
                $count->execute([(int) $user['user_id']]);
                $attempts = (int) $count->fetchColumn();

                log_event($pdo, (int) $user['user_id'], 'LOGIN_FAILED',
                    "Failed login attempt for account: {$user['username']} (consecutive failures: {$attempts}) from IP {$ip}");

                if ($attempts >= $lockoutMaxAttempts) {
                    // Administrator accounts: timed cooldown only (avoids a deadlock when every admin is locked).
                    // Operator accounts: cooldown AND Administrator approval.
                    $isAdminRole   = ($user['role_name'] === 'Administrator');
                    $needsApproval = !$isAdminRole;

                    $lock = $pdo->prepare(
                        'UPDATE users
                            SET lockout_time    = NOW() + INTERVAL ' . $lockoutMinutes . ' MINUTE,
                                is_admin_locked = ?
                          WHERE user_id = ?'
                    );
                    $lock->execute([$needsApproval ? 1 : 0, (int) $user['user_id']]);

                    $lockKind = $needsApproval
                        ? "{$lockoutMinutes}m cooldown + Admin approval required"
                        : "{$lockoutMinutes}m cooldown only (Administrator account unlocks automatically)";
                    log_security_alert($pdo, (int) $user['user_id'], 'BRUTE_FORCE',
                        "Account '{$user['username']}' locked ({$lockKind}) after {$attempts} failed logins (IP {$ip})", 0);

                    $remainingLockSecs = $lockoutMinutes * 60;
                    $error = $needsApproval
                        ? "🚨 Account locked due to multiple failed login attempts! Administrator approval is required after cooldown:"
                        : "🚨 Account locked due to multiple failed login attempts. You can try again after the cooldown:";
                } else {
                    $error = 'Invalid username or password!';
                }
            }
        }
    } catch (PDOException $e) {
        error_log('login.php database error: ' . $e->getMessage());
        $error = 'System error. Please try again later.';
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
        .login-card { background: #1e293b; padding: 30px; border-radius: 12px; border: 1px solid #334155; width: 380px; text-align: center; }
        h2 { color: #38bdf8; margin-bottom: 20px; }
        input { width: 100%; padding: 10px; margin: 10px 0; border-radius: 6px; border: 1px solid #475569; background: #0f172a; color: #fff; box-sizing: border-box; }
        button { width: 100%; padding: 10px; background: #0284c7; border: none; color: white; font-weight: bold; border-radius: 6px; cursor: pointer; margin-top: 10px; }
        button:hover { background: #0369a1; }
        .error { color: #fca5a5; font-size: 0.85rem; margin-top: 10px; background: #451a1a; padding: 10px; border-radius: 6px; border: 1px solid #991b1b; line-height: 1.4; }
        .pending { color: #fde047; background: #422006; border-color: #a16207; }
        .timer-pill { display: inline-block; margin-top: 6px; padding: 4px 12px; border-radius: 999px; background: #0f172a; color: #38bdf8; font-family: monospace; font-size: 1rem; font-weight: bold; border: 1px solid #0284c7; }
    </style>
</head>
<body>
    <div class="login-card">
        <h2>🔒 Control Center</h2>
        <?php if ($error): ?>
            <div class="error <?= $pendingApproval ? 'pending' : '' ?>">
                <div><?= e($error) ?></div>
                <?php if ($remainingLockSecs > 0): ?>
                    <div id="lockCountdown" class="timer-pill">--:--</div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <form method="POST" action="login.php" autocomplete="off">
            <input type="text" name="username" placeholder="Username" required>
            <input type="password" name="password" placeholder="Password" required>
            <button type="submit">Sign In</button>
        </form>
    </div>

    <?php if ($remainingLockSecs > 0): ?>
    <script>
        let secsLeft = <?= (int) $remainingLockSecs ?>;
        const needsApproval = <?= $needsApproval ? 'true' : 'false' ?>;
        const timerEl = document.getElementById('lockCountdown');

        function renderLockTimer() {
            if (!timerEl) return;
            if (secsLeft <= 0) {
                timerEl.style.color = '#fde047';
                timerEl.style.borderColor = '#eab308';
                timerEl.innerText = needsApproval
                    ? '00:00 — Ready for Sign-In (Admin Approval Required)'
                    : '00:00 — You can sign in now';
                return;
            }
            const mins = String(Math.floor(secsLeft / 60)).padStart(2, '0');
            const secs = String(secsLeft % 60).padStart(2, '0');
            timerEl.innerText = `${mins}:${secs}`;
            secsLeft--;
        }

        renderLockTimer();
        setInterval(renderLockTimer, 1000);
    </script>
    <?php endif; ?>
</body>
</html>