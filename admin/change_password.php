<?php
declare(strict_types=1);

/**
 * admin/change_password.php — Admin Change Password
 * ─────────────────────────────────────────────────────────────────────────────
 * Allows authenticated administrators to update their account password.
 */

require_once __DIR__ . '/includes/auth_guard.php';
require_once __DIR__ . '/../includes/services/validators.php';
require_once __DIR__ . '/../includes/services/mailer.php';

$page_title  = 'Change Password';
$active_page = 'change_password';

$adminId    = (int) ($current_admin['id'] ?? 0);
$adminEmail = $current_admin['email'] ?? '';
$adminName  = $current_admin['full_name'] ?? 'Admin';

$error_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $currentPassword = $_POST['current_password'] ?? '';
    $newPassword     = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if (empty($currentPassword) || empty($newPassword) || empty($confirmPassword)) {
        $error_message = 'All password fields are required.';
    } else {
        $admin = null;
        try {
            $stmt = $pdo->prepare('SELECT id, full_name, email, password FROM admins WHERE id = ? LIMIT 1');
            $stmt->execute([$adminId]);
            $admin = $stmt->fetch();

            if (!$admin || !password_verify($currentPassword, $admin['password'])) {
                $error_message = 'The current password you entered is incorrect.';
                log_event($pdo, 'password_change_failed', 'admin', $adminId, $adminEmail, [
                    'reason' => 'incorrect_current_password',
                ], 'warning');
            } else {
                $strength = validate_password_strength($newPassword);
                if (!$strength['valid']) {
                    $error_message = implode(' ', $strength['errors']);
                } elseif ($currentPassword === $newPassword) {
                    $error_message = 'Your new password cannot be identical to your current password.';
                } elseif ($newPassword !== $confirmPassword) {
                    $error_message = 'New password and confirmation password do not match.';
                } else {
                    $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
                    $updateStmt = $pdo->prepare('UPDATE admins SET password = ? WHERE id = ?');
                    $updateStmt->execute([$newHash, $adminId]);

                    log_event($pdo, 'password_change_success', 'admin', $adminId, $adminEmail);

                    // Send security notification email
                    $noticeHtml = "<p>Hello " . htmlspecialchars($adminName) . ",</p>"
                                . "<p>Your GP Collective administrator account password was successfully changed on " . date('M j, Y g:i A') . ".</p>"
                                . "<p>If you did not make this change, please report this incident immediately to the system administrator.</p>";
                    send_email($adminEmail, $adminName, 'Security Notice: Administrator Password Changed', $noticeHtml);

                    flash_set('success', 'Your password has been changed successfully.');
                    header('Location: change_password.php');
                    exit();
                }
            }
        } catch (PDOException $e) {
            error_log('[GP Collective] admin change_password error: ' . $e->getMessage());
            $error_message = 'A database error occurred. Please try again.';
        }
    }
}

require_once __DIR__ . '/includes/views/header.php';
?>

<div class="admin-page-header">
    <div class="admin-page-header__content">
        <h2 class="admin-page-header__title">Account Security</h2>
        <p class="admin-page-header__subtitle">Change your administrator portal credentials.</p>
    </div>
</div>

<div style="max-width: 600px; margin: 0 auto 3rem auto;">
    <?php if (!empty($error_message)): ?>
        <div class="flash flash--danger" style="margin-bottom:1.5rem;">
            <?= e($error_message) ?>
        </div>
    <?php endif; ?>

    <div class="admin-card">
        <div class="admin-card__header">
            <h3 class="admin-card__title">Change Password</h3>
            <span class="badge badge--neutral"><?= e($current_admin['username'] ?? '') ?></span>
        </div>
        <div class="admin-card__body">
            <form action="change_password.php" method="POST" autocomplete="off">
                <?= csrf_field() ?>

                <div class="form-group" style="margin-bottom: 1.25rem;">
                    <label class="form-label" for="current_password">Current Password <span style="color:var(--color-danger);">*</span></label>
                    <input type="password" id="current_password" name="current_password" required
                           class="form-control" placeholder="••••••••••••">
                </div>

                <div class="form-group" style="margin-bottom: 1.25rem;">
                    <label class="form-label" for="new_password">New Password <span style="color:var(--color-danger);">*</span></label>
                    <input type="password" id="new_password" name="new_password" required minlength="10"
                           class="form-control" placeholder="At least 10 characters with mixed cases & symbols">
                </div>

                <div style="background:var(--color-bg-secondary, #f8fafc); border:1px solid var(--color-border, #e2e8f0); border-radius:6px; padding:0.85rem 1rem; margin-bottom:1.25rem; font-size:0.8rem; color:var(--color-text-muted, #64748b);">
                    <strong style="display:block; margin-bottom:0.35rem; color:var(--color-text, #1e293b);">Password Complexity Policy:</strong>
                    <ul style="margin:0; padding-left:1.2rem; line-height:1.5;">
                        <li>At least 10 characters in length</li>
                        <li>At least one uppercase and one lowercase letter</li>
                        <li>At least one numeric digit (0-9)</li>
                        <li>At least one special character (!@#$%^&*...)</li>
                        <li>Cannot be identical to your current password</li>
                    </ul>
                </div>

                <div class="form-group" style="margin-bottom: 1.5rem;">
                    <label class="form-label" for="confirm_password">Confirm New Password <span style="color:var(--color-danger);">*</span></label>
                    <input type="password" id="confirm_password" name="confirm_password" required minlength="10"
                           class="form-control" placeholder="Re-type new password exactly">
                </div>

                <div style="display:flex; justify-content:flex-end; gap:0.75rem;">
                    <a href="overview.php" class="btn btn--secondary">Cancel</a>
                    <button type="submit" class="btn btn--primary">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:4px;">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <span>Update Password</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php
require_once __DIR__ . '/includes/views/footer.php';
?>

