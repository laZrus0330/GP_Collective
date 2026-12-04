<?php
declare(strict_types=1);

/**
 * includes/handlers/reset_password.inc.php — Set a new password after a verified reset OTP
 * ─────────────────────────────────────────────────────────────────────────────
 * Request logic for reset_password.php (moved verbatim from the page; see docs/STRUCTURE.md §2).
 * Variables it sets are consumed by the page template.
 */

require_once __DIR__ . '/../core/security.php';
require_once __DIR__ . '/../core/flash.php';
require_once __DIR__ . '/../services/validators.php';
require_once __DIR__ . '/../services/mailer.php';
require_once __DIR__ . '/../services/password_history.php';
require_once __DIR__ . '/../services/alerts.php';
require_once __DIR__ . '/../core/db.php';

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
$field_errors    = []; // field => messages, printed under each input

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!empty($_POST['website'])) {
        exit();
    }

    if (!csrf_verify()) {
        $error_message = 'Security token expired. Please try submitting again.';
    } else {
        $newPassword     = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        // Every problem goes under its own field (handbook §3.3).
        if ($newPassword === '') {
            $field_errors['new_password'][] = 'Please enter a new password.';
        } else {
            foreach (validate_password_strength($newPassword)['errors'] as $e) {
                $field_errors['new_password'][] = $e;
            }
        }
        if ($confirmPassword === '') {
            $field_errors['confirm_password'][] = 'Please re-enter your new password.';
        } elseif ($newPassword !== $confirmPassword) {
            $field_errors['confirm_password'][] = 'Passwords do not match.';
        }

        if (empty($field_errors)) {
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
                    $field_errors['new_password'][] = 'Your new password must be different from your current password.';
                } elseif ($userId && is_password_in_history($pdo, $userId, $newPassword)) {
                    // Handbook §11: refuse reuse of the last 3 passwords (also on reset).
                    $field_errors['new_password'][] = 'You used this password recently. Please choose a different one.';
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
                $error_message = "We couldn't reset your password. Please try again.";
            }
        }

        if (!empty($field_errors)) {
            $error_message = fix_fields_message(count($field_errors));
        }
    }
}
