<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/core/security.php';
require_once __DIR__ . '/includes/core/flash.php';
require_once __DIR__ . '/includes/services/validators.php';
require_once __DIR__ . '/includes/services/mailer.php';
require_once __DIR__ . '/includes/services/password_history.php';
require_once __DIR__ . '/includes/services/alerts.php';
require_once __DIR__ . '/includes/core/db.php';

secure_session_start();
send_security_headers();
send_no_cache_headers();
require_guest('index.php');

// Verify that the user successfully passed the password_reset OTP verification
$verifiedReset = $_SESSION['password_reset_verified'] ?? null;
if (!$verifiedReset || empty($verifiedReset['email']) || (time() - ($verifiedReset['time'] ?? 0)) > 900) {
    unset($_SESSION['password_reset_verified']);
    flash_set('danger', 'Password reset session expired or invalid. Please request a new verification code.');
    header('Location: forgot_password.php');
    exit();
}

$email    = strtolower(trim($verifiedReset['email']));
$userId   = !empty($verifiedReset['user_id']) ? (int) $verifiedReset['user_id'] : null;
$adminId  = !empty($verifiedReset['admin_id']) ? (int) $verifiedReset['admin_id'] : null;
$actor    = !empty($adminId) ? 'admin' : 'user';

$error_message   = '';
$success_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!empty($_POST['website'])) {
        exit();
    }

    if (!csrf_verify()) {
        $error_message = 'Security token expired. Please try submitting again.';
    } else {
        $newPassword     = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        // 1. Password Policy Validation
        $strength = validate_password_strength($newPassword);
        if (!$strength['valid']) {
            $error_message = implode(' ', $strength['errors']);
        }
        // 2. Password Match Check
        elseif ($newPassword !== $confirmPassword) {
            $error_message = 'New password and confirm password do not match.';
        } else {
            // Fetch current hash to prevent reusing identical password
            $currentHash = null;
            $fullName    = 'CSU Member';

            try {
                if ($userId) {
                    $stmt = $pdo->prepare('SELECT password, full_name FROM users WHERE id = ? LIMIT 1');
                    $stmt->execute([$userId]);
                    $row = $stmt->fetch();
                    $currentHash = $row['password'] ?? null;
                    $fullName    = $row['full_name'] ?? 'CSU Member';
                } elseif ($adminId) {
                    $stmt = $pdo->prepare('SELECT password, full_name FROM admins WHERE id = ? LIMIT 1');
                    $stmt->execute([$adminId]);
                    $row = $stmt->fetch();
                    $currentHash = $row['password'] ?? null;
                    $fullName    = $row['full_name'] ?? 'Admin';
                }

                if ($currentHash && password_verify($newPassword, $currentHash)) {
                    $error_message = 'Your new password cannot be the same as your current password. Please choose a different password.';
                } elseif ($userId && is_password_in_history($pdo, $userId, $newPassword)) {
                    // Handbook §11: refuse reuse of the last 3 passwords (also on reset).
                    $error_message = 'You cannot reuse a recent password. Please choose one you have not used before.';
                } else {
                    $newHash = password_hash($newPassword, PASSWORD_DEFAULT);

                    if ($userId) {
                        $upd = $pdo->prepare('UPDATE users SET password = ? WHERE id = ?');
                        $upd->execute([$newHash, $userId]);
                    } elseif ($adminId) {
                        $upd = $pdo->prepare('UPDATE admins SET password = ? WHERE id = ?');
                        $upd->execute([$newHash, $adminId]);
                    }

                    // Invalidate reset session
                    unset($_SESSION['password_reset_verified']);

                    log_event($pdo, 'password_reset_success', $actor, $userId ?: $adminId, $email);

                    // Send confirmation notice via mailer + owner alert (handbook §9)
                    $confirmHtml = "<p>Hello {$fullName},</p><p>Your GP Collective account password was successfully reset on " . date('M j, Y g:i A') . ". If you did not make this change, please contact campus administrators immediately.</p>";
                    send_email($email, $fullName, 'Your GP Collective Password Has Been Reset', $confirmHtml);
                    if ($userId) {
                        record_password_history($pdo, $userId, $newPassword);
                        send_password_changed_alert($pdo, [
                            'id'        => $userId,
                            'email'     => $email,
                            'full_name' => $fullName,
                        ]);
                    }

                    flash_set('success', 'Your password has been successfully reset! You can now sign in with your new credentials.');
                    header('Location: ' . ($actor === 'admin' ? 'admin/login.php' : 'login.php'));
                    exit();
                }
            } catch (PDOException $e) {
                error_log('[GP Collective] reset_password error: ' . $e->getMessage());
                $error_message = 'A database error occurred while updating your password. Please try again.';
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
    <title>Create New Password — GP Collective</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@700&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <link rel="stylesheet" href="assets/css/styles.css">
</head>
<body>
<div class="auth-layout">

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

    <main class="auth-main">
        <div class="auth-wrapper" style="max-width:480px;">

            <div class="auth-logo">
                <img src="assets/logo/gp-logo.png" alt="GP Collective Logo">
            </div>

            <div class="auth-card">
                <h2>New Password</h2>
                <p class="subtitle">Enter a new secure password for <strong><?= e($email) ?></strong>.</p>

                <?php render_storefront_alerts(); ?>

                <?php if (!empty($error_message)): ?>
                    <div class="alert alert-danger">
                        <i data-lucide="alert-circle" width="17" height="17"></i>
                        <span><?= e($error_message) ?></span>
                    </div>
                <?php endif; ?>

                <form action="reset_password.php" method="POST" id="reset-form" novalidate>
                    <?= csrf_field() ?>
                    <div style="display:none;" aria-hidden="true">
                        <input type="text" name="website" tabindex="-1" autocomplete="off">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="reset-password"><i data-lucide="lock"></i> New Password</label>
                        <div class="input-wrapper has-toggle">
                            <input type="password" name="new_password" class="form-control" id="reset-password"
                                placeholder="At least 8 characters" required minlength="8" autocomplete="new-password" autofocus>
                            <button type="button" class="password-toggle" data-target="reset-password" aria-label="Toggle visibility">
                                <i data-lucide="eye"></i>
                            </button>
                        </div>
                        <small style="display:block;margin-top:0.35rem;font-size:0.75rem;color:var(--text-secondary);">
                            At least 8 characters with uppercase, lowercase, number, and symbol. Recent passwords cannot be reused.
                        </small>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="reset-confirm-password"><i data-lucide="check-circle"></i> Confirm New Password</label>
                        <div class="input-wrapper has-toggle">
                            <input type="password" name="confirm_password" class="form-control" id="reset-confirm-password"
                                placeholder="Re-enter your new password" required minlength="8" autocomplete="new-password">
                            <button type="button" class="password-toggle" data-target="reset-confirm-password" aria-label="Toggle visibility">
                                <i data-lucide="eye"></i>
                            </button>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary btn-block" style="margin-top:1.25rem;">
                        Update Password
                    </button>
                </form>

                <div class="auth-footer" style="margin-top:1.5rem;">
                    Remember your credentials? <a href="login.php">Back to Sign In</a>
                </div>
            </div>
        </div>
    </main>

</div>
<script src="assets/js/script.js"></script>
<script>lucide.createIcons();</script>
</body>
</html>

