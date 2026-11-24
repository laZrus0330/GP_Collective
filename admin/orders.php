<?php
declare(strict_types=1);

/**
 * admin/orders.php — Campus Store Orders & Pickup Management
 * ───────────────────────────────────────────────────────────
 * Manages full order lifecycles, pickup logistics, status
 * state transitions, and printable campus packing slips.
 */

require_once __DIR__ . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/includes/services/crypto.php';

$page_title  = 'Orders';
$active_page = 'orders';

$is_super_admin   = ($current_admin['role'] === 'super_admin');
$admin_campus     = $current_admin['campus'] ?? 'Main';

// ── 1. POST: Handle Order Status & Payment Transitions ───────────────────────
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
            flash_set('error', 'Order not found or has been removed.', 'error');
            redirect('orders.php');
        }

        // Campus scope enforcement for store managers
        if (!$is_super_admin && $target_order['pickup_campus'] !== $admin_campus) {
            flash_set('error', 'Permission denied: You can only manage orders for your assigned campus.', 'error');
            redirect('orders.php');
        }

        $current_status = $target_order['order_status'];

        // Validate state machine transition
        if (!empty($new_status) && $new_status !== $current_status) {
            if (!can_transition($current_status, $new_status)) {
                flash_set('error', "Invalid transition: Cannot move order from '{$current_status}' to '{$new_status}'.", 'error');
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

            flash_set('success', "Order {$target_order['order_number']} was successfully updated.", 'success');
            redirect('orders.php?id=' . $order_id);

        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[GP Collective] Order update failure: ' . $e->getMessage());
            flash_set('error', 'Database error while updating order. Please try again.', 'error');
            redirect('orders.php?id=' . $order_id);
        }
    }
}

// ── 2. Determine View Mode: Detail View vs List View ─────────────────────────
$order_id = safe_id($_GET['id'] ?? null);

