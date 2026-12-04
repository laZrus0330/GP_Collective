<?php
require_once __DIR__ . '/includes/handlers/change_password.inc.php';
require_once __DIR__ . '/includes/views/header.php';
?>

<div class="admin-page-header">
    <div class="admin-page-header__content">
        <h2 class="admin-page-header__title">Account Security</h2>
        <p class="admin-page-header__subtitle">Change your administrator portal credentials.</p>
    </div>
</div>

<div style="max-width: 600px; margin: 0 auto 3rem auto;">
    <?php render_flash_message('danger', $error_message ?? ''); ?>

    <div class="card">
        <div class="card__header">
            <h3 class="card__title">Change Password</h3>
            <span class="badge badge--neutral"><?= e($current_admin['username'] ?? '') ?></span>
        </div>
        <div class="card__body">
            <form action="change_password.php" method="POST" autocomplete="off" novalidate data-validate-form>
                <?= csrf_field() ?>

                <div class="form-group u-mb-125">
                    <label class="form-label" for="current_password">Current Password <span class="u-text-required">*</span></label>
                    <input type="password" id="current_password" name="current_password" data-validate="required" data-msg-required="Please enter your current password." required
                           class="form-control" placeholder="••••••••••••">
                    <?php field_error('current_password', $field_errors['current_password'] ?? []); ?>
                </div>

                <div class="form-group u-mb-125">
                    <label class="form-label" for="new_password">New Password <span class="u-text-required">*</span></label>
                    <input type="password" id="new_password" name="new_password" data-validate="new-password" data-label="New password" data-msg-required="Please enter a new password." required minlength="<?= PASSWORD_MIN_LENGTH ?>"
                           class="form-control" placeholder="At least <?= PASSWORD_MIN_LENGTH ?> characters with mixed cases &amp; symbols">
                    <?php field_error('new_password', $field_errors['new_password'] ?? []); ?>
                </div>

                <div style="background:var(--color-bg-secondary, #f8fafc); border:1px solid var(--color-border, #e2e8f0); border-radius:6px; padding:0.85rem 1rem; margin-bottom:1.25rem; font-size:0.8rem; color:var(--color-text-muted, #64748b);">
                    <strong style="display:block; margin-bottom:0.35rem; color:var(--color-text, #1e293b);">Password Complexity Policy:</strong>
                    <ul style="margin:0; padding-left:1.2rem; line-height:1.5;">
                        <li>At least <?= PASSWORD_MIN_LENGTH ?> characters in length</li>
                        <li>At least one uppercase and one lowercase letter</li>
                        <li>At least one numeric digit (0-9)</li>
                        <li>At least one special character (!@#$%^&*...)</li>
                        <li>Cannot be identical to your current password</li>
                    </ul>
                </div>

                <div class="form-group" style="margin-bottom: 1.5rem;">
                    <label class="form-label" for="confirm_password">Confirm New Password <span class="u-text-required">*</span></label>
                    <input type="password" id="confirm_password" name="confirm_password" data-validate="match" data-match="new_password" data-msg-required="Please re-enter your new password." required minlength="<?= PASSWORD_MIN_LENGTH ?>"
                           class="form-control" placeholder="Re-type new password exactly">
                    <?php field_error('confirm_password', $field_errors['confirm_password'] ?? []); ?>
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

