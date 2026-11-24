<?php
declare(strict_types=1);

/**
 * admin/overview.php — Store Performance & Executive Overview
 * ───────────────────────────────────────────────────────────
 * High-level command center for GP Collective store managers.
 * Provides interactive KPI cards, 1-click status advancement,
 * quick inventory restocking, and campus distribution analytics.
 */

require_once __DIR__ . '/includes/auth_guard.php';

$page_title  = 'Overview';
$active_page = 'overview';

// ── 1. POST: Handle Quick Actions (Order Advancement & Restock) ───────────────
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
                flash_set('error', 'Order not found.', 'error');
                redirect('overview.php');
            }

            if (!can_transition($order['order_status'], $new_status)) {
                flash_set('error', "Cannot advance order from {$order['order_status']} to {$new_status}.", 'error');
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

            flash_set('success', "Order {$order['order_number']} is now " . ucwords(str_replace('_', ' ', $new_status)) . "!", 'success');
        } catch (PDOException $e) {
            error_log('[GP Collective] Quick advance error: ' . $e->getMessage());
            flash_set('error', 'Database error updating order status.', 'error');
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

                flash_set('success', "Restocked +{$add_qty} units for '{$prod['name']}' (total stock: {$new_stock}).", 'success');
            }
        } catch (PDOException $e) {
            error_log('[GP Collective] Quick restock error: ' . $e->getMessage());
            flash_set('error', 'Database error updating stock.', 'error');
        }
        redirect('overview.php');
    }
}

// ── 2. Fetch Aggregated Store Metrics (SQL Driven) ───────────────────────────
$total_revenue     = 0.00;
$total_orders      = 0;
$status_counts     = [
    'pending'          => 0,
    'processing'       => 0,
    'ready_for_pickup' => 0,
    'completed'        => 0,
    'cancelled'        => 0,
];
$low_stock_count   = 0;
$active_users      = 0;
$campus_summary    = [
    'Main'       => ['orders' => 0, 'revenue' => 0.00],
    'Cabadbaran' => ['orders' => 0, 'revenue' => 0.00],
];
$recent_orders     = [];
$low_stock_items   = [];
$recent_activities = [];

try {
    // Metric 1: Order Status Counts & Completed Revenue
    $stmt1 = $pdo->query(
        "SELECT order_status, 
                COUNT(*) AS cnt, 
                COALESCE(SUM(CASE WHEN order_status = 'completed' THEN total_amount ELSE 0 END), 0) AS revenue
         FROM orders
         GROUP BY order_status"
    );
    while ($row = $stmt1->fetch()) {
        $st  = $row['order_status'];
        $cnt = (int) $row['cnt'];
        $total_orders += $cnt;
        if (isset($status_counts[$st])) {
            $status_counts[$st] = $cnt;
        }
        if ($st === 'completed') {
            $total_revenue = (float) $row['revenue'];
        }
    }

    // Metric 2: Low Stock Products Count
    $low_stock_count = (int) $pdo->query(
        "SELECT COUNT(*) 
         FROM products 
         WHERE stock_quantity <= low_stock_threshold 
           AND is_archived = 0"
    )->fetchColumn();

    // Metric 3: Active Registered Customers
    $active_users = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE status = 'active'")->fetchColumn();

    // Metric 4: Campus Order & Revenue Breakdown
    $stmt4 = $pdo->query(
        "SELECT pickup_campus,
                COUNT(*) AS order_cnt,
                COALESCE(SUM(CASE WHEN order_status = 'completed' THEN total_amount ELSE 0 END), 0) AS campus_revenue
         FROM orders
         GROUP BY pickup_campus"
    );
    while ($row = $stmt4->fetch()) {
        $cp = $row['pickup_campus'];
        if (isset($campus_summary[$cp])) {
            $campus_summary[$cp]['orders']  = (int) $row['order_cnt'];
            $campus_summary[$cp]['revenue'] = (float) $row['campus_revenue'];
        }
    }

    // Metric 5: Recent 8 Orders
    $stmt5 = $pdo->query(
        "SELECT o.id, o.order_number, o.total_amount, o.payment_method, 
                o.payment_status, o.order_status, o.pickup_campus, o.created_at,
                u.full_name AS customer_name, u.role AS customer_role
         FROM orders o
         JOIN users u ON o.user_id = u.id
         ORDER BY o.created_at DESC
         LIMIT 8"
    );
    $recent_orders = $stmt5->fetchAll();

    // Metric 6: Critical Low Stock Items (Top 5)
    $stmt6 = $pdo->query(
        "SELECT p.id, p.name, p.price, p.stock_quantity, p.low_stock_threshold, p.campus,
                c.name AS category_name
         FROM products p
         LEFT JOIN categories c ON p.category_id = c.id
         WHERE p.stock_quantity <= p.low_stock_threshold 
           AND p.is_archived = 0
         ORDER BY p.stock_quantity ASC, p.name ASC
         LIMIT 5"
    );
    $low_stock_items = $stmt6->fetchAll();

    // Metric 7: Recent Administrative Audit Trail
    $stmt7 = $pdo->query(
        "SELECT l.id, l.action, l.target_type, l.target_id, l.detail, l.created_at,
                a.username, a.full_name
         FROM admin_activity_log l
         JOIN admins a ON l.admin_id = a.id
         ORDER BY l.created_at DESC
         LIMIT 6"
    );
    $recent_activities = $stmt7->fetchAll();
} catch (PDOException $e) {
    error_log('[GP Collective] Overview metrics query error: ' . $e->getMessage());
}

