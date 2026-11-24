<?php
declare(strict_types=1);

/**
 * admin/includes/handlers/logout.inc.php — Admin Logout Logic
 * ──────────────────────────────────────────────────
 * Clears all admin session keys, destroys session cookies,
 * sends Clear-Site-Data and anti-caching headers, logs event,
 * and redirects to admin login.
 */

require_once __DIR__ . '/../../../includes/core/db.php';
require_once __DIR__ . '/../../../includes/core/security.php';
require_once __DIR__ . '/../../../includes/core/flash.php';

secure_session_start();

$adminId = !empty($_SESSION['admin_id']) ? (int) $_SESSION['admin_id'] : null;
$username = $_SESSION['admin_username'] ?? null;

if ($adminId) {
    log_event($pdo, 'logout', 'admin', $adminId, $username);
}

// 1. Browser anti-caching and storage wipe
if (!headers_sent()) {
    header('Clear-Site-Data: "cache", "storage"');
}
send_no_cache_headers();

// 2. Unset admin session keys
unset(
    $_SESSION['admin_id'],
    $_SESSION['admin_code'],
    $_SESSION['admin_username'],
    $_SESSION['admin_full_name'],
    $_SESSION['admin_name'],
    $_SESSION['admin_campus'],
    $_SESSION['admin_role'],
    $_SESSION['admin_auth_session_generation'],
    $_SESSION['admin_last_activity']
);

// 3. Invalidate cookie & destroy session if no customer session is active
if (empty($_SESSION['user_id'])) {
    $_SESSION = [];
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
    session_destroy();
    secure_session_start();
}

flash_set('info', 'You have been safely logged out of the admin portal.');
header('Location: login.php?logged_out=1');
exit();