if ($order_id > 0) {
    // ════════════════════════════════════════════════════════════════════════
    // DETAIL VIEW: Single Order Management & Packing Slip
    // ════════════════════════════════════════════════════════════════════════
    try {
        $stmt = $pdo->prepare(
            'SELECT o.*,
                    u.student_id, u.full_name AS customer_name, u.email AS customer_email,
                    u.phone_encrypted, u.phone_iv, u.phone_tag,
                    u.role AS customer_role, u.campus AS customer_campus,
                    u.course, u.department, u.status AS customer_status
             FROM orders o
             JOIN users u ON o.user_id = u.id
             WHERE o.id = ?
             LIMIT 1'
        );
        $stmt->execute([$order_id]);
        $order = $stmt->fetch();
    } catch (PDOException $e) {
        error_log('[GP Collective] Order detail query error: ' . $e->getMessage());
        $order = null;
    }

    if (!$order) {
        flash_set('error', 'Order not found.', 'error');
        redirect('orders.php');
    }

    if (!$is_super_admin && $order['pickup_campus'] !== $admin_campus) {
        flash_set('error', 'Permission denied: This order belongs to another campus scope.', 'error');
        redirect('orders.php');
    }

    // Fetch line items
    try {
        $item_stmt = $pdo->prepare(
            'SELECT oi.*, p.name AS product_name, p.slug AS product_slug, p.image_path,
                    c.name AS category_name
             FROM order_items oi
             JOIN products p ON oi.product_id = p.id
             LEFT JOIN categories c ON p.category_id = c.id
             WHERE oi.order_id = ?
             ORDER BY oi.id ASC'
        );
        $item_stmt->execute([$order_id]);
        $order_items = $item_stmt->fetchAll();
    } catch (PDOException $e) {
        error_log('[GP Collective] Order items query error: ' . $e->getMessage());
        $order_items = [];
    }

    $allowed_next = next_statuses($order['order_status']);
    $page_title   = 'Order ' . $order['order_number'];

    require_once __DIR__ . '/includes/views/header.php';
    ?>

    <!-- ── Detail View Header & Action Bar ── -->
    <div class="card no-print" style="margin-bottom: 20px;">
        <div class="card__header" style="border-bottom: none;">
            <div>
                <a href="orders.php" class="btn btn--outline btn--sm" style="margin-bottom: 8px;">&larr; Back to Orders</a>
                <h2 style="font-size: 1.4rem; font-weight: 800; display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
                    <span>Order <?= e($order['order_number']) ?></span>
                    <?= order_status_badge($order['order_status']) ?>
                    <?= payment_status_badge($order['payment_status']) ?>
                </h2>
                <p class="stat-card__meta" style="margin-top: 4px;">
                    Placed on <?= format_datetime($order['created_at']) ?> (<?= time_ago($order['created_at']) ?>)
                </p>
            </div>
            <div style="display: flex; gap: 10px; align-items: center;">
                <button type="button" onclick="window.print()" class="btn btn--secondary btn--sm">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="6 9 6 2 18 2 18 9"></polyline>
                        <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
                        <rect x="6" y="14" width="12" height="8"></rect>
                    </svg>
                    <span>Print Packing Slip</span>
                </button>
            </div>
        </div>
    </div>

    <!-- ── Print-Only Packing Slip Header ── -->
    <div class="packing-slip-header">
        <h1>Caraga State University &bull; GP Collective</h1>
        <p>Official Campus Store On-Campus Pickup Slip &bull; CSU <?= e($order['pickup_campus']) ?> Campus</p>
        <p><strong>Order Number:</strong> <?= e($order['order_number']) ?> | <strong>Date:</strong> <?= format_datetime($order['created_at']) ?></p>
    </div>

    <!-- ── Status Progression Timeline ── -->
    <?php if ($order['order_status'] !== 'cancelled'): ?>
        <?php
        $steps = ['pending', 'processing', 'ready_for_pickup', 'completed'];
        $curr_idx = array_search($order['order_status'], $steps, true);
        if ($curr_idx === false) $curr_idx = 0;
        ?>
        <div class="order-timeline no-print">
            <?php foreach ($steps as $idx => $step_key): ?>
                <?php
                $is_done   = $idx < $curr_idx;
                $is_active = $idx === $curr_idx;
                $step_class = $is_active ? 'timeline-step--active' : ($is_done ? 'timeline-step--completed' : '');
                $labels = [
                    'pending'          => '1. Pending',
                    'processing'       => '2. Processing',
                    'ready_for_pickup' => '3. Ready for Pickup',
                    'completed'        => '4. Completed',
                ];
                ?>
                <div class="timeline-step <?= $step_class ?>">
                    <div class="timeline-step__marker">
                        <?php if ($is_done): ?>
                            ✓
                        <?php else: ?>
                            <?= $idx + 1 ?>
                        <?php endif; ?>
                    </div>
                    <span class="timeline-step__label"><?= e($labels[$step_key]) ?></span>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="flash flash--error no-print">
            <span class="flash__message"><strong>Order Cancelled:</strong> This transaction was cancelled and is closed for further pickup operations.</span>
        </div>
    <?php endif; ?>

    <!-- ── Order Detail Layout Grid ── -->
    <div class="order-detail-grid">

        <!-- ── Left Column: Items & Customer ── -->
        <div>
            <!-- Purchased Items Card -->
            <div class="card">
                <div class="card__header">
                    <h3 class="card__title">Purchased Merchandise (<?= count($order_items) ?> Items)</h3>
                </div>
                <div class="table-wrapper">
                    <table class="table order-items-table">
                        <thead>
                            <tr>
                                <th>Item Description</th>
                                <th>Category</th>
                                <th style="text-align: right;">Unit Price</th>
                                <th style="text-align: center;">Qty</th>
                                <th style="text-align: right;">Line Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($order_items as $item): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($item['product_name']) ?></strong>
                                    </td>
                                    <td><?= e($item['category_name'] ?? 'General') ?></td>
                                    <td style="text-align: right;"><?= format_currency((float)$item['unit_price']) ?></td>
                                    <td style="text-align: center;">
                                        <span class="badge badge--neutral"><?= (int)$item['quantity'] ?></span>
                                    </td>
                                    <td style="text-align: right;">
                                        <strong><?= format_currency((float)$item['subtotal']) ?></strong>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="4" style="text-align: right; font-weight: 700; font-size: 1rem; border-top: 2px solid var(--color-border);">
                                    Total Amount Due:
                                </td>
                                <td style="text-align: right; font-weight: 800; font-size: 1.15rem; color: var(--color-csu-green); border-top: 2px solid var(--color-border);">
                                    <?= format_currency((float)$order['total_amount']) ?>
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            <!-- Customer & Pickup Info Card -->
            <div class="card">
                <div class="card__header">
                    <h3 class="card__title">Customer & Pickup Information</h3>
                </div>
                <div class="card__body">
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px;">
                        <div>
                            <span class="stat-card__meta">Customer Name</span>
                            <div style="font-weight: 700; font-size: 1rem; margin-top: 2px;">
                                <?= e($order['customer_name']) ?>
                            </div>
                            <div style="margin-top: 4px;">
                                <?= role_badge($order['customer_role']) ?>
                                <?= campus_badge($order['customer_campus']) ?>
                            </div>
                        </div>

                        <div>
                            <span class="stat-card__meta">ID Number</span>
                            <div style="font-weight: 600; margin-top: 2px;">
                                <?= e($order['student_id']) ?>
                            </div>
                            <span class="stat-card__meta" style="margin-top: 8px; display: block;">Department / Program</span>
                            <div style="font-weight: 500; font-size: 0.88rem;">
                                <?= e($order['department'] ?? $order['course'] ?? 'General Campus') ?>
                            </div>
                        </div>

                        <div>
                            <span class="stat-card__meta">Official CSU Email</span>
                            <div style="margin-top: 2px; font-weight: 500;">
                                <a href="mailto:<?= e($order['customer_email']) ?>"><?= e($order['customer_email']) ?></a>
                            </div>

                            <span class="stat-card__meta" style="margin-top: 8px; display: block;">Pickup Contact Phone</span>
                            <div style="font-weight: 600; color: var(--color-primary);">
                                <?php
                                if (!empty($order['phone_encrypted'])) {
                                    $decrypted_phone = decrypt_sensitive_data(
                                        $order['phone_encrypted'],
                                        $order['phone_iv'],
                                        $order['phone_tag']
                                    );
                                    echo e($decrypted_phone !== false ? $decrypted_phone : '[decrypt error]');
                                } else {
                                    echo 'Not provided';
                                }
                                ?>
                            </div>
                        </div>

                        <div>
                            <span class="stat-card__meta">Designated Pickup Station</span>
                            <div style="margin-top: 4px;">
                                <?= campus_badge($order['pickup_campus']) ?>
                            </div>
                            <p style="font-size: 0.8rem; color: var(--color-text-muted); margin-top: 6px;">
                                Campus bookstore / Student Council office pickup counter.
                            </p>
                        </div>
                    </div>

                    <?php if (!empty($order['notes'])): ?>
                        <div style="margin-top: 20px; padding: 14px; background-color: var(--color-bg-subtle); border-radius: var(--radius-md); border-left: 4px solid var(--color-csu-gold);">
                            <span class="stat-card__title" style="display: block; margin-bottom: 4px;">Pickup Notes & Log</span>
                            <div style="font-size: 0.88rem; white-space: pre-wrap; color: var(--color-text-main);"><?= e($order['notes']) ?></div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- ── Right Column: Status Update & Actions ── -->
        <div class="no-print">
            <div class="card order-status-card">
                <div class="card__header">
                    <h3 class="card__title">Order Control & Actions</h3>
                </div>
                <div class="card__body">
                    <div style="margin-bottom: 18px;">
                        <span class="stat-card__meta">Payment Method</span>
                        <div style="font-weight: 700; font-size: 0.95rem; margin-top: 2px;">
                            <?= e($order['payment_method']) ?>
                        </div>
                        <div style="margin-top: 6px;">
                            Payment Status: <?= payment_status_badge($order['payment_status']) ?>
                        </div>
                    </div>

                    <?php if (!empty($allowed_next)): ?>
                        <form method="POST" action="orders.php">
                            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                            <input type="hidden" name="action" value="update_order_status">
                            <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">

                            <div class="form-group">
                                <label for="new_status" class="form-label">Advance Order Status</label>
                                <select name="new_status" id="new_status" class="form-select">
                                    <option value="">-- Keep Current Status (<?= e($order['order_status']) ?>) --</option>
                                    <?php foreach ($allowed_next as $st_opt): ?>
                                        <option value="<?= e($st_opt) ?>">
                                            &rarr; Advance to: <?= ucwords(str_replace('_', ' ', $st_opt)) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="form-group">
                                <label for="new_payment_status" class="form-label">Payment Status</label>
                                <select name="new_payment_status" id="new_payment_status" class="form-select">
                                    <option value="pending" <?= $order['payment_status'] === 'pending' ? 'selected' : '' ?>>Pending Payment</option>
                                    <option value="paid" <?= $order['payment_status'] === 'paid' ? 'selected' : '' ?>>Payment Verified (Paid)</option>
                                    <option value="refunded" <?= $order['payment_status'] === 'refunded' ? 'selected' : '' ?>>Refunded</option>
                                </select>
                            </div>

                            <div class="form-group">
                                <label for="admin_note" class="form-label">Add Fulfillment Note</label>
                                <textarea name="admin_note" id="admin_note" class="form-textarea" placeholder="e.g. Package bagged and placed on shelf B-3..."></textarea>
                                <div class="form-hint">Appended to official order audit record.</div>
                            </div>

                            <button type="submit" class="btn btn--primary" style="width: 100%;">
                                Save Status & Update
                            </button>
                        </form>
                    <?php else: ?>
                        <div style="padding: 14px; background-color: var(--color-bg-subtle); border-radius: var(--radius-md); text-align: center;">
                            <span class="badge <?= $order['order_status'] === 'completed' ? 'badge--success' : 'badge--danger' ?>">
                                <?= ucwords(str_replace('_', ' ', $order['order_status'])) ?>
                            </span>
                            <p style="font-size: 0.85rem; color: var(--color-text-muted); margin-top: 8px;">
                                This order is in a terminal status. No further state transitions are permitted.
                            </p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

    </div><!-- /.order-detail-grid -->

    <?php
    require_once __DIR__ . '/includes/views/footer.php';
    exit();
}

