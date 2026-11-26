<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/core/security.php';
require_once __DIR__ . '/includes/core/flash.php';
require_once __DIR__ . '/includes/services/otp.php';
require_once __DIR__ . '/includes/services/mailer.php';
require_once __DIR__ . '/includes/core/db.php';

secure_session_start();
send_security_headers();
send_no_cache_headers();

// If already fully authenticated, redirect to store
if (!empty($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}

// Check for staged pending authentication/verification
$pending = $_SESSION['pending_otp'] ?? null;
if (!$pending || empty($pending['email']) || empty($pending['purpose'])) {
    flash_set('danger', 'No pending verification request found. Please sign in or register.');
    header('Location: login.php');
    exit();
}

$email    = strtolower(trim($pending['email']));
$purpose  = trim($pending['purpose']);
$userId   = !empty($pending['user_id']) ? (int) $pending['user_id'] : null;
$adminId  = !empty($pending['admin_id']) ? (int) $pending['admin_id'] : null;
$fullName = $pending['full_name'] ?? 'CSU Member';

$error_message   = '';
$success_message = '';

// Handle Cancel / Abort
if (isset($_GET['cancel']) && $_GET['cancel'] === '1') {
    unset($_SESSION['pending_otp']);
    if ($purpose === 'password_reset') {
        flash_set('info', 'Password reset cancelled. You can start again whenever you are ready.');
        header('Location: forgot_password.php');
    } else {
        header('Location: login.php');
    }
    exit();
}

// ── Process POST Actions ─────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF Check
    if (!csrf_verify()) {
        $error_message = 'Security token expired. Please try again.';
    } else {
        $action = trim($_POST['action'] ?? 'verify');

        // ── RESEND OTP ACTION ────────────────────────────────────────────────
        if ($action === 'resend') {
            if (!can_resend_otp($pdo, $email, $purpose)) {
                $rem = get_resend_cooldown_remaining($pdo, $email, $purpose);
                $error_message = "Please wait {$rem} second(s) before requesting another verification code.";
            } else {
                $newCode = generate_otp($pdo, $email, $purpose, $userId);
                if ($newCode === '') {
                    $error_message = 'You have reached the resend limit (3 resends per 15 minutes). Please use your latest code or try again later.';
                } else {
                    send_otp_email($email, $newCode, $purpose, $fullName);
                    log_event($pdo, 'otp_resend', 'user', $userId, $email, ['purpose' => $purpose]);

                    flash_set('success', 'A fresh 6-digit verification code has been dispatched to your school email.');
                    header('Location: verify_otp.php');
                    exit();
                }
            }
        }
        // ── VERIFY OTP ACTION ────────────────────────────────────────────────
        else {
            $code = trim($_POST['otp_code'] ?? '');
            $result = verify_otp($pdo, $email, $purpose, $code);

            if (!$result['success']) {
                $error_message = $result['error'] ?? 'Incorrect verification code.';
                log_event($pdo, 'otp_failed', 'user', $userId, $email, [
                    'purpose' => $purpose,
                    'error'   => $error_message,
                ]);
            } else {
                // OTP verified successfully
                log_event($pdo, 'otp_verified', 'user', $userId, $email, ['purpose' => $purpose]);

                if ($purpose === 'registration') {
                    try {
                        // Activate account in users table
                        $updStmt = $pdo->prepare("UPDATE users SET status = 'active' WHERE id = ?");
                        $updStmt->execute([$userId]);

                        // Fetch complete user profile for session
                        $stmt = $pdo->prepare(
                            "SELECT id, student_id, full_name, email, campus, role, course, department, status
                             FROM users WHERE id = ? LIMIT 1"
                        );
                        $stmt->execute([$userId]);
                        $user = $stmt->fetch();

                        if ($user) {
                            session_regenerate_id(true);

                            $_SESSION['user_id']       = $user['id'];
                            $_SESSION['student_id']    = $user['student_id'];
                            $_SESSION['full_name']     = $user['full_name'];
                            $_SESSION['email']         = $user['email'];
                            $_SESSION['campus']        = $user['campus'];
                            $_SESSION['role']          = $user['role'];
                            $_SESSION['course']        = $user['course'];
                            $_SESSION['department']    = $user['department'];
                            $_SESSION['last_activity'] = time();
                            $_SESSION['last_regen']    = time();
                            $_SESSION['auth_session_generation'] = (int) get_security_setting($pdo, 'session_generation', '1');

                            unset($_SESSION['pending_otp']);

                            flash_set('success', 'Account verified successfully! Welcome to GP Collective.');
                            header('Location: index.php');
                            exit();
                        } else {
                            $error_message = 'Failed to activate account. User record not found.';
                        }
                    } catch (PDOException $e) {
                        error_log('[GP Collective] verify_otp registration error: ' . $e->getMessage());
                        $error_message = 'Failed to activate account. Please try again.';
                    }
                } elseif ($purpose === 'login') {
                    try {
                        // Two-Step Login verification
                        $stmt = $pdo->prepare(
                            "SELECT id, student_id, full_name, email, campus, role, course, department, status
                             FROM users WHERE id = ? LIMIT 1"
                        );
                        $stmt->execute([$userId]);
                        $user = $stmt->fetch();

                        if ($user) {
                            session_regenerate_id(true);

                            $_SESSION['user_id']                 = $user['id'];
                            $_SESSION['student_id']              = $user['student_id'];
                            $_SESSION['full_name']               = $user['full_name'];
                            $_SESSION['email']                   = $user['email'];
                            $_SESSION['campus']                  = $user['campus'];
                            $_SESSION['role']                    = $user['role'];
                            $_SESSION['course']                  = $user['course'];
                            $_SESSION['department']              = $user['department'];
                            $_SESSION['last_activity']           = time();
                            $_SESSION['auth_session_generation'] = (int) get_security_setting($pdo, 'session_generation', '1');

                            // Update last_login
                            $lastLogStmt = $pdo->prepare("UPDATE users SET last_login = CURRENT_TIMESTAMP WHERE id = ?");
                            $lastLogStmt->execute([$userId]);

                            unset($_SESSION['pending_otp']);
                            log_event($pdo, 'login_success', 'user', $user['id'], $user['email']);

                            flash_set('success', 'Welcome back, ' . htmlspecialchars($user['full_name']) . '!');
                            header('Location: index.php');
                            exit();
                        } else {
                            $error_message = 'Failed to load user session. User record not found.';
                        }
                    } catch (PDOException $e) {
                        error_log('[GP Collective] verify_otp login error: ' . $e->getMessage());
                        $error_message = 'Failed to load user session. Please try again.';
                    }
                } elseif ($purpose === 'password_reset') {
                    // Password Reset (Phase 6)
                    $_SESSION['password_reset_verified'] = [
                        'email'    => $email,
                        'user_id'  => $userId,
                        'admin_id' => $adminId,
                        'time'     => time(),
                    ];
                    unset($_SESSION['pending_otp']);
                    header('Location: reset_password.php');
                    exit();
                }
            }
        }
    }
}

