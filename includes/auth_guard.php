<?php
declare(strict_types=1);

/**
 * includes/auth_guard.php — Customer / Student Authentication & Session Guard
 * ─────────────────────────────────────────────────────────────────────────────
 * Protects customer pages, verifies database status, enforces dynamic idle
 * timeout, checks global session generation, and regenerates session tokens using PDO.
 */

require_once __DIR__ . '/core/security.php';
require_once __DIR__ . '/core/flash.php';
require_once __DIR__ . '/core/db.php';
require_once __DIR__ . '/../config/security_config.php';

secure_session_start();
send_security_headers();
// Signed-in pages are never stored by the browser, so Back after signing
// out or a timeout asks the server again (and lands on the login page)
// instead of showing the old page. Sent here, not left to php.ini.
send_no_cache_headers();

// If user is logged in, perform security validation
if (!empty($_SESSION['user_id'])) {
    $userId = (string) $_SESSION['user_id'];

    // 1. Check Global Session Generation (Emergency Invalidation)
    $currentGen = (int) get_security_setting($pdo, 'session_generation', '1');
    $userGen    = (int) ($_SESSION['auth_session_generation'] ?? 0);
    if ($userGen !== $currentGen) {
        $email = $_SESSION['email'] ?? null;
        log_event($pdo, 'global_session_invalidated', 'user', $userId, $email, [
            'expected_gen' => $currentGen,
            'user_gen'     => $userGen,
        ], 'warning');

        end_session_and_redirect('login.php', 'warning', 'Your session was ended by a system security update. Please sign in again.');
    }

    // 2a. Session time limit: counted from sign-in, even while active
    $lifetimeSec = max(SESSION_LIFETIME_MIN_SECONDS, (int) get_security_setting($pdo, 'session_lifetime_users'));
    if (empty($_SESSION['auth_started_at'])) {
        $_SESSION['auth_started_at'] = time();   // signed in before this limit existed
    }
    $sessionAge = time() - (int) $_SESSION['auth_started_at'];
    if ($sessionAge >= $lifetimeSec) {
        log_event($pdo, 'session_lifetime_expired', 'user', $userId, $_SESSION['email'] ?? null, [
            'session_seconds' => $sessionAge,
            'limit'           => $lifetimeSec,
        ]);
        end_session_and_redirect('login.php', 'warning', 'Your session ended after ' . format_duration($lifetimeSec) . '. Please sign in again.');
    }

    // 2b. Check Dynamic Idle Timeout
    $timeoutMin = (int) get_security_setting($pdo, 'session_timeout_users');
    $timeoutSec = max(300, $timeoutMin * 60);
    $lastAct    = (int) ($_SESSION['last_activity'] ?? time());

    if ((time() - $lastAct) > $timeoutSec) {
        $email = $_SESSION['email'] ?? null;
        log_event($pdo, 'session_expired', 'user', $userId, $email, [
            'idle_seconds' => time() - $lastAct,
            'limit'        => $timeoutSec,
        ]);

        end_session_and_redirect('login.php', 'warning', 'Your session has expired due to inactivity (' . $timeoutMin . ' min). Please sign in again.');
    }
    $_SESSION['last_activity'] = time();

    // Seconds until this session ends (time limit or idle timeout, whichever
    // comes first). includes/views/head.php reloads the page then, so an open
    // page signs out on its own instead of waiting for the next click.
    $GLOBALS['session_ends_in'] = max(1, min($lifetimeSec - $sessionAge, $timeoutSec));

    // 3. Re-validate User against DB (Deactivation / Suspension Check)
    $activeUser = null;
    try {
        $stmt = $pdo->prepare('SELECT id_number, ' . user_name_sql() . ' AS full_name, email, campus, role, department, status FROM users WHERE id_number = ? LIMIT 1');
        $stmt->execute([$userId]);
        $activeUser = $stmt->fetch();
    } catch (PDOException $e) {
        error_log('[GP Collective] auth_guard database error: ' . $e->getMessage());
    }

    if (!$activeUser || $activeUser['status'] !== 'active') {
        $email = $_SESSION['email'] ?? null;
        log_event($pdo, 'session_revoked', 'user', $userId, $email, [
            'status' => $activeUser['status'] ?? 'deleted'
        ], 'warning');

        end_session_and_redirect('login.php', 'danger', 'Your account has been deactivated or requires administrative verification.');
    }

    // Keep session attributes current
    $current_user              = $activeUser;
    $_SESSION['full_name']     = $activeUser['full_name'];
    $_SESSION['email']         = $activeUser['email'];
    $_SESSION['campus']        = $activeUser['campus'];
    $_SESSION['role']          = $activeUser['role'];
    $_SESSION['student_id']    = $activeUser['id_number'];
    $_SESSION['department']    = $activeUser['department'];

    // 4. Periodic Session ID Regeneration (every 15 minutes)
    if (!isset($_SESSION['last_regen']) || (time() - (int)$_SESSION['last_regen']) > 900) {
        session_regenerate_id(true);
        $_SESSION['last_regen'] = time();
    }
}