// ════════════════════════════════════════════════════════════════════════════
// LIST VIEW: Filter, Search, and Paginated Orders Table
// ════════════════════════════════════════════════════════════════════════════

// Request Filters
$filter_search  = trim($_GET['search'] ?? '');
$filter_status  = trim($_GET['status'] ?? 'all');
$filter_campus  = trim($_GET['campus'] ?? 'all');
$filter_payment = trim($_GET['payment'] ?? 'all');
$per_page       = safe_per_page($_GET['per_page'] ?? DEFAULT_PER_PAGE);
$page           = max(1, (int)($_GET['page'] ?? 1));

// Store manager scope locking
if (!$is_super_admin) {
    $filter_campus = $admin_campus;
}

// Build SQL Query & Where Conditions (using positional ? placeholders for PDO)
$where_parts  = [];
$bind_values  = [];

if (!empty($filter_search)) {
    $where_parts[]  = '(o.order_number LIKE ? OR u.full_name LIKE ? OR u.email LIKE ? OR u.student_id LIKE ?)';
    $q = '%' . $filter_search . '%';
    $bind_values  = array_merge($bind_values, [$q, $q, $q, $q]);
}

if ($filter_status !== 'all' && in_array($filter_status, ['pending', 'processing', 'ready_for_pickup', 'completed', 'cancelled'], true)) {
    $where_parts[]  = 'o.order_status = ?';
    $bind_values[]  = $filter_status;
}

