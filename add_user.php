<?php
// add_user.php
require_once __DIR__ . '/config/security.php';
secure_session_start();

// Enforce RBAC: only Administrators can create accounts. Anyone else is refused AND logged.
if (!is_admin()) {
    deny_rbac($pdo, 'add_user.php', false);
}

$message = '';
$error   = '';
$weakPasswords = ['admin123', 'operator123', 'password', 'password123', '1234567890', 'qwertyuiop'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username  = trim((string) ($_POST['username'] ?? ''));
    $password  = trim((string) ($_POST['password'] ?? ''));
    $full_name = trim((string) ($_POST['full_name'] ?? ''));
    $role_id   = (int) ($_POST['role_id'] ?? 0);

    if (!csrf_valid($_POST['csrf_token'] ?? null)) {
        $error = 'Security check failed. Reload the page and try again.';
    } elseif ($username === '' || $password === '' || $full_name === '') {
        $error = 'Please fill in all fields.';
    } elseif (!preg_match('/^[A-Za-z0-9_.-]{3,30}$/', $username)) {
        $error = 'Username must be 3-30 characters: letters, numbers, dot, dash or underscore.';
    } elseif (!mb_check_encoding($full_name, 'UTF-8') || mb_strlen($full_name, 'UTF-8') > 100) {
        $error = 'Full name must be 100 characters or fewer.';
    } elseif (strlen($password) < 10 || strlen($password) > 72) {
        // BCrypt only uses the first 72 bytes, so longer passwords are refused rather than silently cut
        $error = 'Password must be 10 to 72 characters long.';
    } elseif (strcasecmp($password, $username) === 0 || in_array(strtolower($password), $weakPasswords, true)) {
        $error = 'That password is too easy to guess. Choose another.';
    } else {
        try {
            // Only roles that really exist in the roles table are accepted
            $roleStmt = $pdo->prepare('SELECT role_name FROM roles WHERE role_id = ?');
            $roleStmt->execute([$role_id]);
            $roleName = $roleStmt->fetchColumn();

            if ($roleName === false) {
                $error = 'Invalid role selected.';
            } else {
                // 1. Salted BCrypt hash
                $passwordHash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

                // 2. Prepared statement (SQL injection prevention)
                $stmt = $pdo->prepare(
                    "INSERT INTO users (username, password_hash, role_id, full_name, status)
                     VALUES (?, ?, ?, ?, 'Active')"
                );
                $stmt->execute([$username, $passwordHash, $role_id, $full_name]);

                // 3. Audit trail
                log_event($pdo, (int) $_SESSION['user_id'], 'USER_MANAGEMENT',
                    "New user '{$username}' ({$roleName}) created by Administrator " . ($_SESSION['username'] ?? 'unknown'));

                $message = "User '{$username}' created successfully!";
            }
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                $error = 'That username already exists.';
            } else {
                error_log('add_user.php database error: ' . $e->getMessage());
                $error = 'Could not create the user. Please try again.';
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Add New User - Smart Traffic</title>
    <style>
        body { background: #0f172a; color: #f8fafc; font-family: sans-serif; display: flex; justify-content: center; padding-top: 50px; }
        .form-card { background: #1e293b; padding: 25px; border-radius: 8px; width: 350px; }
        input, select, button { width: 100%; padding: 10px; margin-top: 10px; border-radius: 5px; border: 1px solid #334155; box-sizing: border-box; }
        input, select { background: #0f172a; color: #fff; }
        button { background: #0284c7; color: #fff; font-weight: bold; cursor: pointer; border: none; }
        .msg { color: #4ade80; margin-top: 10px; font-size: 0.9rem; }
        .err { color: #f87171; margin-top: 10px; font-size: 0.9rem; }
        .hint { color: #94a3b8; font-size: 0.8rem; margin-top: 6px; }
    </style>
</head>
<body>
    <div class="form-card">
        <h3>👤 Add New User Account</h3>
        <?php if ($message): ?><div class="msg"><?= e($message) ?></div><?php endif; ?>
        <?php if ($error): ?><div class="err"><?= e($error) ?></div><?php endif; ?>

        <form method="POST" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="text" name="username" placeholder="Username" required pattern="[A-Za-z0-9_.\-]{3,30}">
            <input type="text" name="full_name" placeholder="Full Name" required maxlength="100">
            <input type="password" name="password" placeholder="Password (10+ characters)" required minlength="10" maxlength="72" autocomplete="new-password">
            <select name="role_id">
                <option value="2">Operator (Monitor &amp; Manual Control)</option>
                <option value="1">Administrator (Full Control)</option>
            </select>
            <button type="submit">Create User Account</button>
        </form>
        <div class="hint">Password: 10 to 72 characters, not your username, not a common password. A passphrase of several words works well. Passwords are stored as salted BCrypt hashes.</div>
        <p><a href="index.php" style="color: #38bdf8; font-size: 0.85rem;">← Back to Dashboard</a></p>
    </div>
</body>
</html>