<?php require_once __DIR__ . '/includes/handlers/login.inc.php'; ?>

<?php
// Handrail helpers for the handbook (§8.2–8.3). Failures are recorded under
// the canonical identifier (the account email), so look them up the same way;
// the raw text would miss sign-ins by Student ID or username.
$lockoutIdent = $canonicalEmail ?? $email;
$lockoutInfo = (!empty($lockoutIdent) && class_exists('PDO'))
    ? get_lockout_status($pdo, 'user', $lockoutIdent)
    : ['locked' => false, 'tier' => 0, 'retry_after' => 0, 'failures' => 0, 'reason' => null, 'last_failure' => null];
$forgotFailures = (!empty($lockoutIdent)) ? consecutive_failures_for_identifier($pdo, 'user', $lockoutIdent) : 0;
?>

<!DOCTYPE html>
<html lang="en">
<?php
$page_title      = 'Student Login — GP Collective';
$page_fonts      = ['Inter:wght@400;500;600;700', 'Playfair+Display:wght@700'];
$page_stylesheet = 'assets/css/styles.css';
require __DIR__ . '/includes/views/head.php';
?>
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

                <?php render_alert('success', $success_message ?? ''); ?>

                <?php render_alert('danger', $error_message ?? ''); ?>

                <form action="login.php" method="POST" id="login-form" novalidate data-validate-form>
                    <?= csrf_field() ?>
                    <!-- Honeypot -->
                    <div style="display:none;" aria-hidden="true">
                        <input type="text" name="website" tabindex="-1" autocomplete="off">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="login-email"><i data-lucide="mail"></i> Official School Email or Student ID <span class="u-text-required">*</span></label>
                        <div class="input-wrapper">
                            <input type="text" name="email" id="login-email" class="form-control" data-validate="login-id" data-msg-required="Please enter your school email or Student ID."
                                placeholder="username@carsu.edu.ph or 2021-0281"
                                autocomplete="username" autocapitalize="none" spellcheck="false" autofocus
                                value="<?php echo htmlspecialchars($email); ?>" required>
                        </div>
                        <?php field_error('login-email'); ?>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="login-password"><i data-lucide="lock"></i> Password <span class="u-text-required">*</span></label>
                        <div class="input-wrapper has-toggle">
                            <input type="password" name="password" class="form-control" id="login-password" data-validate="required" data-msg-required="Please enter your password."
                                placeholder="Enter your password" autocomplete="current-password" required>
                            <button type="button" class="password-toggle" data-target="login-password" aria-label="Toggle password visibility">
                                <i data-lucide="eye"></i>
                            </button>
                        </div>
                        <?php field_error('login-password'); ?>
                        <div id="forgot-link-row" style="text-align:right;margin-top:0.4rem;<?= ($forgotFailures < FORGOT_LINK_AFTER_FAILURES) ? 'display:none;' : '' ?>">
                            <a id="forgot-link" href="forgot_password.php" style="font-size:0.8rem;color:var(--text-secondary);text-decoration:none;">Forgot password? Reset Here</a>
                        </div>
                    </div>

                    <?php if (!empty($show_captcha)): ?>
                        <!-- Conditional Security Verification -->
                        <div class="form-group u-mt-1">
                            <label class="form-label" for="login-captcha"><i data-lucide="shield-alert"></i> Security Verification <span class="u-text-required">*</span></label>
                            <div class="u-row-center">
                                <img class="captcha-img" src="captcha.php" id="login-captcha-img" alt="Security Challenge">
                                <button type="button" class="btn btn-secondary u-btn-compact" data-captcha-reload="login-captcha-img" title="Get a new challenge">
                                    <i data-lucide="refresh-cw" width="14" height="14"></i> Reload
                                </button>
                            </div>
                            <div class="input-wrapper">
                                <input type="text" name="captcha" id="login-captcha" class="form-control captcha-input" data-validate="required" data-msg-required="Please enter the characters shown." placeholder="Enter characters above" maxlength="6" autocomplete="off" required>
                            </div>
                            <?php field_error('login-captcha'); ?>
                        </div>
                    <?php endif; ?>

                    <div id="lockout-countdown" class="lockout-countdown" style="display:none;"
                         data-locked="<?= !empty($lockoutInfo['locked']) ? 'true' : 'false' ?>"
                         data-retry-after="<?= (int)($lockoutInfo['retry_after'] ?? 0) ?>">
                        <i data-lucide="shield-alert"></i> <span class="u-text-required" id="lockout-timer-text"></span>
                    </div>
                    <button type="submit" class="btn btn-primary btn-block u-mt-125" id="login-submit">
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
<script src="assets/js/forms.js"></script>
<script src="assets/js/script.js"></script>
</body>
</html>
