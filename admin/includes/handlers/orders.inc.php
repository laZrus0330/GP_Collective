<?php
declare(strict_types=1);

/**
 * admin/includes/handlers/orders.inc.php — Order status and payment transitions
 * ─────────────────────────────────────────────────────────────────────────────
 * POST actions for admin/orders.php (moved verbatim from the page; see docs/STRUCTURE.md §2).
 * Included by the page after auth_guard.php, in the page's scope, so it sees
 * $pdo, $current_admin and any variables the page set before the include.
 */

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_check();

    $action = trim($_POST['action'] ?? '');

    if ($action === 'update_order_status') {
        $order_id   = safe_id($_POST['order_id'] ?? 0);
        $new_status = trim($_POST['new_status'] ?? '');
        $new_pay    = trim($_POST['new_payment_status'] ?? '');
        $admin_note = trim($_POST['admin_note'] ?? '');

        // Fetch current order state
        try {
            $stmt = $pdo->prepare(
                'SELECT id, order_number, order_status, payment_status, pickup_campus, total_amount
                 FROM orders
                 WHERE id = ?
                 LIMIT 1'
            );
            $stmt->execute([$order_id]);
            $target_order = $stmt->fetch();
        } catch (PDOException $e) {
            error_log('[GP Collective] Order fetch error: ' . $e->getMessage());
            $target_order = null;
        }

        if (!$target_order) {
            flash_set('error', 'That order no longer exists. It may have been deleted.');
            redirect('orders.php');
        }

        // Campus scope enforcement for store managers
        if (!$is_super_admin && $target_order['pickup_campus'] !== $admin_campus) {
            flash_set('error', 'This order belongs to another campus.');
            redirect('orders.php');
        }

        $current_status = $target_order['order_status'];

        // Validate state machine transition
        if (!empty($new_status) && $new_status !== $current_status) {
            if (!can_transition($current_status, $new_status)) {
                flash_set('error', 'An order that is ' . str_replace('_', ' ', $current_status) . " can't be changed to " . str_replace('_', ' ', $new_status) . '.');
                redirect('orders.php?id=' . $order_id);
            }
        } else {
            $new_status = $current_status; // Keep unchanged if only updating payment or note
        }

        // Validate payment status whitelist
        $allowed_payments = ['pending', 'paid', 'refunded'];
        $update_payment   = (!empty($new_pay) && in_array($new_pay, $allowed_payments, true)) ? $new_pay : $target_order['payment_status'];

        $pdo->beginTransaction();
        try {
            $update_stmt = $pdo->prepare(
                'UPDATE orders
                 SET order_status = ?,
                     payment_status = ?,
                     updated_at = CURRENT_TIMESTAMP
                 WHERE id = ?'
            );
            $update_stmt->execute([$new_status, $update_payment, $order_id]);

            // Append admin note to order if provided
            if (!empty($admin_note)) {
                $note_entry = "\n[" . date('Y-m-d H:i') . ' ' . ($current_admin['username'] ?? 'Admin') . ']: ' . $admin_note;
                $note_stmt  = $pdo->prepare(
                    'UPDATE orders
                     SET notes = CONCAT(COALESCE(notes, ""), ?)
                     WHERE id = ?'
                );
                $note_stmt->execute([$note_entry, $order_id]);
            }

            // Audit Trail
            $detail_msg = "Order {$target_order['order_number']} status: {$current_status} → {$new_status}; Payment: {$target_order['payment_status']} → {$update_payment}.";
            if (!empty($admin_note)) {
                $detail_msg .= " Note: {$admin_note}";
            }

            log_activity(
                $pdo,
                'order_status_updated',
                'order',
                $order_id,
                $detail_msg
            );

            $pdo->commit();

            flash_set('success', ($new_status !== $current_status)
                ? "Order {$target_order['order_number']} marked as " . str_replace('_', ' ', $new_status) . '.'
                : "Order {$target_order['order_number']} saved.");
            redirect('orders.php?id=' . $order_id);

        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[GP Collective] Order update failure: ' . $e->getMessage());
            flash_set('error', "We couldn't update the order. Please try again.");
            redirect('orders.php?id=' . $order_id);
        }
    }
}