// Compute campus percentages for progress visualization
$total_campus_orders = max(1, $campus_summary['Main']['orders'] + $campus_summary['Cabadbaran']['orders']);
$main_pct            = round(($campus_summary['Main']['orders'] / $total_campus_orders) * 100);
$cab_pct             = 100 - $main_pct;

require_once __DIR__ . '/includes/views/header.php';
?>

<!-- ── Welcome Hero Banner with Functional Quick Action Buttons ── -->
<div class="overview-welcome">
    <div>
        <h2 class="overview-welcome__title">Welcome back, <?= e($current_admin['full_name'] ?? 'Admin') ?></h2>
        <p class="overview-welcome__desc">
            Campus Store command center for Caraga State University &bull; Scope: 
            <strong>CSU <?= e($current_admin['campus'] ?? 'Main') ?></strong>
        </p>
    </div>
    <div class="overview-welcome__meta">
        <a href="products.php?action=create" class="btn btn--gold btn--sm">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                <line x1="12" y1="5" x2="12" y2="19"></line>
                <line x1="5" y1="12" x2="19" y2="12"></line>
            </svg>
            <span>+ Add Merchandise</span>
        </a>

        <a href="orders.php" class="btn btn--welcome-outline btn--sm">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="9" cy="21" r="1"></circle>
                <circle cx="20" cy="21" r="1"></circle>
                <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path>
            </svg>
            <span>View Orders</span>
        </a>

        <a href="../index.php" target="_blank" class="btn btn--welcome-outline btn--sm" title="Open Student Storefront in New Tab">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path>
                <polyline points="15 3 21 3 21 9"></polyline>
                <line x1="10" y1="14" x2="21" y2="3"></line>
            </svg>
            <span>Storefront ↗</span>
        </a>
    </div>
</div>