if ($filter_campus !== 'all' && in_array($filter_campus, ['Main', 'Cabadbaran'], true)) {
    $where_parts[]  = 'o.pickup_campus = ?';
    $bind_values[]  = $filter_campus;
}

if ($filter_payment !== 'all' && in_array($filter_payment, ['pending', 'paid', 'refunded'], true)) {
    $where_parts[]  = 'o.payment_status = ?';
    $bind_values[]  = $filter_payment;
}

$where_sql = !empty($where_parts) ? 'WHERE ' . implode(' AND ', $where_parts) : '';

try {
    // Count total records for pagination
    $count_sql  = "SELECT COUNT(*) FROM orders o JOIN users u ON o.user_id = u.id {$where_sql}";
    $count_stmt = $pdo->prepare($count_sql);
    $count_stmt->execute($bind_values);
    $total_orders = (int) $count_stmt->fetchColumn();

    // Calculate pagination
    $pager = paginate($total_orders, $per_page, $page);

    // Fetch paginated order records
    $list_sql = "SELECT o.id, o.order_number, o.total_amount, o.payment_method, o.payment_status,
                   o.order_status, o.pickup_campus, o.created_at,
                   u.full_name AS customer_name, u.student_id, u.role AS customer_role,
                   (SELECT COUNT(*) FROM order_items WHERE order_id = o.id) AS items_count
            FROM orders o
            JOIN users u ON o.user_id = u.id
            {$where_sql}
            ORDER BY o.created_at DESC
            LIMIT ? OFFSET ?";

    $list_stmt   = $pdo->prepare($list_sql);
    $list_values = array_merge($bind_values, [(int)$pager['per_page'], (int)$pager['offset']]);
    $list_stmt->execute($list_values);
    $orders = $list_stmt->fetchAll();

    // Fetch status pill counts for quick filtering
    $status_counts = [];
    $st_stmt = $pdo->query('SELECT order_status, COUNT(*) AS cnt FROM orders GROUP BY order_status');
    while ($row = $st_stmt->fetch()) {
        $status_counts[$row['order_status']] = (int)$row['cnt'];
    }
} catch (PDOException $e) {
    error_log('[GP Collective] Orders list query error: ' . $e->getMessage());
    $total_orders  = 0;
    $pager         = paginate(0, $per_page, $page);
    $orders        = [];
    $status_counts = [];
    flash_set('error', 'Database error loading orders list.', 'error');
}

