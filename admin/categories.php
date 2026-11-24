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
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_check();

    $action = trim($_POST['action'] ?? '');

    // ── Action: Create Category ──
    if ($action === 'create_category') {
        $name        = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');

        if (empty($name)) {
            flash_set('error', 'Category name cannot be empty.', 'error');
            redirect('categories.php');
        }

        // Generate URL-friendly slug
        $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $name), '-'));
        if (empty($slug)) {
            $slug = 'category-' . bin2hex(random_bytes(3));
        }

        try {
            // Check uniqueness
            $check_stmt = $pdo->prepare('SELECT id FROM categories WHERE name = ? OR slug = ? LIMIT 1');
            $check_stmt->execute([$name, $slug]);
            $exists = $check_stmt->fetch();

            if ($exists) {
                flash_set('error', "A category named '{$name}' or with slug '{$slug}' already exists.", 'error');
                redirect('categories.php');
            }

            $desc_val = !empty($description) ? $description : null;
            $stmt = $pdo->prepare(
                'INSERT INTO categories (name, slug, description, created_at)
                 VALUES (?, ?, ?, CURRENT_TIMESTAMP)'
            );
            $stmt->execute([$name, $slug, $desc_val]);
            $new_id = (int) $pdo->lastInsertId();

            log_activity($pdo, 'category_created', 'category', $new_id, "Created category '{$name}' (slug: {$slug}).");
            flash_set('success', "Category '{$name}' was created successfully.", 'success');
            redirect('categories.php');
        } catch (PDOException $e) {
            error_log('[GP Collective] Category create failure: ' . $e->getMessage());
            flash_set('error', 'Database error creating category. Please try again.', 'error');
            redirect('categories.php');
        }
    }

    // ── Action: Update Category ──
    if ($action === 'update_category') {
        $category_id = safe_id($_POST['category_id'] ?? 0);
        $name        = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');

        if ($category_id <= 0 || empty($name)) {
            flash_set('error', 'Valid category ID and name are required.', 'error');
            redirect('categories.php');
        }

        $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $name), '-'));

        try {
            // Check uniqueness excluding current record
            $check_stmt = $pdo->prepare(
                'SELECT id FROM categories WHERE (name = ? OR slug = ?) AND id != ? LIMIT 1'
            );
            $check_stmt->execute([$name, $slug, $category_id]);
            $exists = $check_stmt->fetch();

            if ($exists) {
                flash_set('error', "Another category with name '{$name}' already exists.", 'error');
                redirect('categories.php?edit=' . $category_id);
            }

            $desc_val = !empty($description) ? $description : null;
            $stmt = $pdo->prepare(
                'UPDATE categories
                 SET name = ?,
                     slug = ?,
                     description = ?,
                     updated_at = CURRENT_TIMESTAMP
                 WHERE id = ?'
            );
            $stmt->execute([$name, $slug, $desc_val, $category_id]);

            log_activity($pdo, 'category_updated', 'category', $category_id, "Updated category #{$category_id} to '{$name}'.");
            flash_set('success', "Category '{$name}' updated successfully.", 'success');
            redirect('categories.php');
        } catch (PDOException $e) {
            error_log('[GP Collective] Category update failure: ' . $e->getMessage());
            flash_set('error', 'Database error updating category.', 'error');
            redirect('categories.php');
        }
    }

    // ── Action: Delete Category ──
    if ($action === 'delete_category') {
        require_role('super_admin'); // Only super_admin can delete categories

        $category_id = safe_id($_POST['category_id'] ?? 0);
        if ($category_id <= 0) {
            flash_set('error', 'Invalid category selected.', 'error');
            redirect('categories.php');
        }

        try {
            $stmt = $pdo->prepare('SELECT name FROM categories WHERE id = ? LIMIT 1');
            $stmt->execute([$category_id]);
            $cat = $stmt->fetch();

            if (!$cat) {
                flash_set('error', 'Category not found.', 'error');
                redirect('categories.php');
            }

            // Products referencing this category will have category_id set to NULL by DB FK
            $del_stmt = $pdo->prepare('DELETE FROM categories WHERE id = ?');
            $del_stmt->execute([$category_id]);

            log_activity($pdo, 'category_deleted', 'category', $category_id, "Deleted category '{$cat['name']}'. Products unlinked.");
            flash_set('success', "Category '{$cat['name']}' was removed. Products previously in this category are now uncategorized.", 'success');
            redirect('categories.php');
        } catch (PDOException $e) {
            error_log('[GP Collective] Category delete failure: ' . $e->getMessage());
            flash_set('error', 'Database error removing category.', 'error');
            redirect('categories.php');
        }
    }
}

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
    flash_set('error', 'Could not load categories list.', 'error');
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
                        <th style="text-align: center;">Products</th>
                        <th style="text-align: right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($categories)): ?>
                        <tr>
                            <td colspan="5">
                                <div class="empty-state">
                                    <p class="empty-state__title">No categories defined</p>
                                    <p class="empty-state__desc">Create your first merchandise category using the form on the right.</p>
                                </div>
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
                                <td style="text-align: center;">
                                    <a href="products.php?category=<?= (int)$cat['id'] ?>" class="badge badge--neutral">
                                        <?= (int)$cat['active_products_count'] ?> item<?= (int)$cat['active_products_count'] !== 1 ? 's' : '' ?>
                                    </a>
                                </td>
                                <td style="text-align: right;">
                                    <div style="display: inline-flex; gap: 6px;">
                                        <a href="categories.php?edit=<?= (int)$cat['id'] ?>" class="btn btn--outline btn--sm">Edit</a>
                                        <?php if ($is_super_admin): ?>
                                            <form method="POST" action="categories.php" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this category? Products in this category will become uncategorized.');">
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
            <form method="POST" action="categories.php">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="<?= $category_edit ? 'update_category' : 'create_category' ?>">
                <?php if ($category_edit): ?>
                    <input type="hidden" name="category_id" value="<?= (int)$category_edit['id'] ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label for="name" class="form-label">Category Name <span style="color: var(--color-danger);">*</span></label>
                    <input type="text" name="name" id="name" class="form-control" placeholder="e.g. Campus Hoodies &amp; Jackets" required value="<?= e($category_edit['name'] ?? '') ?>">
                    <div class="form-hint">A URL slug will be automatically created from this name.</div>
                </div>

                <div class="form-group">
                    <label for="description" class="form-label">Description (Optional)</label>
                    <textarea name="description" id="description" class="form-textarea" placeholder="Brief merchandise classification summary..."><?= e($category_edit['description'] ?? '') ?></textarea>
                </div>

                <button type="submit" class="btn btn--primary" style="width: 100%;">
                    <?= $category_edit ? 'Save Changes' : 'Create Category' ?>
                </button>
            </form>
        </div>
    </div>

</div>

<?php
require_once __DIR__ . '/includes/views/footer.php';
?>