<!-- ── Key Performance Indicators (Interactive Clickable KPI Cards) ── -->
<div class="stats-grid">
    <!-- Revenue Card -->
    <a href="orders.php?status=completed" class="stat-card stat-card--revenue" title="Click to view all fulfilled orders">
        <div class="stat-card__header">
            <span class="stat-card__title">Completed Revenue</span>
            <div class="stat-card__icon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <line x1="12" y1="1" x2="12" y2="23"></line>
                    <path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path>
                </svg>
            </div>
        </div>
        <div class="stat-card__value"><?= format_currency($total_revenue) ?></div>
        <div class="stat-card__meta">
            View <?= (int) $status_counts['completed'] ?> fulfilled orders &rarr;
        </div>
    </a>

    <!-- Pending Action Card -->
    <a href="orders.php?status=pending" class="stat-card stat-card--pending" title="Click to view pending orders">
        <div class="stat-card__header">
            <span class="stat-card__title">Pending Orders</span>
            <div class="stat-card__icon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="10"></circle>
                    <polyline points="12 6 12 12 16 14"></polyline>
                </svg>
            </div>
        </div>
        <div class="stat-card__value"><?= (int) $status_counts['pending'] ?></div>
        <div class="stat-card__meta">
            <?php if ($status_counts['pending'] > 0): ?>
                Review pending orders &rarr;
            <?php else: ?>
                All orders acknowledged &rarr;
            <?php endif; ?>
        </div>
    </a>

    <!-- Ready for Pickup Card -->
    <a href="orders.php?status=ready_for_pickup" class="stat-card stat-card--pickup" title="Click to view pickup queue">
        <div class="stat-card__header">
            <span class="stat-card__title">Ready for Pickup</span>
            <div class="stat-card__icon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path>
                    <circle cx="12" cy="10" r="3"></circle>
                </svg>
            </div>
        </div>
        <div class="stat-card__value"><?= (int) $status_counts['ready_for_pickup'] ?></div>
        <div class="stat-card__meta">
            Manage pickup counter &rarr;
        </div>
    </a>

    <!-- Low Stock Inventory Card -->
    <a href="products.php?filter=low_stock" class="stat-card stat-card--alerts" title="Click to view low stock products">
        <div class="stat-card__header">
            <span class="stat-card__title">Low Stock Alerts</span>
            <div class="stat-card__icon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
                    <line x1="12" y1="9" x2="12" y2="13"></line>
                    <line x1="12" y1="17" x2="12.01" y2="17"></line>
                </svg>
            </div>
        </div>
        <div class="stat-card__value"><?= $low_stock_count ?></div>
        <div class="stat-card__meta">
            <?php if ($low_stock_count > 0): ?>
                Items need restocking &rarr;
            <?php else: ?>
                Inventory healthy &rarr;
            <?php endif; ?>
        </div>
    </a>
</div>

