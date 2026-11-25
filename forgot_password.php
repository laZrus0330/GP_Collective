<?php
/**
 * forgot_password.php — Forgot Password, §10 (IT 107 Handbook)
 * ─────────────────────────────────────────────────────────────────────────────
 * Flow (handbook order):
 *   Step 1 — identify: official school email, Student ID, or username + CAPTCHA
 *   Step 2 — ask questions: the account's own three security questions
 *            (answers stored hashed at registration); wrong answers count
 *            toward the account lockout (one attempt per submission)
 *   Step 3 — OTP: existing flow (verify_otp.php; cannot be skipped by URL).
 *
 * Accounts without questions on file (admins and legacy users) use the email
 * code only, with the same messaging.
 *
 * Enumeration rule (handbook §10): unknown identifiers get a stable decoy set
 * of questions, so the page never reveals whether an account exists.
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

/**
 * Send the reset code and move to the OTP page. On failure, sets $error and
 * leaves the caller on the current page.
 */
function begin_reset_otp(PDO $pdo, array $stage, string &$error): void
{
    $uid         = (int) ($stage['user_id'] ?? 0) ?: null;
    $adminId     = (int) ($stage['admin_id'] ?? 0) ?: null;
    $targetEmail = (string) ($stage['targetEmail'] ?? '');
    $targetName  = (string) ($stage['targetName'] ?? 'CSU Member');
    $actorType   = (($stage['actor_type'] ?? 'user') === 'admin') ? 'admin' : 'user';

    $otpCode = generate_otp($pdo, $targetEmail, 'password_reset', $uid, $adminId);
    if ($otpCode === '') {
        $error = 'Too many reset codes requested recently. Please try again in a few minutes.';
        return;
    }

    send_otp_email($targetEmail, $otpCode, 'password_reset', $targetName);
    log_event($pdo, 'password_reset_requested', $actorType, $uid ?: $adminId, $targetEmail);

    $_SESSION['pending_otp'] = [
        'actor_type' => $actorType,
        'user_id'    => $uid,
        'admin_id'   => $adminId,
        'email'      => $targetEmail,
        'full_name'  => $targetName,
        'purpose'    => 'password_reset',
    ];
    unset($_SESSION['reset_stage']);

    flash_set('info', 'We sent a 6-digit password reset code to your official school email.');
    header('Location: verify_otp.php');
    exit();
}

/**
 * Stable fake question set for identifiers that do not exist, so repeated
 * attempts show the same questions (anti-enumeration).
 *
 * @return array{a: int, b: int, c: int}|array{}
 */
function decoy_reset_questions(string $identifier): array
{
    $keys  = array_keys(get_question_bank()); // question indices are 1-8
    $count = count($keys);
    if ($count === 0) {
        return [];
    }

    $picked = [];
    foreach (str_split(hash('sha256', strtolower(trim($identifier)), true)) as $byte) {
        $idx = $keys[ord($byte) % $count];
        if (!in_array($idx, $picked, true)) {
            $picked[] = $idx;
        }
        if (count($picked) === 3) {
            break;
        }
    }
    for ($i = 0; count($picked) < 3 && $i < $count; $i++) {
        if (!in_array($keys[$i], $picked, true)) {
            $picked[] = $keys[$i];
        }
    }

    return ['a' => $picked[0], 'b' => $picked[1], 'c' => $picked[2]];
}

$error_message   = '';
$success_message = '';
$identifier_val  = '';
$bank            = get_question_bank();
$stageLock       = null;

