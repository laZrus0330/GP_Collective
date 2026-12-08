<?php
declare(strict_types=1);

/**
 * includes/handlers/change_password.inc.php — Signed-in student password change
 * ─────────────────────────────────────────────────────────────────────────────
 * Request logic for change_password.php (moved verbatim from the page; see docs/STRUCTURE.md §2).
 * Variables it sets are consumed by the page template.
 */

require_once __DIR__ . '/../auth_guard.php';
require_once __DIR__ . '/../services/validators.php';
require_once __DIR__ . '/../services/mailer.php';
require_once __DIR__ . '/../services/password_history.php';
require_once __DIR__ . '/../services/alerts.php';

send_no_cache_headers();
require_login('login.php');

$userId    = (string) ($_SESSION['user_id'] ?? '');
$userEmail = $_SESSION['email'] ?? '';
$userName  = $_SESSION['full_name'] ?? 'CSU Member';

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
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword     = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        // Format checks: every problem goes under its own field (handbook §3.3).
        if ($currentPassword === '') {
            $field_errors['current_password'][] = 'Please enter your current password.';
        }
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

        try {
            // The current password is checked even when the new one has
            // problems, so one submit reports everything.
            $user = null;
            if ($currentPassword !== '') {
                $stmt = $pdo->prepare('SELECT id_number, ' . user_name_sql() . ' AS full_name, email, password FROM users WHERE id_number = ? LIMIT 1');
                $stmt->execute([$userId]);
                $user = $stmt->fetch();

                if (!$user || !password_verify($currentPassword, $user['password'])) {
                    $field_errors['current_password'][] = 'The current password you entered is incorrect.';
                    log_event($pdo, 'password_change_failed', 'user', $userId, $userEmail, [
                        'reason' => 'incorrect_current_password',
                    ], 'warning');
                }
            }

            if (empty($field_errors)) {
                if ($currentPassword === $newPassword) {
                    $field_errors['new_password'][] = 'Your new password must be different from your current password.';
                } elseif (is_password_in_history($pdo, $userId, $newPassword)) {
                    // Handbook §11: refuse reuse of the last 3 passwords (P3-17)
                    $field_errors['new_password'][] = 'You used this password recently. Please choose a different one.';
                } else {
                    $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
                    $updateStmt = $pdo->prepare('UPDATE users SET password = ? WHERE id_number = ?');
                    $updateStmt->execute([$newHash, $userId]);
                    record_password_history($pdo, $userId, $newPassword);

                    log_event($pdo, 'password_change_success', 'user', $userId, $userEmail);

                    // Send owner alert: "Your password was changed" (handbook §9)
                    send_password_changed_alert($pdo, $user);

                    flash_set('success', 'Password changed.');
                    header('Location: change_password.php');
                    exit();
                }
            }
        } catch (PDOException $e) {
            error_log('[GP Collective] change_password error: ' . $e->getMessage());
            $error_message = "We couldn't change your password. Please try again.";
        }

        if (!empty($field_errors)) {
            $error_message = fix_fields_message(count($field_errors));
        }
    }
}
