<?php require_once __DIR__ . '/includes/handlers/verify_otp.inc.php'; ?>
<!DOCTYPE html>
<html lang="en">
<?php
$page_title      = 'Verify Code — GP Collective';
$page_fonts      = ['Inter:wght@400;500;600;700', 'Playfair+Display:wght@700', 'Plus+Jakarta+Sans:wght@500;600;700;800'];
$page_stylesheet = 'assets/css/styles.css';
require __DIR__ . '/includes/views/head.php';
?>
<body>
<div class="auth-layout">

    <!-- ── Decorative Brand Panel ── -->
    <aside class="auth-brand">
        <div class="auth-brand-logo-wrap">
            <img src="assets/logo/gp-logo.png" alt="GP Collective Logo" class="auth-brand-logo">
        </div>
        <p class="auth-brand-name">GP Collective</p>
        <span class="auth-brand-tagline">— Merch &amp; Essentials —</span>
        <div class="auth-brand-divider"></div>
        <p class="auth-brand-subtitle">
            Security &amp; Account Verification for <strong>Caraga State University</strong> Main Campus &amp; Cabadbaran Campus.
        </p>
    </aside>

    <!-- ── Form Panel ── -->
    <main class="auth-main">
        <div class="auth-wrapper" style="max-width: 460px;">

            <!-- Mobile Logo -->
            <div class="auth-logo">
                <img src="assets/logo/gp-logo.png" alt="GP Collective Logo">
            </div>

            <div class="auth-card">
                <div style="text-align:center;margin-bottom:1.5rem;">
                    <div style="display:inline-flex;align-items:center;justify-content:center;width:48px;height:48px;border-radius:50%;background:#E7F0E9;color:#176B45;margin-bottom:0.75rem;">
                        <i data-lucide="shield-check" width="26" height="26"></i>
                    </div>
                    <h2>Verify Your Code</h2>
                    <p class="subtitle" style="margin-top:0.35rem;">
                        We sent a 6-digit code to <strong><?= e($maskedEmail) ?></strong>.
                    </p>
                </div>

                <!-- Flash Messages -->
                <?php render_storefront_alerts(); ?>

                <?php render_alert('danger', $error_message ?? ''); ?>

                <?php
                // Developer Offline Hint (only visible when running in offline dev mode with placeholder password)
                if (defined('SMTP_PASS') && SMTP_PASS === 'PLACEHOLDER_APP_PASSWORD' && !empty($_SESSION['dev_last_otp'])):
                    $devOtp = $_SESSION['dev_last_otp']['code'] ?? '';
                ?>
                    <div class="dev-otp-pill">
                        <i data-lucide="terminal" width="16" height="16"></i>
                        <span><strong>Local Dev Mode:</strong> Outbox code: <code style="font-weight:700;font-size:0.95rem;background:#FFFFFF;padding:1px 6px;border-radius:4px;"><?= e($devOtp) ?></code></span>
                    </div>
                <?php endif; ?>

                <!-- ── VERIFY FORM ── -->
                <form action="verify_otp.php" method="POST" id="otp-form" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="verify">

                    <div class="form-group u-text-center">
                        <label class="form-label" for="otp-code" style="justify-content:center;margin-bottom:0.6rem;">
                            <i data-lucide="key-round"></i> Enter 6-Digit Code
                        </label>
                        <input
                            type="text"
                            name="otp_code"
                            id="otp-code"
                            data-otp-autosubmit
                            class="otp-input-field"
                            maxlength="6"
                            placeholder="······"
                            pattern="\d{6}"
                            inputmode="numeric"
                            autocomplete="one-time-code"
                            autofocus
                            required
                            value=""
                        >
                        <small style="display:block;margin-top:0.4rem;font-size:0.75rem;color:var(--text-secondary);">
                            Valid for <?= (int) OTP_TTL_MINUTES ?> minutes &bull; Single-use only
                            <span id="otp-expiry-countdown" data-expires-in="<?= (int) (OTP_TTL_MINUTES * 60) ?>" style="display:block;margin-top:0.2rem;font-weight:600;"></span>
                        </small>
                    </div>

                    <button type="submit" class="btn btn-primary btn-block u-mt-125">
                        Verify &amp; Continue
                    </button>
                </form>

                <!-- ── RESEND FORM ── -->
                <div class="resend-box">
                    <span>Didn't receive the code?</span>
                    <form action="verify_otp.php" method="POST" id="resend-form" style="display:inline;margin:0;">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="resend">
                        <button
                            type="submit"
                            id="resend-btn"
                            data-cooldown="<?= (int) $cooldownRemaining ?>"
                            data-cooldown-text="resend-btn-text"
                            class="btn-link-resend"
                            <?= $cooldownRemaining > 0 ? 'disabled' : '' ?>
                        >
                            <i data-lucide="refresh-cw" width="13" height="13"></i>
                            <span id="resend-btn-text">
                                <?= $cooldownRemaining > 0 ? "Resend in {$cooldownRemaining}s" : 'Resend Code' ?>
                            </span>
                        </button>
                    </form>
                </div>

                <div class="auth-footer u-mt-15">
                    <?php if ($purpose === 'password_reset'): ?>
                        Entered the wrong email? <a href="verify_otp.php?cancel=1">Cancel and start over</a>
                    <?php else: ?>
                        Entered wrong email? <a href="verify_otp.php?cancel=1">Cancel &amp; return to login</a>
                    <?php endif; ?>
                </div>

            </div>
        </div>
    </main>

</div>

<script src="assets/js/script.js"></script>
</body>
</html>

