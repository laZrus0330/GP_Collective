<?php
declare(strict_types=1);

/**
 * admin/activity_log.php — Immutable System Audit Trail
 * ───────────────────────────────────────────────────────
 * Records and displays all state-changing administrator actions
 * across orders, catalog, user accounts, and security settings.
 */

require_once __DIR__ . '/includes/auth_guard.php';

$page_title  = 'Activity Log';
$active_page = 'activity_log';

// ── 1. Filters & Search Parameters ───────────────────────────────────────────
$filter_search = trim($_GET['search'] ?? '');
$filter_target = whitelisted($_GET['target'] ?? 'all', ['all', 'order', 'product', 'user', 'review', 'admin', 'category'], 'all');
$filter_admin  = safe_id($_GET['admin_id'] ?? 0);
$per_page      = safe_per_page($_GET['per_page'] ?? DEFAULT_PER_PAGE);
$page          = max(1, (int)($_GET['page'] ?? 1));

// Build Query with positional ? placeholders for PDO
$where_parts = [];
$bind_values = [];

if (!empty($filter_search)) {
    $where_parts[] = '(l.detail LIKE ? OR l.action LIKE ? OR a.username LIKE ? OR a.full_name LIKE ?)';
    $q = '%' . $filter_search . '%';
    $bind_values = array_merge($bind_values, [$q, $q, $q, $q]);
}

if ($filter_target !== 'all') {
    $where_parts[] = 'l.target_type = ?';
    $bind_values[] = $filter_target;
}

if ($filter_admin > 0) {
    $where_parts[] = 'l.admin_id = ?';
    $bind_values[] = $filter_admin;
}

$where_sql = !empty($where_parts) ? 'WHERE ' . implode(' AND ', $where_parts) : '';

try {
    // Count total
    $count_sql = "SELECT COUNT(*)
                  FROM admin_activity_log l
                  JOIN admins a ON l.admin_id = a.id
                  {$where_sql}";
    $count_stmt = $pdo->prepare($count_sql);
    $count_stmt->execute($bind_values);
    $total_logs = (int) $count_stmt->fetchColumn();

    // Pagination
    $pager = paginate($total_logs, $per_page, $page);

    // Fetch logs
    $list_sql = "SELECT l.*,
                   a.username, a.full_name AS admin_name, a.role AS admin_role, a.campus AS admin_campus
            FROM admin_activity_log l
            JOIN admins a ON l.admin_id = a.id
            {$where_sql}
            ORDER BY l.created_at DESC
            LIMIT ? OFFSET ?";

    $list_stmt = $pdo->prepare($list_sql);
    $exec_values = array_merge($bind_values, [(int)$pager['per_page'], (int)$pager['offset']]);
    $list_stmt->execute($exec_values);
    $logs = $list_stmt->fetchAll();

    // Quick Overview Stats
    $total_all_logs = (int) $pdo->query('SELECT COUNT(*) FROM admin_activity_log')->fetchColumn();
    $order_events   = (int) $pdo->query("SELECT COUNT(*) FROM admin_activity_log WHERE target_type = 'order'")->fetchColumn();
    $product_events = (int) $pdo->query("SELECT COUNT(*) FROM admin_activity_log WHERE target_type = 'product'")->fetchColumn();
    $user_events    = (int) $pdo->query("SELECT COUNT(*) FROM admin_activity_log WHERE target_type IN ('user', 'admin')")->fetchColumn();

    // Admins list for select filter
    $adm_stmt = $pdo->query('SELECT id, username, full_name FROM admins ORDER BY username ASC');
    $admins_dropdown = $adm_stmt->fetchAll();
} catch (PDOException $e) {
    error_log('[GP Collective] activity_log query failure: ' . $e->getMessage());
    $total_logs      = 0;
    $pager           = paginate(0, $per_page, $page);
    $logs            = [];
    $total_all_logs  = 0;
    $order_events    = 0;
    $product_events  = 0;
    $user_events     = 0;
    $admins_dropdown = [];
    flash_set('error', 'Database error loading activity logs.', 'error');
}

// Helper: Action Badge styling
$action_badge = static function(string $action): string {
    $class = 'badge--neutral';
    if (str_starts_with($action, 'order_'))   $class = 'badge--info';
    if (str_starts_with($action, 'product_')) $class = 'badge--primary';
    if (str_starts_with($action, 'user_'))    $class = 'badge--warning';
    if (str_starts_with($action, 'admin_'))   $class = 'badge--danger';
    if (str_starts_with($action, 'review_'))  $class = 'badge--neutral';

    $clean = ucwords(str_replace('_', ' ', $action));
    return '<span class="badge ' . $class . '">' . e($clean) . '</span>';
};

require_once __DIR__ . '/includes/views/header.php';
?>

<!-- ── Audit Log Metrics Grid ── -->
<div class="stats-grid">
    <div class="stat-card">
        <span class="stat-card__title">Total Audit Entries</span>
        <div class="stat-card__value"><?= $total_all_logs ?></div>
        <div class="stat-card__meta">Recorded administrative operations</div>
    </div>

    <div class="stat-card">
        <span class="stat-card__title">Order Status Events</span>
        <div class="stat-card__value" style="color: var(--color-info);"><?= $order_events ?></div>
        <div class="stat-card__meta">Fulfillment and pickup progressions</div>
    </div>

    <div class="stat-card">
        <span class="stat-card__title">Inventory Events</span>
        <div class="stat-card__value" style="color: var(--color-primary);"><?= $product_events ?></div>
        <div class="stat-card__meta">Stock updates, creations, and archiving</div>
    </div>

    <div class="stat-card">
        <span class="stat-card__title">Account &amp; Security Events</span>
        <div class="stat-card__value" style="color: var(--color-warning);"><?= $user_events ?></div>
        <div class="stat-card__meta">User suspensions and staff changes</div>
    </div>
