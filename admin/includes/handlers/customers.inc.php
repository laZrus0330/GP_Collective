<?php
declare(strict_types=1);

/**
 * admin/includes/handlers/customers.inc.php — Customer suspend / reactivate actions
 * ─────────────────────────────────────────────────────────────────────────────
 * POST actions for admin/customers.php (moved verbatim from the page; see docs/STRUCTURE.md §2).
 * Included by the page after auth_guard.php, in the page's scope, so it sees
 * $pdo, $current_admin and any variables the page set before the include.
 */

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_check();

    $action = trim($_POST['action'] ?? '');

    if ($action === 'toggle_status') {
        $user_id = safe_school_id($_POST['user_id'] ?? '');
        $reason  = trim($_POST['reason'] ?? '');

        try {
            $stmt = $pdo->prepare('SELECT id_number, ' . user_name_sql() . ' AS full_name, status FROM users WHERE id_number = ? LIMIT 1');
            $stmt->execute([$user_id]);
            $user = $stmt->fetch();

            if (!$user) {
                flash_set('error', 'That customer account no longer exists. It may have been deleted.');
                redirect('customers.php');
            }

            $current_st = $user['status'];
            $new_st     = ($current_st === 'active') ? 'suspended' : 'active';

            $upd = $pdo->prepare('UPDATE users SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id_number = ?');
            $upd->execute([$new_st, $user_id]);

            $action_key = ($new_st === 'suspended') ? 'user_suspended' : 'user_reactivated';
            $detail_msg = "Account for {$user['full_name']} ({$user['id_number']}) changed from {$current_st} to {$new_st}.";
            if (!empty($reason)) {
                $detail_msg .= " Reason: {$reason}";
            }

            log_activity($pdo, $action_key, 'user', $user_id, $detail_msg);

            $label = ($new_st === 'suspended') ? 'suspended' : 'reactivated';
            flash_set('success', "Account for {$user['full_name']} {$label}.");

            if (isset($_GET['id']) && (string) $_GET['id'] === $user_id) {
                redirect('customers.php?id=' . rawurlencode($user_id));
            }
        } catch (PDOException $e) {
            error_log('[GP Collective] User status update error: ' . $e->getMessage());
            flash_set('error', "We couldn't change the account status. Please try again.");
        }
        redirect('customers.php');
    }
}
