<?php
declare(strict_types=1);

/**
 * admin/includes/handlers/reviews.inc.php — Review moderation (hide, unhide, delete)
 * ─────────────────────────────────────────────────────────────────────────────
 * POST actions for admin/reviews.php (moved verbatim from the page; see docs/STRUCTURE.md §2).
 * Included by the page after auth_guard.php, in the page's scope, so it sees
 * $pdo, $current_admin and any variables the page set before the include.
 */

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
                flash_set('error', 'That review no longer exists. It may have been deleted.');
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

            flash_set('success', "Review #{$review_id} has been {$action_label}.");
        } catch (PDOException $e) {
            error_log('[GP Collective] Review toggle error: ' . $e->getMessage());
            flash_set('error', "We couldn't change the review's visibility. Please try again.");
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
                flash_set('success', "Review #{$review_id} was permanently removed.");
            }
        } catch (PDOException $e) {
            error_log('[GP Collective] Review delete error: ' . $e->getMessage());
            flash_set('error', "We couldn't delete the review. Please try again.");
        }
        redirect('reviews.php');
    }
}
