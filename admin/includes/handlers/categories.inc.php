<?php
declare(strict_types=1);

/**
 * admin/includes/handlers/categories.inc.php — Category create, update and delete
 * ─────────────────────────────────────────────────────────────────────────────
 * POST actions for admin/categories.php (moved verbatim from the page; see docs/STRUCTURE.md §2).
 * Included by the page after auth_guard.php, in the page's scope, so it sees
 * $pdo, $current_admin and any variables the page set before the include.
 */

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_check();

    $action = trim($_POST['action'] ?? '');

    // ── Action: Create Category ──
    if ($action === 'create_category') {
        $name        = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');

        $category_old = ['name' => $name, 'description' => $description];
        if ($name === '') {
            form_state_set('category', ['name' => ['Category name is required.']], $category_old);
            flash_set('error', fix_fields_message(1));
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
                form_state_set('category', ['name' => ["A category named \"{$name}\" already exists."]], $category_old);
                flash_set('error', fix_fields_message(1));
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
            flash_set('success', "Category '{$name}' was created successfully.");
            redirect('categories.php');
        } catch (PDOException $e) {
            error_log('[GP Collective] Category create failure: ' . $e->getMessage());
            flash_set('error', "We couldn't create the category. Please try again.");
            redirect('categories.php');
        }
    }

    // ── Action: Update Category ──
    if ($action === 'update_category') {
        $category_id = safe_id($_POST['category_id'] ?? 0);
        $name        = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');

        if ($category_id <= 0) {
            flash_set('error', 'That category no longer exists. It may have been deleted.');
            redirect('categories.php');
        }
        $category_old = ['name' => $name, 'description' => $description];
        if ($name === '') {
            form_state_set('category', ['name' => ['Category name is required.']], $category_old);
            flash_set('error', fix_fields_message(1));
            redirect('categories.php?edit=' . $category_id);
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
                form_state_set('category', ['name' => ["A category named \"{$name}\" already exists."]], $category_old);
                flash_set('error', fix_fields_message(1));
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
            flash_set('success', "Category '{$name}' updated successfully.");
            redirect('categories.php');
        } catch (PDOException $e) {
            error_log('[GP Collective] Category update failure: ' . $e->getMessage());
            flash_set('error', "We couldn't save the category. Please try again.");
            redirect('categories.php');
        }
    }

    // ── Action: Delete Category ──
    if ($action === 'delete_category') {
        require_role('super_admin'); // Only super_admin can delete categories

        $category_id = safe_id($_POST['category_id'] ?? 0);
        if ($category_id <= 0) {
            flash_set('error', 'That category no longer exists. It may have been deleted.');
            redirect('categories.php');
        }

        try {
            $stmt = $pdo->prepare('SELECT name FROM categories WHERE id = ? LIMIT 1');
            $stmt->execute([$category_id]);
            $cat = $stmt->fetch();

            if (!$cat) {
                flash_set('error', 'That category no longer exists. It may have been deleted.');
                redirect('categories.php');
            }

            // Products referencing this category will have category_id set to NULL by DB FK
            $del_stmt = $pdo->prepare('DELETE FROM categories WHERE id = ?');
            $del_stmt->execute([$category_id]);

            log_activity($pdo, 'category_deleted', 'category', $category_id, "Deleted category '{$cat['name']}'. Products unlinked.");
            flash_set('success', "Category '{$cat['name']}' was removed. Products previously in this category are now uncategorized.");
            redirect('categories.php');
        } catch (PDOException $e) {
            error_log('[GP Collective] Category delete failure: ' . $e->getMessage());
            flash_set('error', "We couldn't delete the category. Please try again.");
            redirect('categories.php');
        }
    }
}