<!-- ── Main Grid Layout ── -->
<div class="overview-grid">

    <!-- ── Left Column (Recent Orders & Low Stock) ── -->
    <div class="overview-grid__main">

        <!-- Recent Orders Card with Functional Action Controls -->
        <div class="card">
            <div class="card__header">
                <div>
                    <h3 class="card__title">Recent Purchase Orders</h3>
                    <p class="card__subtitle">Latest campus pickup transactions</p>
                </div>
                <div style="display: flex; gap: 8px;">
                    <a href="orders.php?status=pending" class="btn btn--outline btn--sm">Pending (<?= $status_counts['pending'] ?>)</a>
                    <a href="orders.php" class="btn btn--secondary btn--sm">View All Orders</a>
                </div>
            </div>

            <div class="table-wrapper">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Order #</th>
                            <th>Customer</th>
                            <th>Campus</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Date</th>
                            <th style="text-align: right; min-width: 170px;">Fulfillment Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recent_orders)): ?>
                            <tr>
                                <td colspan="7">
                                    <div class="empty-state">
                                        <p class="empty-state__title">No orders found</p>
                                        <p class="empty-state__desc">Orders placed by CSU students and faculty will appear here.</p>
                                    </div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($recent_orders as $ord): ?>
                                <?php
                                $st = $ord['order_status'];
                                $next_btn = null;
                                if ($st === 'pending') {
                                    $next_btn = ['to' => 'processing', 'label' => 'Process Order', 'class' => 'btn--primary'];
                                } elseif ($st === 'processing') {
                                    $next_btn = ['to' => 'ready_for_pickup', 'label' => 'Ready for Pickup', 'class' => 'btn--primary'];
                                } elseif ($st === 'ready_for_pickup') {
                                    $next_btn = ['to' => 'completed', 'label' => 'Complete Pickup', 'class' => 'btn--primary'];
                                }
                                ?>
                                <tr>
                                    <td>
                                        <a href="orders.php?id=<?= (int)$ord['id'] ?>" class="table-code">
                                            <?= e($ord['order_number']) ?>
                                        </a>
                                    </td>
                                    <td>
                                        <strong><?= e($ord['customer_name']) ?></strong>
                                    </td>
                                    <td>
                                        <?= campus_badge($ord['pickup_campus']) ?>
                                    </td>
                                    <td>
                                        <strong><?= format_currency((float)$ord['total_amount']) ?></strong>
                                    </td>
                                    <td>
                                        <?= order_status_badge($ord['order_status']) ?>
                                    </td>
                                    <td>
                                        <span title="<?= e($ord['created_at']) ?>"><?= time_ago($ord['created_at']) ?></span>
                                    </td>
                                    <td style="text-align: right;">
                                        <div style="display: inline-flex; gap: 6px; align-items: center;">
                                            <!-- 1-Click Quick Advance Action Button -->
                                            <?php if ($next_btn): ?>
                                                <form method="POST" action="overview.php" style="display: inline;">
                                                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                                    <input type="hidden" name="action" value="quick_advance_order">
                                                    <input type="hidden" name="order_id" value="<?= (int)$ord['id'] ?>">
                                                    <input type="hidden" name="new_status" value="<?= e($next_btn['to']) ?>">
                                                    <button type="submit" class="btn <?= $next_btn['class'] ?> btn--sm" title="Advance order status with 1 click">
                                                        <?= e($next_btn['label']) ?>
                                                    </button>
                                                </form>
                                            <?php endif; ?>

                                            <a href="orders.php?id=<?= (int)$ord['id'] ?>" class="btn btn--outline btn--sm" title="View complete order details & packing slip">
                                                Details
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Low Stock Warning Card with 1-Click Restock Functionality -->
        <div class="card">
            <div class="card__header">
                <div>
                    <h3 class="card__title">Low Stock Inventory Alerts</h3>
                    <p class="card__subtitle">Items at or below restocking threshold</p>
                </div>
                <div style="display: flex; gap: 8px;">
                    <a href="products.php?action=create" class="btn btn--primary btn--sm">+ Add Product</a>
                    <a href="products.php" class="btn btn--secondary btn--sm">Manage Catalog</a>
                </div>
            </div>

            <div class="table-wrapper">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Product Name</th>
                            <th>Category</th>
                            <th>Stock Left</th>
                            <th>Threshold</th>
                            <th style="text-align: right; min-width: 160px;">Inventory Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($low_stock_items)): ?>
                            <tr>
                                <td colspan="5">
                                    <div class="empty-state">
                                        <p class="empty-state__title">All stocks optimal</p>
                                        <p class="empty-state__desc">No products are currently below their minimum threshold.</p>
                                    </div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($low_stock_items as $item): ?>
                                <?php $is_out = ((int)$item['stock_quantity'] === 0); ?>
                                <tr>
                                    <td>
                                        <a href="products.php?action=edit&id=<?= (int)$item['id'] ?>" style="font-weight: 600;">
                                            <?= e($item['name']) ?>
                                        </a>
                                        <div style="font-size: 0.75rem; color: var(--color-text-muted);">
                                            <?= campus_badge($item['campus']) ?>
                                        </div>
                                    </td>
                                    <td><?= e($item['category_name'] ?? 'Uncategorized') ?></td>
                                    <td>
                                        <?php if ($is_out): ?>
                                            <span class="badge badge--danger">Out of Stock (0)</span>
                                        <?php else: ?>
                                            <span class="badge badge--warning"><?= (int)$item['stock_quantity'] ?> left</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= (int)$item['low_stock_threshold'] ?> units</td>
                                    <td style="text-align: right;">
                                        <div style="display: inline-flex; gap: 6px; align-items: center;">
                                            <!-- 1-Click Quick Restock Buttons -->
                                            <form method="POST" action="overview.php" style="display: inline;">
                                                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                                <input type="hidden" name="action" value="quick_restock">
                                                <input type="hidden" name="product_id" value="<?= (int)$item['id'] ?>">
                                                <input type="hidden" name="add_qty" value="10">
                                                <button type="submit" class="btn btn--outline btn--sm" style="color: var(--color-primary); font-weight: 600;" title="Instantly add 10 units to inventory">
                                                    +10 Units
                                                </button>
                                            </form>

                                            <a href="products.php?action=edit&id=<?= (int)$item['id'] ?>" class="btn btn--outline btn--sm" title="Edit full product details">
                                                Edit &rarr;
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div><!-- /.overview-grid__main -->

    <!-- ── Right Column (Campus Performance & Audit Log) ── -->
    <div class="overview-grid__side">

        <!-- Campus Distribution Card with Direct Filter Links -->
        <div class="card">
            <div class="card__header">
                <h3 class="card__title">Campus Distribution</h3>
            </div>
            <div class="card__body">
                <!-- CSU Main Campus -->
                <div class="campus-stat-bar">
                    <div class="campus-stat-bar__label">
                        <span>CSU Main Campus</span>
                        <span><?= $campus_summary['Main']['orders'] ?> orders (<?= $main_pct ?>%)</span>
                    </div>
                    <div class="progress-track">
                        <div class="progress-fill progress-fill--main" style="width: <?= $main_pct ?>%;"></div>
                    </div>
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <span class="stat-card__meta">Revenue: <strong><?= format_currency($campus_summary['Main']['revenue']) ?></strong></span>
                        <a href="orders.php?campus=Main" class="btn btn--outline btn--sm" style="padding: 3px 9px; font-size: 0.74rem;">Filter Main &rarr;</a>
                    </div>
                </div>

                <!-- CSU Cabadbaran Campus -->
                <div class="campus-stat-bar">
                    <div class="campus-stat-bar__label">
                        <span>CSU Cabadbaran Campus</span>
                        <span><?= $campus_summary['Cabadbaran']['orders'] ?> orders (<?= $cab_pct ?>%)</span>
                    </div>
                    <div class="progress-track">
                        <div class="progress-fill progress-fill--cabadbaran" style="width: <?= $cab_pct ?>%;"></div>
                    </div>
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <span class="stat-card__meta">Revenue: <strong><?= format_currency($campus_summary['Cabadbaran']['revenue']) ?></strong></span>
                        <a href="orders.php?campus=Cabadbaran" class="btn btn--outline btn--sm" style="padding: 3px 9px; font-size: 0.74rem;">Filter Cab &rarr;</a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Order Status Pipeline Card with Clickable Navigation -->
        <div class="card">
            <div class="card__header">
                <h3 class="card__title">Order Status Pipeline</h3>
                <a href="orders.php" class="btn btn--outline btn--sm">All (<?= $total_orders ?>)</a>
            </div>
            <div class="card__body">
                <div class="status-pill-grid">
                    <a href="orders.php?status=pending" class="status-pill-card status-pill-card--pending" title="Click to view pending orders">
                        <span class="status-pill-card__count"><?= (int)$status_counts['pending'] ?></span>
                        <span class="status-pill-card__label">Pending <span>&rarr;</span></span>
                    </a>
                    <a href="orders.php?status=processing" class="status-pill-card status-pill-card--processing" title="Click to view processing orders">
                        <span class="status-pill-card__count"><?= (int)$status_counts['processing'] ?></span>
                        <span class="status-pill-card__label">Processing <span>&rarr;</span></span>
                    </a>
                    <a href="orders.php?status=ready_for_pickup" class="status-pill-card status-pill-card--pickup" title="Click to view orders for pickup">
                        <span class="status-pill-card__count"><?= (int)$status_counts['ready_for_pickup'] ?></span>
                        <span class="status-pill-card__label">For Pickup <span>&rarr;</span></span>
                    </a>
                    <a href="orders.php?status=completed" class="status-pill-card status-pill-card--completed" title="Click to view completed orders">
                        <span class="status-pill-card__count"><?= (int)$status_counts['completed'] ?></span>
                        <span class="status-pill-card__label">Completed <span>&rarr;</span></span>
                    </a>
                </div>
            </div>
        </div>

        <!-- Recent Activity Audit Feed -->
        <div class="card">
            <div class="card__header">
                <h3 class="card__title">Recent Activity</h3>
                <a href="activity_log.php" class="btn btn--outline btn--sm">View Full Log</a>
            </div>
            <div class="card__body" style="padding-top: 8px;">
                <?php if (empty($recent_activities)): ?>
                    <p class="stat-card__meta" style="padding: 12px 0;">No logged actions recorded yet.</p>
                <?php else: ?>
                    <ul class="activity-feed">
                        <?php foreach ($recent_activities as $act): ?>
                            <li class="activity-feed__item">
                                <div class="activity-feed__icon">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <polyline points="20 6 9 17 4 12"></polyline>
                                    </svg>
                                </div>
                                <div class="activity-feed__content">
                                    <div class="activity-feed__title">
                                        <strong><?= e($act['username']) ?></strong>: <?= e($act['detail'] ?? $act['action']) ?>
                                    </div>
                                    <div class="activity-feed__meta">
                                        <span class="badge badge--neutral"><?= e(str_replace('_', ' ', $act['action'])) ?></span>
                                        <span>&bull;</span>
                                        <span><?= time_ago($act['created_at']) ?></span>
                                    </div>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>

    </div><!-- /.overview-grid__side -->

</div><!-- /.overview-grid -->

<?php
require_once __DIR__ . '/includes/views/footer.php';
?>
