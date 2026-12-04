<?php
declare(strict_types=1);

/**
 * admin/includes/handlers/products.inc.php — Product create, update, stock, visibility and archive actions
 * ─────────────────────────────────────────────────────────────────────────────
 * POST actions for admin/products.php (moved verbatim from the page; see docs/STRUCTURE.md §2).
 * Included by the page after auth_guard.php, in the page's scope, so it sees
 * $pdo, $current_admin and any variables the page set before the include.
 */

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_check();

    $action = trim($_POST['action'] ?? '');

    // ── Helper: Upload and Validate Image Asset ──
    // On failure returns null and sets $error to a message for the image field.
    $handle_image_upload = static function(string $existing_path = '', ?string &$error = null): ?string {
        if (!isset($_FILES['product_image']) || $_FILES['product_image']['error'] === UPLOAD_ERR_NO_FILE) {
            return !empty($existing_path) ? $existing_path : null;
        }

        $file = $_FILES['product_image'];

        if ($file['error'] !== UPLOAD_ERR_OK) {
            error_log('[GP Collective] Product image upload failed, PHP upload error ' . (int) $file['error']);
            $error = match ((int) $file['error']) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The image is larger than 2 MB. Please choose a smaller file.',
                UPLOAD_ERR_PARTIAL => "The image didn't finish uploading. Please try again.",
                default => "We couldn't save the image. Please try again.",
            };
            return null;
        }

        if ($file['size'] > MAX_UPLOAD_BYTES) {
            $error = 'The image is larger than 2 MB. Please choose a smaller file.';
            return null;
        }

        // Validate MIME type with finfo
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime  = $finfo->file($file['tmp_name']);

        if (!in_array($mime, ALLOWED_MIME_TYPES, true)) {
            $error = 'Please choose a JPEG, PNG or WebP image.';
            return null;
        }

        // Generate safe randomized filename
        $ext_map = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
        ];
        $ext      = $ext_map[$mime] ?? 'jpg';
        $filename = 'prod_' . bin2hex(random_bytes(12)) . '.' . $ext;
        $dest     = UPLOADS_PATH . DIRECTORY_SEPARATOR . $filename;

        if (!move_uploaded_file($file['tmp_name'], $dest)) {
            error_log('[GP Collective] Product image could not be moved to ' . $dest);
            $error = "We couldn't save the image. Please try again.";
            return null;
        }

        // Relative path for database storage
        $rel_path = 'uploads/products/' . $filename;

        // Clean up previous uploaded image if not a default seed asset
        if (!empty($existing_path) && str_starts_with($existing_path, 'uploads/products/')) {
            $old_full = BASE_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $existing_path);
            if (file_exists($old_full)) {
                @unlink($old_full);
            }
        }

        return $rel_path;
    };

    // ── Helpers: field checks and the values to show again after a redirect ──
    $validate_product = static function(string $name, float $price): array {
        $errors = [];
        if ($name === '') {
            $errors['name'][] = 'Product name is required.';
        }
        if ($price <= 0) {
            $errors['price'][] = 'Enter a price above 0.';
        }
        return $errors;
    };
    $product_old = static fn(): array => [
        'name'                => trim((string) ($_POST['name'] ?? '')),
        'category_id'         => (int) ($_POST['category_id'] ?? 0),
        'price'               => trim((string) ($_POST['price'] ?? '')),
        'stock_quantity'      => (int) ($_POST['stock_quantity'] ?? 0),
        'low_stock_threshold' => (int) ($_POST['low_stock_threshold'] ?? 10),
        'campus'              => (string) ($_POST['campus'] ?? 'Both'),
        'description'         => trim((string) ($_POST['description'] ?? '')),
        'is_active'           => isset($_POST['is_active']) ? 1 : 0,
    ];

    // ── Action: Create Product ──
    if ($action === 'create_product') {
        $name        = trim($_POST['name'] ?? '');
        $category_id = safe_id($_POST['category_id'] ?? 0);
        $price       = (float)($_POST['price'] ?? 0);
        $stock       = max(0, (int)($_POST['stock_quantity'] ?? 0));
        $threshold   = max(0, (int)($_POST['low_stock_threshold'] ?? 10));
        $campus      = whitelisted($_POST['campus'] ?? 'Both', ['Main', 'Cabadbaran', 'Both'], 'Both');
        $description = trim($_POST['description'] ?? '');
        $is_active   = isset($_POST['is_active']) ? 1 : 0;

        // Field problems go back to the form, under each field (handbook §3.3).
        $errors = $validate_product($name, $price);
        $image_path = null;
        if (empty($errors)) {
            $image_error = null;
            $image_path  = $handle_image_upload('', $image_error);
            if ($image_error !== null) {
                $errors['product_image'][] = $image_error;
            }
        }
        if (!empty($errors)) {
            form_state_set('product', $errors, $product_old());
            flash_set('error', fix_fields_message(count($errors)));
            redirect('products.php?action=create');
        }
        $slug       = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $name), '-'));

        try {
            $stmt = $pdo->prepare(
                'INSERT INTO products 
                    (category_id, name, slug, description, price, stock_quantity, 
                     low_stock_threshold, campus, image_path, is_active, is_archived, 
                     created_by, created_at)
                 VALUES 
                    (?, ?, ?, ?, ?, ?, 
                     ?, ?, ?, ?, 0, 
                     ?, CURRENT_TIMESTAMP)'
            );
            $cat_val      = $category_id > 0 ? $category_id : null;
            $desc_val     = !empty($description) ? $description : null;
            $admin_id_val = (int)$current_admin['id'];

            $stmt->execute([
                $cat_val, $name, $slug, $desc_val, $price, $stock,
                $threshold, $campus, $image_path, $is_active,
                $admin_id_val
            ]);

            $new_id = (int) $pdo->lastInsertId();

            log_activity($pdo, 'product_created', 'product', $new_id, "Created product '{$name}' at " . format_currency($price) . " (Stock: {$stock}).");

            flash_set('success', "Product '{$name}' successfully added to catalog.");
            redirect('products.php');

        } catch (Exception $e) {
            error_log('[GP Collective] Product creation error: ' . $e->getMessage());
            flash_set('error', "We couldn't create the product. Please try again.");
            redirect('products.php?action=create');
        }
    }

    // ── Action: Update Product ──
    if ($action === 'update_product') {
        $product_id  = safe_id($_POST['product_id'] ?? 0);
        $name        = trim($_POST['name'] ?? '');
        $category_id = safe_id($_POST['category_id'] ?? 0);
        $price       = (float)($_POST['price'] ?? 0);
        $stock       = max(0, (int)($_POST['stock_quantity'] ?? 0));
        $threshold   = max(0, (int)($_POST['low_stock_threshold'] ?? 10));
        $campus      = whitelisted($_POST['campus'] ?? 'Both', ['Main', 'Cabadbaran', 'Both'], 'Both');
        $description = trim($_POST['description'] ?? '');
        $is_active   = isset($_POST['is_active']) ? 1 : 0;

        if ($product_id <= 0) {
            flash_set('error', 'That product no longer exists. It may have been deleted.');
            redirect('products.php');
        }

        // Fetch current product to check existing image
        $cur_stmt = $pdo->prepare('SELECT image_path, name, stock_quantity FROM products WHERE id = ? LIMIT 1');
        $cur_stmt->execute([$product_id]);
        $current_prod = $cur_stmt->fetch();

        if (!$current_prod) {
            flash_set('error', 'That product no longer exists. It may have been deleted.');
            redirect('products.php');
        }

        // Field problems go back to the form; a failed upload no longer
        // saves the product without its image.
        $errors = $validate_product($name, $price);
        $image_path = $current_prod['image_path'] ?? null;
        if (empty($errors)) {
            $image_error = null;
            $image_path  = $handle_image_upload($current_prod['image_path'] ?? '', $image_error);
            if ($image_error !== null) {
                $errors['product_image'][] = $image_error;
            }
        }
        if (!empty($errors)) {
            form_state_set('product', $errors, $product_old());
            flash_set('error', fix_fields_message(count($errors)));
            redirect('products.php?action=edit&id=' . $product_id);
        }
        $slug       = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $name), '-'));

        try {
            $stmt = $pdo->prepare(
                'UPDATE products
                 SET category_id = ?,
                     name = ?,
                     slug = ?,
                     description = ?,
                     price = ?,
                     stock_quantity = ?,
                     low_stock_threshold = ?,
                     campus = ?,
                     image_path = ?,
                     is_active = ?,
                     updated_at = CURRENT_TIMESTAMP
                 WHERE id = ?'
            );
            $cat_val  = $category_id > 0 ? $category_id : null;
            $desc_val = !empty($description) ? $description : null;

            $stmt->execute([
                $cat_val, $name, $slug, $desc_val, $price, $stock,
                $threshold, $campus, $image_path, $is_active,
                $product_id
            ]);

            log_activity(
                $pdo,
                'product_updated',
                'product',
                $product_id,
                "Updated product '{$name}'. Price: " . format_currency($price) . ", Stock: {$stock} (was {$current_prod['stock_quantity']})."
            );

            flash_set('success', "Product '{$name}' was updated successfully.");
            redirect('products.php');

        } catch (Exception $e) {
            error_log('[GP Collective] Product update error: ' . $e->getMessage());
            flash_set('error', "We couldn't save the product. Please try again.");
            redirect('products.php?action=edit&id=' . $product_id);
        }
    }

    // ── Action: Quick Stock Adjustment ──
    if ($action === 'quick_stock_adjust') {
        $product_id = safe_id($_POST['product_id'] ?? 0);
        $new_stock  = max(0, (int)($_POST['new_stock'] ?? 0));

        try {
            $stmt = $pdo->prepare('SELECT name, stock_quantity FROM products WHERE id = ? LIMIT 1');
            $stmt->execute([$product_id]);
            $prod = $stmt->fetch();

            if ($prod) {
                $upd = $pdo->prepare('UPDATE products SET stock_quantity = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
                $upd->execute([$new_stock, $product_id]);

                log_activity($pdo, 'product_stock_adjusted', 'product', $product_id, "Stock adjusted for '{$prod['name']}': {$prod['stock_quantity']} → {$new_stock}.");
                flash_set('success', "Stock updated for '{$prod['name']}' to {$new_stock}.");
            }
        } catch (Exception $e) {
            error_log('[GP Collective] Stock adjustment error: ' . $e->getMessage());
            flash_set('error', "We couldn't update the stock. Please try again.");
        }
        redirect('products.php');
    }

    // ── Action: Toggle Active / Hidden ──
    if ($action === 'toggle_visibility') {
        $product_id = safe_id($_POST['product_id'] ?? 0);
        try {
            $stmt = $pdo->prepare('SELECT name, is_active FROM products WHERE id = ? LIMIT 1');
            $stmt->execute([$product_id]);
            $prod = $stmt->fetch();

            if ($prod) {
                $new_state = (int)$prod['is_active'] === 1 ? 0 : 1;
                $upd = $pdo->prepare('UPDATE products SET is_active = ? WHERE id = ?');
                $upd->execute([$new_state, $product_id]);

                $label = $new_state === 1 ? 'visible' : 'hidden';
                log_activity($pdo, 'product_visibility_toggled', 'product', $product_id, "Product '{$prod['name']}' is now {$label}.");
                flash_set('success', "Product '{$prod['name']}' is now {$label}.");
            }
        } catch (Exception $e) {
            error_log('[GP Collective] Toggle visibility error: ' . $e->getMessage());
            flash_set('error', "We couldn't change the product's visibility. Please try again.");
        }
        redirect('products.php');
    }

    // ── Action: Archive Product (Soft-Delete) ──
    if ($action === 'archive_product') {
        $product_id = safe_id($_POST['product_id'] ?? 0);
        try {
            $stmt = $pdo->prepare('SELECT name FROM products WHERE id = ? LIMIT 1');
            $stmt->execute([$product_id]);
            $prod = $stmt->fetch();

            if ($prod) {
                $upd = $pdo->prepare('UPDATE products SET is_archived = 1, is_active = 0 WHERE id = ?');
                $upd->execute([$product_id]);

                log_activity($pdo, 'product_archived', 'product', $product_id, "Archived product '{$prod['name']}'.");
                flash_set('success', "Product '{$prod['name']}' was archived.");
            }
        } catch (Exception $e) {
            error_log('[GP Collective] Archive error: ' . $e->getMessage());
            flash_set('error', "We couldn't archive the product. Please try again.");
        }
        redirect('products.php');
    }

    // ── Action: Restore Product ──
    if ($action === 'restore_product') {
        $product_id = safe_id($_POST['product_id'] ?? 0);
        try {
            $stmt = $pdo->prepare('SELECT name FROM products WHERE id = ? LIMIT 1');
            $stmt->execute([$product_id]);
            $prod = $stmt->fetch();

            if ($prod) {
                $upd = $pdo->prepare('UPDATE products SET is_archived = 0, is_active = 1 WHERE id = ?');
                $upd->execute([$product_id]);

                log_activity($pdo, 'product_restored', 'product', $product_id, "Restored product '{$prod['name']}' to active catalog.");
                flash_set('success', "Product '{$prod['name']}' restored successfully.");
            }
        } catch (Exception $e) {
            error_log('[GP Collective] Restore error: ' . $e->getMessage());
            flash_set('error', "We couldn't restore the product. Please try again.");
        }
        redirect('products.php?filter=archived');
    }

    // ── Action: Permanent Delete (Super Admin only, strictly if 0 orders) ──
    if ($action === 'delete_product') {
        require_role('super_admin');

        $product_id = safe_id($_POST['product_id'] ?? 0);
        try {
            // Check if product is in order_items
            $ord_check = $pdo->prepare('SELECT COUNT(*) FROM order_items WHERE product_id = ?');
            $ord_check->execute([$product_id]);
            $order_count = (int) $ord_check->fetchColumn();

            if ($order_count > 0) {
                flash_set('error', "This product can't be deleted because it is in {$order_count} order(s). It stays archived so order records stay complete.");
                redirect('products.php?filter=archived');
            }

            $stmt = $pdo->prepare('SELECT name, image_path FROM products WHERE id = ? LIMIT 1');
            $stmt->execute([$product_id]);
            $prod = $stmt->fetch();

            if ($prod) {
                if (!empty($prod['image_path']) && str_starts_with($prod['image_path'], 'uploads/products/')) {
                    $file_to_del = BASE_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $prod['image_path']);
                    if (file_exists($file_to_del)) {
                        @unlink($file_to_del);
                    }
                }

                $del = $pdo->prepare('DELETE FROM products WHERE id = ?');
                $del->execute([$product_id]);

                log_activity($pdo, 'product_deleted_permanently', 'product', $product_id, "Permanently purged product '{$prod['name']}'.");
                flash_set('success', "Product '{$prod['name']}' permanently removed.");
            }
        } catch (Exception $e) {
            error_log('[GP Collective] Product permanent delete error: ' . $e->getMessage());
            flash_set('error', "We couldn't delete the product. Please try again.");
        }
        redirect('products.php?filter=archived');
    }
}
