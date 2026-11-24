<?php
declare(strict_types=1);

/**
 * admin/reviews.php — Customer Product Reviews & Moderation
 * ───────────────────────────────────────────────────────────
 * Allows campus store staff to review buyer ratings, moderate
 * spam or policy-violating comments, and monitor feedback.
 */

require_once __DIR__ . '/includes/auth_guard.php';

$page_title  = 'Reviews';
$active_page = 'reviews';

$is_super_admin = ($current_admin['role'] === 'super_admin');

// ── 1. POST: Process Moderation Actions (Hide / Unhide / Delete) ─────────────
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_check();

    $action = trim($_POST['action'] ?? '');

    // ── Action: Toggle Review Visibility (Hide / Unhide) ──
    if ($action === 'toggle_visibility') {
        $review_id = safe_id($_POST['review_id'] ?? 0);

        try {
            $stmt = $pdo->prepare(
                'SELECT r.id, r.is_hidden, p.name AS product_name, u.full_name AS reviewer_name
                 FROM reviews r
                 JOIN products p ON r.product_id = p.id
                 JOIN users u ON r.user_id = u.id
                 WHERE r.id = ?
                 LIMIT 1'
            );
            $stmt->execute([$review_id]);
            $rev = $stmt->fetch();

            if (!$rev) {
                flash_set('error', 'Review not found.', 'error');
                redirect('reviews.php');
            }

            $new_hidden = (int)$rev['is_hidden'] === 1 ? 0 : 1;
            $upd = $pdo->prepare('UPDATE reviews SET is_hidden = ? WHERE id = ?');
            $upd->execute([$new_hidden, $review_id]);

            $action_label = $new_hidden === 1 ? 'hidden' : 'restored to visible';
            $log_key      = $new_hidden === 1 ? 'review_hidden' : 'review_unhidden';

            log_activity(
                $pdo,
                $log_key,
                'review',
                $review_id,
                "Review #{$review_id} for '{$rev['product_name']}' by {$rev['reviewer_name']} is now {$action_label}."
            );

            flash_set('success', "Review #{$review_id} has been {$action_label}.", 'success');
        } catch (PDOException $e) {
            error_log('[GP Collective] Review toggle error: ' . $e->getMessage());
            flash_set('error', 'Database error updating review visibility.', 'error');
        }
        redirect('reviews.php');
    }

    // ── Action: Delete Review (Super Admin only) ──
    if ($action === 'delete_review') {
        require_role('super_admin');

        $review_id = safe_id($_POST['review_id'] ?? 0);

        try {
            $stmt = $pdo->prepare('SELECT id, product_id, user_id FROM reviews WHERE id = ? LIMIT 1');
            $stmt->execute([$review_id]);
            $rev = $stmt->fetch();

            if ($rev) {
                $del = $pdo->prepare('DELETE FROM reviews WHERE id = ?');
                $del->execute([$review_id]);

                log_activity($pdo, 'review_deleted', 'review', $review_id, "Permanently purged review #{$review_id}.");
                flash_set('success', "Review #{$review_id} was permanently removed.", 'success');
            }
        } catch (PDOException $e) {
            error_log('[GP Collective] Review delete error: ' . $e->getMessage());
            flash_set('error', 'Database error deleting review.', 'error');
        }
        redirect('reviews.php');
    }
}

// ── 2. Filters & Paginated Review List ───────────────────────────────────────
$filter_search  = trim($_GET['search'] ?? '');
$filter_rating  = safe_id($_GET['rating'] ?? 0);
$filter_status  = whitelisted($_GET['status'] ?? 'all', ['all', 'visible', 'hidden'], 'all');
$filter_product = safe_id($_GET['product'] ?? 0);
$per_page       = safe_per_page($_GET['per_page'] ?? DEFAULT_PER_PAGE);
$page           = max(1, (int)($_GET['page'] ?? 1));

// Build Query with positional ? placeholders for PDO
$where_parts = [];
$bind_values = [];

if (!empty($filter_search)) {
    $where_parts[] = '(r.comment LIKE ? OR p.name LIKE ? OR u.full_name LIKE ?)';
    $q = '%' . $filter_search . '%';
    $bind_values  = array_merge($bind_values, [$q, $q, $q]);
}

if ($filter_rating >= 1 && $filter_rating <= 5) {
    $where_parts[] = 'r.rating = ?';
    $bind_values[] = $filter_rating;
}

if ($filter_status === 'visible') {
    $where_parts[] = 'r.is_hidden = 0';
} elseif ($filter_status === 'hidden') {
    $where_parts[] = 'r.is_hidden = 1';
}

if ($filter_product > 0) {
    $where_parts[] = 'r.product_id = ?';
    $bind_values[] = $filter_product;
}

$where_sql = !empty($where_parts) ? 'WHERE ' . implode(' AND ', $where_parts) : '';

