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

$userId    = !empty($_SESSION['user_id']) ? (string) $_SESSION['user_id'] : null;
$userEmail = $_SESSION['email'] ?? null;

if ($userId) {
    log_event($pdo, 'logout', 'user', $userId, $userEmail);
}

// 1. Enforce browser cache clearing & back-button defense
if (!headers_sent()) {
    header('Clear-Site-Data: "cache", "storage"');
}
send_no_cache_headers();

// 2. Wipe session data + cookie, destroy it, and carry one flash to login
end_session_and_redirect('login.php', 'info', 'You have been safely signed out of your account.');
