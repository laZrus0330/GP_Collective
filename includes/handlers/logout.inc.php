<?php
declare(strict_types=1);

/**
 * includes/handlers/logout.inc.php — Customer / Student Logout Handler
 * ─────────────────────────────────────────────────────────────
 * Cleanses user session, purges browser storage & cache headers,
 * records logout audit event, and securely terminates session cookie.
 */

require_once __DIR__ . '/../core/security.php';
require_once __DIR__ . '/../core/flash.php';
require_once __DIR__ . '/../core/db.php';

secure_session_start();

$userId    = !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
$userEmail = $_SESSION['email'] ?? null;

if ($userId) {
    log_event($pdo, 'logout', 'user', $userId, $userEmail);
}

// 1. Enforce browser cache clearing & back-button defense
if (!headers_sent()) {
    header('Clear-Site-Data: "cache", "storage"');
}
send_no_cache_headers();

// 2. Unset all session variables
$_SESSION = [];

// 3. Invalidate session cookie
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

// 4. Destroy server session
session_destroy();

// 5. Initialize clean guest session solely for flash message
secure_session_start();
flash_set('info', 'You have been safely signed out of your account.');
header('Location: login.php?logged_out=1');
exit();
