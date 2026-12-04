<?php
declare(strict_types=1);

/**
 * admin/products.php — Store Merchandise Catalog Management
 * ───────────────────────────────────────────────────────────
 * Complete CRUD, stock thresholds, image asset uploads,
 * campus availability scoping, and soft-delete archive workflows.
 */

require_once __DIR__ . '/includes/auth_guard.php';

$page_title  = 'Products';
$active_page = 'products';

$is_super_admin = ($current_admin['role'] === 'super_admin');
$admin_campus   = $current_admin['campus'] ?? 'Main';

// ── 1. POST: Process Create, Update, Stock, Toggle & Archive ─────────────────
require_once __DIR__ . '/includes/handlers/products.inc.php';

// ── 2. Determine Mode: Create / Edit Form vs Product List ────────────────────
$action_mode = trim($_GET['action'] ?? '');
$edit_id     = safe_id($_GET['id'] ?? null);

// Fetch categories for select dropdowns
try {
    $cat_res = $pdo->query('SELECT id, name FROM categories ORDER BY name ASC');
    $categories = $cat_res ? $cat_res->fetchAll() : [];
} catch (PDOException $e) {
    error_log('[GP Collective] Categories fetch error: ' . $e->getMessage());
    $categories = [];
}

if ($action_mode === 'create' || ($action_mode === 'edit' && $edit_id > 0)) {
    // ════════════════════════════════════════════════════════════════════════
    // FORM VIEW: Add New or Edit Merchandise Item
    // ════════════════════════════════════════════════════════════════════════
    $product = null;
    if ($action_mode === 'edit') {
        try {
            $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ? LIMIT 1');
            $stmt->execute([$edit_id]);
            $product = $stmt->fetch();
        } catch (PDOException $e) {
            error_log('[GP Collective] Edit product fetch error: ' . $e->getMessage());
            $product = null;
        }

        if (!$product) {
            flash_set('error', 'That product no longer exists. It may have been deleted.');
            redirect('products.php');
        }
        $page_title = 'Edit ' . $product['name'];
    } else {
        $page_title = 'Add New Product';
    }

    // After a failed save the handler redirects here with the field errors
    // and what was typed (form_state_set('product', ...)).
    $is_edit    = ($action_mode === 'edit');
    $orig_name  = $product['name'] ?? '';
    $form_state = form_state('product');
    $fe         = $form_state['errors'];
    if (!empty($form_state['old'])) {
        $product = array_merge($product ?? [], $form_state['old']);
    }

    require_once __DIR__ . '/includes/views/header.php';
    ?>

    <div style="max-width: 860px; margin: 0 auto;">
        <div class="card" style="margin-bottom: 20px;">
            <div class="card__header">
                <div>
                    <a href="products.php" class="btn btn--outline btn--sm" style="margin-bottom: 8px;">&larr; Back to Catalog</a>
                    <h2 class="card__title" style="font-size: 1.3rem;">
                        <?= $is_edit ? 'Edit Merchandise: ' . e($orig_name) : 'Create New Merchandise Item' ?>
                    </h2>
                </div>
            </div>

            <div class="card__body">
                <form method="POST" action="products.php" enctype="multipart/form-data" novalidate data-validate-form>
                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                    <input type="hidden" name="action" value="<?= $is_edit ? 'update_product' : 'create_product' ?>">
                    <?php if ($is_edit): ?>
                        <input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>">
                    <?php endif; ?>

                    <div class="form-group">
                        <label for="name" class="form-label">Product Name <span class="u-text-danger">*</span></label>
                        <input type="text" name="name" id="name" class="form-control" required data-validate="required" data-label="Product name" placeholder="e.g. CSU Gold & Green Embroidered Hoodie" value="<?= e($product['name'] ?? '') ?>">
                        <?php field_error('name', $fe['name'] ?? []); ?>
                    </div>

                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px;">
                        <div class="form-group">
                            <label for="category_id" class="form-label">Category</label>
                            <select name="category_id" id="category_id" class="form-select">
                                <option value="">-- Uncategorized --</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= (int)$cat['id'] ?>" <?= (isset($product['category_id']) && (int)$product['category_id'] === (int)$cat['id']) ? 'selected' : '' ?>>
                                        <?= e($cat['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="campus" class="form-label">Campus Availability</label>
                            <select name="campus" id="campus" class="form-select">
                                <option value="Both" <?= ($product['campus'] ?? 'Both') === 'Both' ? 'selected' : '' ?>>Both Campuses (Main & Cabadbaran)</option>
                                <option value="Main" <?= ($product['campus'] ?? '') === 'Main' ? 'selected' : '' ?>>CSU Main Campus Only</option>
                                <option value="Cabadbaran" <?= ($product['campus'] ?? '') === 'Cabadbaran' ? 'selected' : '' ?>>CSU Cabadbaran Campus Only</option>
                            </select>
                        </div>
                    </div>

                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 16px;">
                        <div class="form-group">
                            <label for="price" class="form-label">Unit Price (₱) <span class="u-text-danger">*</span></label>
                            <input type="number" step="0.01" min="0.01" name="price" id="price" class="form-control" required data-validate="positive" data-label="Price" data-msg-required="Enter a price above 0." data-msg-invalid="Enter a price above 0." placeholder="0.00" value="<?= e(isset($product['price']) ? (string)$product['price'] : '') ?>">
                            <?php field_error('price', $fe['price'] ?? []); ?>
                        </div>

                        <div class="form-group">
                            <label for="stock_quantity" class="form-label">Current Stock <span class="u-text-danger">*</span></label>
                            <input type="number" min="0" name="stock_quantity" id="stock_quantity" class="form-control" required placeholder="0" value="<?= (int)($product['stock_quantity'] ?? 0) ?>">
                        </div>

                        <div class="form-group">
                            <label for="low_stock_threshold" class="form-label">Low Stock Threshold</label>
                            <input type="number" min="0" name="low_stock_threshold" id="low_stock_threshold" class="form-control" placeholder="10" value="<?= (int)($product['low_stock_threshold'] ?? 10) ?>">
                            <div class="form-hint">Alert triggers when stock falls &le; this level.</div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="description" class="form-label">Item Description</label>
                        <textarea name="description" id="description" class="form-textarea" placeholder="Product details, materials, sizing specifications..."><?= e($product['description'] ?? '') ?></textarea>
                    </div>

                    <!-- Image Upload -->
                    <div class="form-group">
                        <label for="product_image" class="form-label">Product Image</label>
                        <?php if (!empty($product['image_path'])): ?>
                            <div style="display: flex; align-items: center; gap: 16px; margin-bottom: 12px; padding: 10px; background-color: var(--color-bg-subtle); border-radius: var(--radius-md);">
                                <img src="../<?= e($product['image_path']) ?>" alt="<?= e($product['name']) ?>" style="width: 64px; height: 64px; object-fit: cover; border-radius: var(--radius-sm); border: 1px solid var(--color-border);">
                                <div>
                                    <span style="font-size: 0.82rem; font-weight: 600; color: var(--color-text-main); display: block;">Current Image Asset</span>
                                    <span class="u-hint-xs"><?= e($product['image_path']) ?></span>
                                </div>
                            </div>
                        <?php endif; ?>
                        <input type="file" name="product_image" id="product_image" class="form-control" accept="image/jpeg,image/png,image/webp">
                        <?php field_error('product_image', $fe['product_image'] ?? []); ?>
                        <div class="form-hint">Accepted formats: JPG, PNG, WebP. Maximum file size: 2 MB.</div>
                    </div>

                    <!-- Visibility Toggle -->
                    <div class="form-group" style="margin-top: 24px;">
                        <label style="display: flex; align-items: center; gap: 10px; cursor: pointer;">
                            <input type="checkbox" name="is_active" value="1" <?= (!isset($product) || (int)($product['is_active'] ?? 1) === 1) ? 'checked' : '' ?> style="width: 18px; height: 18px;">
                            <span style="font-weight: 600; font-size: 0.9rem;">Publish Product to Student Storefront</span>
                        </label>
                        <div class="form-hint" style="margin-left: 28px;">If unchecked, this product remains hidden from buyers.</div>
                    </div>

                    <div style="display: flex; justify-content: flex-end; gap: 12px; margin-top: 28px; padding-top: 16px; border-top: 1px solid var(--color-border);">
                        <a href="products.php" class="btn btn--outline">Cancel</a>
                        <button type="submit" class="btn btn--primary">
                            <?= $is_edit ? 'Save Changes' : 'Create Product' ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <?php
    require_once __DIR__ . '/includes/views/footer.php';
    exit();
}

// ════════════════════════════════════════════════════════════════════════════
// LIST VIEW: Products Catalog with Filtering, Sorting & Quick Controls
// ════════════════════════════════════════════════════════════════════════════

$filter_search   = trim($_GET['search'] ?? '');
$filter_category = safe_id($_GET['category'] ?? 0);
$filter_campus   = whitelisted($_GET['campus'] ?? 'all', ['all', 'Main', 'Cabadbaran', 'Both'], 'all');
$filter_view     = whitelisted($_GET['filter'] ?? 'active', ['active', 'low_stock', 'out_of_stock', 'hidden', 'archived', 'all'], 'active');
$per_page        = safe_per_page($_GET['per_page'] ?? DEFAULT_PER_PAGE);
$page            = max(1, (int)($_GET['page'] ?? 1));

// Build Query Conditions with positional ? placeholders
$where_parts = [];
$bind_types  = '';
$bind_values = [];

// Archive scoping
if ($filter_view === 'archived') {
    $where_parts[] = 'p.is_archived = 1';
} elseif ($filter_view === 'all') {
    // Shows both active & archived
} else {
    $where_parts[] = 'p.is_archived = 0';
}

// Status view filters
if ($filter_view === 'low_stock') {
    $where_parts[] = 'p.stock_quantity <= p.low_stock_threshold AND p.stock_quantity > 0';
} elseif ($filter_view === 'out_of_stock') {
    $where_parts[] = 'p.stock_quantity = 0';
} elseif ($filter_view === 'hidden') {
    $where_parts[] = 'p.is_active = 0';
}

// Search filter
if (!empty($filter_search)) {
    $where_parts[] = '(p.name LIKE ? OR p.description LIKE ?)';
    $q = '%' . $filter_search . '%';
    $bind_types  .= 'ss';
    $bind_values  = array_merge($bind_values, [$q, $q]);
}

// Category filter
if ($filter_category > 0) {
    $where_parts[] = 'p.category_id = ?';
    $bind_types   .= 'i';
    $bind_values[] = $filter_category;
}

// Campus filter
if ($filter_campus !== 'all') {
    $where_parts[] = '(p.campus = ? OR p.campus = "Both")';
    $bind_types   .= 's';
    $bind_values[] = $filter_campus;
}

$where_sql = !empty($where_parts) ? 'WHERE ' . implode(' AND ', $where_parts) : '';

// Count total
try {
    $count_stmt = $pdo->prepare("SELECT COUNT(*) FROM products p {$where_sql}");
    $count_stmt->execute($bind_values);
    $total_products = (int) $count_stmt->fetchColumn();

    // Pagination
    $pager = paginate($total_products, $per_page, $page);

    // Fetch products page
    $sql = "SELECT p.*, c.name AS category_name,
                   (SELECT COUNT(*) FROM order_items WHERE product_id = p.id) AS orders_count
            FROM products p
            LEFT JOIN categories c ON p.category_id = c.id
            {$where_sql}
            ORDER BY p.is_archived ASC, p.stock_quantity ASC, p.name ASC
            LIMIT ? OFFSET ?";

    $stmt = $pdo->prepare($sql);
    $list_values = array_merge($bind_values, [(int)$pager['per_page'], (int)$pager['offset']]);
    $stmt->execute($list_values);
    $products = $stmt->fetchAll();

    // Get counts for quick tabs
    $tab_counts = [];
    $tab_counts['active']       = (int) $pdo->query('SELECT COUNT(*) FROM products WHERE is_archived = 0 AND is_active = 1')->fetchColumn();
    $tab_counts['low_stock']    = (int) $pdo->query('SELECT COUNT(*) FROM products WHERE is_archived = 0 AND stock_quantity <= low_stock_threshold AND stock_quantity > 0')->fetchColumn();
    $tab_counts['out_of_stock'] = (int) $pdo->query('SELECT COUNT(*) FROM products WHERE is_archived = 0 AND stock_quantity = 0')->fetchColumn();
    $tab_counts['hidden']       = (int) $pdo->query('SELECT COUNT(*) FROM products WHERE is_archived = 0 AND is_active = 0')->fetchColumn();
    $tab_counts['archived']     = (int) $pdo->query('SELECT COUNT(*) FROM products WHERE is_archived = 1')->fetchColumn();

} catch (PDOException $e) {
    error_log('[GP Collective] Products list query error: ' . $e->getMessage());
    $total_products = 0;
    $pager = paginate(0, $per_page, $page);
    $products = [];
    $tab_counts = [
        'active' => 0, 'low_stock' => 0, 'out_of_stock' => 0, 'hidden' => 0, 'archived' => 0
    ];
    flash_set('error', "We couldn't load the products. Refresh the page to try again.");
}

require_once __DIR__ . '/includes/views/header.php';
?>

<!-- ── Top Action & Tabs Bar ── -->
<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 14px;">
    <!-- Quick Filter Tabs -->
    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
        <a href="products.php?filter=active" class="btn btn--sm <?= $filter_view === 'active' ? 'btn--primary' : 'btn--outline' ?>">
            Active Catalog (<?= $tab_counts['active'] ?>)
        </a>
        <a href="products.php?filter=low_stock" class="btn btn--sm <?= $filter_view === 'low_stock' ? 'btn--primary' : 'btn--outline' ?>">
            Low Stock (<?= $tab_counts['low_stock'] ?>)
        </a>
        <a href="products.php?filter=out_of_stock" class="btn btn--sm <?= $filter_view === 'out_of_stock' ? 'btn--primary' : 'btn--outline' ?>">
            Out of Stock (<?= $tab_counts['out_of_stock'] ?>)
        </a>
        <a href="products.php?filter=hidden" class="btn btn--sm <?= $filter_view === 'hidden' ? 'btn--primary' : 'btn--outline' ?>">
            Hidden (<?= $tab_counts['hidden'] ?>)
        </a>
        <a href="products.php?filter=archived" class="btn btn--sm <?= $filter_view === 'archived' ? 'btn--primary' : 'btn--outline' ?>">
            Archived (<?= $tab_counts['archived'] ?>)
        </a>
    </div>

    <!-- Add Product Button -->
    <a href="products.php?action=create" class="btn btn--primary">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <line x1="12" y1="5" x2="12" y2="19"></line>
            <line x1="5" y1="12" x2="19" y2="12"></line>
        </svg>
        <span>Add Merchandise</span>
    </a>
</div>

<!-- ── Filter & Search Bar ── -->
<div class="card u-mb-24px">
    <div class="card__body u-p-16-20">
        <form method="GET" action="products.php" class="filter-bar u-mb-0">
            <input type="hidden" name="filter" value="<?= e($filter_view) ?>">

            <div class="u-flex-fill-220">
                <input type="text" name="search" class="form-control" placeholder="Search product name or keyword..." value="<?= e($filter_search) ?>">
            </div>

            <div style="min-width: 170px;">
                <select name="category" class="form-select">
                    <option value="0">All Categories</option>
                    <?php foreach ($categories as $c): ?>
                        <option value="<?= (int)$c['id'] ?>" <?= $filter_category === (int)$c['id'] ? 'selected' : '' ?>>
                            <?= e($c['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div style="min-width: 150px;">
                <select name="campus" class="form-select">
                    <option value="all">All Campuses</option>
                    <option value="Both" <?= $filter_campus === 'Both' ? 'selected' : '' ?>>Both Campuses</option>
                    <option value="Main" <?= $filter_campus === 'Main' ? 'selected' : '' ?>>CSU Main</option>
                    <option value="Cabadbaran" <?= $filter_campus === 'Cabadbaran' ? 'selected' : '' ?>>CSU Cabadbaran</option>
                </select>
            </div>

            <div class="u-w-90px">
                <select name="per_page" class="form-select">
                    <?php foreach (ALLOWED_PER_PAGE as $opt): ?>
                        <option value="<?= $opt ?>" <?= $per_page === $opt ? 'selected' : '' ?>><?= $opt ?>/pg</option>
                    <?php endforeach; ?>
                </select>
            </div>

            <button type="submit" class="btn btn--primary">Filter</button>
            <?php if (!empty($filter_search) || $filter_category > 0 || $filter_campus !== 'all'): ?>
                <a href="products.php?filter=<?= e($filter_view) ?>" class="btn btn--outline">Reset</a>
            <?php endif; ?>
        </form>
    </div>
</div>

<!-- ── Products Table Card ── -->
<div class="card">
    <div class="card__header">
        <div>
            <h3 class="card__title">Merchandise Catalog</h3>
            <p class="card__subtitle">Showing <?= count($products) ?> of <?= $total_products ?> items</p>
        </div>
    </div>

    <div class="table-wrapper">
        <table class="table">
            <thead>
                <tr>
                    <th style="width: 60px;">Image</th>
                    <th>Product Details</th>
                    <th>Category</th>
                    <th>Campus</th>
                    <th>Price</th>
                    <th class="u-minw-140px">Stock Level</th>
                    <th>Visibility</th>
                    <th class="u-text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($products)): ?>
                    <tr>
                        <td colspan="8">
                            <?php
                            if ($filter_search !== '' || $filter_category > 0 || $filter_campus !== 'all') {
                                render_no_matches('products', 'products.php?filter=' . urlencode($filter_view), $filter_search);
                            } elseif ($filter_view === 'low_stock') {
                                render_empty_state('No products are low on stock', 'A product shows here when its stock falls to its low-stock threshold.');
                            } elseif ($filter_view === 'out_of_stock') {
                                render_empty_state('Nothing is out of stock', 'A product shows here when its stock reaches 0.');
                            } elseif ($filter_view === 'hidden') {
                                render_empty_state('No hidden products', 'Products you hide from the storefront show here.');
                            } elseif ($filter_view === 'archived') {
                                render_empty_state('No archived products', 'Products you archive show here, where you can restore them.');
                            } elseif (($tab_counts['archived'] ?? 0) > 0) {
                                render_empty_state('No active products', 'Restore an archived product or add a new one.', 'Add product', 'products.php?action=create');
                            } else {
                                render_empty_state('No products yet', 'Add your first product to start selling campus merch.', 'Add product', 'products.php?action=create');
                            }
                            ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($products as $p): ?>
                        <?php
                        $stock     = (int)$p['stock_quantity'];
                        $threshold = (int)$p['low_stock_threshold'];
                        $is_arch   = (int)$p['is_archived'] === 1;
                        $is_active = (int)$p['is_active'] === 1;
                        ?>
                        <tr style="<?= $is_arch ? 'opacity: 0.65; background-color: var(--color-bg-subtle);' : '' ?>">
                            <td>
                                <?php if (!empty($p['image_path'])): ?>
                                    <img src="../<?= e($p['image_path']) ?>" alt="<?= e($p['name']) ?>" style="width: 44px; height: 44px; object-fit: cover; border-radius: var(--radius-sm); border: 1px solid var(--color-border); display: block;" onerror="this.src='../assets/products/placeholder.png';">
                                <?php else: ?>
                                    <div style="width: 44px; height: 44px; background-color: var(--color-bg-subtle); border-radius: var(--radius-sm); display: flex; align-items: center; justify-content: center; font-size: 0.7rem; color: var(--color-text-muted); border: 1px solid var(--color-border);">
                                        No img
                                    </div>
                                <?php endif; ?>
                            </td>

                            <td>
                                <div>
                                    <strong><?= e($p['name']) ?></strong>
                                    <?php if ($is_arch): ?>
                                        <span class="badge badge--danger" style="font-size: 0.65rem; margin-left: 4px;">Archived</span>
                                    <?php endif; ?>
                                </div>
                                <div class="table-code u-hint-xs">
                                    <?= e($p['slug']) ?>
                                </div>
                            </td>

                            <td><?= e($p['category_name'] ?? 'Uncategorized') ?></td>

                            <td><?= campus_badge($p['campus']) ?></td>

                            <td>
                                <strong><?= format_currency((float)$p['price']) ?></strong>
                            </td>

                            <td>
                                <!-- Quick Stock Edit -->
                                <form method="POST" action="products.php" style="display: flex; align-items: center; gap: 6px;">
                                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                    <input type="hidden" name="action" value="quick_stock_adjust">
                                    <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">

                                    <input type="number" min="0" name="new_stock" value="<?= $stock ?>" class="form-control" style="width: 72px; padding: 4px 6px; font-size: 0.82rem; text-align: center;">

                                    <button type="submit" class="btn btn--outline btn--sm" style="padding: 4px 8px;" title="Save stock quantity">
                                        ✓
                                    </button>
                                </form>

                                <div class="u-mt-4px">
                                    <?php if ($stock === 0): ?>
                                        <span class="badge badge--danger" style="font-size: 0.7rem;">Out of Stock</span>
                                    <?php elseif ($stock <= $threshold): ?>
                                        <span class="badge badge--warning" style="font-size: 0.7rem;">Low (Limit: <?= $threshold ?>)</span>
                                    <?php else: ?>
                                        <span class="badge badge--success" style="font-size: 0.7rem;">Healthy</span>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <td>
                                <form class="u-inline" method="POST" action="products.php">
                                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                    <input type="hidden" name="action" value="toggle_visibility">
                                    <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">

                                    <?php if ($is_active): ?>
                                        <button type="submit" class="badge badge--success" style="border: none; cursor: pointer;" title="Click to hide from store">
                                            ● Visible
                                        </button>
                                    <?php else: ?>
                                        <button type="submit" class="badge badge--neutral" style="border: none; cursor: pointer;" title="Click to show on store">
                                            Hidden
                                        </button>
                                    <?php endif; ?>
                                </form>
                            </td>

                            <td class="u-text-right">
                                <div style="display: inline-flex; gap: 6px; align-items: center;">
                                    <a href="products.php?action=edit&id=<?= (int)$p['id'] ?>" class="btn btn--outline btn--sm" title="Edit merchandise">
                                        Edit
                                    </a>

                                    <?php if (!$is_arch): ?>
                                        <!-- Archive Button -->
                                        <form class="u-inline" method="POST" action="products.php" onsubmit="return confirm('Archive this product? It will be hidden from buyers but preserved for order records.');">
                                            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                            <input type="hidden" name="action" value="archive_product">
                                            <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
                                            <button type="submit" class="btn btn--outline btn--sm u-text-warning" title="Archive product">
                                                Archive
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <!-- Restore Button -->
                                        <form class="u-inline" method="POST" action="products.php">
                                            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                            <input type="hidden" name="action" value="restore_product">
                                            <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
                                            <button type="submit" class="btn btn--outline btn--sm u-text-success" title="Restore to active catalog">
                                                Restore
                                            </button>
                                        </form>

                                        <?php if ($is_super_admin && (int)$p['orders_count'] === 0): ?>
                                            <!-- Purge Button if zero orders -->
                                            <form class="u-inline" method="POST" action="products.php" onsubmit="return confirm('Permanently purge this product? This action is irreversible.');">
                                                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                                <input type="hidden" name="action" value="delete_product">
                                                <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
                                                <button type="submit" class="btn btn--danger btn--sm" title="Permanent Delete">
                                                    Purge
                                                </button>
                                            </form>
                                        <?php endif; ?>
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
        <div class="card__footer u-surface-pad">
            <?= pagination_links($pager, $_GET) ?>
        </div>
    <?php endif; ?>
</div>

<?php
require_once __DIR__ . '/includes/views/footer.php';
?>
