<?php
// config/security.php
// ------------------------------------------------------------------
// Shared security helpers for the Secure Smart Traffic Light System.
//   from the project root : require_once __DIR__ . '/config/security.php';
//   from api/             : require_once __DIR__ . '/../config/security.php';
// This file loads config/db.php itself, so $pdo and API_SECRET_KEY are available.
// ------------------------------------------------------------------

require_once __DIR__ . '/db.php';

/** Start the PHP session with hardened cookie settings. */
function secure_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $isHttps = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $isHttps,   // becomes true automatically once the site runs on HTTPS
        'httponly' => true,       // JavaScript cannot read the session cookie
        'samesite' => 'Lax',      // cookie is not sent on cross-site POSTs (CSRF mitigation)
    ]);
    ini_set('session.use_strict_mode', '1');
    session_start();
}

/** Escape text for safe output inside HTML. */
function e(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

/** Source address of the request. X-Forwarded-For is NOT trusted because a client can forge it. */
function client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? 'unknown';
}

/** Send a JSON response and stop. */
function json_response(array $payload, int $httpCode = 200): void
{
    http_response_code($httpCode);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($payload);
    exit();
}

// ------------------------------------------------------------------
// Audit logging
// ------------------------------------------------------------------

/** Write one row to event_logs. */
function log_event(PDO $pdo, ?int $userId, string $type, string $details): void
{
    $stmt = $pdo->prepare('INSERT INTO event_logs (user_id, event_type, details) VALUES (?, ?, ?)');
    $stmt->execute([$userId, $type, $details]);
}

/**
 * Write a CRITICAL_SECURITY_ALERT row, tagged like "[RBAC_VIOLATION] ...".
 * If the identical alert was already written in the last $throttleSeconds, nothing is
 * written, so one attacker cannot flood the audit log. Pass 0 to always write.
 * Returns true when a row was written.
 */
function log_security_alert(PDO $pdo, ?int $userId, string $tag, string $message, int $throttleSeconds = 60): bool
{
    $details = "[{$tag}] {$message}";
    $seconds = max(0, $throttleSeconds);

    if ($seconds > 0) {
        $dup = $pdo->prepare(
            "SELECT COUNT(*) FROM event_logs
              WHERE event_type = 'CRITICAL_SECURITY_ALERT'
                AND details = ?
                AND time_recorded >= NOW() - INTERVAL {$seconds} SECOND"
        );
        $dup->execute([$details]);
        if ((int) $dup->fetchColumn() > 0) {
            return false;
        }
    }

    log_event($pdo, $userId, 'CRITICAL_SECURITY_ALERT', $details);
    return true;
}

// ------------------------------------------------------------------
// Role-Based Access Control
// ------------------------------------------------------------------

function current_role(): string
{
    return (string) ($_SESSION['role_name'] ?? $_SESSION['role'] ?? '');
}

function is_logged_in(): bool
{
    return isset($_SESSION['user_id']);
}

function is_admin(): bool
{
    return is_logged_in() && current_role() === 'Administrator';
}

function is_operator(): bool
{
    return is_logged_in() && current_role() === 'Operator';
}

function can_operate_signals(PDO $pdo): bool
{
    if (!is_operator()) {
        return false;
    }
    $stmt = $pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'manual_locked'");
    $stmt->execute();
    return ((string) $stmt->fetchColumn() !== '1');
}

function deny_operator_control(PDO $pdo, string $attempted): void
{
    $userId = is_logged_in() ? (int) $_SESSION['user_id'] : null;

    if ($userId !== null) {
        $who = ($_SESSION['username'] ?? ('user #' . $userId)) . ' (' . (current_role() ?: 'no role') . ')';
    } else {
        $who = 'an unauthenticated client';
    }

    try {
        log_security_alert($pdo, $userId, 'RBAC_VIOLATION', "{$who} attempted {$attempted} from IP " . client_ip());
    } catch (Throwable $e) {
        error_log('Operator RBAC alert logging failed: ' . $e->getMessage());
    }

    $code = ($userId === null) ? 401 : 403;
    json_response(['status' => 'ERROR', 'message' => 'Unauthorized access. Active Traffic Operator privileges required.'], $code);
}

/**
 * Refuse a request that needs Administrator privileges, record it as a security alert
 * ([RBAC_VIOLATION]) and stop. 401 = not logged in, 403 = logged in with the wrong role.
 */
function deny_rbac(PDO $pdo, string $attempted, bool $asJson = true): void
{
    $userId = is_logged_in() ? (int) $_SESSION['user_id'] : null;

    if ($userId !== null) {
        $who = ($_SESSION['username'] ?? ('user #' . $userId)) . ' (' . (current_role() ?: 'no role') . ')';
    } else {
        $who = 'an unauthenticated client';
    }

    try {
        log_security_alert($pdo, $userId, 'RBAC_VIOLATION', "{$who} attempted {$attempted} from IP " . client_ip());
    } catch (Throwable $e) {
        error_log('RBAC alert logging failed: ' . $e->getMessage());
    }

    $code = ($userId === null) ? 401 : 403;

    if ($asJson) {
        json_response(['status' => 'ERROR', 'message' => 'Unauthorized access. Administrator privileges required.'], $code);
    }

    http_response_code($code);
    header('Content-Type: text/plain; charset=utf-8');
    exit("Access denied: Administrator privileges required.\n");
}

/** Admin JSON endpoints must be called with Content-Type: application/json (a plain cross-site form cannot do that). */
function require_json_request(): void
{
    $type = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($type, 'application/json') !== 0) {
        json_response(['status' => 'ERROR', 'message' => 'Content-Type must be application/json.'], 415);
    }
}

// ------------------------------------------------------------------
// Machine-to-machine API key
// ------------------------------------------------------------------

/** Value of the X-API-KEY request header, or '' if it is absent. */
function request_api_key(): string
{
    if (isset($_SERVER['HTTP_X_API_KEY'])) {
        return (string) $_SERVER['HTTP_X_API_KEY'];
    }
    if (function_exists('getallheaders')) {
        foreach (getallheaders() as $name => $value) {
            if (strcasecmp((string) $name, 'X-API-KEY') === 0) {
                return (string) $value;
            }
        }
    }
    return '';
}

/** Constant-time comparison against the active API key in system_settings (falls back to API_SECRET_KEY). */
function api_key_valid(PDO $pdo): bool
{
    $provided = request_api_key();
    if ($provided === '') {
        return false;
    }

    $activeKey = defined('API_SECRET_KEY') ? (string) API_SECRET_KEY : '';
    try {
        $stmt = $pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'api_secret_key'");
        $stmt->execute();
        $dbKey = $stmt->fetchColumn();
        if (is_string($dbKey) && $dbKey !== '') {
            $activeKey = $dbKey;
        }
    } catch (Throwable $e) {
        error_log('api_key_valid DB lookup failed: ' . $e->getMessage());
    }

    return $activeKey !== '' && hash_equals($activeKey, $provided);
}

// ------------------------------------------------------------------
// CSRF token (used by HTML forms)
// ------------------------------------------------------------------

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_valid($submitted): bool
{
    return isset($_SESSION['csrf_token'])
        && is_string($submitted)
        && hash_equals($_SESSION['csrf_token'], $submitted);
}
