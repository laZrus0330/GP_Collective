<?php require_once __DIR__ . '/includes/handlers/change_password.inc.php'; ?>
<!DOCTYPE html>
<html lang="en">
<?php
$page_title      = 'Change Password — GP Collective';
$page_fonts      = ['Plus+Jakarta+Sans:wght@500;600;700;800', 'Inter:wght@400;500;600;700'];
$page_stylesheet = 'assets/css/styles.css';
require __DIR__ . '/includes/views/head.php';
?>
<body>

<!-- ── Navigation Bar ── -->
<header class="store-nav">
    <div class="nav-container">
        <a href="index.php" class="nav-brand">
            <img src="assets/logo/gp-logo.png" alt="GP Collective Logo" class="brand-logo-img">
            <div class="brand-text">
                <span class="brand-title">GP Collective</span>
                <span class="brand-sub">CSU Official Merchandise</span>
            </div>
        </a>

        <div class="nav-actions">
            <a href="index.php" class="btn btn-secondary change-password-btn-padding-font-size">
                <i data-lucide="arrow-left" width="16" height="16"></i>
                <span>Back to Store</span>
            </a>
            <a href="logout.php" class="btn btn-primary change-password-btn-padding-font-size-2">
                <i data-lucide="log-out" width="16" height="16"></i>
                <span>Logout</span>
            </a>
        </div>
    </div>
</header>

<!-- ── Main Form Section ── -->
<main class="page-container change-password-page-container-max-width-margin">
    <?php render_storefront_alerts(); ?>

    <div class="auth-card change-password-auth-card-background-border-radius">
        <div class="change-password-div-display-align-items">
            <div class="change-password-div-width-height">
                <i data-lucide="key-round" width="22" height="22"></i>
            </div>
            <div>
                <h1 class="change-password-h1-font-size-font-weight">Change Password</h1>
                <p class="change-password-p-font-size-color">Update your account password to keep your campus account secure.</p>
            </div>
        </div>

        <?php render_alert('danger', $error_message ?? ''); ?>

        <form action="change_password.php" method="POST" autocomplete="off" novalidate data-validate-form>
            <?= csrf_field() ?>

            <!-- Honeypot anti-bot protection -->
            <div class="u-hidden" aria-hidden="true">
                <input type="text" name="website" tabindex="-1" autocomplete="off">
            </div>

            <!-- Current Password -->
            <div class="form-group u-mb-125">
                <label class="change-password-label-display-font-weight" for="current_password">
                    Current Password <span class="change-password-span-color">*</span>
                </label>
                <div class="change-password-div-position">
                    <input type="password" id="current_password" name="current_password" data-validate="required" data-msg-required="Please enter your current password." required autocomplete="current-password"
                           class="form-control change-password-current-password-width-padding"
                           placeholder="••••••••••••">
                    <button class="change-password-button-position-right" type="button" onclick="togglePass('current_password', this)">
                        <i data-lucide="eye" width="18" height="18"></i>
                    </button>
                </div>
                <?php field_error('current_password', $field_errors['current_password'] ?? []); ?>
            </div>

            <!-- New Password -->
            <div class="form-group u-mb-125">
                <label class="change-password-label-display-font-weight" for="new_password">
                    New Password <span class="change-password-span-color">*</span>
                </label>
                <div class="change-password-div-position">
                    <input type="password" id="new_password" name="new_password" data-validate="new-password" data-label="New password" data-msg-required="Please enter a new password." required minlength="<?= PASSWORD_MIN_LENGTH ?>" autocomplete="new-password"
                           class="form-control change-password-current-password-width-padding"
                           placeholder="At least <?= PASSWORD_MIN_LENGTH ?> characters">
                    <button class="change-password-button-position-right" type="button" onclick="togglePass('new_password', this)">
                        <i data-lucide="eye" width="18" height="18"></i>
                    </button>
                </div>
                <?php field_error('new_password', $field_errors['new_password'] ?? []); ?>
            </div>

            <!-- Password Policy Hints -->
            <div class="change-password-div-background-border">
                <span class="change-password-span-font-weight-display">Password Requirements:</span>
                <ul class="change-password-ul-margin-padding-left">
                    <li>Minimum <?= PASSWORD_MIN_LENGTH ?> characters in length</li>
                    <li>At least one uppercase letter (A-Z) and one lowercase (a-z)</li>
                    <li>At least one numeric digit (0-9)</li>
                    <li>At least one special character symbol (!@#$%^&*...)</li>
                    <li>Cannot match your current password or your last 3 passwords</li>
                </ul>
            </div>

            <!-- Confirm New Password -->
            <div class="form-group change-password-form-group-margin-bottom">
                <label class="change-password-label-display-font-weight" for="confirm_password">
                    Confirm New Password <span class="change-password-span-color">*</span>
                </label>
                <div class="change-password-div-position">
                    <input type="password" id="confirm_password" name="confirm_password" data-validate="match" data-match="new_password" data-msg-required="Please re-enter your new password." required minlength="<?= PASSWORD_MIN_LENGTH ?>" autocomplete="new-password"
                           class="form-control change-password-current-password-width-padding"
                           placeholder="Re-type new password exactly">
                    <button class="change-password-button-position-right" type="button" onclick="togglePass('confirm_password', this)">
                        <i data-lucide="eye" width="18" height="18"></i>
                    </button>
                </div>
                <?php field_error('confirm_password', $field_errors['confirm_password'] ?? []); ?>
            </div>

            <!-- Action buttons -->
            <div class="change-password-div-display-gap">
                <a href="index.php" class="btn btn-secondary change-password-btn-padding-font-size-3">Cancel</a>
                <button type="submit" class="btn btn-primary change-password-btn-padding-font-size-4">
                    <i data-lucide="check" width="18" height="18"></i>
                    <span>Update Password</span>
                </button>
            </div>
        </form>
    </div>
</main>

<script src="<?= e(asset_url('assets/js/forms.js')) ?>"></script>
<script src="<?= e(asset_url('assets/js/script.js')) ?>"></script>
<script>
    lucide.createIcons();

    function togglePass(fieldId, btn) {
        const input = document.getElementById(fieldId);
        if (!input) return;
        if (input.type === 'password') {
            input.type = 'text';
            btn.innerHTML = '<i data-lucide="eye-off" width="18" height="18"></i>';
        } else {
            input.type = 'password';
            btn.innerHTML = '<i data-lucide="eye" width="18" height="18"></i>';
        }
        lucide.createIcons();
    }
</script>
</body>
</html>

