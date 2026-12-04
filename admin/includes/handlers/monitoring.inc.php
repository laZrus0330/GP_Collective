<?php
declare(strict_types=1);

/**
 * admin/includes/handlers/monitoring.inc.php — Manual account unlock from the monitoring dashboard
 * ─────────────────────────────────────────────────────────────────────────────
 * POST actions for admin/monitoring.php (moved verbatim from the page; see docs/STRUCTURE.md §2).
 * Included by the page after auth_guard.php, in the page's scope, so it sees
 * $pdo, $current_admin and any variables the page set before the include.
 */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = trim($_POST['action'] ?? '');

    if ($action === 'unlock_account') {
        $actorType  = trim($_POST['actor_type'] ?? 'user');
        $identifier = trim($_POST['identifier'] ?? '');
        $adminId    = (int) ($current_admin['id'] ?? 0);

        if (!empty($identifier)) {
            manual_unlock($pdo, $actorType, $identifier, $adminId);
            flash_set('success', "Account {$identifier} unlocked successfully.");
        }
        header('Location: monitoring.php');
        exit();
    }
}
