<?php
declare(strict_types=1);

/**
 * admin/customers.php — CSU Campus Customer Accounts & Profiles
 * ─────────────────────────────────────────────────────────────
 * User directory for CSU students, faculty, and staff.
 * View order histories, lifetime campus spend, and account
 * suspension/reactivation controls.
 */

require_once __DIR__ . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/includes/services/crypto.php';

$page_title  = 'Customers';
$active_page = 'customers';

$is_super_admin = ($current_admin['role'] === 'super_admin');
$admin_campus   = $current_admin['campus'] ?? 'Main';

// ── 1. POST: Handle Status Changes (Suspend / Reactivate) ────────────────────
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_check();

    $action = trim($_POST['action'] ?? '');

    if ($action === 'toggle_status') {
        $user_id = safe_id($_POST['user_id'] ?? 0);
        $reason  = trim($_POST['reason'] ?? '');

        try {
            $stmt = $pdo->prepare('SELECT id, full_name, student_id, status FROM users WHERE id = ? LIMIT 1');
            $stmt->execute([$user_id]);
            $user = $stmt->fetch();

            if (!$user) {
                flash_set('error', 'User account not found.', 'error');
                redirect('customers.php');
            }

            $current_st = $user['status'];
            $new_st     = ($current_st === 'active') ? 'suspended' : 'active';

            $upd = $pdo->prepare('UPDATE users SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
            $upd->execute([$new_st, $user_id]);

            $action_key = ($new_st === 'suspended') ? 'user_suspended' : 'user_reactivated';
            $detail_msg = "Account for {$user['full_name']} ({$user['student_id']}) changed from {$current_st} to {$new_st}.";
            if (!empty($reason)) {
                $detail_msg .= " Reason: {$reason}";
            }

            log_activity($pdo, $action_key, 'user', $user_id, $detail_msg);

            $label = ($new_st === 'suspended') ? 'suspended' : 'reactivated';
            flash_set('success', "Account for {$user['full_name']} was successfully {$label}.", 'success');

            if (isset($_GET['id']) && (int)$_GET['id'] === $user_id) {
                redirect('customers.php?id=' . $user_id);
            }
        } catch (PDOException $e) {
            error_log('[GP Collective] User status update error: ' . $e->getMessage());
            flash_set('error', 'Database error updating user account status.', 'error');
        }
        redirect('customers.php');
    }
}

// ── 2. Determine Mode: Customer Profile Detail vs List Directory ─────────────
$user_id = safe_id($_GET['id'] ?? null);

