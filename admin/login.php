<?php require_once __DIR__ . '/includes/handlers/login.inc.php'; ?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login — GP Collective</title>
    <meta name="description" content="Sign in to GP Collective Administrator Portal for Caraga State University.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>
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

                <?php if (!empty($success_message)): ?>
                    <div class="alert alert-success">
                        <i data-lucide="check-circle" width="17" height="17"></i>
                        <span><?php echo htmlspecialchars($success_message); ?></span>
                    </div>
                <?php endif; ?>

                <?php if (!empty($error_message)): ?>
                    <div class="alert alert-danger">
                        <i data-lucide="alert-circle" width="17" height="17"></i>
                        <span><?php echo htmlspecialchars($error_message); ?></span>
                    </div>
                <?php endif; ?>

                <form action="login.php" method="POST" id="admin-login-form" novalidate>
                    <?= csrf_field() ?>
                    <!-- Honeypot -->
                    <div style="display:none;" aria-hidden="true">
                        <input type="text" name="website" tabindex="-1" autocomplete="off">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="admin-username">
                            <i data-lucide="user-check"></i> Admin Username or Email
                        </label>
                        <div class="input-wrapper">
                            <input type="text" name="username" id="admin-username" class="form-control"
                                placeholder="Enter admin username or email"
                                value="<?php echo htmlspecialchars($username_val); ?>" required>
                        </div>
                        <div class="field-error-msg" id="admin-username-error">
                            <i data-lucide="alert-circle"></i>
                            <span>Please enter your admin username or email.</span>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="admin-password">
                            <i data-lucide="lock"></i> Password
                        </label>
                        <div class="input-wrapper has-toggle">
                            <input type="password" name="password" class="form-control" id="admin-password"
                                placeholder="Enter admin password" required>
                            <button type="button" class="password-toggle" data-target="admin-password" aria-label="Toggle password visibility">
                                <i data-lucide="eye"></i>
                            </button>
                        </div>
                        <div class="field-error-msg" id="admin-password-error">
                            <i data-lucide="alert-circle"></i>
                            <span>Please enter your password.</span>
                        </div>
                    </div>

                    <?php if (!empty($show_captcha)): ?>
                        <!-- Conditional Admin CAPTCHA Challenge -->
                        <div class="form-group" style="margin-top:1rem;">
                            <label class="form-label" for="admin-captcha"><i data-lucide="shield-alert"></i> Security Verification</label>
                            <div style="display:flex;align-items:center;gap:0.75rem;margin-bottom:0.5rem;">
                                <img src="../captcha.php" id="admin-captcha-img" alt="Security Challenge" style="height:44px;width:150px;border-radius:6px;border:1px solid var(--border-color, #DFE7E0);background:#FAFBFA;display:block;">
                                <button type="button" class="btn btn-secondary" onclick="reloadAdminCaptcha()" style="padding:0.45rem 0.75rem;display:inline-flex;align-items:center;gap:0.35rem;font-size:0.8rem;" title="Get a new challenge">
                                    <i data-lucide="refresh-cw" width="14" height="14"></i> Reload
                                </button>
                            </div>
                            <div class="input-wrapper">
                                <input type="text" name="captcha" id="admin-captcha" class="form-control" placeholder="Enter characters above" maxlength="6" autocomplete="off" required style="font-family:monospace;letter-spacing:2px;text-transform:uppercase;">
                            </div>
                        </div>
                    <?php endif; ?>

                    <button type="submit" class="btn btn-green btn-block btn-submit-spacing" style="margin-top:1.25rem;">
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
<script src="../assets/js/script.js"></script>
<script>
    lucide.createIcons();
    function reloadAdminCaptcha() {
        const img = document.getElementById('admin-captcha-img');
        if (img) {
            img.src = '../captcha.php?v=' + Date.now();
        }
    }
</script>
</body>
</html>
