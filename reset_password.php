<?php require_once __DIR__ . '/includes/handlers/reset_password.inc.php'; ?>
<!DOCTYPE html>
<html lang="en">
<?php
$page_title      = 'Create New Password — GP Collective';
$page_fonts      = ['Plus+Jakarta+Sans:wght@500;600;700;800', 'Inter:wght@400;500;600;700'];
$page_stylesheet = 'assets/css/styles.css';
require __DIR__ . '/includes/views/head.php';
?>
<body>
<div class="auth-layout">

    <aside class="auth-brand">
        <div class="auth-brand-logo-wrap">
            <img src="assets/logo/gp-logo.png" alt="GP Collective Logo" class="auth-brand-logo">
        </div>
        <p class="auth-brand-name">GP Collective</p>
        <span class="auth-brand-tagline">— Merch &amp; Essentials —</span>
        <div class="auth-brand-divider"></div>
        <p class="auth-brand-subtitle">
            Secure Password Recovery for <strong>Caraga State University</strong> Main Campus &amp; Cabadbaran Campus.
        </p>
    </aside>

    <main class="auth-main">
        <div class="auth-wrapper forgot-password-auth-wrapper-max-width">

            <div class="auth-logo">
                <img src="assets/logo/gp-logo.png" alt="GP Collective Logo">
            </div>

            <div class="auth-card">
                <h2>New Password</h2>
                <p class="subtitle">Enter a new secure password for <strong><?= e($email) ?></strong>.</p>

                <?php render_storefront_alerts(); ?>

                <?php render_alert('danger', $error_message ?? ''); ?>

                <form action="reset_password.php" method="POST" id="reset-form" novalidate data-validate-form>
                    <?= csrf_field() ?>
                    <div class="u-hidden" aria-hidden="true">
                        <input type="text" name="website" tabindex="-1" autocomplete="off">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="reset-password"><i data-lucide="lock"></i> New Password <span class="u-text-required">*</span></label>
                        <div class="input-wrapper has-toggle">
                            <input type="password" name="new_password" class="form-control" id="reset-password" data-validate="new-password" data-label="New password" data-msg-required="Please enter a new password."
                                placeholder="At least <?= PASSWORD_MIN_LENGTH ?> characters" required minlength="<?= PASSWORD_MIN_LENGTH ?>" autocomplete="new-password" autofocus>
                            <button type="button" class="password-toggle" data-target="reset-password" aria-label="Toggle visibility">
                                <i data-lucide="eye"></i>
                            </button>
                        </div>
                        <?php field_error('reset-password', $field_errors['new_password'] ?? []); ?>
                        <small class="forgot-password-small-display-margin-top">
                            At least <?= PASSWORD_MIN_LENGTH ?> characters with uppercase, lowercase, number, and symbol. Recent passwords cannot be reused.
                        </small>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="reset-confirm-password"><i data-lucide="check-circle"></i> Confirm New Password <span class="u-text-required">*</span></label>
                        <div class="input-wrapper has-toggle">
                            <input type="password" name="confirm_password" class="form-control" id="reset-confirm-password" data-validate="match" data-match="reset-password" data-msg-required="Please re-enter your new password."
                                placeholder="Re-enter your new password" required minlength="<?= PASSWORD_MIN_LENGTH ?>" autocomplete="new-password">
                            <button type="button" class="password-toggle" data-target="reset-confirm-password" aria-label="Toggle visibility">
                                <i data-lucide="eye"></i>
                            </button>
                        </div>
                        <?php field_error('reset-confirm-password', $field_errors['confirm_password'] ?? []); ?>
                    </div>

                    <button type="submit" class="btn btn-primary btn-block u-mt-125">
                        Update Password
                    </button>
                </form>

                <div class="auth-footer u-mt-15">
                    Remember your credentials? <a href="login.php">Back to Sign In</a>
                </div>
            </div>
        </div>
    </main>

</div>
<script src="<?= e(asset_url('assets/js/forms.js')) ?>"></script>
<script src="<?= e(asset_url('assets/js/script.js')) ?>"></script>
</body>
</html>

