<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/core/security.php';
require_once __DIR__ . '/includes/core/flash.php';
require_once __DIR__ . '/includes/services/otp.php';
require_once __DIR__ . '/includes/services/mailer.php';
require_once __DIR__ . '/includes/services/lockout.php';
require_once __DIR__ . '/includes/core/db.php';

secure_session_start();
send_security_headers();
send_no_cache_headers();
require_guest('index.php');

$error_message   = '';
$success_message = '';
$identifier_val  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 1. Honeypot check
    if (!empty($_POST['website'])) {
        exit();
    }

    $identifier_val = trim($_POST['identifier'] ?? '');
    $captchaInput   = trim($_POST['captcha'] ?? '');

    // 2. CSRF Verification
    if (!csrf_verify()) {
        $error_message = 'Security token expired. Please try submitting again.';
    }
    // 3. CAPTCHA Verification
    elseif (!verify_captcha($captchaInput)) {
        $error_message = 'Security verification code incorrect. Please try again with the new image.';
    }
    // 4. Identifier Presence
    elseif (empty($identifier_val)) {
        $error_message = 'Please enter your official CSU email address, Student ID, or Employee ID.';
    } else {
        $identLower = strtolower($identifier_val);
        $accountFound = false;
        $targetEmail = '';
        $targetName  = 'CSU Member';
        $userId      = null;
        $adminId     = null;
        $actorType   = 'user';

        // Check users table first
        try {
            $userSql = 'SELECT id, full_name, email, status FROM users
                        WHERE email = ? OR student_id = ?
                        LIMIT 1';
            $stmt = $pdo->prepare($userSql);
            $stmt->execute([$identLower, $identifier_val]);
            $user = $stmt->fetch();

            if ($user) {
                $accountFound = true;
                $targetEmail  = $user['email'];
                $targetName   = $user['full_name'];
                $userId       = (int) $user['id'];
                $actorType    = 'user';
            }

            if (!$accountFound) {
                // Check admins table
                $adminSql = 'SELECT id, full_name, email, is_active FROM admins
                             WHERE email = ? OR username = ?
                             LIMIT 1';
                $stmt = $pdo->prepare($adminSql);
                $stmt->execute([$identLower, $identifier_val]);
                $admin = $stmt->fetch();

                if ($admin) {
                    $accountFound = true;
                    $targetEmail  = $admin['email'];
                    $targetName   = $admin['full_name'];
                    $adminId      = (int) $admin['id'];
                    $actorType    = 'admin';
                }
            }

            if ($accountFound && !empty($targetEmail)) {
                // Rate limit: max 3 reset requests per email per hour
                $maxResets = defined('PASSWORD_RESET_MAX_PER_HOUR') ? PASSWORD_RESET_MAX_PER_HOUR : 3;
                $countSql = 'SELECT COUNT(*) FROM otps
                             WHERE email = ? AND purpose = ?
                               AND created_at >= (CURRENT_TIMESTAMP - INTERVAL 1 HOUR)';

                $targetLower = strtolower($targetEmail);
                $purposeReset = 'password_reset';
                $stmt = $pdo->prepare($countSql);
                $stmt->execute([$targetLower, $purposeReset]);
                $resetCount = (int) $stmt->fetchColumn();

                if ($resetCount < $maxResets) {
                    $otpCode = generate_otp($pdo, $targetEmail, 'password_reset', $userId, $adminId);
                    send_otp_email($targetEmail, $otpCode, 'password_reset', $targetName);
                    log_event($pdo, 'password_reset_requested', $actorType, $userId ?: $adminId, $targetEmail);

                    // Stage pending verification
                    $_SESSION['pending_otp'] = [
                        'actor_type' => $actorType,
                        'user_id'    => $userId,
                        'admin_id'   => $adminId,
                        'email'      => $targetEmail,
                        'full_name'  => $targetName,
                        'purpose'    => 'password_reset',
                    ];

                    flash_set('info', 'A password reset verification code has been dispatched to your official school email.');
                    header('Location: verify_otp.php');
                    exit();
                } else {
                    log_event($pdo, 'password_reset_rate_limited', $actorType, $userId ?: $adminId, $targetEmail, [
                        'resets_this_hour' => $resetCount,
                    ], 'warning');
                }
            } else {
                // Simulated delay to prevent timing attack enumeration
                usleep(random_int(120000, 250000));
            }
        } catch (PDOException $e) {
            error_log('[GP Collective] forgot_password error: ' . $e->getMessage());
        }

        // Generic anti-enumeration response
        $success_message = 'If an account matches those credentials, a password reset verification code has been sent to your registered CSU email address.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password — GP Collective</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@700&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <link rel="stylesheet" href="assets/css/styles.css">
</head>
<body>
<div class="auth-layout">

    <!-- ── Brand panel ── -->
    <aside class="auth-brand">
        <div class="auth-brand-logo-wrap">
            <img src="assets/logo/gp-logo.png" alt="GP Collective Logo" class="auth-brand-logo">
        </div>
        <p class="auth-brand-name">GP Collective</p>
        <span class="auth-brand-tagline">— Merch &amp; Essentials —</span>
        <div class="auth-brand-divider"></div>
        <p class="auth-brand-subtitle">
            Secure Password Recovery for <strong>Caraga State University</strong> Main Campus &amp; Cabadbaran Campus.
        </p>
    </aside>

    <!-- ── Form panel ── -->
    <main class="auth-main">
        <div class="auth-wrapper" style="max-width:480px;">

            <div class="auth-logo">
                <img src="assets/logo/gp-logo.png" alt="GP Collective Logo">
            </div>

            <div class="auth-card">
                <h2>Reset Password</h2>
                <p class="subtitle">Enter your official school email or Student/Employee ID to receive a verification code.</p>

                <?php render_storefront_alerts(); ?>

                <?php if (!empty($success_message)): ?>
                    <div class="alert alert-success">
                        <i data-lucide="check-circle" width="17" height="17"></i>
                        <span><?= e($success_message) ?></span>
                    </div>
                <?php endif; ?>

                <?php if (!empty($error_message)): ?>
                    <div class="alert alert-danger">
                        <i data-lucide="alert-circle" width="17" height="17"></i>
                        <span><?= e($error_message) ?></span>
                    </div>
                <?php endif; ?>

                <form action="forgot_password.php" method="POST" id="forgot-form" novalidate>
                    <?= csrf_field() ?>
                    <div style="display:none;" aria-hidden="true">
                        <input type="text" name="website" tabindex="-1" autocomplete="off">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="forgot-identifier">
                            <i data-lucide="mail"></i> Official School Email or Student ID
                        </label>
                        <div class="input-wrapper">
                            <input
                                type="text"
                                name="identifier"
                                id="forgot-identifier"
                                class="form-control"
                                placeholder="username@carsu.edu.ph or 2021-0281"
                                value="<?= e($identifier_val) ?>"
                                required
                                autofocus
                            >
                        </div>
                        <small style="display:block;margin-top:0.35rem;font-size:0.75rem;color:var(--text-secondary);">
                            We will send a single-use 6-digit code to reset your password.
                        </small>
                    </div>

                    <!-- Security CAPTCHA Challenge -->
                    <div class="form-group" style="margin-top:1.25rem;">
                        <label class="form-label" for="forgot-captcha">
                            <i data-lucide="shield-alert"></i> Security Verification
                        </label>
                        <div style="display:flex;align-items:center;gap:0.75rem;margin-bottom:0.5rem;">
                            <img src="captcha.php" id="forgot-captcha-img" alt="Security CAPTCHA" style="height:44px;width:150px;border-radius:6px;border:1px solid var(--border-color, #DFE7E0);background:#FAFBFA;display:block;">
                            <button type="button" class="btn btn-secondary" onclick="reloadForgotCaptcha()" style="padding:0.45rem 0.75rem;display:inline-flex;align-items:center;gap:0.35rem;font-size:0.8rem;" title="Get a new challenge">
                                <i data-lucide="refresh-cw" width="14" height="14"></i> Reload
                            </button>
                        </div>
                        <div class="input-wrapper">
                            <input
                                type="text"
                                name="captcha"
                                id="forgot-captcha"
                                class="form-control"
                                placeholder="Enter characters above"
                                maxlength="6"
                                autocomplete="off"
                                required
                                style="font-family:monospace;letter-spacing:2px;text-transform:uppercase;"
                            >
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary btn-block" style="margin-top:1.25rem;">
                        Send Verification Code
                    </button>
                </form>

                <div class="auth-footer" style="margin-top:1.5rem;">
                    Remember your password? <a href="login.php">Back to Sign In</a>
                </div>
            </div>
        </div>
    </main>

</div>
<script src="assets/js/script.js"></script>
<script>
    lucide.createIcons();
    function reloadForgotCaptcha() {
        const img = document.getElementById('forgot-captcha-img');
        if (img) {
            img.src = 'captcha.php?v=' + Date.now();
        }
    }
</script>
</body>
</html>

