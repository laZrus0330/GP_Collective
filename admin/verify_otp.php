<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/core/security.php';
require_once __DIR__ . '/../includes/core/flash.php';
require_once __DIR__ . '/../includes/services/otp.php';
require_once __DIR__ . '/../includes/services/mailer.php';
require_once __DIR__ . '/../includes/core/db.php';

secure_session_start();
send_security_headers();
send_no_cache_headers();

// If already authenticated as admin, redirect to dashboard
if (!empty($_SESSION['admin_id'])) {
    header('Location: overview.php');
    exit();
}

// Check for staged pending admin authentication
$pending = $_SESSION['pending_admin_otp'] ?? null;
if (!$pending || empty($pending['email']) || empty($pending['admin_id'])) {
    flash_set('danger', 'No pending administrative authorization request found. Please sign in.');
    header('Location: login.php');
    exit();
}

$email     = strtolower(trim($pending['email']));
$adminId   = (int) $pending['admin_id'];
$adminName = $pending['admin_full_name'] ?? 'Admin';
$purpose   = 'admin_login';

$error_message   = '';
$success_message = '';

// Handle Cancel / Abort
if (isset($_GET['cancel']) && $_GET['cancel'] === '1') {
    unset($_SESSION['pending_admin_otp']);
    header('Location: login.php');
    exit();
}

// ── Process POST Actions ─────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $error_message = 'Security token expired. Please try again.';
    } else {
        $action = trim($_POST['action'] ?? 'verify');

        // ── RESEND ADMIN OTP ─────────────────────────────────────────────────
        if ($action === 'resend') {
            if (!can_resend_otp($pdo, $email, $purpose)) {
                $rem = get_resend_cooldown_remaining($pdo, $email, $purpose);
                $error_message = "Please wait {$rem} second(s) before requesting another code.";
            } else {
                $newCode = generate_otp($pdo, $email, $purpose, null, $adminId);
                send_otp_email($email, $newCode, $purpose, $adminName);
                log_event($pdo, 'admin_otp_resend', 'admin', $adminId, $email, ['purpose' => $purpose]);

                flash_set('success', 'A fresh administrative authorization code has been dispatched.');
                header('Location: verify_otp.php');
                exit();
            }
        }
        // ── VERIFY ADMIN OTP ─────────────────────────────────────────────────
        else {
            $code   = trim($_POST['otp_code'] ?? '');
            $result = verify_otp($pdo, $email, $purpose, $code);

            if (!$result['success']) {
                $error_message = $result['error'] ?? 'Incorrect authorization code.';
                log_event($pdo, 'admin_otp_failed', 'admin', $adminId, $email, [
                    'error' => $error_message,
                ]);
            } else {
                // Success: Establish administrative session
                session_regenerate_id(true);

                $_SESSION['admin_id']        = $pending['admin_id'];
                $_SESSION['admin_code']      = $pending['admin_code'];
                $_SESSION['admin_username']  = $pending['admin_username'];
                $_SESSION['admin_full_name'] = $pending['admin_full_name'];
                $_SESSION['admin_name']      = $pending['admin_name'];
                $_SESSION['admin_campus']    = $pending['admin_campus'];
                $_SESSION['admin_role']      = $pending['admin_role'];
                $_SESSION['last_activity']   = time();
                $_SESSION['auth_session_generation'] = (int) get_security_setting($pdo, 'session_generation', '1');

                try {
                    // Update last_login timestamp on admins record
                    $updStmt = $pdo->prepare('UPDATE admins SET last_login = CURRENT_TIMESTAMP WHERE id = ?');
                    $updStmt->execute([$adminId]);
                } catch (PDOException $e) {
                    error_log('[GP Collective] admin verify_otp update last_login error: ' . $e->getMessage());
                }

                unset($_SESSION['pending_admin_otp']);

                log_event($pdo, 'admin_login_success', 'admin', $adminId, $email);

                flash_set('success', "Welcome back, {$adminName}! Admin session authorized.");
                header('Location: overview.php');
                exit();
            }
        }
    }
}

