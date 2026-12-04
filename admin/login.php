<?php require_once __DIR__ . '/includes/handlers/login.inc.php'; ?>

<!DOCTYPE html>
<html lang="en">
<?php
$page_title      = 'Admin Login — GP Collective';
$page_description = 'Sign in to GP Collective Administrator Portal for Caraga State University.';
$page_fonts      = ['Inter:wght@400;500;600;700', 'Playfair+Display:wght@700'];
$page_stylesheet = '../assets/css/admin.css';
require __DIR__ . '/../includes/views/head.php';
?>
<body>
<div class="auth-layout">

    <!-- Brand panel -->
    <aside class="auth-brand admin-brand admin-brand-sticky">
        <div class="auth-brand-logo-wrap">
            <img src="../assets/logo/gp-logo.png" alt="GP Collective Logo" class="auth-brand-logo">
        </div>
        <p class="auth-brand-name">GP Collective</p>
        <span class="auth-brand-tagline">— ADMIN PORTAL —</span>
        <div class="auth-brand-divider"></div>
        <p class="auth-brand-subtitle">
            Sign in to access your administrator portal to manage campus merchandise, products, and student orders for
            <strong>both Campuses of Caraga State University</strong>.
        </p>
    </aside>

    <!-- Form panel -->
    <main class="auth-main">
        <div class="auth-wrapper">

            <div class="auth-logo">
                <img src="../assets/logo/gp-logo.png" alt="GP Collective Logo">
            </div>

            <div class="auth-card">
                <span class="role-badge admin-login">
                    <i data-lucide="shield-check" width="11" height="11"></i> Admin Portal
                </span>
                <h2>Admin Sign In</h2>
                <p class="subtitle">Access merchandise management &amp; administration.</p>

                <!-- Flash Messages -->
                <?php render_storefront_alerts(); ?>

                <?php render_alert('success', $success_message ?? ''); ?>

                <?php render_alert('danger', $error_message ?? ''); ?>

                <form action="login.php" method="POST" id="admin-login-form" novalidate data-validate-form>
                    <?= csrf_field() ?>
                    <!-- Honeypot -->
                    <div style="display:none;" aria-hidden="true">
                        <input type="text" name="website" tabindex="-1" autocomplete="off">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="admin-username">
                            <i data-lucide="user-check"></i> Admin Username or Email <span class="u-text-required">*</span>
                        </label>
                        <div class="input-wrapper">
                            <input type="text" name="username" id="admin-username" class="form-control" data-validate="required" data-msg-required="Please enter your admin username or email."
                                placeholder="Enter admin username or email"
                                value="<?php echo htmlspecialchars($username_val); ?>" required>
                        </div>
                        <?php field_error('admin-username'); ?>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="admin-password">
                            <i data-lucide="lock"></i> Password <span class="u-text-required">*</span>
                        </label>
                        <div class="input-wrapper has-toggle">
                            <input type="password" name="password" class="form-control" id="admin-password" data-validate="required" data-msg-required="Please enter your password."
                                placeholder="Enter admin password" required>
                            <button type="button" class="password-toggle" data-target="admin-password" aria-label="Toggle password visibility">
                                <i data-lucide="eye"></i>
                            </button>
                        </div>
                        <?php field_error('admin-password'); ?>
                    </div>

                    <?php if (!empty($show_captcha)): ?>
                        <!-- Conditional Admin CAPTCHA Challenge -->
                        <div class="form-group u-mt-1">
                            <label class="form-label" for="admin-captcha"><i data-lucide="shield-alert"></i> Security Verification <span class="u-text-required">*</span></label>
                            <div class="u-row-center">
                                <img class="captcha-img" src="../captcha.php" id="admin-captcha-img" alt="Security Challenge">
                                <button type="button" class="btn btn-secondary u-btn-compact" data-captcha-reload="admin-captcha-img" title="Get a new challenge">
                                    <i data-lucide="refresh-cw" width="14" height="14"></i> Reload
                                </button>
                            </div>
                            <div class="input-wrapper">
                                <input type="text" name="captcha" id="admin-captcha" class="form-control captcha-input" data-validate="required" data-msg-required="Please enter the characters shown." placeholder="Enter characters above" maxlength="6" autocomplete="off" required>
                            </div>
                            <?php field_error('admin-captcha'); ?>
                        </div>
                    <?php endif; ?>

                    <button type="submit" class="btn btn-green btn-block btn-submit-spacing u-mt-125">
                        <i data-lucide="log-in" width="16" height="16"></i> Login to Admin Portal
                    </button>
                </form>

                <div class="auth-footer">
                    <a href="../forgot_password.php">Forgot password?</a><br>
                    Need an admin account? <a href="register.php">Register here</a><br>
                    <a href="../index.php">Back to store</a>
                </div>

            </div>
        </div>
    </main>

</div>
<script src="../assets/js/forms.js"></script>
<script src="../assets/js/script.js"></script>
</body>
</html>