try {
    // Count total
    $count_sql = "SELECT COUNT(*) 
                  FROM reviews r
                  JOIN products p ON r.product_id = p.id
                  JOIN users u ON r.user_id = u.id
                  {$where_sql}";
    $count_stmt = $pdo->prepare($count_sql);
    $count_stmt->execute($bind_values);
    $total_reviews = (int) $count_stmt->fetchColumn();

    // Pagination
    $pager = paginate($total_reviews, $per_page, $page);

    // Fetch reviews
    $list_sql = "SELECT r.*,
                   p.name AS product_name, p.slug AS product_slug, p.image_path AS product_image,
                   u.full_name AS reviewer_name, u.student_id, u.role AS reviewer_role, u.campus AS reviewer_campus
            FROM reviews r
            JOIN products p ON r.product_id = p.id
            JOIN users u ON r.user_id = u.id
            {$where_sql}
            ORDER BY r.created_at DESC
            LIMIT ? OFFSET ?";

    $list_stmt   = $pdo->prepare($list_sql);
    $list_values = array_merge($bind_values, [(int)$pager['per_page'], (int)$pager['offset']]);
    $list_stmt->execute($list_values);
    $reviews = $list_stmt->fetchAll();

    // Quick Overview Metrics
    $total_all_reviews = (int) $pdo->query('SELECT COUNT(*) FROM reviews')->fetchColumn();
    $avg_rating        = (float) $pdo->query('SELECT COALESCE(AVG(rating), 0) FROM reviews')->fetchColumn();
    $total_hidden      = (int) $pdo->query('SELECT COUNT(*) FROM reviews WHERE is_hidden = 1')->fetchColumn();
    $five_star_count   = (int) $pdo->query('SELECT COUNT(*) FROM reviews WHERE rating = 5')->fetchColumn();

    // Products list for select filter
    $prod_res = $pdo->query('SELECT id, name FROM products ORDER BY name ASC');
    $products_list = $prod_res ? $prod_res->fetchAll() : [];
} catch (PDOException $e) {
    error_log('[GP Collective] Reviews list query error: ' . $e->getMessage());
    $total_reviews     = 0;
    $pager             = paginate(0, $per_page, $page);
    $reviews           = [];
    $total_all_reviews = 0;
    $avg_rating        = 0.0;
    $total_hidden      = 0;
    $five_star_count   = 0;
    $products_list     = [];
    flash_set('error', 'Database error loading product reviews.', 'error');
}

require_once __DIR__ . '/includes/views/header.php';
?>

<!-- ── Review Metrics Grid ── -->
<div class="stats-grid">
    <div class="stat-card">
        <span class="stat-card__title">Total Store Reviews</span>
        <div class="stat-card__value"><?= $total_all_reviews ?></div>
        <div class="stat-card__meta">Submitted by verified campus buyers</div>
    </div>

    <div class="stat-card">
        <span class="stat-card__title">Average Campus Rating</span>
        <div class="stat-card__value" style="color: var(--color-csu-gold);">
            <?= number_format($avg_rating, 1) ?> ★
        </div>
        <div class="stat-card__meta">
            <?= star_rating((int)round($avg_rating)) ?>
        </div>
    </div>

    <div class="stat-card">
        <span class="stat-card__title">5-Star Reviews</span>
        <div class="stat-card__value" style="color: var(--color-csu-green);"><?= $five_star_count ?></div>
        <div class="stat-card__meta">Top-rated campus merchandise</div>
    </div>

    <div class="stat-card">
        <span class="stat-card__title">Moderated / Hidden</span>
        <div class="stat-card__value" style="color: <?= $total_hidden > 0 ? 'var(--color-danger)' : 'var(--color-text-muted)' ?>;">
            <?= $total_hidden ?>
        </div>
        <div class="stat-card__meta">Hidden from student catalog</div>
    </div>
</div>

<!-- ── Search & Filter Controls ── -->
<div class="card" style="margin-bottom: 24px;">
    <div class="card__body" style="padding: 16px 20px;">
        <form method="GET" action="reviews.php" class="filter-bar" style="margin-bottom: 0;">
            <div style="flex: 1; min-width: 220px;">
                <input type="text" name="search" class="form-control" placeholder="Search feedback text, merchandise, or reviewer..." value="<?= e($filter_search) ?>">
            </div>

            <div style="min-width: 140px;">
                <select name="rating" class="form-select">
                    <option value="0">All Ratings</option>
                    <option value="5" <?= $filter_rating === 5 ? 'selected' : '' ?>>5 Stars (★★★★★)</option>
                    <option value="4" <?= $filter_rating === 4 ? 'selected' : '' ?>>4 Stars (★★★★☆)</option>
                    <option value="3" <?= $filter_rating === 3 ? 'selected' : '' ?>>3 Stars (★★★☆☆)</option>
                    <option value="2" <?= $filter_rating === 2 ? 'selected' : '' ?>>2 Stars (★★☆☆☆)</option>
                    <option value="1" <?= $filter_rating === 1 ? 'selected' : '' ?>>1 Star (★☆☆☆☆)</option>
                </select>
            </div>

            <div style="min-width: 140px;">
                <select name="status" class="form-select">
                    <option value="all">All Visibility</option>
                    <option value="visible" <?= $filter_status === 'visible' ? 'selected' : '' ?>>Visible Only</option>
                    <option value="hidden" <?= $filter_status === 'hidden' ? 'selected' : '' ?>>Hidden Only</option>
                </select>
            </div>

            <div style="min-width: 170px;">
                <select name="product" class="form-select">
                    <option value="0">All Products</option>
                    <?php foreach ($products_list as $prod_opt): ?>
                        <option value="<?= (int)$prod_opt['id'] ?>" <?= $filter_product === (int)$prod_opt['id'] ? 'selected' : '' ?>>
                            <?= e($prod_opt['name']) ?>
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
            <?php if (!empty($filter_search) || $filter_rating > 0 || $filter_status !== 'all' || $filter_product > 0): ?>
                <a href="reviews.php" class="btn btn--outline">Reset</a>
            <?php endif; ?>
        </form>
    </div>