</div>

<!-- ── Search & Filter Controls ── -->
<div class="card" style="margin-bottom: 24px;">
    <div class="card__body" style="padding: 16px 20px;">
        <form method="GET" action="activity_log.php" class="filter-bar" style="margin-bottom: 0;">
            <div style="flex: 1; min-width: 220px;">
                <input type="text" name="search" class="form-control" placeholder="Search audit details, administrator, or action..." value="<?= e($filter_search) ?>">
            </div>

            <div style="min-width: 150px;">
                <select name="target" class="form-select">
                    <option value="all">All Entity Types</option>
                    <option value="order" <?= $filter_target === 'order' ? 'selected' : '' ?>>Orders</option>
                    <option value="product" <?= $filter_target === 'product' ? 'selected' : '' ?>>Products</option>
                    <option value="user" <?= $filter_target === 'user' ? 'selected' : '' ?>>Customers</option>
                    <option value="review" <?= $filter_target === 'review' ? 'selected' : '' ?>>Reviews</option>
                    <option value="admin" <?= $filter_target === 'admin' ? 'selected' : '' ?>>Staff / Admins</option>
                    <option value="category" <?= $filter_target === 'category' ? 'selected' : '' ?>>Categories</option>
                </select>
            </div>

            <div style="min-width: 160px;">
                <select name="admin_id" class="form-select">
                    <option value="0">All Staff Members</option>
                    <?php foreach ($admins_dropdown as $adm): ?>
                        <option value="<?= (int)$adm['id'] ?>" <?= $filter_admin === (int)$adm['id'] ? 'selected' : '' ?>>
                            <?= e($adm['username']) ?> (<?= e($adm['full_name']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div style="width: 90px;">
                <select name="per_page" class="form-select">
                    <?php foreach (ALLOWED_PER_PAGE as $opt): ?>
                        <option value="<?= $opt ?>" <?= $per_page === $opt ? 'selected' : '' ?>><?= $opt ?>/pg</option>
                    <?php endforeach; ?>
                </select>
            </div>

            <button type="submit" class="btn btn--primary">Filter</button>
            <?php if (!empty($filter_search) || $filter_target !== 'all' || $filter_admin > 0): ?>
                <a href="activity_log.php" class="btn btn--outline">Reset</a>
            <?php endif; ?>
        </form>
    </div>
</div>

<!-- ── Audit Log Table ── -->
<div class="card">
    <div class="card__header">
        <div>
            <h3 class="card__title">Administrative Activity Audit Log</h3>
            <p class="card__subtitle">Showing <?= count($logs) ?> of <?= $total_logs ?> recorded events</p>
        </div>
    </div>

    <div class="table-wrapper">
        <table class="table">
            <thead>
                <tr>
                    <th style="width: 150px;">Timestamp</th>
                    <th style="width: 160px;">Operator</th>
                    <th style="width: 140px;">Action</th>
                    <th style="width: 110px;">Target</th>
                    <th>Audit Details</th>
                    <th style="width: 110px; text-align: right;">IP Address</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)): ?>
                    <tr>
                        <td colspan="6">
                            <div class="empty-state">
                                <p class="empty-state__title">No activity logs found</p>
                                <p class="empty-state__desc">Try modifying your search or filter parameters.</p>
                                <a href="activity_log.php" class="btn btn--outline btn--sm">View Full Log</a>
                            </div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($logs as $l): ?>
                        <tr>
                            <td>
                                <div title="<?= e($l['created_at']) ?>"><?= format_datetime($l['created_at']) ?></div>
                                <div style="font-size: 0.75rem; color: var(--color-text-muted);"><?= time_ago($l['created_at']) ?></div>
                            </td>

                            <td>
                                <div><strong><?= e($l['username']) ?></strong></div>
                                <div style="font-size: 0.75rem; color: var(--color-text-muted); margin-top: 2px;">
                                    <?= role_badge($l['admin_role']) ?>
                                    <?= campus_badge($l['admin_campus']) ?>
                                </div>
                            </td>

                            <td>
                                <?= $action_badge($l['action']) ?>
                            </td>

                            <td>
                                <?php if (!empty($l['target_type']) && !empty($l['target_id'])): ?>
                                    <?php
                                    $link = null;
                                    $label = ucfirst($l['target_type']) . ' #' . $l['target_id'];
                                    if ($l['target_type'] === 'order')    $link = 'orders.php?id=' . (int)$l['target_id'];
                                    if ($l['target_type'] === 'product')  $link = 'products.php?action=edit&id=' . (int)$l['target_id'];
                                    if ($l['target_type'] === 'user')     $link = 'customers.php?id=' . (int)$l['target_id'];
                                    if ($l['target_type'] === 'category') $link = 'categories.php?edit=' . (int)$l['target_id'];
                                    ?>
                                    <?php if ($link): ?>
                                        <a href="<?= e($link) ?>" class="table-code" style="font-size: 0.8rem;">
                                            <?= e($label) ?>
                                        </a>
                                    <?php else: ?>
                                        <span class="table-code" style="font-size: 0.8rem;"><?= e($label) ?></span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span style="color: var(--color-text-muted); font-size: 0.82rem;">System</span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <div style="font-size: 0.88rem; line-height: 1.4; color: var(--color-text-main);">
                                    <?= e($l['detail'] ?? '—') ?>
                                </div>
                            </td>

                            <td style="text-align: right;">
                                <span class="table-code" style="font-size: 0.78rem; color: var(--color-text-muted);">
                                    <?= e($l['ip_address'] ?? '—') ?>
                                </span>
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
