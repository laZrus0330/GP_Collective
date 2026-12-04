<?php
declare(strict_types=1);

/**
 * admin/categories.php — Merchandise Category Management
 * ───────────────────────────────────────────────────────
 * Allows administrators to organize the campus store catalog
 * into structured merchandise classifications.
 */

require_once __DIR__ . '/includes/auth_guard.php';

$page_title  = 'Categories';
$active_page = 'categories';

$is_super_admin = ($current_admin['role'] === 'super_admin');

// ── 1. POST: Process Create / Update / Delete ────────────────────────────────
require_once __DIR__ . '/includes/handlers/categories.inc.php';

// ── 2. Fetch Category List with Product Counts ───────────────────────────────
$edit_id       = safe_id($_GET['edit'] ?? null);
$category_edit = null;

try {
    $cat_stmt = $pdo->query(
        "SELECT c.*,
                (SELECT COUNT(*) FROM products WHERE category_id = c.id AND is_archived = 0) AS active_products_count
         FROM categories c
         ORDER BY c.name ASC"
    );
    $categories = $cat_stmt->fetchAll();
} catch (PDOException $e) {
    error_log('[GP Collective] Category query failure: ' . $e->getMessage());
    $categories = [];
    flash_set('error', 'Could not load categories list.');
}

if ($edit_id > 0) {
    try {
        $edit_stmt = $pdo->prepare('SELECT * FROM categories WHERE id = ? LIMIT 1');
        $edit_stmt->execute([$edit_id]);
        $category_edit = $edit_stmt->fetch();
    } catch (PDOException $e) {
        error_log('[GP Collective] Category edit fetch failure: ' . $e->getMessage());
    }
}

require_once __DIR__ . '/includes/views/header.php';
?>

<div style="display: grid; grid-template-columns: 1fr 380px; gap: 24px; align-items: start;">

    <!-- ── Left Column: Categories List Table ── -->
    <div class="card">
        <div class="card__header">
            <div>
                <h3 class="card__title">Merchandise Categories</h3>
                <p class="card__subtitle"><?= count($categories) ?> total product classifications</p>
            </div>
            <a href="products.php" class="btn btn--outline btn--sm">View Catalog</a>
        </div>

        <div class="table-wrapper">
            <table class="table">
                <thead>
                    <tr>
                        <th>Category Name</th>
                        <th>Slug</th>
                        <th>Description</th>
                        <th class="u-text-center">Products</th>
                        <th class="u-text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($categories)): ?>
                        <tr>
                            <td colspan="5">
                                <?php render_empty_state('No categories yet', 'Add your first category with the form on this page.'); ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($categories as $cat): ?>
                            <tr>
                                <td>
                                    <strong><?= e($cat['name']) ?></strong>
                                </td>
                                <td>
                                    <span class="table-code"><?= e($cat['slug']) ?></span>
                                </td>
                                <td>
                                    <span style="font-size: 0.85rem; color: var(--color-text-muted);">
                                        <?= e($cat['description'] ?? '—') ?>
                                    </span>
                                </td>
                                <td class="u-text-center">
                                    <a href="products.php?category=<?= (int)$cat['id'] ?>" class="badge badge--neutral">
                                        <?= (int)$cat['active_products_count'] ?> item<?= (int)$cat['active_products_count'] !== 1 ? 's' : '' ?>
                                    </a>
                                </td>
                                <td class="u-text-right">
                                    <div class="u-inline-flex-gap6">
                                        <a href="categories.php?edit=<?= (int)$cat['id'] ?>" class="btn btn--outline btn--sm">Edit</a>
                                        <?php if ($is_super_admin): ?>
                                            <form class="u-inline" method="POST" action="categories.php" onsubmit="return confirm('Are you sure you want to delete this category? Products in this category will become uncategorized.');">
                                                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                                <input type="hidden" name="action" value="delete_category">
                                                <input type="hidden" name="category_id" value="<?= (int)$cat['id'] ?>">
                                                <button type="submit" class="btn btn--danger btn--sm" title="Delete Category">Delete</button>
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
    </div>

    <!-- ── Right Column: Add / Edit Category Form ── -->
    <div class="card">
        <div class="card__header">
            <h3 class="card__title">
                <?= $category_edit ? 'Edit Category' : 'Add New Category' ?>
            </h3>
            <?php if ($category_edit): ?>
                <a href="categories.php" class="btn btn--outline btn--sm">Cancel</a>
            <?php endif; ?>
        </div>
        <div class="card__body">
            <?php
            // Field errors and typed values from a failed save (form_state_set('category', ...)).
            $cat_state = form_state('category');
            $cat_fe    = $cat_state['errors'];
            $cat_old   = $cat_state['old'];
            ?>
            <form method="POST" action="categories.php" novalidate data-validate-form>
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="<?= $category_edit ? 'update_category' : 'create_category' ?>">
                <?php if ($category_edit): ?>
                    <input type="hidden" name="category_id" value="<?= (int)$category_edit['id'] ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label for="name" class="form-label">Category Name <span class="u-text-danger">*</span></label>
                    <input type="text" name="name" id="name" class="form-control" placeholder="e.g. Campus Hoodies &amp; Jackets" required data-validate="required" data-label="Category name" value="<?= e($cat_old['name'] ?? $category_edit['name'] ?? '') ?>">
                    <?php field_error('name', $cat_fe['name'] ?? []); ?>
                    <div class="form-hint">A URL slug will be automatically created from this name.</div>
                </div>

                <div class="form-group">
                    <label for="description" class="form-label">Description (Optional)</label>
                    <textarea name="description" id="description" class="form-textarea" placeholder="Brief merchandise classification summary..."><?= e($cat_old['description'] ?? $category_edit['description'] ?? '') ?></textarea>
                </div>

                <button type="submit" class="btn btn--primary u-w-full">
                    <?= $category_edit ? 'Save Changes' : 'Create Category' ?>
                </button>
            </form>
        </div>
    </div>

</div>

<?php
require_once __DIR__ . '/includes/views/footer.php';
?>