$resetStage     = is_array($_SESSION['reset_stage'] ?? null) ? $_SESSION['reset_stage'] : null;
$requestedStage = (string) ($_GET['stage'] ?? '');
$isPost         = (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST');

// Start over: drop the staged request and return to the identify form.
if (isset($_GET['restart']) && $_GET['restart'] === '1') {
    unset($_SESSION['reset_stage']);
    header('Location: forgot_password.php');
    exit();
}

// A staged reset always shows the questions step on a GET.
if (!$isPost && $resetStage !== null && $requestedStage !== 'questions') {
    header('Location: forgot_password.php?stage=questions');
    exit();
}

$question_stage = ($requestedStage === 'questions');
if ($question_stage && $resetStage === null) {
    flash_set('danger', 'Your reset session expired. Please start again.');
    header('Location: forgot_password.php');
    exit();
}

if ($question_stage && $resetStage !== null && !empty($resetStage['targetEmail'])) {
    $canonicalTarget = canonical_account_identifier($pdo, 'user', (string) $resetStage['targetEmail']);
    $stageLock = get_lockout_status($pdo, 'user', $canonicalTarget);
}

if ($isPost) {
    if (!empty($_POST['website'])) {
        exit();
    }

    $step = (string) ($_POST['step'] ?? 'identify');

    if (!csrf_verify()) {
        $error_message  = 'Security token expired. Please try submitting again.';
        $question_stage = ($step === 'questions' && $resetStage !== null);
    } elseif ($step === 'questions') {
        // ── Step 2: Answer the three security questions (§5) ────────────────
        if ($resetStage === null) {
            flash_set('danger', 'Your reset session expired. Please start again.');
            header('Location: forgot_password.php');
            exit();
        }

        $question_stage = true;
        $canonicalTarget = canonical_account_identifier($pdo, 'user', (string) ($resetStage['targetEmail'] ?? ''));
        $lock = get_lockout_status($pdo, 'user', $canonicalTarget);

        if (!empty($lock['locked'])) {
            $error_message = 'Too many incorrect answers. Please try again in ' . (int) $lock['retry_after'] . ' second(s).';
            $stageLock = $lock;
        } else {
            $answersOk   = true;
            $wrong       = 0;
            $formatError = false;
            $uid         = (int) ($resetStage['user_id'] ?? 0);

            foreach (['a', 'b', 'c'] as $slot) {
                $qIdx  = (int) ($resetStage['questions'][$slot] ?? 0);
                $typed = trim((string) ($_POST["answer_{$slot}"] ?? ''));
                $r     = validate_security_answer($typed);

                if (!empty($r['errors'])) {
                    $answersOk   = false;
                    $formatError = true;
                    continue;
                }
                if (!empty($resetStage['decoy']) || $uid === 0) {
                    $answersOk = false;
                    $wrong++;
                    continue;
                }
                if (!verify_security_answer($pdo, $uid, $qIdx, $typed)) {
                    $answersOk = false;
                    $wrong++;
                }
            }

            // One failed attempt per submission, not one per wrong answer.
            $targetEmail = (string) ($resetStage['targetEmail'] ?? '');
            if ($wrong > 0 && $canonicalTarget !== '') {
                record_login_attempt($pdo, 'user', $canonicalTarget, $uid ?: null, false);
            }

            if ($answersOk) {
                begin_reset_otp($pdo, $resetStage, $error_message);
            } else {
                $error_message = ($formatError && $wrong === 0)
                    ? 'Please fill in all three answers using letters and spaces only.'
                    : 'One or more answers were incorrect. Please try again.';

                $stageLock = get_lockout_status($pdo, 'user', $canonicalTarget);
                if (!empty($stageLock['locked'])) {
                    $error_message .= ' Please wait ' . (int) $stageLock['retry_after'] . ' second(s).';
                }
            }
        }
    } else {
        // ── Step 1: Identify account (email, Student ID, or username) ───────
        $captchaInput = trim((string) ($_POST['captcha'] ?? ''));

        if (!verify_captcha($captchaInput)) {
            $error_message = 'Security verification code incorrect. Please try again with the new image.';
        } elseif (empty($identifier_val = trim((string) ($_POST['identifier'] ?? '')))) {
            $error_message = 'Please enter your official CSU email address, Student ID, or username.';
        } else {
            $identLower = strtolower($identifier_val);

            try {
                $stmt = $pdo->prepare(
                    'SELECT id, full_name, email, status, username
                     FROM users
                     WHERE email = ? OR id_number = ? OR username = ?
                     LIMIT 1'
                );
                $stmt->execute([$identLower, $identifier_val, $identifier_val]);
                $user = $stmt->fetch();

                if ($user) {
                    $stage = [
                        'actor_type' => 'user',
                        'user_id'    => (int) $user['id'],
                        'admin_id'   => null,
                        'targetEmail'=> strtolower((string) $user['email']),
                        'targetName' => (string) $user['full_name'],
                        'questions'  => fetch_security_questions($pdo, (int) $user['id']),
                    ];

                    // Admins and legacy accounts have no questions on file:
                    // email-code verification is the available second factor.
                    if (count($stage['questions']) < 3) {
                        begin_reset_otp($pdo, $stage, $error_message);
                    } else {
                        $_SESSION['reset_stage'] = $stage;
                        header('Location: forgot_password.php?stage=questions');
                        exit();
                    }
                } else {
                    $stmt = $pdo->prepare(
                        'SELECT id, full_name, email, is_active
                         FROM admins
                         WHERE email = ? OR username = ?
                         LIMIT 1'
                    );
                    $stmt->execute([$identLower, $identifier_val]);
                    $admin = $stmt->fetch();

                    if ($admin) {
                        begin_reset_otp($pdo, [
                            'actor_type' => 'admin',
                            'user_id'    => 0,
                            'admin_id'   => (int) $admin['id'],
                            'targetEmail'=> strtolower((string) $admin['email']),
                            'targetName' => (string) $admin['full_name'],
                            'questions'  => [],
                        ], $error_message);
                    } else {
                        // Same page and same (stable) questions for unknown IDs.
                        $_SESSION['reset_stage'] = [
                            'actor_type' => 'user',
                            'user_id'    => 0,
                            'admin_id'   => null,
                            'targetEmail'=> '',
                            'targetName' => 'CSU Member',
                            'questions'  => decoy_reset_questions($identifier_val),
                            'decoy'      => true,
                        ];
                        header('Location: forgot_password.php?stage=questions');
                        exit();
                    }
                }
            } catch (PDOException $e) {
                error_log('[GP Collective] forgot_password error: ' . $e->getMessage());
                usleep(random_int(120000, 250000)); // timing-attack mitigation
                $error_message = 'A database error occurred. Please try again in a moment.';
            }
        }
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
                        ? 'Answer the three security questions you chose at registration. We will then email you a single-use 6-digit code.'
                        : 'Enter your official school email, Student ID, or username to begin.' ?>
                </p>

                <?php render_storefront_alerts(); ?>

                <?php if (!empty($success_message)): ?>
                    <div class="alert alert-success">
                        <i data-lucide="check-circle" width="17"></i><span><?= e($success_message) ?></span>
                    </div>
                <?php endif; ?>
                <?php if (!empty($error_message)): ?>
                    <div class="alert alert-danger" role="alert">
                        <i data-lucide="alert-circle" width="17"></i><span><?= e($error_message) ?></span>
                    </div>
                <?php endif; ?>

                <?php if (!$question_stage): ?>
                    <!-- Step 1: Identify -->
                    <form action="forgot_password.php" method="POST" id="forgot-form" novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="step" value="identify">
                        <div style="display:none;" aria-hidden="true">
                            <input type="text" name="website" tabindex="-1" autocomplete="off">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="forgot-identifier"><i data-lucide="mail"></i> Email, Student ID, or Username</label>
                            <div class="input-wrapper">
                                <input type="text" name="identifier" id="forgot-identifier" class="form-control"
                                       placeholder="username@carsu.edu.ph, 2021-0281, or username"
                                       autocomplete="username" autocapitalize="none" spellcheck="false"
                                       value="<?= e($identifier_val) ?>" required autofocus>
                            </div>
                            <small style="display:block;margin-top:0.35rem;font-size:0.75rem;color:var(--text-secondary);">
                                You will answer your security questions next.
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
                        <button type="submit" class="btn btn-primary btn-block">Continue</button>
                    </form>
                <?php else: ?>
                    <!-- Step 2: Answer the account's three security questions -->
                    <?php if (!empty($stageLock['locked'])): ?>
                        <div class="alert alert-warning" role="alert" style="margin-bottom:1rem;">
                            <i data-lucide="shield-alert" width="17"></i>
                            <span>Too many incorrect answers. Please wait <?= (int) $stageLock['retry_after'] ?> second(s) before trying again.</span>
                        </div>
                    <?php endif; ?>
                    <form action="forgot_password.php?stage=questions" method="POST" id="forgot-answers" novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="step" value="questions">
                        <div style="display:none;" aria-hidden="true">
                            <input type="text" name="website" tabindex="-1" autocomplete="off">
                        </div>
                        <p class="subtitle" style="margin-bottom:0.5rem;">Answer all three questions below.</p>
                        <?php foreach (['a', 'b', 'c'] as $slot): ?>
                            <?php $qIdx = (int) ($resetStage['questions'][$slot] ?? 0); ?>
                            <div class="form-group" style="margin-top:1rem;">
                                <label class="form-label" for="forgot-answer-<?= $slot ?>" style="display:block;margin-bottom:0.3rem;">
                                    <i data-lucide="help-circle"></i> <?= strtoupper($slot) ?>. <?= htmlspecialchars($bank[$qIdx] ?? 'Security question') ?>
                                </label>
                                <input type="text" name="answer_<?= $slot ?>" id="forgot-answer-<?= $slot ?>" class="form-control"
                                       placeholder="Your answer" maxlength="50" autocomplete="off" required
                                       <?= $slot === 'a' ? 'autofocus' : '' ?>>
                            </div>
                        <?php endforeach; ?>
                        <small style="display:block;margin:0.35rem 0 1rem 0;font-size:0.75rem;color:var(--text-secondary);">
                            Answers may contain letters and spaces only and are not case-sensitive.
                        </small>
                        <button type="submit" class="btn btn-primary btn-block" <?= !empty($stageLock['locked']) ? 'disabled' : '' ?>>Submit Answers</button>
                        <div style="text-align:center;margin-top:0.9rem;">
                            <a href="forgot_password.php?restart=1" style="font-size:0.8rem;color:var(--text-secondary);">Start over</a>
                        </div>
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
<script>
    function reloadForgotCaptcha() {
        const img = document.getElementById('forgot-captcha-img');
        if (img) { img.src = 'captcha.php?v=' + Date.now(); }
    }
</script>
</body>
</html>