if ($user_id > 0) {
    // ════════════════════════════════════════════════════════════════════════
    // DETAIL VIEW: Single Customer Profile & Purchase History
    // ════════════════════════════════════════════════════════════════════════
    try {
        $stmt = $pdo->prepare(
            'SELECT u.*,
                    COUNT(o.id) AS total_orders,
                    COALESCE(SUM(CASE WHEN o.order_status = "completed" THEN o.total_amount ELSE 0 END), 0) AS total_spent,
                    COUNT(CASE WHEN o.order_status = "pending" THEN 1 END) AS pending_orders
             FROM users u
             LEFT JOIN orders o ON u.id = o.user_id
             WHERE u.id = ?
             GROUP BY u.id
             LIMIT 1'
        );
        $stmt->execute([$user_id]);
        $customer = $stmt->fetch();

        if (!$customer) {
            flash_set('error', 'Customer record not found.', 'error');
            redirect('customers.php');
        }

        // Fetch customer's orders
        $ord_stmt = $pdo->prepare(
            'SELECT o.*,
                    (SELECT COUNT(*) FROM order_items WHERE order_id = o.id) AS items_count
             FROM orders o
             WHERE o.user_id = ?
             ORDER BY o.created_at DESC'
        );
        $ord_stmt->execute([$user_id]);
        $customer_orders = $ord_stmt->fetchAll();
    } catch (PDOException $e) {
        error_log('[GP Collective] Customer detail query error: ' . $e->getMessage());
        flash_set('error', 'Database error loading customer record.', 'error');
        redirect('customers.php');
    }

    $page_title = $customer['full_name'];

    require_once __DIR__ . '/includes/views/header.php';
    ?>

    <!-- ── Profile Header ── -->
    <div class="card" style="margin-bottom: 24px;">
        <div class="card__header" style="border-bottom: none;">
            <div style="display: flex; align-items: center; gap: 18px; flex-wrap: wrap;">
                <div style="width: 56px; height: 56px; border-radius: var(--radius-full); background: linear-gradient(135deg, var(--color-csu-green), #10b981); color: #fff; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; font-weight: 800;">
                    <?= strtoupper(substr($customer['full_name'], 0, 1)) ?>
                </div>
                <div>
                    <a href="customers.php" class="btn btn--outline btn--sm" style="margin-bottom: 6px;">&larr; Back to Directory</a>
                    <h2 style="font-size: 1.4rem; font-weight: 800; display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                        <span><?= e($customer['full_name']) ?></span>
                        <?= role_badge($customer['role']) ?>
                        <?= campus_badge($customer['campus']) ?>
                        <?= account_status_badge($customer['status']) ?>
                    </h2>
                    <p class="stat-card__meta" style="margin-top: 4px;">
                        <?= e($customer['student_id']) ?> &bull; Joined <?= format_date($customer['created_at']) ?>
                    </p>
                </div>
            </div>

            <!-- Suspension / Reactivation Button -->
            <div>
                <form method="POST" action="customers.php?id=<?= (int)$customer['id'] ?>" onsubmit="return confirm('<?= $customer['status'] === 'active' ? 'Suspend this account? User will be locked out of the campus store.' : 'Reactivate this customer account?' ?>');">
                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                    <input type="hidden" name="action" value="toggle_status">
                    <input type="hidden" name="user_id" value="<?= (int)$customer['id'] ?>">

                    <?php if ($customer['status'] === 'active'): ?>
                        <button type="submit" class="btn btn--danger btn--sm">
                            Suspend Customer Account
                        </button>
                    <?php else: ?>
                        <button type="submit" class="btn btn--primary btn--sm">
                            Reactivate Account
                        </button>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>

    <!-- ── Customer Stats Overview ── -->
    <div class="stats-grid">
        <div class="stat-card">
            <span class="stat-card__title">Total Fulfilled Spend</span>
            <div class="stat-card__value" style="color: var(--color-csu-green);">
                <?= format_currency((float)$customer['total_spent']) ?>
            </div>
            <div class="stat-card__meta">Completed campus merchandise orders</div>
        </div>

        <div class="stat-card">
            <span class="stat-card__title">Total Orders</span>
            <div class="stat-card__value">
                <?= (int)$customer['total_orders'] ?>
            </div>
            <div class="stat-card__meta">Transactions placed since registration</div>
        </div>

        <div class="stat-card">
            <span class="stat-card__title">Pending Orders</span>
            <div class="stat-card__value" style="color: var(--color-warning);">
                <?= (int)$customer['pending_orders'] ?>
            </div>
            <div class="stat-card__meta">Currently awaiting store confirmation</div>
        </div>
    </div>

    <!-- ── Profile Information Grid ── -->
    <div style="display: grid; grid-template-columns: 320px 1fr; gap: 24px; align-items: start;">

        <!-- Left: Account Particulars Card -->
        <div class="card">
            <div class="card__header">
                <h3 class="card__title">Account Particulars</h3>
            </div>
            <div class="card__body">
                <div style="display: flex; flex-direction: column; gap: 14px; font-size: 0.9rem;">
                    <div>
                        <span class="stat-card__meta" style="display: block;">Official Email</span>
                        <a href="mailto:<?= e($customer['email']) ?>" style="font-weight: 600;">
                            <?= e($customer['email']) ?>
                        </a>
                    </div>

                    <div>
                        <span class="stat-card__meta" style="display: block;">Pickup Contact Phone</span>
                        <span style="font-weight: 600; color: var(--color-text-main);">
                            <?php
                            // Decrypt phone from AES-256-GCM encrypted columns
                            if (!empty($customer['phone_encrypted'])) {
                                $decrypted_phone = decrypt_sensitive_data(
                                    $customer['phone_encrypted'],
                                    $customer['phone_iv'],
                                    $customer['phone_tag']
                                );
                                echo e($decrypted_phone !== false ? $decrypted_phone : '[decrypt error]');
                            } else {
                                echo 'Not provided';
                            }
                            ?>
                        </span>
                    </div>

                    <div>
                        <span class="stat-card__meta" style="display: block;">Program / Department</span>
                        <span style="font-weight: 500;">
                            <?= e($customer['department'] ?? $customer['course'] ?? 'General Academic Unit') ?>
                        </span>
                    </div>

                    <div>
                        <span class="stat-card__meta" style="display: block;">Primary Campus Branch</span>
                        <div style="margin-top: 4px;">
                            <?= campus_badge($customer['campus']) ?>
                        </div>
                    </div>

                    <div>
                        <span class="stat-card__meta" style="display: block;">Account Status</span>
                        <div style="margin-top: 4px;">
                            <?= account_status_badge($customer['status']) ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right: Purchase History Table -->
        <div class="card">
            <div class="card__header">
                <div>
                    <h3 class="card__title">Order History</h3>
                    <p class="card__subtitle">All campus purchases made by this user</p>
                </div>
            </div>

            <div class="table-wrapper">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Order #</th>
                            <th>Campus</th>
                            <th>Items</th>
                            <th>Total Amount</th>
                            <th>Payment</th>
                            <th>Order Status</th>
                            <th>Date</th>
                            <th style="text-align: right;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($customer_orders)): ?>
                            <tr>
                                <td colspan="8">
                                    <div class="empty-state">
                                        <p class="empty-state__title">No order records</p>
                                        <p class="empty-state__desc">This customer has not placed any campus orders yet.</p>
                                    </div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($customer_orders as $ord): ?>
                                <tr>
                                    <td>
                                        <a href="orders.php?id=<?= (int)$ord['id'] ?>" class="table-code">
                                            <?= e($ord['order_number']) ?>
                                        </a>
                                    </td>
                                    <td><?= campus_badge($ord['pickup_campus']) ?></td>
                                    <td>
                                        <span class="badge badge--neutral"><?= (int)$ord['items_count'] ?></span>
                                    </td>
                                    <td>
                                        <strong><?= format_currency((float)$ord['total_amount']) ?></strong>
                                    </td>
                                    <td><?= payment_status_badge($ord['payment_status']) ?></td>
                                    <td><?= order_status_badge($ord['order_status']) ?></td>
                                    <td>
                                        <span title="<?= e($ord['created_at']) ?>"><?= format_date($ord['created_at']) ?></span>
                                    </td>
                                    <td style="text-align: right;">
                                        <a href="orders.php?id=<?= (int)$ord['id'] ?>" class="btn btn--outline btn--sm">
                                            View Order
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>

    <?php
    require_once __DIR__ . '/includes/views/footer.php';
    exit();
}