require_once __DIR__ . '/includes/views/header.php';
?>

<!-- ── Quick Status Pipeline Filter Chips ── -->
<div style="display: flex; gap: 10px; margin-bottom: 20px; flex-wrap: wrap;">
    <a href="orders.php" class="btn btn--sm <?= $filter_status === 'all' ? 'btn--primary' : 'btn--outline' ?>">
        All Orders (<?= array_sum($status_counts) ?>)
    </a>
    <a href="orders.php?status=pending" class="btn btn--sm <?= $filter_status === 'pending' ? 'btn--primary' : 'btn--outline' ?>">
        Pending (<?= $status_counts['pending'] ?? 0 ?>)
    </a>
    <a href="orders.php?status=processing" class="btn btn--sm <?= $filter_status === 'processing' ? 'btn--primary' : 'btn--outline' ?>">
        Processing (<?= $status_counts['processing'] ?? 0 ?>)
    </a>
    <a href="orders.php?status=ready_for_pickup" class="btn btn--sm <?= $filter_status === 'ready_for_pickup' ? 'btn--primary' : 'btn--outline' ?>">
        Ready for Pickup (<?= $status_counts['ready_for_pickup'] ?? 0 ?>)
    </a>
    <a href="orders.php?status=completed" class="btn btn--sm <?= $filter_status === 'completed' ? 'btn--primary' : 'btn--outline' ?>">
        Completed (<?= $status_counts['completed'] ?? 0 ?>)
    </a>
    <a href="orders.php?status=cancelled" class="btn btn--sm <?= $filter_status === 'cancelled' ? 'btn--primary' : 'btn--outline' ?>">
        Cancelled (<?= $status_counts['cancelled'] ?? 0 ?>)
    </a>
</div>

<!-- ── Search & Filter Form Bar ── -->
<div class="card" style="margin-bottom: 24px;">
    <div class="card__body" style="padding: 16px 20px;">
        <form method="GET" action="orders.php" class="filter-bar" style="margin-bottom: 0;">
            <!-- Search Query -->
            <div style="flex: 1; min-width: 220px;">
                <input type="text" name="search" class="form-control" placeholder="Search order #, student name, ID, or email..." value="<?= e($filter_search) ?>">
            </div>

            <!-- Status Filter -->
            <div style="min-width: 150px;">
                <select name="status" class="form-select">
                    <option value="all">All Statuses</option>
                    <option value="pending" <?= $filter_status === 'pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="processing" <?= $filter_status === 'processing' ? 'selected' : '' ?>>Processing</option>
                    <option value="ready_for_pickup" <?= $filter_status === 'ready_for_pickup' ? 'selected' : '' ?>>Ready for Pickup</option>
                    <option value="completed" <?= $filter_status === 'completed' ? 'selected' : '' ?>>Completed</option>
                    <option value="cancelled" <?= $filter_status === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                </select>
            </div>

            <!-- Campus Filter (Locked for store manager) -->
            <?php if ($is_super_admin): ?>
                <div style="min-width: 140px;">
                    <select name="campus" class="form-select">
                        <option value="all">All Campuses</option>
                        <option value="Main" <?= $filter_campus === 'Main' ? 'selected' : '' ?>>CSU Main</option>
                        <option value="Cabadbaran" <?= $filter_campus === 'Cabadbaran' ? 'selected' : '' ?>>CSU Cabadbaran</option>
                    </select>
                </div>
            <?php endif; ?>

            <!-- Payment Filter -->
            <div style="min-width: 130px;">
                <select name="payment" class="form-select">
                    <option value="all">All Payments</option>
                    <option value="pending" <?= $filter_payment === 'pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="paid" <?= $filter_payment === 'paid' ? 'selected' : '' ?>>Paid</option>
                    <option value="refunded" <?= $filter_payment === 'refunded' ? 'selected' : '' ?>>Refunded</option>
                </select>
            </div>

            <!-- Per Page -->
            <div style="width: 90px;">
                <select name="per_page" class="form-select">
                    <?php foreach (ALLOWED_PER_PAGE as $opt): ?>
                        <option value="<?= $opt ?>" <?= $per_page === $opt ? 'selected' : '' ?>><?= $opt ?>/pg</option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Filter Buttons -->
            <button type="submit" class="btn btn--primary">Filter</button>
            <?php if (!empty($filter_search) || $filter_status !== 'all' || ($is_super_admin && $filter_campus !== 'all') || $filter_payment !== 'all'): ?>
                <a href="orders.php" class="btn btn--outline" title="Clear all filters">Reset</a>
            <?php endif; ?>
        </form>
    </div>