// Calculate remaining cooldown for client-side timer
$cooldownRemaining = get_resend_cooldown_remaining($pdo, $email, $purpose);
$maskedEmail = mask_email($email);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify Code — GP Collective</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@700&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <link rel="stylesheet" href="assets/css/styles.css">
</head>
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

                <?php if (!empty($error_message)): ?>
                    <div class="alert alert-danger" role="alert">
                        <i data-lucide="alert-circle" width="17" height="17"></i>
                        <span><?= e($error_message) ?></span>
                    </div>
                <?php endif; ?>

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

                    <div class="form-group" style="text-align:center;">
                        <label class="form-label" for="otp-code" style="justify-content:center;margin-bottom:0.6rem;">
                            <i data-lucide="key-round"></i> Enter 6-Digit Code
                        </label>
                        <input
                            type="text"
                            name="otp_code"
                            id="otp-code"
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
                            Valid for 5 minutes &bull; Single-use only
                            <span id="otp-expiry-countdown" style="display:block;margin-top:0.2rem;font-weight:600;"></span>
                        </small>
                    </div>

                    <button type="submit" class="btn btn-primary btn-block" style="margin-top:1.25rem;">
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

                <div class="auth-footer" style="margin-top:1.5rem;">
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
<script>
    lucide.createIcons();

    // ── Resend Cooldown Countdown Timer ──
    let remainingSeconds = <?= (int)$cooldownRemaining ?>;
    const resendBtn = document.getElementById('resend-btn');
    const resendText = document.getElementById('resend-btn-text');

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

    // Auto-submit once 6 digits are typed
    const otpInput = document.getElementById('otp-code');
    if (otpInput) {
        otpInput.addEventListener('input', () => {
            otpInput.value = otpInput.value.replace(/\D/g, '');
            if (otpInput.value.length === 6) {
                document.getElementById('otp-form').submit();
            }
        });
    }

    // Simple expiry countdown (5 minutes from page load; server enforces real expiry)
    const expiryEl = document.getElementById('otp-expiry-countdown');
    let expirySeconds = <?= (int) (defined('OTP_TTL_MINUTES') ? OTP_TTL_MINUTES * 60 : 300) ?>;
    const renderExpiry = () => {
        if (!expiryEl) return;
        const m = Math.floor(Math.max(0, expirySeconds) / 60);
        const s = Math.max(0, expirySeconds) % 60;
        expiryEl.textContent = expirySeconds > 0
            ? `Expires in ${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`
            : 'Code may have expired. Request a new code.';
    };
    renderExpiry();
    const expiryTimer = setInterval(() => {
        expirySeconds--;
        renderExpiry();
        if (expirySeconds <= 0) clearInterval(expiryTimer);
    }, 1000);

    <?php if (!empty($error_message)): ?>
    if (otpInput) {
        otpInput.value = '';
        otpInput.focus();
    }
    <?php endif; ?>
</script>
</body>
</html>