// ════════════════════════════════════════════════════════════════════════════
// LIST VIEW: Paginated Customer Directory
// ════════════════════════════════════════════════════════════════════════════

$filter_search = trim($_GET['search'] ?? '');
$filter_role   = whitelisted($_GET['role'] ?? 'all', ['all', 'student', 'faculty_staff'], 'all');
$filter_campus = whitelisted($_GET['campus'] ?? 'all', ['all', 'Main', 'Cabadbaran'], 'all');
$filter_status = whitelisted($_GET['status'] ?? 'all', ['all', 'active', 'suspended', 'inactive'], 'all');
$per_page      = safe_per_page($_GET['per_page'] ?? DEFAULT_PER_PAGE);
$page          = max(1, (int)($_GET['page'] ?? 1));

// Build Query with positional ? placeholders for PDO
$where_parts = [];
$bind_values = [];

if (!empty($filter_search)) {
    // Phone numbers are encrypted — use HMAC blind index for exact-match phone search.
    $norm_phone = normalize_phone($filter_search);
    if ($norm_phone !== false) {
        $where_parts[] = '(u.full_name LIKE ? OR u.student_id LIKE ? OR u.email LIKE ? OR u.course LIKE ? OR u.department LIKE ? OR u.phone_bindex = ?)';
        $q = '%' . $filter_search . '%';
        $bidx = phone_blind_index($norm_phone);
        $bind_values  = array_merge($bind_values, [$q, $q, $q, $q, $q, $bidx]);
    } else {
        $where_parts[] = '(u.full_name LIKE ? OR u.student_id LIKE ? OR u.email LIKE ? OR u.course LIKE ? OR u.department LIKE ?)';
        $q = '%' . $filter_search . '%';
        $bind_values  = array_merge($bind_values, [$q, $q, $q, $q, $q]);
    }
}

if ($filter_role !== 'all') {
    $where_parts[] = 'u.role = ?';
    $bind_values[] = $filter_role;
}

