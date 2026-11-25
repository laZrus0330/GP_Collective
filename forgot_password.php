<?php
/**
 * forgot_password.php — Forgot Password, §10 (IT 107 Handbook)
 * ─────────────────────────────────────────────────────────────────────────────
 * Flow (handbook order):
 *   Step 1 — identify: official school email or Student/Employee ID + CAPTCHA
 *   Step 2 — ask questions: the account's own three security questions
 *            (answers stored hashed at registration); wrong answer counts
 *            toward the account lockout (P2-8)
 *   Step 3 — OTP: existing flow (verify_otp.php; cannot be skipped by URL).
 *
 * Enumeration rule (handbook §10): identical responses for unknown accounts.
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/core/security.php';
require_once __DIR__ . '/includes/core/flash.php';
require_once __DIR__ . '/includes/services/otp.php';
require_once __DIR__ . '/includes/services/mailer.php';
require_once __DIR__ . '/includes/services/lockout.php';
require_once __DIR__ . '/includes/services/questions.php';
require_once __DIR__ . '/includes/services/answers.php';
require_once __DIR__ . '/includes/core/db.php';

secure_session_start();
send_security_headers();
send_no_cache_headers();
require_guest('index.php');

$error_message   = '';
$success_message = '';
$identifier_val  = '';
$question_stage  = false; // true when the user is answering the questions step

$bank = get_question_bank();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!empty($_POST['website'])) {
        exit();
    }
    if (!csrf_verify()) {
        $error_message = 'Security token expired. Please try submitting again.';
    } else {
        $reset_stage = is_array($_SESSION['reset_stage'] ?? null) ? $_SESSION['reset_stage'] : null;

        if (!empty($reset_stage) && empty($error_message)) {
            // ── Step 2: Answer the three security questions (§5) ─────────────
            $question_stage = true;
            $answersOk = true;
            $wrongAnswers = 0;
            foreach (['a', 'b', 'c'] as $slot) {
                $qIdx = (int)($reset_stage['questions'][$slot] ?? 0);
                $typed = trim((string)($_POST["answer_{$slot}"] ?? ''));
                $r = validate_security_answer($typed);
                if (!empty($r['errors'])) { $answersOk = false; continue; }
                $uid = (int)($reset_stage['user_id'] ?? 0);
                if ($uid !== 0 && !verify_security_answer($pdo, $uid, $qIdx, $typed)) {
                    $answersOk = false;
                    $wrongAnswers++;
                    // Wrong answers share the account's lockout (handbook §10)
                    record_login_attempt($pdo, 'user', (string)($reset_stage['targetEmail'] ?? ''), $uid, false);
                }
            }
            if ($answersOk) {
                $uid = (int)($reset_stage['user_id'] ?? 0);
                $actorType = $reset_stage['actor_type'] ?? 'user';
                $targetEmail = (string)($reset_stage['targetEmail'] ?? '');
                $targetName  = (string)($reset_stage['targetName'] ?? 'CSU Member');
                unset($_SESSION['reset_stage']);
                $otpCode = generate_otp($pdo, $targetEmail, 'password_reset', $uid, (int)($reset_stage['admin_id'] ?? 0));
                if (empty($otpCode)) {
                    $error_message = 'Too many reset codes requested recently. Please request a new one later.';
                } else {
                send_otp_email($targetEmail, $otpCode, 'password_reset', $targetName);
                log_event($pdo, 'password_reset_requested', $actorType, $uid, $targetEmail);
                $_SESSION['pending_otp'] = [
                    'actor_type' => $actorType,
                    'user_id'    => $uid,
                    'admin_id'   => (int)($reset_stage['admin_id'] ?? 0),
                    'email'      => $targetEmail,
                    'full_name'  => $targetName,
                    'purpose'    => 'password_reset',
                ];
                flash_set('info', 'We sent a password reset code to your official school email.');
                header('Location: verify_otp.php');
                exit();
                }
            } else {
                $error_message = 'One or more answers were incorrect. Please try again.';
            }
        } else {
            // ── Step 1: Identify account (email or ID) + CAPTCHA ────────────
            $captchaInput   = trim($_POST['captcha'] ?? '');
            if (!verify_captcha($captchaInput)) {
                $error_message = 'Security verification code incorrect. Please try again with the new image.';
            } elseif (empty($identifier_val = trim((string)($_POST['identifier'] ?? '')))) {
                $error_message = 'Please enter your official CSU email address, Student ID, or Username.';
            } else {
                $identLower = strtolower($identifier_val);
                $accountFound = false;
                $targetEmail = '';
                $targetName  = 'CSU Member';
                $userId = null;
                $adminId = null;
                $actorType = 'user';

                try {
                    $userSql = 'SELECT id, full_name, email, status, username FROM users WHERE email = ? OR id_number = ? LIMIT 1';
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
                        $adminSql = 'SELECT id, full_name, email, is_active FROM admins WHERE email = ? OR username = ? LIMIT 1';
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
                        // Enumeration rule: identical message for known and unknown
                        $_SESSION['reset_stage'] = [
                            'actor_type' => $actorType,
                            'user_id'    => $userId,
                            'admin_id'   => $adminId,
                            'targetEmail'=> strtolower($targetEmail),
                            'targetName' => $targetName,
                            // Questions as registered (handbook §5)
                            'questions'  => $userId ? fetch_security_questions($pdo, $userId) : [],
                        ];
                        $question_stage = true;
                        flash_set('info', 'Please answer the security questions below.');
                    } else {
                        // Generic anti-enumeration response (handbook §10)
                        $success_message = 'If an account matches those credentials, please answer your security questions.';
                    }
                } catch (PDOException $e) {
                    error_log('[GP Collective] forgot_password error: ' . $e->getMessage());
                    usleep(random_int(120000, 250000)); // timing-attack mitigation
                }
            }
        }
    }
}

// GET: nothing special — the same page renders the identify form or the questions step.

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
    <aside class="auth-brand">
        <div class="auth-brand-logo-wrap"><img src="assets/logo/gp-logo.png" alt="GP Collective Logo" class="auth-brand-logo"></div>
        <p class="auth-brand-name">GP Collective</p>
        <span class="auth-brand-tagline">— Merch &amp; Essentials —</span>
        <div class="auth-brand-divider"></div>
        <p class="auth-brand-subtitle">Secure Password Recovery for <strong>Caraga State University</strong>.</p>
    </aside>

    <main class="auth-main">
        <div class="auth-wrapper" style="max-width:480px;">
            <div class="auth-logo"><img src="assets/logo/gp-logo.png" alt="GP Collective Logo"></div>
            <div class="auth-card">
                <h2>Reset Password</h2>
                <p class="subtitle">
                    <?= $question_stage
                        ? 'Answer your security questions below. We will send a single-use 6-digit code to your official school email.'
                        : 'Enter your official school email or Student/Employee ID.' ?>
                </p>

                <?php render_storefront_alerts(); ?>

                <?php if (!empty($success_message)): ?>
                    <div class="alert alert-success">
                        <i data-lucide="check-circle" width="17"></i><span><?= e($success_message) ?></span>
                    </div>
                <?php endif; ?>
                <?php if (!empty($error_message)): ?>
                    <div class="alert alert-danger">
                        <i data-lucide="alert-circle" width="17"></i><span><?= e($error_message) ?></span>
                    </div>
                <?php endif; ?>

                <?php if (!$question_stage): ?>
                    <!-- Step 1: Identify -->
                    <form action="forgot_password.php" method="POST" id="forgot-form" novalidate>
                        <?= csrf_field() ?>
                        <div style="display:none;" aria-hidden="true">
                            <input type="text" name="website" tabindex="-1" autocomplete="off">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="forgot-identifier"><i data-lucide="mail"></i> Official School Email or Student ID</label>
                            <div class="input-wrapper">
                                <input type="text" name="identifier" id="forgot-identifier" class="form-control"
                                       placeholder="username@carsu.edu.ph or 2021-0281" value="<?= e($identifier_val) ?>" required autofocus>
                            </div>
                            <small style="display:block;margin-top:0.35rem;font-size:0.75rem;color:var(--text-secondary);">
                                Answer your security questions to proceed.
                            </small>
                        </div>
                        <div class="form-group" style="margin-top:1.25rem;">
                            <label class="form-label" for="forgot-captcha"><i data-lucide="shield-alert"></i> Security Verification</label>
                            <div style="display:flex;align-items:center;gap:0.75rem;margin-bottom:0.5rem;">
                                <img src="captcha.php" id="forgot-captcha-img" alt="Security CAPTCHA" style="height:44px;width:150px;border-radius:6px;border:1px solid var(--border-color, #DFE7E0);background:#FAFBFA;display:block;">
                                <button type="button" class="btn btn-secondary" onclick="reloadForgotCaptcha()" style="padding:0.45rem 0.75rem;display:inline-flex;align-items:center;gap:0.35rem;font-size:0.8rem;" title="Get a new challenge">
                                    <i data-lucide="refresh-cw" width="14"></i> Reload
                                </button>
                            </div>
                            <input type="text" name="captcha" id="forgot-captcha" class="form-control" placeholder="Enter characters above" maxlength="6"
                                   autocomplete="off" required style="font-family:monospace;letter-spacing:2px;text-transform:uppercase;">
                        </div>
                        <button type="submit" class="btn btn-primary btn-block">Continue to Questions</button>
                    </form>
                <?php else: ?>
                    <!-- Step 2: Answer the account's three security questions -->
                    <form action="forgot_password.php" method="POST" id="forgot-answers" novalidate>
                        <?= csrf_field() ?>
                        <div style="display:none;" aria-hidden="true">
                            <input type="text" name="website" tabindex="-1" autocomplete="off">
                        </div>
                        <p class="subtitle" style="margin-bottom:0.5rem;">Choose the following question</p>
                        <?php foreach (['a','b','c'] as $slot): ?>
                            <?php $qIdx = (int)($_SESSION['reset_stage']['questions'][$slot] ?? 0); ?>
                            <div class="form-group" style="margin-top:1rem;">
                                <label class="form-label" style="display:block;margin-bottom:0.3rem;">
                                    <i data-lucide="help-circle"></i> <?= strtoupper($slot) ?>. <?= htmlspecialchars($bank[$qIdx] ?? '(question not found)') ?>
                                </label>
                                <input type="text" name="answer_<?= $slot ?>" id="forgot-answer-<?= $slot ?>" class="form-control" placeholder="Your Answer" maxlength="50" required>
                            </div>
                        <?php endforeach; ?>
                        <button type="submit" class="btn btn-primary btn-block">Submit Answers</button>
                    </form>
                <?php endif; ?>
            </div>
            <div class="auth-footer" style="margin-top:1.5rem;">
                Remember your password? <a href="login.php">Back to Sign In</a>
            </div>
        </div>
    </main>
</div>
<script src="assets/js/script.js"></script>
<script src="captcha.php?async=1"></script>
<script>
    function reloadForgotCaptcha() {
        const img = document.getElementById('forgot-captcha-img');
        if (img) { img.src = 'captcha.php?v=' + Date.now(); }
    }
</script>
</body>
</html>
