<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth_guard.php';
require_once __DIR__ . '/includes/services/validators.php';
require_once __DIR__ . '/includes/services/mailer.php';
require_once __DIR__ . '/includes/services/password_history.php';
require_once __DIR__ . '/includes/services/alerts.php';

send_no_cache_headers();
require_login('login.php');

$userId    = (int) ($_SESSION['user_id'] ?? 0);
$userEmail = $_SESSION['email'] ?? '';
$userName  = $_SESSION['full_name'] ?? 'CSU Member';

$error_message   = '';
$success_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!empty($_POST['website'])) {
        exit();
    }

    if (!csrf_verify()) {
        $error_message = 'Security token expired. Please try submitting again.';
    } else {
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword     = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if (empty($currentPassword) || empty($newPassword) || empty($confirmPassword)) {
            $error_message = 'All password fields are required.';
        } else {
            $user = null;
            try {
                $stmt = $pdo->prepare('SELECT id, full_name, email, password FROM users WHERE id = ? LIMIT 1');
                $stmt->execute([$userId]);
                $user = $stmt->fetch();

                if (!$user || !password_verify($currentPassword, $user['password'])) {
                    $error_message = 'The current password you entered is incorrect.';
                    log_event($pdo, 'password_change_failed', 'user', $userId, $userEmail, [
                        'reason' => 'incorrect_current_password',
                    ], 'warning');
                } else {
                    $strength = validate_password_strength($newPassword);
                    if (!$strength['valid']) {
                        $error_message = implode(' ', $strength['errors']);
                    } elseif ($currentPassword === $newPassword) {
                        $error_message = 'Your new password cannot be identical to your current password.';
                    } elseif ($newPassword !== $confirmPassword) {
                        $error_message = 'New password and confirmation password do not match.';
                    } elseif (is_password_in_history($pdo, $userId, $newPassword)) {
                        // Handbook §11: refuse reuse of the last 3 passwords (P3-17)
                        $error_message = 'You cannot reuse a recent password.';
                    } else {
                        $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
                        $updateStmt = $pdo->prepare('UPDATE users SET password = ? WHERE id = ?');
                        $updateStmt->execute([$newHash, $userId]);
                        record_password_history($pdo, $userId, $newPassword);

                        log_event($pdo, 'password_change_success', 'user', $userId, $userEmail);

                        // Send owner alert: "Your password was changed" (handbook §9)
                        send_password_changed_alert($pdo, $user);

                        flash_set('success', 'Your password has been changed successfully.');
                        header('Location: change_password.php');
                        exit();
                    }
                }
            } catch (PDOException $e) {
                error_log('[GP Collective] change_password error: ' . $e->getMessage());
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
    <title>Change Password — GP Collective</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@700&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <link rel="stylesheet" href="assets/css/styles.css">
</head>
<body>

<!-- ── Navigation Bar ── -->
<header class="store-nav">
    <div class="nav-container">
        <a href="index.php" class="nav-brand">
            <img src="assets/logo/gp-logo.png" alt="GP Collective Logo" class="brand-logo-img">
            <div class="brand-text">
                <span class="brand-title">GP Collective</span>
                <span class="brand-sub">CSU Official Merchandise</span>
            </div>
        </a>

        <div class="nav-actions">
            <a href="index.php" class="btn btn-secondary" style="padding:0.45rem 1rem;font-size:0.85rem;display:inline-flex;align-items:center;gap:0.4rem;">
                <i data-lucide="arrow-left" width="16" height="16"></i>
                <span>Back to Store</span>
            </a>
            <a href="logout.php" class="btn btn-primary" style="padding:0.45rem 1.1rem;font-size:0.85rem;display:inline-flex;align-items:center;gap:0.4rem;">
                <i data-lucide="log-out" width="16" height="16"></i>
                <span>Logout</span>
            </a>
        </div>
    </div>
</header>

<!-- ── Main Form Section ── -->
<main class="page-container" style="max-width: 580px; margin: 3rem auto; padding: 0 1.25rem;">
    <?php render_flash(); ?>

    <div class="auth-card" style="background:var(--white, #ffffff); border-radius:16px; border:1px solid var(--border,#e2e8f0); padding:2.25rem; box-shadow:0 4px 20px rgba(0,0,0,0.06);">
        <div style="display:flex;align-items:center;gap:0.75rem;margin-bottom:1.5rem;">
            <div style="width:44px;height:44px;border-radius:12px;background:rgba(21,128,61,0.1);display:flex;align-items:center;justify-content:center;color:#15803d;">
                <i data-lucide="key-round" width="22" height="22"></i>
            </div>
            <div>
                <h1 style="font-size:1.35rem;font-weight:700;color:var(--text-dark,#0f172a);margin:0;">Change Password</h1>
                <p style="font-size:0.85rem;color:var(--text-muted,#64748b);margin:0.2rem 0 0 0;">Update your account password to keep your campus account secure.</p>
            </div>
        </div>

        <?php if (!empty($error_message)): ?>
            <div class="alert alert-danger" style="margin-bottom: 1.25rem; padding: 0.85rem 1rem; border-radius: 8px; font-size: 0.875rem; background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; display: flex; align-items: flex-start; gap: 0.6rem;">
                <i data-lucide="alert-circle" width="18" height="18" style="flex-shrink:0;margin-top:2px;"></i>
                <span><?= htmlspecialchars($error_message) ?></span>
            </div>
        <?php endif; ?>

        <form action="change_password.php" method="POST" autocomplete="off">
            <?= csrf_field() ?>

            <!-- Honeypot anti-bot protection -->
            <div style="display:none;" aria-hidden="true">
                <input type="text" name="website" tabindex="-1" autocomplete="off">
            </div>

            <!-- Current Password -->
            <div class="form-group" style="margin-bottom: 1.25rem;">
                <label for="current_password" style="display:block;font-weight:600;font-size:0.875rem;color:var(--text-dark,#0f172a);margin-bottom:0.4rem;">
                    Current Password <span style="color:#ef4444;">*</span>
                </label>
                <div style="position:relative;">
                    <input type="password" id="current_password" name="current_password" required autocomplete="current-password"
                           class="form-control" style="width:100%;padding:0.7rem 2.5rem 0.7rem 0.9rem;border-radius:8px;border:1px solid #cbd5e1;font-size:0.95rem;"
                           placeholder="••••••••••••">
                    <button type="button" onclick="togglePass('current_password', this)" style="position:absolute;right:0.75rem;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:#94a3b8;">
                        <i data-lucide="eye" width="18" height="18"></i>
                    </button>
                </div>
            </div>

            <!-- New Password -->
            <div class="form-group" style="margin-bottom: 1.25rem;">
                <label for="new_password" style="display:block;font-weight:600;font-size:0.875rem;color:var(--text-dark,#0f172a);margin-bottom:0.4rem;">
                    New Password <span style="color:#ef4444;">*</span>
                </label>
                <div style="position:relative;">
                    <input type="password" id="new_password" name="new_password" required minlength="8" autocomplete="new-password"
                           class="form-control" style="width:100%;padding:0.7rem 2.5rem 0.7rem 0.9rem;border-radius:8px;border:1px solid #cbd5e1;font-size:0.95rem;"
                           placeholder="At least 8 characters">
                    <button type="button" onclick="togglePass('new_password', this)" style="position:absolute;right:0.75rem;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:#94a3b8;">
                        <i data-lucide="eye" width="18" height="18"></i>
                    </button>
                </div>
            </div>

            <!-- Password Policy Hints -->
            <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:0.85rem;margin-bottom:1.25rem;font-size:0.8rem;color:#475569;">
                <span style="font-weight:600;display:block;margin-bottom:0.35rem;color:#0f172a;">Password Requirements:</span>
                <ul style="margin:0;padding-left:1.2rem;line-height:1.5;">
                    <li>Minimum 8 characters in length</li>
                    <li>At least one uppercase letter (A-Z) and one lowercase (a-z)</li>
                    <li>At least one numeric digit (0-9)</li>
                    <li>At least one special character symbol (!@#$%^&*...)</li>
                    <li>Cannot match your current password or your last 3 passwords</li>
                </ul>
            </div>

            <!-- Confirm New Password -->
            <div class="form-group" style="margin-bottom: 1.5rem;">
                <label for="confirm_password" style="display:block;font-weight:600;font-size:0.875rem;color:var(--text-dark,#0f172a);margin-bottom:0.4rem;">
                    Confirm New Password <span style="color:#ef4444;">*</span>
                </label>
                <div style="position:relative;">
                    <input type="password" id="confirm_password" name="confirm_password" required minlength="8" autocomplete="new-password"
                           class="form-control" style="width:100%;padding:0.7rem 2.5rem 0.7rem 0.9rem;border-radius:8px;border:1px solid #cbd5e1;font-size:0.95rem;"
                           placeholder="Re-type new password exactly">
                    <button type="button" onclick="togglePass('confirm_password', this)" style="position:absolute;right:0.75rem;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:#94a3b8;">
                        <i data-lucide="eye" width="18" height="18"></i>
                    </button>
                </div>
            </div>

            <!-- Action buttons -->
            <div style="display:flex;gap:0.75rem;justify-content:flex-end;align-items:center;">
                <a href="index.php" class="btn btn-secondary" style="padding:0.65rem 1.25rem;font-size:0.9rem;">Cancel</a>
                <button type="submit" class="btn btn-primary" style="padding:0.65rem 1.5rem;font-size:0.9rem;display:inline-flex;align-items:center;gap:0.4rem;">
                    <i data-lucide="check" width="18" height="18"></i>
                    <span>Update Password</span>
                </button>
            </div>
        </form>
    </div>
</main>

<script>
    lucide.createIcons();

    function togglePass(fieldId, btn) {
        const input = document.getElementById(fieldId);
        if (!input) return;
        if (input.type === 'password') {
            input.type = 'text';
            btn.innerHTML = '<i data-lucide="eye-off" width="18" height="18"></i>';
        } else {
            input.type = 'password';
            btn.innerHTML = '<i data-lucide="eye" width="18" height="18"></i>';
        }
        lucide.createIcons();
    }
</script>
</body>
</html>