if ($filter_campus !== 'all') {
    $where_parts[] = 'u.campus = ?';
    $bind_values[] = $filter_campus;
}

if ($filter_status !== 'all') {
    $where_parts[] = 'u.status = ?';
    $bind_values[] = $filter_status;
}

$where_sql = !empty($where_parts) ? 'WHERE ' . implode(' AND ', $where_parts) : '';

try {
    // Count total matching
    $count_stmt = $pdo->prepare("SELECT COUNT(*) FROM users u {$where_sql}");
    $count_stmt->execute($bind_values);
    $total_users = (int) $count_stmt->fetchColumn();

    // Pagination
    $pager = paginate($total_users, $per_page, $page);

    // Fetch users
    $list_sql = "SELECT u.*,
                   COUNT(o.id) AS total_orders,
                   COALESCE(SUM(CASE WHEN o.order_status = 'completed' THEN o.total_amount ELSE 0 END), 0) AS total_spent
            FROM users u
            LEFT JOIN orders o ON u.id = o.user_id
            {$where_sql}
            GROUP BY u.id
            ORDER BY u.created_at DESC
            LIMIT ? OFFSET ?";

    $list_stmt   = $pdo->prepare($list_sql);
    $list_values = array_merge($bind_values, [(int)$pager['per_page'], (int)$pager['offset']]);
    $list_stmt->execute($list_values);
    $users = $list_stmt->fetchAll();

    // Quick Overview Stats
    $total_active    = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE status = 'active'")->fetchColumn();
    $total_students  = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'student'")->fetchColumn();
    $total_faculty   = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'faculty_staff'")->fetchColumn();
    $total_suspended = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE status = 'suspended'")->fetchColumn();
    $total_inactive  = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE status = 'inactive'")->fetchColumn();
} catch (PDOException $e) {
    error_log('[GP Collective] Customers list query error: ' . $e->getMessage());
    $total_users     = 0;
    $pager           = paginate(0, $per_page, $page);
    $users           = [];
    $total_active    = 0;
    $total_students  = 0;
    $total_faculty   = 0;
    $total_suspended = 0;
    $total_inactive  = 0;
    flash_set('error', 'Database error loading customers directory.', 'error');
}

require_once __DIR__ . '/includes/views/header.php';
?>

<!-- ── Quick Metric Cards ── -->
<div class="stats-grid">
    <div class="stat-card">
        <span class="stat-card__title">Total Active Accounts</span>
        <div class="stat-card__value" style="color: var(--color-csu-green);"><?= $total_active ?></div>
        <div class="stat-card__meta">Verified CSU community buyers</div>
    </div>
    <div class="stat-card">
        <span class="stat-card__title">Enrolled Students</span>
        <div class="stat-card__value"><?= $total_students ?></div>
        <div class="stat-card__meta">Main &amp; Cabadbaran student accounts</div>
    </div>
    <div class="stat-card">
        <span class="stat-card__title">Faculty &amp; Staff</span>
        <div class="stat-card__value"><?= $total_faculty ?></div>
        <div class="stat-card__meta">Academic and departmental personnel</div>
    </div>
    <div class="stat-card">
        <span class="stat-card__title">Suspended Accounts</span>
        <div class="stat-card__value" style="color: <?= $total_suspended > 0 ? 'var(--color-danger)' : 'var(--color-text-muted)' ?>;">
            <?= $total_suspended ?>
        </div>
        <div class="stat-card__meta">Accounts restricted from checkout</div>
    </div>
</div>

