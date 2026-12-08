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
    $minLength = PASSWORD_MIN_LENGTH;
    $maxLength = PASSWORD_MAX_LENGTH;

    if (strlen($password) < $minLength) {
        $errors[] = "Password must be at least {$minLength} characters long.";
    }
    if (strlen($password) > $maxLength) {
        $errors[] = "Password must be at most {$maxLength} characters.";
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
 * Check whether an email uses an official CSU campus domain.
 * Canonical domains: @carsu.edu.ph (Main) and @csucc.edu.ph (Cabadbaran).
 */
function is_csu_email_domain(string $email): bool
{
    $emailLower = strtolower(trim($email));
    return str_ends_with($emailLower, '@carsu.edu.ph')
        || str_ends_with($emailLower, '@csucc.edu.ph');
}

/**
 * Resolve campus name from an official CSU email domain.
 * Returns null when the domain is not a recognized CSU campus domain.
 */
function csu_campus_from_email(string $email): ?string
{
    $emailLower = strtolower(trim($email));
    if (str_ends_with($emailLower, '@carsu.edu.ph')) {
        return 'Main';
    }
    if (str_ends_with($emailLower, '@csucc.edu.ph')) {
        return 'Cabadbaran';
    }
    return null;
}

/* ===========================================================================
 * IT 107 Handbook name & address rules (§4.5–4.7)
 * ========================================================================= */

/**
 * Validate a handbook name part (First / Middle / Family / Extension).
 *
 * Rules (handbook §4.5, §4.10): letters/spaces only, 2–50 chars, no double
 * spaces, no three consecutive identical letters, not all caps, and Title Case.
 * Messages name the actual mistake (P6).
 *
 * @param string $value    Submitted value (trimmed by this validator)
 * @param string $label    Human label, used in messages
 * @param bool   $required Required (Middle/Extension may be optional)
 * @return array{valid: bool, errors: string[], normalized: string}
 */
function validate_name_part(string $value, string $label, bool $required = true): array
{
    $v = trim($value);
    $errors = [];

    if ($v === '') {
        // Optional parts (e.g. Middle Name) are allowed to be blank.
        return $required
            ? ['valid' => false, 'errors' => ["{$label} is required."], 'normalized' => '']
            : ['valid' => true, 'errors' => [], 'normalized' => ''];
    }

    // Each message names the field, what is wrong, and how to fix it.
    $quote = static fn(array $xs): string => implode(', ', array_map(static fn($x) => "\"{$x}\"", array_values(array_unique($xs))));
    $fixWord = static fn(string $w): string => ucfirst(strtolower($w));

    if (preg_match_all('/\d/', $v, $m)) {
        $errors[] = "Numbers are not allowed in {$label}. Remove " . $quote($m[0]) . '.';
    }
    if (preg_match_all('/[^A-Za-z \d]/u', $v, $m)) {
        $errors[] = "Special characters are not allowed in {$label}. Remove " . $quote($m[0]) . '.';
    }
    if (strpos($v, '  ') !== false) {
        $errors[] = "Double space is not allowed in {$label}. Use one space between words.";
    }
    if (preg_match('/((.)\2{2,})/iu', $v, $m)) {
        $errors[] = "Three consecutive identical letters are not allowed in {$label} (\"{$m[1]}\").";
    }

    $lettersOnly = preg_replace('/[^A-Za-z]/', '', $v);
    $allCaps = strlen($lettersOnly) > 1 && $lettersOnly === strtoupper($lettersOnly) && $lettersOnly !== strtolower($lettersOnly);
    $plain   = !preg_match('/[^A-Za-z ]/', $v);   // letters and spaces only
    $words   = preg_split('/\s+/', $v, -1, PREG_SPLIT_NO_EMPTY);
    if ($allCaps) {
        $errors[] = "Do not use all capital letters in {$label}."
                  . ($plain ? ' Write it as "' . implode(' ', array_map($fixWord, $words)) . '".' : '');
    }

    $len = mb_strlen($v);
    if ($len < 2 || $len > 50) {
        $errors[] = "{$label} must be between 2 and 50 characters (it has {$len}).";
    }

    // Title Case: each word is one capital letter followed by small letters.
    // Checked only for plain letters, and not again when the name is all caps.
    if ($plain && !$allCaps) {
        $lowerStart = [];
        $innerCaps  = [];
        foreach ($words as $word) {
            if (preg_match('/^[A-Z][a-z]*$/', $word)) { continue; }
            $pair = "\"{$word}\" as \"{$fixWord($word)}\"";
            if (ctype_lower($word[0])) { $lowerStart[] = $pair; } else { $innerCaps[] = $pair; }
        }
        if ($lowerStart) {
            $errors[] = "First letter of each word in {$label} must be capital. Write " . implode(', ', $lowerStart) . '.';
        }
        if ($innerCaps) {
            $errors[] = "Only the first letter of each word in {$label} should be capital. Write " . implode(', ', $innerCaps) . '.';
        }
    }

    $errors = array_values(array_unique($errors));
    return ['valid' => empty($errors), 'errors' => $errors, 'normalized' => $v];
}

/**
 * Validate an IT 107 registration system field of a formatted number.
 * Handled: Contact Number (handbook §4.9) — 11 digits starting with 09.
 *
 * @param string $value
 * @return array{valid: bool, errors: string[]}
 */
function validate_contact_number(string $value): array
{
    $v = trim($value);
    if ($v === '') {
        return ['valid' => false, 'errors' => ['Contact number is required.']];
    }
    $digits = preg_replace('/\D/', '', $v);
    if (strlen((string) $digits) !== 11 || !str_starts_with((string) $digits, '09')) {
        return ['valid' => false, 'errors' => ['Contact number must be 11 digits and start with 09.']];
    }
    return ['valid' => true, 'errors' => []];
}

/**
 * Validate the Name Extension field (handbook §4.5, §4.9): optional — if
 * typed, the value must be one of the Roman-numeral/initial forms. The value
 * is stored exactly as typed (no list additions).
 *
 * @param string $value
 * @return array{valid: bool, errors: string[]}
 */
function validate_name_extension(string $value): array
{
    $v = trim($value);
    if ($v === '') {
        return ['valid' => true, 'errors' => []];
    }
    if (!preg_match('/^(Jr\.?|Sr\.?|I{1,3}|IV|IX|X{1,3})$/i', $v)) {
        return ['valid' => false, 'errors' => ["\"{$v}\" is not a valid Name Extension. Use Roman numerals or initials (e.g. Jr., Sr., I, II, III)."]];
    }
    return ['valid' => true, 'errors' => []];
}

/**
 * Validate a postal/ZIP code (handbook §4.7): exactly 4 digits.
 *
 * @param string $value
 * @return array{valid: bool, errors: string[]}
 */
function validate_zip_code(string $value): array
{
    $v = trim($value);
    if ($v === '') {
        return ['valid' => false, 'errors' => ['ZIP code is required.']];
    }
    if (preg_match_all('/\D/u', $v, $m)) {
        $chars = implode(', ', array_map(static fn($x) => "\"{$x}\"", array_values(array_unique($m[0]))));
        return ['valid' => false, 'errors' => ["ZIP code must be exactly 4 digits. Remove {$chars}."]];
    }
    if (strlen($v) !== 4) {
        return ['valid' => false, 'errors' => ['ZIP code must be exactly 4 digits (it has ' . strlen($v) . ').']];
    }
    return ['valid' => true, 'errors' => []];
}

/**
 * Validate a handbook username (§4.9): letters and digits only, must start
 * with a letter, length 6–20.
 *
 * @param string $value
 * @return array{valid: bool, errors: string[]}
 */
function validate_username(string $value): array
{
    $v = trim($value);
    $errors = [];
    if ($v === '') {
        $errors[] = 'Username is required.';
    } else {
        if (!preg_match('/^[A-Za-z][A-Za-z0-9]*$/', $v)) {
            $errors[] = 'Username must contain letters and numbers only, starting with a letter.';
        }
        if (strlen($v) < 6 || strlen($v) > 20) {
            $errors[] = 'Username must be between 6 and 20 characters.';
        }
    }
    return ['valid' => empty($errors), 'errors' => $errors];
}

/**
 * Validate an admin username: 6–20 letters, digits or underscores (admin
 * usernames such as "jdelacruz_admin" may use underscores; the length is
 * the course value for every username).
 *
 * @return array{valid: bool, errors: string[]}
 */
function validate_admin_username(string $value): array
{
    $v = trim($value);
    if ($v === '') {
        return ['valid' => false, 'errors' => ['Username is required.']];
    }
    if (!preg_match('/^[A-Za-z0-9_]{6,20}$/', $v)) {
        return ['valid' => false, 'errors' => ['Username must be 6–20 characters: letters, numbers and underscores only.']];
    }
    return ['valid' => true, 'errors' => []];
}

/**
 * Validate an admin (staff) ID: 3–20 letters, digits or hyphens, so both
 * "ADM-1001" and "2021-0001" styles work.
 *
 * @return array{valid: bool, errors: string[]}
 */
function validate_admin_id(string $value): array
{
    $v = trim($value);
    if ($v === '') {
        return ['valid' => false, 'errors' => ['Admin ID is required.']];
    }
    if (!is_valid_id_number($v, 'faculty_staff')) {
        return ['valid' => false, 'errors' => ['Admin ID may contain letters, digits and hyphens only (3–20 characters).']];
    }
    return ['valid' => true, 'errors' => []];
}

/**
 * Check a username is not already registered (handbook: unique).
 *
 * @param PDO $pdo
 * @param string $username
 * @return bool True if available.
 */
function username_is_available(PDO $pdo, string $username): bool
{
    // An unverified registration older than PENDING_ACCOUNT_TTL_HOURS does
    // not hold the username (registration removes it when the name is reused).
    $stmt = $pdo->prepare("SELECT id_number FROM users WHERE username = ?
                             AND NOT (status = 'pending' AND created_at < (CURRENT_TIMESTAMP - INTERVAL ? HOUR))
                           LIMIT 1");
    $stmt->execute([$username, (int) PENDING_ACCOUNT_TTL_HOURS]);
    return $stmt->fetch() === false;
}

/**
 * Validate an IT 107 address field (handbook §4.7).
 *
 * Rules shared by: Purok/Street (letters, digits and spaces, 3–50),
 * Barangay / Municipality / Province / Country (letters and spaces,
 * Title Case, 2–50), ZIP code (exactly 4 digits, separate validator).
 *
 * @param string $value
 * @param string $label
 * @param bool   $allowDigits  Purok/Street allows digits; others do not.
 * @param bool   $titleCase    Reject lowercase/all-capital word forms.
 * @param int    $minLen
 * @param int    $maxLen
 * @return array{valid: bool, errors: string[]}
 */
function validate_address_field(string $value, string $label, bool $allowDigits = false, bool $titleCase = true, int $minLen = 2, int $maxLen = 50): array
{
    $v = trim($value);
    $errors = [];
    if ($v === '') {
        return ['valid' => false, 'errors' => ["{$label} is required."]];
    }
    // Each message names the field, what is wrong, and how to fix it.
    $bad = $allowDigits ? '/[^A-Za-z0-9 ]/u' : '/[^A-Za-z ]/u';
    if (preg_match_all($bad, $v, $m)) {
        $chars = implode(', ', array_map(static fn($x) => "\"{$x}\"", array_values(array_unique($m[0]))));
        $errors[] = ($allowDigits ? "{$label} may contain letters, digits and spaces only." : "{$label} must contain letters and spaces only.")
                  . " Remove {$chars}.";
    }
    if (strpos($v, '  ') !== false) {
        $errors[] = "{$label} must not contain double spaces. Use one space between words.";
    }
    if ($titleCase) {
        $fixes = [];
        foreach (explode(' ', $v) as $word) {
            if ($word !== '' && preg_match('/^[A-Za-z]+$/', $word) && !preg_match('/^[A-Z][a-z]*$/', $word)) {
                $fixes[] = "\"{$word}\" as \"" . ucfirst(strtolower($word)) . '"';
            }
        }
        if ($fixes) {
            $errors[] = "{$label} must be in Title Case (first letter capital, the rest small). Write " . implode(', ', $fixes) . '.';
        }
    }
    $len = mb_strlen($v);
    if ($len < $minLen || $len > $maxLen) {
        $errors[] = "{$label} must be between {$minLen} and {$maxLen} characters (it has {$len}).";
    }
    return ['valid' => empty($errors), 'errors' => array_values(array_unique($errors))];
}

/**
 * Validate a birthdate (handbook §4.6): Y-m-d format, not in the future,
 * and the user must be at least 18 years old.
 *
 * @param string $value
 * @return array{valid: bool, errors: string[]}
 */
function validate_birthdate(string $value): array
{
    $v = trim($value);
    if ($v === '') {
        return ['valid' => false, 'errors' => ['Birthdate is required.']];
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
        return ['valid' => false, 'errors' => ['Birthdate must be in YYYY-MM-DD format.']];
    }
    $today = new DateTime('today');
    $birth = new DateTime($v);
    if ($birth > $today) {
        return ['valid' => false, 'errors' => ['Birthdate cannot be in the future.']];
    }
    $age = $birth->diff($today)->y;
    if ($age < 18) {
        return ['valid' => false, 'errors' => ['You must be at least 18 years old to register.']];
    }
    return ['valid' => true, 'errors' => []];
}

/**
 * Calculate the client's age from a birthdate (server-side truth).
 *
 * @param string $birthdate Y-m-d
 * @return int|false Age in years, or false when the date is malformed.
 */
function calculate_age(string $birthdate): int|false
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $birthdate)) {
        return false;
    }
    $today = new DateTime('today');
    $birth = new DateTime($birthdate);
    if ($birth > $today) {
        return false; // future birthdate
    }
    return (int) $birth->diff($today)->y;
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
