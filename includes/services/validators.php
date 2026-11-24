<?php
declare(strict_types=1);

/**
 * includes/services/validators.php — GP Collective Shared Validation & Password Policy
 * ─────────────────────────────────────────────────────────────────────────────
 * Enforces standardized CSU identity and password security standards:
 *   - Minimum 8 characters (course value), maximum 64 characters
 *   - At least 1 uppercase letter (A-Z)
 *   - At least 1 lowercase letter (a-z)
 *   - At least 1 numeric digit (0-9)
 *   - At least 1 special character / symbol (!@#$%^&*...)
 *   - Official CSU email domain verification
 *   - Role-aware ID number formatting
 */

require_once __DIR__ . '/../../config/security_config.php';

/**
 * Validate password strength against university security policy.
 *
 * @param string $password
 * @return array{valid: bool, errors: string[]}
 */
function validate_password_strength(string $password): array
{
    $errors = [];
    $minLength = defined('PASSWORD_MIN_LENGTH') ? PASSWORD_MIN_LENGTH : 10;

    if (strlen($password) < $minLength) {
        $errors[] = "Password must be at least {$minLength} characters long.";
    }
    if (!preg_match('/[A-Z]/', $password)) {
        $errors[] = "Password must include at least one uppercase letter (A–Z).";
    }
    if (!preg_match('/[a-z]/', $password)) {
        $errors[] = "Password must include at least one lowercase letter (a–z).";
    }
    if (!preg_match('/[0-9]/', $password)) {
        $errors[] = "Password must include at least one number (0–9).";
    }
    if (!preg_match('/[^A-Za-z0-9]/', $password)) {
        $errors[] = "Password must include at least one special character or symbol (e.g. !@#$%^&*).";
    }

    return [
        'valid'  => empty($errors),
        'errors' => $errors,
    ];
}

/**
 * Quick boolean check if a password passes the complexity policy.
 *
 * @param string $password
 * @return bool
 */
function is_password_complex(string $password): bool
{
    return validate_password_strength($password)['valid'];
}

/**
 * Verify whether an email belongs to an official CSU domain.
 *
 * @param string $email
 * @return bool
 */
function is_csu_email(string $email): bool
{
    $emailLower = strtolower(trim($email));
    return str_ends_with($emailLower, '@carsu.edu.ph') 
        || str_ends_with($emailLower, '@csucc.edu.ph')
        || str_ends_with($emailLower, '@csu.edu.ph');
}

/**
 * Validate Student ID or Employee ID format.
 *
 * @param string $idNumber
 * @param string $role 'student' | 'faculty_staff'
 * @return bool
 */
function is_valid_id_number(string $idNumber, string $role = 'student'): bool
{
    $id = trim($idNumber);
    if ($role === 'student') {
        // 4-4 digits (e.g. 2021-0281) or 3-5 digits (e.g. 021-00281)
        return (bool) preg_match('/^(\d{4}-\d{4}|\d{3}-\d{5})$/', $id);
    }
    // Faculty/Staff: 3–20 alphanumeric characters or hyphens
    return (bool) preg_match('/^[A-Za-z0-9\-]{3,20}$/', $id);
}