</div>

<!-- ── Reviews List Table ── -->
<div class="card">
    <div class="card__header">
        <div>
            <h3 class="card__title">Customer Feedback &amp; Reviews</h3>
            <p class="card__subtitle">Showing <?= count($reviews) ?> of <?= $total_reviews ?> reviews</p>
        </div>
    </div>

    <div class="table-wrapper">
        <table class="table">
            <thead>
                <tr>
                    <th style="width: 180px;">Merchandise</th>
                    <th style="width: 160px;">Reviewer</th>
                    <th style="width: 110px;">Rating</th>
                    <th>Customer Feedback</th>
                    <th style="width: 110px;">Status</th>
                    <th style="width: 110px;">Date</th>
                    <th style="text-align: right; width: 140px;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($reviews)): ?>
                    <tr>
                        <td colspan="7">
                            <div class="empty-state">
                                <p class="empty-state__title">No reviews found</p>
                                <p class="empty-state__desc">Try modifying your active rating or search filters.</p>
                                <a href="reviews.php" class="btn btn--outline btn--sm">View All Reviews</a>
                            </div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($reviews as $rev): ?>
                        <?php $is_hid = (int)$rev['is_hidden'] === 1; ?>
                        <tr style="<?= $is_hid ? 'background-color: var(--color-bg-subtle);' : '' ?>">
                            <td>
                                <div>
                                    <a href="products.php?action=edit&amp;id=<?= (int)$rev['product_id'] ?>">
                                        <strong><?= e($rev['product_name']) ?></strong>
                                    </a>
                                </div>
                            </td>

                            <td>
                                <div><strong><?= e($rev['reviewer_name']) ?></strong></div>
                                <div style="font-size: 0.75rem; color: var(--color-text-muted); margin-top: 2px;">
                                    <?= role_badge($rev['reviewer_role']) ?>
                                    <?= campus_badge($rev['reviewer_campus']) ?>
                                </div>
                            </td>

                            <td>
                                <?= star_rating((int)$rev['rating']) ?>
                            </td>

                            <td>
                                <div style="font-size: 0.88rem; line-height: 1.4; color: var(--color-text-main);">
                                    <?= nl2br(e($rev['comment'] ?? 'No written comment provided.')) ?>
                                </div>
                            </td>

                            <td>
                                <?php if ($is_hid): ?>
                                    <span class="badge badge--danger">Hidden</span>
                                <?php else: ?>
                                    <span class="badge badge--success">Visible</span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <div title="<?= e($rev['created_at']) ?>"><?= format_date($rev['created_at']) ?></div>
                                <div style="font-size: 0.75rem; color: var(--color-text-muted);"><?= time_ago($rev['created_at']) ?></div>
                            </td>

                            <td style="text-align: right;">
                                <div style="display: inline-flex; gap: 6px;">
                                    <!-- Toggle Visibility Form -->
                                    <form method="POST" action="reviews.php" style="display: inline;">
                                        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                        <input type="hidden" name="action" value="toggle_visibility">
                                        <input type="hidden" name="review_id" value="<?= (int)$rev['id'] ?>">

                                        <?php if ($is_hid): ?>
                                            <button type="submit" class="btn btn--outline btn--sm" style="color: var(--color-success);" title="Restore review visibility">
                                                Unhide
                                            </button>
                                        <?php else: ?>
                                            <button type="submit" class="btn btn--outline btn--sm" style="color: var(--color-warning);" title="Hide review from catalog">
                                                Hide
                                            </button>
                                        <?php endif; ?>
                                    </form>

                                    <!-- Delete Button (Super Admin Only) -->
                                    <?php if ($is_super_admin): ?>
                                        <form method="POST" action="reviews.php" style="display: inline;" onsubmit="return confirm('Permanently remove this review? This action cannot be undone.');">
                                            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                            <input type="hidden" name="action" value="delete_review">
                                            <input type="hidden" name="review_id" value="<?= (int)$rev['id'] ?>">
                                            <button type="submit" class="btn btn--danger btn--sm" title="Delete Review">
                                                Delete
                                            </button>
                                        </form>
                                    <?php endif; ?>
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