</div>

<!-- ── Orders Table Card ── -->
<div class="card">
    <div class="card__header">
        <div>
            <h3 class="card__title">Order Records</h3>
            <p class="card__subtitle">Showing <?= count($orders) ?> of <?= $total_orders ?> total matching orders</p>
        </div>
    </div>

    <div class="table-wrapper">
        <table class="table">
            <thead>
                <tr>
                    <th>Order #</th>
                    <th>Customer Name</th>
                    <th>Campus</th>
                    <th>Items</th>
                    <th>Total Amount</th>
                    <th>Payment</th>
                    <th>Order Status</th>
                    <th>Date Placed</th>
                    <th style="text-align: right;">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($orders)): ?>
                    <tr>
                        <td colspan="9">
                            <div class="empty-state">
                                <p class="empty-state__title">No matching orders found</p>
                                <p class="empty-state__desc">Try modifying your search criteria or clearing current status filters.</p>
                                <a href="orders.php" class="btn btn--outline btn--sm">View All Orders</a>
                            </div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($orders as $o): ?>
                        <tr>
                            <td>
                                <a href="orders.php?id=<?= (int)$o['id'] ?>" class="table-code">
                                    <?= e($o['order_number']) ?>
                                </a>
                            </td>
                            <td>
                                <div><strong><?= e($o['customer_name']) ?></strong></div>
                                <div style="font-size: 0.78rem; color: var(--color-text-muted);">
                                    <?= e($o['student_id']) ?> &bull; <?= role_badge($o['customer_role']) ?>
                                </div>
                            </td>
                            <td><?= campus_badge($o['pickup_campus']) ?></td>
                            <td>
                                <span class="badge badge--neutral"><?= (int)$o['items_count'] ?> item<?= (int)$o['items_count'] !== 1 ? 's' : '' ?></span>
                            </td>
                            <td>
                                <strong><?= format_currency((float)$o['total_amount']) ?></strong>
                            </td>
                            <td>
                                <div><?= payment_status_badge($o['payment_status']) ?></div>
                                <div style="font-size: 0.75rem; color: var(--color-text-muted); margin-top: 2px;">
                                    <?= e($o['payment_method']) ?>
                                </div>
                            </td>
                            <td><?= order_status_badge($o['order_status']) ?></td>
                            <td>
                                <div title="<?= e($o['created_at']) ?>"><?= format_date($o['created_at']) ?></div>
                                <div style="font-size: 0.75rem; color: var(--color-text-muted);"><?= time_ago($o['created_at']) ?></div>
                            </td>
                            <td style="text-align: right;">
                                <a href="orders.php?id=<?= (int)$o['id'] ?>" class="btn btn--outline btn--sm">
                                    View / Update &rarr;
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- ── Pagination ── -->
    <?php if ($pager['total_pages'] > 1): ?>
        <div class="card__footer" style="background-color: var(--color-bg-surface); padding: 0 24px 20px;">
            <?= pagination_links($pager, $_GET) ?>
        </div>
    <?php endif; ?>
</div>

<?php
require_once __DIR__ . '/includes/views/footer.php';
?>
