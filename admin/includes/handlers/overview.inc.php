<?php
declare(strict_types=1);

/**
 * admin/includes/handlers/overview.inc.php — Dashboard quick actions (advance order, restock)
 * ─────────────────────────────────────────────────────────────────────────────
 * POST actions for admin/overview.php (moved verbatim from the page; see docs/STRUCTURE.md §2).
 * Included by the page after auth_guard.php, in the page's scope, so it sees
 * $pdo, $current_admin and any variables the page set before the include.
 */

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_check();

    $action = trim($_POST['action'] ?? '');

    // ── Quick Advance Order Status ──
    if ($action === 'quick_advance_order') {
        $order_id   = safe_id($_POST['order_id'] ?? 0);
        $new_status = trim($_POST['new_status'] ?? '');

        try {
            $stmt = $pdo->prepare('SELECT id, order_number, order_status, pickup_campus, payment_status FROM orders WHERE id = ? LIMIT 1');
            $stmt->execute([$order_id]);
            $order = $stmt->fetch();

            if (!$order) {
                flash_set('error', 'That order no longer exists. It may have been deleted.');
                redirect('overview.php');
            }

            if (!can_transition($order['order_status'], $new_status)) {
                flash_set('error', 'An order that is ' . str_replace('_', ' ', $order['order_status']) . " can't be changed to " . str_replace('_', ' ', $new_status) . '.');
                redirect('overview.php');
            }

            // If completing order and payment was pending, mark as paid
            $pay_sql = '';
            if ($new_status === 'completed' && $order['payment_status'] === 'pending') {
                $pay_sql = ', payment_status = "paid"';
            }

            $upd_sql = "UPDATE orders SET order_status = ?, updated_at = CURRENT_TIMESTAMP {$pay_sql} WHERE id = ?";
            $upd = $pdo->prepare($upd_sql);
            $upd->execute([$new_status, $order_id]);

            log_activity(
                $pdo,
                'order_status_updated',
                'order',
                $order_id,
                "Quick action: {$order['order_number']} advanced from {$order['order_status']} to {$new_status}."
            );

            flash_set('success', "Order {$order['order_number']} is now " . ucwords(str_replace('_', ' ', $new_status)) . "!");
        } catch (PDOException $e) {
            error_log('[GP Collective] Quick advance error: ' . $e->getMessage());
            flash_set('error', "We couldn't update the order. Please try again.");
        }
        redirect('overview.php');
    }

    // ── Quick Restock Inventory ──
    if ($action === 'quick_restock') {
        $product_id = safe_id($_POST['product_id'] ?? 0);
        $add_qty    = max(1, (int)($_POST['add_qty'] ?? 10));

        try {
            $stmt = $pdo->prepare('SELECT id, name, stock_quantity FROM products WHERE id = ? LIMIT 1');
            $stmt->execute([$product_id]);
            $prod = $stmt->fetch();

            if ($prod) {
                $new_stock = (int)$prod['stock_quantity'] + $add_qty;
                $upd = $pdo->prepare('UPDATE products SET stock_quantity = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
                $upd->execute([$new_stock, $product_id]);

                log_activity(
                    $pdo,
                    'product_stock_adjusted',
                    'product',
                    $product_id,
                    "Quick restock for '{$prod['name']}': added {$add_qty} units (total: {$new_stock})."
                );

                flash_set('success', "Restocked +{$add_qty} units for '{$prod['name']}' (total stock: {$new_stock}).");
            }
        } catch (PDOException $e) {
            error_log('[GP Collective] Quick restock error: ' . $e->getMessage());
            flash_set('error', "We couldn't update the stock. Please try again.");
        }
        redirect('overview.php');
    }
}
