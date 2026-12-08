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
            <a href="index.php" class="btn btn-secondary" style="padding:0.45rem 1rem;font-size:0.85rem;display:inline-flex;align-items:center;gap:0.4rem;">
                <i data-lucide="arrow-left" width="16" height="16"></i>
                <span>Back to Store</span>
            </a>
            <a href="logout.php" class="btn btn-primary" style="padding:0.45rem 1.1rem;font-size:0.85rem;display:inline-flex;align-items:center;gap:0.4rem;">
                <i data-lucide="log-out" width="16" height="16"></i>
                <span>Logout</span>
            </a>
        </div>
    </div>
</header>

<!-- ── Main Form Section ── -->
<main class="page-container" style="max-width: 580px; margin: 3rem auto; padding: 0 1.25rem;">
    <?php render_storefront_alerts(); ?>

    <div class="auth-card" style="background:var(--white, #ffffff); border-radius:16px; border:1px solid var(--border,#e2e8f0); padding:2.25rem; box-shadow:0 4px 20px rgba(0,0,0,0.06);">
        <div style="display:flex;align-items:center;gap:0.75rem;margin-bottom:1.5rem;">
            <div style="width:44px;height:44px;border-radius:12px;background:rgba(21,128,61,0.1);display:flex;align-items:center;justify-content:center;color:#15803d;">
                <i data-lucide="key-round" width="22" height="22"></i>
            </div>
            <div>
                <h1 style="font-size:1.35rem;font-weight:700;color:var(--text-dark,#0f172a);margin:0;">Change Password</h1>
                <p style="font-size:0.85rem;color:var(--text-muted,#64748b);margin:0.2rem 0 0 0;">Update your account password to keep your campus account secure.</p>
            </div>
        </div>

        <?php render_alert('danger', $error_message ?? ''); ?>

        <form action="change_password.php" method="POST" autocomplete="off" novalidate data-validate-form>
            <?= csrf_field() ?>

            <!-- Honeypot anti-bot protection -->
            <div style="display:none;" aria-hidden="true">
                <input type="text" name="website" tabindex="-1" autocomplete="off">
            </div>

            <!-- Current Password -->
            <div class="form-group u-mb-125">
                <label for="current_password" style="display:block;font-weight:600;font-size:0.875rem;color:var(--text-dark,#0f172a);margin-bottom:0.4rem;">
                    Current Password <span style="color:#ef4444;">*</span>
                </label>
                <div style="position:relative;">
                    <input type="password" id="current_password" name="current_password" data-validate="required" data-msg-required="Please enter your current password." required autocomplete="current-password"
                           class="form-control" style="width:100%;padding:0.7rem 2.5rem 0.7rem 0.9rem;border-radius:8px;border:1px solid #cbd5e1;font-size:0.95rem;"
                           placeholder="••••••••••••">
                    <button type="button" onclick="togglePass('current_password', this)" style="position:absolute;right:0.75rem;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:#94a3b8;">
                        <i data-lucide="eye" width="18" height="18"></i>
                    </button>
                </div>
                <?php field_error('current_password', $field_errors['current_password'] ?? []); ?>
            </div>

            <!-- New Password -->
            <div class="form-group u-mb-125">
                <label for="new_password" style="display:block;font-weight:600;font-size:0.875rem;color:var(--text-dark,#0f172a);margin-bottom:0.4rem;">
                    New Password <span style="color:#ef4444;">*</span>
                </label>
                <div style="position:relative;">
                    <input type="password" id="new_password" name="new_password" data-validate="new-password" data-label="New password" data-msg-required="Please enter a new password." required minlength="<?= PASSWORD_MIN_LENGTH ?>" autocomplete="new-password"
                           class="form-control" style="width:100%;padding:0.7rem 2.5rem 0.7rem 0.9rem;border-radius:8px;border:1px solid #cbd5e1;font-size:0.95rem;"
                           placeholder="At least <?= PASSWORD_MIN_LENGTH ?> characters">
                    <button type="button" onclick="togglePass('new_password', this)" style="position:absolute;right:0.75rem;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:#94a3b8;">
                        <i data-lucide="eye" width="18" height="18"></i>
                    </button>
                </div>
                <?php field_error('new_password', $field_errors['new_password'] ?? []); ?>
            </div>

            <!-- Password Policy Hints -->
            <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:0.85rem;margin-bottom:1.25rem;font-size:0.8rem;color:#475569;">
                <span style="font-weight:600;display:block;margin-bottom:0.35rem;color:#0f172a;">Password Requirements:</span>
                <ul style="margin:0;padding-left:1.2rem;line-height:1.5;">
                    <li>Minimum <?= PASSWORD_MIN_LENGTH ?> characters in length</li>
                    <li>At least one uppercase letter (A-Z) and one lowercase (a-z)</li>
                    <li>At least one numeric digit (0-9)</li>
                    <li>At least one special character symbol (!@#$%^&*...)</li>
                    <li>Cannot match your current password or your last 3 passwords</li>
                </ul>
            </div>

            <!-- Confirm New Password -->
            <div class="form-group" style="margin-bottom: 1.5rem;">
                <label for="confirm_password" style="display:block;font-weight:600;font-size:0.875rem;color:var(--text-dark,#0f172a);margin-bottom:0.4rem;">
                    Confirm New Password <span style="color:#ef4444;">*</span>
                </label>
                <div style="position:relative;">
                    <input type="password" id="confirm_password" name="confirm_password" data-validate="match" data-match="new_password" data-msg-required="Please re-enter your new password." required minlength="<?= PASSWORD_MIN_LENGTH ?>" autocomplete="new-password"
                           class="form-control" style="width:100%;padding:0.7rem 2.5rem 0.7rem 0.9rem;border-radius:8px;border:1px solid #cbd5e1;font-size:0.95rem;"
                           placeholder="Re-type new password exactly">
                    <button type="button" onclick="togglePass('confirm_password', this)" style="position:absolute;right:0.75rem;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:#94a3b8;">
                        <i data-lucide="eye" width="18" height="18"></i>
                    </button>
                </div>
                <?php field_error('confirm_password', $field_errors['confirm_password'] ?? []); ?>
            </div>

            <!-- Action buttons -->
            <div style="display:flex;gap:0.75rem;justify-content:flex-end;align-items:center;">
                <a href="index.php" class="btn btn-secondary" style="padding:0.65rem 1.25rem;font-size:0.9rem;">Cancel</a>
                <button type="submit" class="btn btn-primary" style="padding:0.65rem 1.5rem;font-size:0.9rem;display:inline-flex;align-items:center;gap:0.4rem;">
                    <i data-lucide="check" width="18" height="18"></i>
                    <span>Update Password</span>
                </button>
            </div>
        </form>
    </div>
</main>

<script src="assets/js/forms.js"></script>
<script src="assets/js/script.js"></script>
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

