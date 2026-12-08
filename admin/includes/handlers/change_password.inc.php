<?php
declare(strict_types=1);

/**
 * admin/includes/handlers/change_password.inc.php — Signed-in admin password change
 * ─────────────────────────────────────────────────────────────────────────────
 * Request logic for admin/change_password.php (moved verbatim from the page; see docs/STRUCTURE.md §2).
 * Variables it sets are consumed by the page template.
 */

/**
 * admin/change_password.php — Admin Change Password
 * ─────────────────────────────────────────────────────────────────────────────
 * Allows authenticated administrators to update their account password.
 */

require_once __DIR__ . '/../auth_guard.php';
require_once __DIR__ . '/../../../includes/services/validators.php';
require_once __DIR__ . '/../../../includes/services/mailer.php';

$page_title  = 'Change Password';
$active_page = 'change_password';

$adminId    = (int) ($current_admin['id'] ?? 0);
$adminEmail = $current_admin['email'] ?? '';
$adminName  = $current_admin['full_name'] ?? 'Admin';

$error_message = '';
$field_errors  = []; // field => messages, printed under each input

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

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
        $admin = null;
        if ($currentPassword !== '') {
            $stmt = $pdo->prepare('SELECT id, full_name, email, password FROM admins WHERE id = ? LIMIT 1');
            $stmt->execute([$adminId]);
            $admin = $stmt->fetch();

            if (!$admin || !password_verify($currentPassword, $admin['password'])) {
                $field_errors['current_password'][] = 'The current password you entered is incorrect.';
                log_event($pdo, 'password_change_failed', 'admin', $adminId, $adminEmail, [
                    'reason' => 'incorrect_current_password',
                ], 'warning');
            }
        }

        if (empty($field_errors)) {
            if ($currentPassword === $newPassword) {
                $field_errors['new_password'][] = 'Your new password must be different from your current password.';
            } else {
                $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
                $updateStmt = $pdo->prepare('UPDATE admins SET password = ? WHERE id = ?');
                $updateStmt->execute([$newHash, $adminId]);

                log_event($pdo, 'password_change_success', 'admin', $adminId, $adminEmail);

                // Send security notification email
                $notice = email_layout([
                    'preheader' => 'Your GP Collective admin password was just changed.',
                    'eyebrow'   => 'Account update',
                    'title'     => 'Your admin password was changed',
                    'name'      => (string) $adminName,
                    'intro'     => ['The password for your GP Collective admin account was just changed.'],
                    'details'   => ['When' => date('F j, Y, g:i A') . ' (Philippine Time)', 'IP address' => client_ip()],
                    'outro'     => ["If this wasn't you, reset your password from the admin sign-in page and tell the other admins right away."],
                    'note'      => 'We never include passwords in emails, and we will never ask for yours.',
                ]);
                send_email($adminEmail, (string) $adminName, 'Your GP Collective admin password was changed', $notice['html'], $notice['text']);

                flash_set('success', 'Password changed.');
                header('Location: change_password.php');
                exit();
            }
        }
    } catch (PDOException $e) {
        error_log('[GP Collective] admin change_password error: ' . $e->getMessage());
        $error_message = "We couldn't change your password. Please try again.";
    }

    if (!empty($field_errors)) {
        $error_message = fix_fields_message(count($field_errors));
    }
}
