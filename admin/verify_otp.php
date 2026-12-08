<?php require_once __DIR__ . '/includes/handlers/verify_otp.inc.php'; ?>
<!DOCTYPE html>
<html lang="en">
<?php
$page_title      = 'Admin Authorization — GP Collective';
$page_fonts      = ['Plus+Jakarta+Sans:wght@500;600;700;800', 'Inter:wght@400;500;600;700'];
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
            Two-Step Administrator Authorization for <strong>Caraga State University</strong> Store Management.
        </p>
    </aside>

    <!-- Form panel -->
    <main class="auth-main">
        <div class="auth-wrapper verify-otp-auth-wrapper-max-width">

            <div class="auth-logo">
                <img src="../assets/logo/gp-logo.png" alt="GP Collective Logo">
            </div>

            <div class="auth-card">
                <span class="role-badge admin-login">
                    <i data-lucide="shield-check" width="11" height="11"></i> Admin 2FA
                </span>

                <div class="verify-otp-div-text-align-margin">
                    <h2>Authorize Session</h2>
                    <p class="subtitle verify-otp-subtitle-margin-top">
                        We sent a 6-digit code to <strong><?= e($maskedEmail) ?></strong>.
                    </p>
                </div>

                <!-- Flash Messages -->
                <?php render_storefront_alerts(); ?>

                <?php render_alert('danger', $error_message ?? ''); ?>

                <?php
                if (defined('SMTP_PASS') && SMTP_PASS === 'PLACEHOLDER_APP_PASSWORD' && !empty($_SESSION['dev_last_otp'])):
                    $devOtp = $_SESSION['dev_last_otp']['code'] ?? '';
                ?>
                    <div class="dev-otp-pill">
                        <i data-lucide="terminal" width="16" height="16"></i>
                        <span><strong>Local Dev Mode:</strong> Outbox code: <code class="verify-otp-code-font-weight-font-size"><?= e($devOtp) ?></code></span>
                    </div>
                <?php endif; ?>

                <form action="verify_otp.php" method="POST" id="admin-otp-form" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="verify">

                    <div class="form-group u-text-center">
                        <label class="form-label verify-otp-form-label-justify-content-margin-bottom" for="admin-otp-code">
                            <i data-lucide="key-round"></i> Enter 6-Digit Code
                        </label>
                        <input
                            type="text"
                            name="otp_code"
                            id="admin-otp-code"
                            data-otp-autosubmit
                            class="otp-input-field"
                            maxlength="6"
                            placeholder="······"
                            pattern="\d{6}"
                            inputmode="numeric"
                            autocomplete="one-time-code"
                            autofocus
                            required
                        >
                        <small class="verify-otp-small-display-margin-top">
                            Valid for <?= (int) OTP_TTL_MINUTES ?> minutes &bull; Single-use only
                            <span class="verify-otp-otp-expiry-countdown-display-margin-top" id="otp-expiry-countdown" data-expires-in="<?= (int) $otpSecondsLeft ?>"></span>
                        </small>
                    </div>

                    <button type="submit" class="btn btn-green btn-block btn-submit-spacing u-mt-125">
                        <i data-lucide="shield-check" width="16" height="16"></i> Authorize &amp; Enter Portal
                    </button>
                </form>

                <div class="resend-box">
                    <span>Didn't receive the code?</span>
                    <form class="verify-otp-admin-resend-form-display-margin" action="verify_otp.php" method="POST" id="admin-resend-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="resend">
                        <button
                            type="submit"
                            id="admin-resend-btn"
                            data-cooldown="<?= (int) $cooldownRemaining ?>"
                            data-cooldown-text="admin-resend-text"
                            class="btn-link-resend"
                            <?= $cooldownRemaining > 0 ? 'disabled' : '' ?>
                        >
                            <i data-lucide="refresh-cw" width="13" height="13"></i>
                            <span id="admin-resend-text">
                                <?= $cooldownRemaining > 0 ? "Resend in {$cooldownRemaining}s" : 'Resend Code' ?>
                            </span>
                        </button>
                    </form>
                </div>

                <div class="auth-footer u-mt-15">
                    Sign in with another account? <a href="verify_otp.php?cancel=1">Cancel &amp; return to login</a>
                </div>

            </div>
        </div>
    </main>

</div>

<script src="../assets/js/script.js"></script>
</body>
</html>

