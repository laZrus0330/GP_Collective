<?php
declare(strict_types=1);

/**
 * register.inc.php — User Registration Logic (Student & Faculty/Staff)
 * ─────────────────────────────────────────────────────────────────────
 * Handles session protection, CSRF verification, Data Privacy Act consent,
 * form validation, uniqueness checks, password hashing, and user insertion using PDO.
 *
 * Variables exported to register.php:
 *   $error_message (string)
 *   $full_name     (string)
 *   $id_number     (string)  — student_id or employee_id
 *   $email         (string)
 *   $course        (string)
 *   $department    (string)
 *   $role          (string)  — 'student' or 'faculty_staff'
 */

require_once __DIR__ . '/../core/security.php';
require_once __DIR__ . '/../core/flash.php';
require_once __DIR__ . '/../services/otp.php';
require_once __DIR__ . '/../services/mailer.php';
require_once __DIR__ . '/../services/lockout.php';
require_once __DIR__ . '/../services/validators.php';
require_once __DIR__ . '/../core/db.php';

secure_session_start();
send_security_headers();
require_guest('index.php');

$error_message = '';
$full_name     = '';
$id_number     = '';
$email         = '';
$course        = '';
$department    = '';
$role          = 'student'; // default

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    // ── 1. Honeypot Anti-Bot Filter ──────────────────────────────────────────
    if (!empty($_POST['website'])) {
        // Silent rejection for spam bots
        exit();
    }

    // ── 2. CSRF Token Verification ───────────────────────────────────────────
    if (!csrf_verify()) {
        $error_message = "Your session or security token has expired. Please try submitting again.";
    }

    $role             = trim($_POST['role']             ?? 'student');
    $full_name        = trim($_POST['full_name']        ?? '');
    $id_number        = trim($_POST['id_number']        ?? '');
    $email            = trim($_POST['email']            ?? '');
    $password         =      $_POST['password']         ?? '';
    $confirm_password =      $_POST['confirm_password'] ?? '';
    $course           = trim($_POST['course']           ?? '');
    $department       = trim($_POST['department']       ?? '');
    $privacy_consent  = !empty($_POST['privacy_consent']);

    // Sanitise role to allowed values
    if (!in_array($role, ['student', 'faculty_staff'], true)) {
        $role = 'student';
    }

    $course_value     = ($role === 'student' && !empty($course))          ? $course     : null;
    $department_value = ($role === 'faculty_staff' && !empty($department)) ? $department : null;

    if (empty($error_message)) {
        // ── STEP 1: Required fields ──────────────────────────────────────────
        if (empty($full_name) || empty($id_number) || empty($email) || empty($password) || empty($confirm_password)) {
            $error_message = "All required fields must be filled in.";
        }
        // ── STEP 2: Data Privacy Act Consent Check ───────────────────────────
        elseif (!$privacy_consent) {
            $error_message = "You must agree to the Data Privacy Notice to register an account.";
        }
        // ── STEP 2b: CAPTCHA Verification ────────────────────────────────────
        elseif (!verify_captcha(trim($_POST['captcha'] ?? ''))) {
            $error_message = "Security CAPTCHA verification incorrect. Please try again with the new characters shown.";
        }
        // ── STEP 3: ID format validation (role-aware) ────────────────────────
        elseif ($role === 'student' && !preg_match('/^(\d{4}-\d{4}|\d{3}-\d{5})$/', $id_number)) {
            $error_message = "Invalid Student ID format. Use 0000-0000 (e.g. 2021-0281) or 000-00000 (e.g. 021-00281).";
        }
        elseif ($role === 'faculty_staff' && !preg_match('/^[A-Za-z0-9\-]{3,20}$/', $id_number)) {
            $error_message = "Invalid Employee ID format. Use letters, numbers, or hyphens (3–20 characters).";
        }
        // ── STEP 4: Official CSU email domain ────────────────────────────────
        elseif (!str_ends_with(strtolower($email), '@carsu.edu.ph') && !str_ends_with(strtolower($email), '@csucc.edu.ph')) {
            $error_message = "Please use your official CSU email address (@carsu.edu.ph or @csucc.edu.ph).";
        }
        // ── STEP 5: Password strength (CSU security policy — shared validator) ─
        elseif (!is_password_complex($password)) {
            $error_message = validate_password_strength($password)['errors'][0];
        }
        // ── STEP 6: Password match ───────────────────────────────────────────
        elseif ($password !== $confirm_password) {
            $error_message = "Password and Confirm Password do not match.";
        }
        else {
            $email_lower = strtolower($email);
            $campus      = str_ends_with($email_lower, '@carsu.edu.ph') ? 'Main' : 'Cabadbaran';

            try {
                // ── STEP 7a: ID uniqueness in users table ────────────────────
                $idSql = "SELECT id FROM users WHERE student_id = ? OR id_number = ? LIMIT 1";
                $stmt = $pdo->prepare($idSql);
                $stmt->execute([$id_number, $id_number]);
                if ($stmt->fetch()) {
                    $label = ($role === 'student') ? 'Student ID' : 'Employee ID';
                    $error_message = "{$label} '{$id_number}' is already registered.";
                }

                // ── STEP 7b: Email uniqueness ────────────────────────────────
                if (empty($error_message)) {
                    $emailSql = "SELECT id FROM users WHERE email = ? LIMIT 1";
                    $stmt = $pdo->prepare($emailSql);
                    $stmt->execute([$email_lower]);
                    if ($stmt->fetch()) {
                        $error_message = "Email address '{$email_lower}' is already registered.";
                    }
                }

                // ── STEP 8: Insert new user with DPA consent metadata ─────────
                if (empty($error_message)) {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $now  = date('Y-m-d H:i:s');
                    $ip   = client_ip();
                    $ver  = defined('PRIVACY_POLICY_VERSION') ? PRIVACY_POLICY_VERSION : 'v1.0-2026';

                    $insertSql = "INSERT INTO users
                                    (id_number, student_id, full_name, email, password, campus, role, course, department, status, privacy_consent_at, privacy_consent_ip, privacy_consent_version, dpa_consent, dpa_consent_timestamp, dpa_consent_ip)
                                 VALUES
                                    (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, ?, ?, 1, ?, ?)";

                    $pdo->beginTransaction();
                    $stmt = $pdo->prepare($insertSql);
                    $stmt->execute([
                        $id_number,
                        $id_number,
                        $full_name,
                        $email_lower,
                        $hash,
                        $campus,
                        $role,
                        $course_value,
                        $department_value,
                        $now,
                        $ip,
                        $ver,
                        $now,
                        $ip
                    ]);

                    $newUserId = (int) $pdo->lastInsertId();
                    $pdo->commit();

                    // Log privacy consent and registration events
                    log_event($pdo, 'privacy_consent_granted', 'user', $newUserId, $email_lower, [
                        'version' => $ver,
                        'ip'      => $ip,
                    ]);
                    log_event($pdo, 'user_registered_pending_otp', 'user', $newUserId, $email_lower, [
                        'campus' => $campus,
                        'role'   => $role,
                    ]);

                    // Generate Registration OTP & Dispatch via Mailer
                    try {
                        $otpCode = generate_otp($pdo, $email_lower, 'registration', $newUserId);
                        send_otp_email($email_lower, $otpCode, 'registration', $full_name);
                        log_event($pdo, 'otp_issued', 'user', $newUserId, $email_lower, ['purpose' => 'registration']);
                    } catch (Exception $e) {
                        error_log('[GP Collective] Failed to generate/dispatch OTP: ' . $e->getMessage());
                    }

                    // Stage pending verification state in session
                    $_SESSION['pending_otp'] = [
                        'email'     => $email_lower,
                        'purpose'   => 'registration',
                        'user_id'   => $newUserId,
                        'full_name' => $full_name,
                    ];

                    flash_set('info', 'We sent a 6-digit verification code to your school email. Please enter it below to activate your account.');
                    header("Location: verify_otp.php");
                    exit();
                }
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('[GP Collective] Register error: ' . $e->getMessage());
                $error_message = "A database error occurred. Please try again later.";
            }
        }
    }
}
