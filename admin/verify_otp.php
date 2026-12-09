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
        <div class="auth-wrapper otp-wrapper">

            <div class="auth-logo">
                <img src="../assets/logo/gp-logo.png" alt="GP Collective Logo">
            </div>

            <div class="auth-card otp-card">
                <header class="otp-card__header">
                    <div class="otp-card__icon" aria-hidden="true">
                        <i data-lucide="shield-check" width="23" height="23"></i>
                    </div>
                    <h2>Verify your admin sign-in</h2>
                    <p class="otp-card__description">
                        We sent a 6-digit code to <strong><?= e($maskedEmail) ?></strong>.
                    </p>
                </header>

                <!-- Flash Messages -->
                <?php render_storefront_alerts(); ?>

                <?php render_alert('danger', $error_message ?? ''); ?>

                <?php
                if (defined('SMTP_PASS') && SMTP_PASS === 'PLACEHOLDER_APP_PASSWORD' && !empty($_SESSION['dev_last_otp'])):
                    $devOtp = $_SESSION['dev_last_otp']['code'] ?? '';
                ?>
                    <div class="dev-otp-pill">
                        <i data-lucide="terminal" width="16" height="16"></i>
                        <span><strong>Local Dev Mode:</strong> Outbox code: <code><?= e($devOtp) ?></code></span>
                    </div>
                <?php endif; ?>

                <form class="otp-card__form" action="verify_otp.php" method="POST" id="admin-otp-form" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="verify">

                    <div>
                        <label class="form-label" for="admin-otp-code">
                            Verification code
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
                            aria-describedby="otp-expiry-countdown"
                            autofocus
                            required
                        >
                        <small class="otp-card__expiry" id="otp-expiry-countdown" data-expires-in="<?= (int) $otpSecondsLeft ?>">
                            The code is valid for <?= (int) OTP_TTL_MINUTES ?> minutes.
                        </small>
                    </div>

                    <button type="submit" class="btn btn-green btn-block">
                        Verify code
                    </button>
                </form>

                <div class="resend-box">
                    <span>Didn't receive the code?</span>
                    <form action="verify_otp.php" method="POST" id="admin-resend-form">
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
                            <span id="admin-resend-text">
                                <?= $cooldownRemaining > 0 ? "Resend in {$cooldownRemaining}s" : 'Resend code' ?>
                            </span>
                        </button>
                    </form>
                </div>

                <div class="auth-footer otp-card__footer">
                    <a href="verify_otp.php?cancel=1">Back to login</a>
                </div>

            </div>
        </div>
    </main>

</div>

<script src="<?= e(asset_url('../assets/js/script.js')) ?>"></script>
</body>
</html>