<!-- ── Search & Filter Controls ── -->
<div class="card" style="margin-bottom: 24px;">
    <div class="card__body" style="padding: 16px 20px;">
        <form method="GET" action="customers.php" class="filter-bar" style="margin-bottom: 0;">
            <div style="flex: 1; min-width: 220px;">
                <input type="text" name="search" class="form-control" placeholder="Search name, student ID, email, dept... (phone: enter full 11-digit number)" value="<?= e($filter_search) ?>">
            </div>

            <div style="min-width: 140px;">
                <select name="role" class="form-select">
                    <option value="all">All Roles</option>
                    <option value="student" <?= $filter_role === 'student' ? 'selected' : '' ?>>Students</option>
                    <option value="faculty_staff" <?= $filter_role === 'faculty_staff' ? 'selected' : '' ?>>Faculty / Staff</option>
                </select>
            </div>

            <div style="min-width: 140px;">
                <select name="campus" class="form-select">
                    <option value="all">All Campuses</option>
                    <option value="Main" <?= $filter_campus === 'Main' ? 'selected' : '' ?>>CSU Main</option>
                    <option value="Cabadbaran" <?= $filter_campus === 'Cabadbaran' ? 'selected' : '' ?>>CSU Cabadbaran</option>
                </select>
            </div>

            <div style="min-width: 130px;">
                <select name="status" class="form-select">
                    <option value="all">All Statuses</option>
                    <option value="active" <?= $filter_status === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="suspended" <?= $filter_status === 'suspended' ? 'selected' : '' ?>>Suspended</option>
                    <option value="inactive" <?= $filter_status === 'inactive' ? 'selected' : '' ?>>Inactive</option>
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
            <?php if (!empty($filter_search) || $filter_role !== 'all' || $filter_campus !== 'all' || $filter_status !== 'all'): ?>
                <a href="customers.php" class="btn btn--outline">Reset</a>
            <?php endif; ?>
        </form>
    </div>
</div>

<!-- ── Customers Table ── -->
<div class="card">
    <div class="card__header">
        <div>
            <h3 class="card__title">Customer Directory</h3>
            <p class="card__subtitle">Showing <?= count($users) ?> of <?= $total_users ?> total registered community members</p>
        </div>
    </div>

    <div class="table-wrapper">
        <table class="table">
            <thead>
                <tr>
                    <th>Customer Name</th>
                    <th>ID Number</th>
                    <th>Role</th>
                    <th>Campus</th>
                    <th>Department / Program</th>
                    <th>Orders</th>
                    <th>Lifetime Spent</th>
                    <th>Status</th>
                    <th style="text-align: right;">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($users)): ?>
                    <tr>
                        <td colspan="9">
                            <div class="empty-state">
                                <p class="empty-state__title">No matching customers found</p>
                                <p class="empty-state__desc">Try modifying your filter parameters or search terms.</p>
                                <a href="customers.php" class="btn btn--outline btn--sm">View All Customers</a>
                            </div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($users as $u): ?>
                        <tr>
                            <td>
                                <div>
                                    <a href="customers.php?id=<?= (int)$u['id'] ?>">
                                        <strong><?= e($u['full_name']) ?></strong>
                                    </a>
                                </div>
                                <div style="font-size: 0.78rem; color: var(--color-text-muted);">
                                    <?= e($u['email']) ?>
                                </div>
                            </td>

                            <td>
                                <span class="table-code"><?= e($u['student_id']) ?></span>
                            </td>

                            <td><?= role_badge($u['role']) ?></td>

                            <td><?= campus_badge($u['campus']) ?></td>

                            <td>
                                <span style="font-size: 0.85rem; color: var(--color-text-muted);">
                                    <?= e($u['department'] ?? $u['course'] ?? '—') ?>
                                </span>
                            </td>

                            <td>
                                <span class="badge badge--neutral">
                                    <?= (int)$u['total_orders'] ?>
                                </span>
                            </td>

                            <td>
                                <strong><?= format_currency((float)$u['total_spent']) ?></strong>
                            </td>

                            <td><?= account_status_badge($u['status']) ?></td>

                            <td style="text-align: right;">
                                <div style="display: inline-flex; gap: 6px;">
                                    <a href="customers.php?id=<?= (int)$u['id'] ?>" class="btn btn--outline btn--sm">
                                        Profile
                                    </a>

                                    <form method="POST" action="customers.php" style="display: inline;" onsubmit="return confirm('<?= $u['status'] === 'active' ? 'Suspend account for ' . e($u['full_name']) . '?' : 'Reactivate account for ' . e($u['full_name']) . '?' ?>');">
                                        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                        <input type="hidden" name="action" value="toggle_status">
                                        <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">

                                        <?php if ($u['status'] === 'active'): ?>
                                            <button type="submit" class="btn btn--outline btn--sm" style="color: var(--color-danger);" title="Suspend Account">
                                                Suspend
                                            </button>
                                        <?php else: ?>
                                            <button type="submit" class="btn btn--outline btn--sm" style="color: var(--color-success);" title="Reactivate Account">
                                                Reactivate
                                            </button>
                                        <?php endif; ?>
                                    </form>
                                </div>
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
