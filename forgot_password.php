<?php require_once __DIR__ . '/includes/handlers/forgot_password.inc.php'; ?>
<!DOCTYPE html>
<html lang="en">
<?php
$page_title      = 'Forgot Password — GP Collective';
$page_fonts      = ['Inter:wght@400;500;600;700', 'Playfair+Display:wght@700'];
$page_stylesheet = 'assets/css/styles.css';
require __DIR__ . '/includes/views/head.php';
?>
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

                <?php render_alert('success', $success_message ?? ''); ?>
                <?php render_alert('danger', $error_message ?? ''); ?>

                <?php if (!$question_stage): ?>
                    <!-- Step 1: Identify -->
                    <form action="forgot_password.php" method="POST" id="forgot-form" novalidate data-validate-form>
                        <?= csrf_field() ?>
                        <input type="hidden" name="step" value="identify">
                        <div style="display:none;" aria-hidden="true">
                            <input type="text" name="website" tabindex="-1" autocomplete="off">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="forgot-identifier"><i data-lucide="mail"></i> Email, Student ID, or Username <span class="u-text-required">*</span></label>
                            <div class="input-wrapper">
                                <input type="text" name="identifier" id="forgot-identifier" class="form-control" data-validate="required" data-msg-required="Please enter your school email, Student ID, or username."
                                       placeholder="username@carsu.edu.ph, 2021-0281, or username"
                                       autocomplete="username" autocapitalize="none" spellcheck="false"
                                       value="<?= e($identifier_val) ?>" required autofocus>
                            </div>
                            <?php field_error('forgot-identifier', $field_errors['identifier'] ?? []); ?>
                            <small style="display:block;margin-top:0.35rem;font-size:0.75rem;color:var(--text-secondary);">
                                You will answer your security questions next.
                            </small>
                        </div>
                        <div class="form-group u-mt-125">
                            <label class="form-label" for="forgot-captcha"><i data-lucide="shield-alert"></i> Security Verification <span class="u-text-required">*</span></label>
                            <div class="u-row-center">
                                <img class="captcha-img" src="captcha.php" id="forgot-captcha-img" alt="Security CAPTCHA">
                                <button type="button" class="btn btn-secondary u-btn-compact" data-captcha-reload="forgot-captcha-img" title="Get a new challenge">
                                    <i data-lucide="refresh-cw" width="14"></i> Reload
                                </button>
                            </div>
                            <input type="text" name="captcha" id="forgot-captcha" class="form-control captcha-input" data-validate="required" data-msg-required="Please enter the characters shown." placeholder="Enter characters above" maxlength="6"
                                   autocomplete="off" required>
                            <?php field_error('forgot-captcha', $field_errors['captcha'] ?? []); ?>
                        </div>
                        <button type="submit" class="btn btn-primary btn-block">Continue</button>
                    </form>
                <?php else: ?>
                    <!-- Step 2: Answer the account's three security questions -->
                    <?php if (!empty($stageLock['locked'])) {
                        render_alert('warning', 'Too many incorrect answers. Please wait ' . (int) $stageLock['retry_after'] . ' second(s) before trying again.');
                    } ?>
                    <form action="forgot_password.php?stage=questions" method="POST" id="forgot-answers" novalidate data-validate-form>
                        <?= csrf_field() ?>
                        <input type="hidden" name="step" value="questions">
                        <div style="display:none;" aria-hidden="true">
                            <input type="text" name="website" tabindex="-1" autocomplete="off">
                        </div>
                        <p class="subtitle" style="margin-bottom:0.5rem;">Answer all three questions below.</p>
                        <?php foreach (['a', 'b', 'c'] as $slot): ?>
                            <?php $qIdx = (int) ($resetStage['questions'][$slot] ?? 0); ?>
                            <div class="form-group u-mt-1">
                                <label class="form-label" for="forgot-answer-<?= $slot ?>" style="display:block;margin-bottom:0.3rem;">
                                    <i data-lucide="help-circle"></i> <?= strtoupper($slot) ?>. <?= htmlspecialchars($bank[$qIdx] ?? 'Security question') ?> <span class="u-text-required">*</span>
                                </label>
                                <input type="text" name="answer_<?= $slot ?>" id="forgot-answer-<?= $slot ?>" class="form-control" data-validate="answer" data-label="Answer"
                                       placeholder="Your answer" maxlength="50" autocomplete="off" required
                                       <?= $slot === 'a' ? 'autofocus' : '' ?>>
                                <?php field_error("forgot-answer-{$slot}", $field_errors["answer_{$slot}"] ?? []); ?>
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
            <div class="auth-footer u-mt-15">
                Remember your password? <a href="login.php">Back to Sign In</a>
            </div>
        </div>
    </main>
</div>
<script src="assets/js/forms.js"></script>
<script src="assets/js/script.js"></script>
</body>
</html>
