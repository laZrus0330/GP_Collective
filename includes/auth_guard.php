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

// If user is logged in, perform security validation
if (!empty($_SESSION['user_id'])) {
    $userId = (int) $_SESSION['user_id'];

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

    // 2. Check Dynamic Idle Timeout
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

    // 3. Re-validate User against DB (Deactivation / Suspension Check)
    $activeUser = null;
    try {
        $stmt = $pdo->prepare('SELECT id, student_id, full_name, email, campus, role, course, department, status FROM users WHERE id = ? LIMIT 1');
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
    $_SESSION['student_id']    = $activeUser['student_id'];
    $_SESSION['course']        = $activeUser['course'];
    $_SESSION['department']    = $activeUser['department'];

    // 4. Periodic Session ID Regeneration (every 15 minutes)
    if (!isset($_SESSION['last_regen']) || (time() - (int)$_SESSION['last_regen']) > 900) {
        session_regenerate_id(true);
        $_SESSION['last_regen'] = time();
    }
}