$cooldownRemaining = get_resend_cooldown_remaining($pdo, $email, $purpose);
$maskedEmail = mask_email($email);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Authorization — GP Collective</title>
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
            Two-Step Administrator Authorization for <strong>Caraga State University</strong> Store Management.
        </p>
    </aside>

    <!-- Form panel -->
    <main class="auth-main">
        <div class="auth-wrapper" style="max-width:460px;">

            <div class="auth-logo">
                <img src="../assets/logo/gp-logo.png" alt="GP Collective Logo">
            </div>

            <div class="auth-card">
                <span class="role-badge admin-login">
                    <i data-lucide="shield-check" width="11" height="11"></i> Admin 2FA
                </span>

                <div style="text-align:center;margin:0.75rem 0 1.5rem;">
                    <h2>Authorize Session</h2>
                    <p class="subtitle" style="margin-top:0.35rem;">
                        A security authorization code was sent to <strong><?= e($maskedEmail) ?></strong>.
                    </p>
                </div>

                <!-- Flash Messages -->
                <?php render_storefront_alerts(); ?>

                <?php if (!empty($error_message)): ?>
                    <div class="alert alert-danger" role="alert">
                        <i data-lucide="alert-circle" width="17" height="17"></i>
                        <span><?= e($error_message) ?></span>
                    </div>
                <?php endif; ?>

                <?php
                if (defined('SMTP_PASS') && SMTP_PASS === 'PLACEHOLDER_APP_PASSWORD' && !empty($_SESSION['dev_last_otp'])):
                    $devOtp = $_SESSION['dev_last_otp']['code'] ?? '';
                ?>
                    <div class="dev-otp-pill">
                        <i data-lucide="terminal" width="16" height="16"></i>
                        <span><strong>Local Dev Mode:</strong> Outbox code: <code style="font-weight:700;font-size:0.95rem;background:#FFFFFF;padding:1px 6px;border-radius:4px;"><?= e($devOtp) ?></code></span>
                    </div>
                <?php endif; ?>

                <form action="verify_otp.php" method="POST" id="admin-otp-form" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="verify">

                    <div class="form-group" style="text-align:center;">
                        <label class="form-label" for="admin-otp-code" style="justify-content:center;margin-bottom:0.6rem;">
                            <i data-lucide="key-round"></i> Enter 6-Digit Code
                        </label>
                        <input
                            type="text"
                            name="otp_code"
                            id="admin-otp-code"
                            class="otp-input-field"
                            maxlength="6"
                            placeholder="······"
                            pattern="\d{6}"
                            inputmode="numeric"
                            autocomplete="one-time-code"
                            autofocus
                            required
                        >
                        <small style="display:block;margin-top:0.4rem;font-size:0.75rem;color:var(--text-secondary);">
                            Valid for 10 minutes &bull; Single-use only
                        </small>
                    </div>

                    <button type="submit" class="btn btn-green btn-block btn-submit-spacing" style="margin-top:1.25rem;">
                        <i data-lucide="shield-check" width="16" height="16"></i> Authorize &amp; Enter Portal
                    </button>
                </form>

                <div class="resend-box">
                    <span>Didn't receive the code?</span>
                    <form action="verify_otp.php" method="POST" id="admin-resend-form" style="display:inline;margin:0;">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="resend">
                        <button
                            type="submit"
                            id="admin-resend-btn"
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

                <div class="auth-footer" style="margin-top:1.5rem;">
                    Sign in with another account? <a href="verify_otp.php?cancel=1">Cancel &amp; return to login</a>
                </div>

            </div>
        </div>
    </main>

</div>

<script src="../assets/js/script.js"></script>
<script>
    lucide.createIcons();

    // Resend countdown timer
    let remainingSeconds = <?= (int)$cooldownRemaining ?>;
    const resendBtn = document.getElementById('admin-resend-btn');
    const resendText = document.getElementById('admin-resend-text');

    if (resendBtn && remainingSeconds > 0) {
        const interval = setInterval(() => {
            remainingSeconds--;
            if (remainingSeconds <= 0) {
                clearInterval(interval);
                resendBtn.removeAttribute('disabled');
                resendText.textContent = 'Resend Code';
            } else {
                resendText.textContent = `Resend in ${remainingSeconds}s`;
            }
        }, 1000);
    }

    // Auto-submit upon 6 digits
    const otpInput = document.getElementById('admin-otp-code');
    if (otpInput) {
        otpInput.addEventListener('input', (e) => {
            otpInput.value = otpInput.value.replace(/\D/g, '');
            if (otpInput.value.length === 6) {
                document.getElementById('admin-otp-form').submit();
            }
        });
    }
</script>
</body>
</html>

