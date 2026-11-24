<?php
declare(strict_types=1);

/**
 * admin/includes/auth_guard.php — Admin Authentication & Session Guard
 * ─────────────────────────────────────────────────────────────────────────────
 * MUST be the very first include on every admin page:
 *   require_once __DIR__ . '/includes/auth_guard.php';
 *
 * This file:
 *   1. Starts the session with secure cookie flags & anti-caching headers
 *   2. Enforces global session generation invalidation
 *   3. Enforces dynamic idle timeout from security_settings
 *   4. Verifies the session contains a valid, active admin in the DB using PDO
 *   5. Exposes $current_admin to the including page
 *   6. Regenerates the session ID periodically to resist fixation
 */

// ── 1. Load Core Dependencies ────────────────────────────────────────────────
require_once __DIR__ . '/../../includes/core/db.php';            // provides $pdo
require_once __DIR__ . '/../../includes/core/security.php';      // security helpers
require_once __DIR__ . '/../../includes/core/flash.php';         // flash messaging
require_once __DIR__ . '/../../config/security_config.php'; // dynamic settings
require_once __DIR__ . '/../../config/admin_config.php';    // admin constants
require_once __DIR__ . '/functions.php';                    // admin helpers

// ── 2. Secure Session Start & Anti-Caching Headers ───────────────────────────
secure_session_start();
send_security_headers();
send_no_cache_headers();

// ── 3. Check Session Has an admin_id ─────────────────────────────────────────
if (empty($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit();
}

$adminSessionId = (int) $_SESSION['admin_id'];

// ── 4. Check Global Session Generation (Emergency Invalidation) ─────────────
$currentGen = (int) get_security_setting($pdo, 'session_generation', '1');
$adminGen   = (int) ($_SESSION['admin_auth_session_generation'] ?? 0);

if ($adminGen !== $currentGen) {
    log_event($pdo, 'global_session_invalidated', 'admin', $adminSessionId, $_SESSION['admin_username'] ?? null, [
        'expected_gen' => $currentGen,
        'admin_gen'    => $adminGen,
    ], 'warning');

    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params["path"], $params["domain"], $params["secure"], $params["httponly"]);
    }
    session_destroy();
    secure_session_start();
    flash_set('warning', 'Your administrative session was ended by a global security reset. Please sign in again.');
    header('Location: login.php');
    exit();
}

// ── 5. Check Dynamic Idle Timeout ───────────────────────────────────────────
$timeoutMin = (int) get_security_setting($pdo, 'session_timeout_admins', '15');
$timeoutSec = max(300, $timeoutMin * 60);
$lastAct    = (int) ($_SESSION['admin_last_activity'] ?? time());

if ((time() - $lastAct) > $timeoutSec) {
    log_event($pdo, 'session_expired', 'admin', $adminSessionId, $_SESSION['admin_username'] ?? null, [
        'idle_seconds' => time() - $lastAct,
        'limit'        => $timeoutSec,
    ]);

    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params["path"], $params["domain"], $params["secure"], $params["httponly"]);
    }
    session_destroy();
    secure_session_start();
    flash_set('warning', 'Your admin session expired after ' . $timeoutMin . ' minutes of inactivity. Please sign in again.');
    header('Location: login.php');
    exit();
}
$_SESSION['admin_last_activity'] = time();

// ── 6. Re-validate Admin Record Against Database on Every Request ────────────
$current_admin = null;
try {
    $stmt = $pdo->prepare(
        'SELECT id, admin_id, username, email, full_name, campus, role, is_active
         FROM admins
         WHERE id = ?
         LIMIT 1'
    );
    $stmt->execute([$adminSessionId]);
    $current_admin = $stmt->fetch();
} catch (PDOException $e) {
    error_log('[GP Collective] admin auth_guard prepare/execute error: ' . $e->getMessage());
}

if (!$current_admin || !(bool) $current_admin['is_active']) {
    log_event($pdo, 'session_revoked', 'admin', $adminSessionId, $_SESSION['admin_username'] ?? null, [
        'reason' => !$current_admin ? 'admin_deleted' : 'admin_deactivated',
    ], 'warning');

    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params["path"], $params["domain"], $params["secure"], $params["httponly"]);
    }
    session_destroy();
    secure_session_start();
    flash_set('danger', 'Your administrator access has been revoked or deactivated.');
    header('Location: login.php?reason=session_expired');
    exit();
}

// ── 7. Keep Session Details Synchronized ────────────────────────────────────
$_SESSION['admin_role']      = $current_admin['role'];
$_SESSION['admin_username']  = $current_admin['username'];
$_SESSION['admin_full_name'] = $current_admin['full_name'];
$_SESSION['admin_name']      = $current_admin['full_name'];
$_SESSION['admin_campus']    = $current_admin['campus'];

// ── 8. Periodic Session ID Regeneration (every 15 minutes) ──────────────────
$regen_interval = 900;
if (!isset($_SESSION['last_regen']) || (time() - (int)$_SESSION['last_regen']) > $regen_interval) {
    session_regenerate_id(true);
    $_SESSION['last_regen'] = time();
}
