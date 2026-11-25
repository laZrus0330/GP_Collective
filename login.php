<?php require_once __DIR__ . '/includes/handlers/login.inc.php'; ?>

<?php
// Handrail helpers for the handbook (§8.2–8.3):
$lockoutInfo = (!empty($email) && class_exists('PDO'))
    ? get_lockout_status($pdo, 'user', $email)
    : ['locked' => false, 'tier' => 0, 'retry_after' => 0, 'failures' => 0, 'reason' => null, 'last_failure' => null];
$forgotFailures = (!empty($email)) ? consecutive_failures_for_identifier($pdo, 'user', $email) : 0;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Login — GP Collective</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@700&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <link rel="stylesheet" href="assets/css/styles.css">
</head>
<body>
<div class="auth-layout">

    <!-- ── Decorative brand panel (desktop) ── -->
    <aside class="auth-brand">
        <div class="auth-brand-logo-wrap">
            <img src="assets/logo/gp-logo.png" alt="GP Collective Logo" class="auth-brand-logo">
        </div>
        <p class="auth-brand-name">GP Collective</p>
        <span class="auth-brand-tagline">— Merch &amp; Essentials —</span>
        <div class="auth-brand-divider"></div>
        <p class="auth-brand-subtitle">The official merchandise &amp; essentials store for <strong>both Campuses of Caraga State University</strong>.</p>
    </aside>

    <!-- ── Form panel ── -->
    <main class="auth-main">
        <div class="auth-wrapper">

            <!-- Mobile logo -->
            <div class="auth-logo">
                <img src="assets/logo/gp-logo.png" alt="GP Collective Logo">
            </div>

            <div class="auth-card">
                <h2>Welcome</h2>
                <p class="subtitle">Sign in with your official school email to access campus merch.</p>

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

                <form action="login.php" method="POST" id="login-form" novalidate>
                    <?= csrf_field() ?>
                    <!-- Honeypot -->
                    <div style="display:none;" aria-hidden="true">
                        <input type="text" name="website" tabindex="-1" autocomplete="off">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="login-email"><i data-lucide="mail"></i> Official School Email or Student ID</label>
                        <div class="input-wrapper">
                            <input type="text" name="email" id="login-email" class="form-control"
                                placeholder="username@carsu.edu.ph or 2021-0281"
                                autocomplete="username" autocapitalize="none" spellcheck="false" autofocus
                                value="<?php echo htmlspecialchars($email); ?>" required>
                        </div>
                        <div class="field-error-msg" id="login-email-error">
                            <i data-lucide="alert-circle"></i>
                            <span>Please enter your official CSU email or Student/Employee ID.</span>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="login-password"><i data-lucide="lock"></i> Password</label>
                        <div class="input-wrapper has-toggle">
                            <input type="password" name="password" class="form-control" id="login-password"
                                placeholder="Enter your password" autocomplete="current-password" required>
                            <button type="button" class="password-toggle" data-target="login-password" aria-label="Toggle password visibility">
                                <i data-lucide="eye"></i>
                            </button>
                        </div>
                        <div class="field-error-msg" id="login-password-error">
                            <i data-lucide="alert-circle"></i>
                            <span>Please enter your password.</span>
                        </div>
                        <div id="forgot-link-row" style="text-align:right;margin-top:0.4rem;<?= ($forgotFailures < 2) ? 'display:none;' : '' ?>">
                            <a id="forgot-link" href="forgot_password.php" style="font-size:0.8rem;color:var(--text-secondary);text-decoration:none;">Forgot password? Reset Here</a>
                        </div>
                    </div>

                    <?php if (!empty($show_captcha)): ?>
                        <!-- Conditional Security Verification -->
                        <div class="form-group" style="margin-top:1rem;">
                            <label class="form-label" for="login-captcha"><i data-lucide="shield-alert"></i> Security Verification</label>
                            <div style="display:flex;align-items:center;gap:0.75rem;margin-bottom:0.5rem;">
                                <img src="captcha.php" id="login-captcha-img" alt="Security Challenge" style="height:44px;width:150px;border-radius:6px;border:1px solid var(--border-color, #DFE7E0);background:#FAFBFA;display:block;">
                                <button type="button" class="btn btn-secondary" onclick="reloadLoginCaptcha()" style="padding:0.45rem 0.75rem;display:inline-flex;align-items:center;gap:0.35rem;font-size:0.8rem;" title="Get a new challenge">
                                    <i data-lucide="refresh-cw" width="14" height="14"></i> Reload
                                </button>
                            </div>
                            <div class="input-wrapper">
                                <input type="text" name="captcha" id="login-captcha" class="form-control" placeholder="Enter characters above" maxlength="6" autocomplete="off" required style="font-family:monospace;letter-spacing:2px;text-transform:uppercase;">
                            </div>
                        </div>
                    <?php endif; ?>

                    <div id="lockout-countdown" class="lockout-countdown" style="display:none;">
                        <i data-lucide="shield-alert"></i> <span id="lockout-timer-text" style="color:#DC2626;"></span>
                    </div>
                    <button type="submit" class="btn btn-primary btn-block" style="margin-top:1.25rem;" id="login-submit">
                        Sign In
                    </button>
                </form>

                <div class="auth-footer">
                    Don't have an account? <a id="register-link" href="register.php">Create an account</a>
                </div>
            </div>
        </div>
    </main>

</div>
<script src="assets/js/script.js"></script>
<script>
    lucide.createIcons();
    window.lockoutRetry = <?= (int)($lockoutInfo['retry_after'] ?? 0); ?>;
    window.lockoutLocked = <?= !empty($lockoutInfo['locked']) ? 'true' : 'false'; ?>;
    function reloadLoginCaptcha() {
        const img = document.getElementById('login-captcha-img');
        if (img) {
            img.src = 'captcha.php?v=' + Date.now();
        }
    }
</script>
</body>
</html>
