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
 *   $department    (string)
 *   $role          (string)  — 'student' or 'faculty_staff'
 *   $field_errors  (array)   — handbook §4.5–4.7 field → string[] (rendered under each field)
 */

require_once __DIR__ . '/../core/security.php';
require_once __DIR__ . '/../core/flash.php';
require_once __DIR__ . '/../services/otp.php';
require_once __DIR__ . '/../services/mailer.php';
require_once __DIR__ . '/../services/lockout.php';
require_once __DIR__ . '/../services/validators.php';
require_once __DIR__ . '/../services/crypto.php';
require_once __DIR__ . '/../services/questions.php';
require_once __DIR__ . '/../services/courses.php';
require_once __DIR__ . '/../services/answers.php';
require_once __DIR__ . '/../core/db.php';

secure_session_start();
send_security_headers();
require_guest('index.php');

$error_message = '';
$full_name     = '';
$id_number     = '';
$email         = '';
$department    = '';
$role          = 'student'; // default

// ── Handbook fields (handbook §4.1–4.9) ────────────────────────────────────
$first_name     = '';
$middle_name    = '';
$family_name    = '';
$name_ext       = '';
$birthdate      = '';
$username       = '';
$contact_number = '';
$purok          = '';
$barangay       = '';
$municipality   = '';
$province       = '';
$country        = '';
$zip_code       = '';
$year_level     = '';
$campus_choice  = '';
$field_errors   = []; // handbook §4.10: field-keyed errors rendered under their own inputs

/**
 * A key for one filled-in registration form: the same answers give the same
 * key within this session. The CAPTCHA, CSRF token and honeypot change from
 * post to post, so they are left out. Keyed with the session's CSRF token,
 * so the password inside cannot be recovered from the key.
 */
function registration_submission_key(array $post): string
{
    unset($post['csrf_token'], $post['captcha'], $post['website']);
    ksort($post);
    return hash_hmac('sha256', (string) json_encode($post), csrf_token());
}

/**
 * The same form posted again after it already created the account: a
 * second click or Enter while the code email was still sending, or Back
 * from the code page and Create Account once more. The account is this
 * browser's own and still waits for its code, so go to the code page for it
 * instead of rejecting the copy as "already registered". Returns when the
 * form is not that one, or that account is no longer waiting.
 */
function resume_own_registration(PDO $pdo, string $submissionKey): void
{
    $own = $_SESSION['own_registration'] ?? null;
    if (!is_array($own) || empty($own['id']) || empty($own['key'])
        || !hash_equals((string) $own['key'], $submissionKey)) {
        return;
    }

    $stmt = $pdo->prepare(
        "SELECT id_number, email, " . user_name_sql() . " AS full_name
         FROM users WHERE id_number = ? AND status = 'pending' LIMIT 1"
    );
    $stmt->execute([(string) $own['id']]);
    $user = $stmt->fetch();
    if (!$user) {
        unset($_SESSION['own_registration']); // verified, replaced or cleared since
        return;
    }

    $_SESSION['pending_otp'] = [
        'email'     => $user['email'],
        'purpose'   => 'registration',
        'user_id'   => $user['id_number'],
        'full_name' => $user['full_name'],
    ];
    log_event($pdo, 'registration_resubmitted', 'user', $user['id_number'], $user['email']);
    flash_set('info', 'Your account is already created. Enter the code we sent to ' . mask_email($user['email']) . '.');
    header('Location: verify_otp.php');
    exit();
}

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
    $email_lower      = strtolower($email);
    $password         =      $_POST['password']         ?? '';
    $confirm_password =      $_POST['confirm_password'] ?? '';
    $departmentInput  = $_POST['department'] ?? '';
    $department       = is_string($departmentInput) ? trim($departmentInput) : '';
    $privacy_consent  = !empty($_POST['privacy_consent']);

    // ── Reads: handbook §4.1–4.9 fields ─────────────────────────────────────
    $first_name     = trim($_POST['first_name']     ?? '');
    $middle_name    = trim($_POST['middle_name']    ?? '');
    $family_name    = trim($_POST['family_name']    ?? '');
    $name_ext       = trim($_POST['name_ext']       ?? '');
    $birthdate      = trim($_POST['birthdate']      ?? '');
    $username       = trim($_POST['username']       ?? '');
    $contact_number = trim($_POST['contact_number'] ?? '');
    $purok          = trim($_POST['purok']          ?? '');
    $barangay       = trim($_POST['barangay']       ?? '');
    $municipality   = trim($_POST['municipality']   ?? '');
    $province       = trim($_POST['province']       ?? '');
    $country        = trim($_POST['country']        ?? '');
    $zip_code       = trim($_POST['zip_code']       ?? '');
    $year_level     = trim($_POST['year_level']     ?? '');
    $campus_choice  = trim($_POST['campus']         ?? '');

    // Handpicked security questions + answers (handbook §5, "the user picks 3
    // different questions from the bank")
    $security_questions = [];
    $security_answers   = [];
    foreach (['a', 'b', 'c'] as $slot) {
        $qIdx = (int) ($_POST["security_question_{$slot}"] ?? 0);
        $security_questions[$slot] = $qIdx;
        $security_answers[$slot]   = trim((string)($_POST["security_answer_{$slot}"] ?? ''));
    }

    // Sanitise role to allowed values
    if (!in_array($role, ['student', 'faculty_staff'], true)) {
        $role = 'student';
    }

    $department_value = $department !== '' ? $department : null;

    // ── 3. The same form again, after it already created the account: go on
    //    to that account's code page. Checked before the CAPTCHA, which the
    //    first post used up. ─────────────────────────────────────────────────
    $submission_key = registration_submission_key($_POST);
    if (empty($error_message)) {
        resume_own_registration($pdo, $submission_key);
    }

    if (empty($error_message)) {
        // ── STEP 0: Handbook validations (handbook §4.5–4.7) ───────────────
        $name_checks = [
            'first_name'  => ['First Name',     $first_name,  true],
            'middle_name' => ['Middle Name',    $middle_name, false],
            'family_name' => ['Family Name',    $family_name, true],
        ];
        foreach ($name_checks as $field => $spec) {
            $r = validate_name_part((string) $spec[1], $spec[0], (bool) $spec[2]);
            foreach ($r['errors'] as $e) { $field_errors[$field][] = $e; }
        }
        $r = validate_name_extension($name_ext);
        foreach ($r['errors'] as $e) { $field_errors['name_ext'][] = $e; }

        $r = validate_username($username);
        foreach ($r['errors'] as $e) { $field_errors['username'][] = $e; }

        $r = validate_birthdate($birthdate);
        foreach ($r['errors'] as $e) { $field_errors['birthdate'][] = $e; }

        if ($role === 'student' && !in_array($year_level, ['1', '2', '3', '4'], true)) {
            $field_errors['year_level'][] = 'Please select your year level.';
        }

        foreach ([
            'purok'       => ['Purok / Street',          $purok,       true],
            'barangay'    => ['Barangay',                $barangay,    true],
            'municipality'=> ['Municipality / City',     $municipality,true],
            'province'    => ['Province',                $province,    true],
            'country'     => ['Country',                 $country,     true],
        ] as $field => $spec) {
            // Purok/Street and Barangay may contain house/lot numbers; none of
            // the address fields require Title Case (that rule is for names).
            $r = validate_address_field(
                (string) $spec[1],
                $spec[0],
                in_array($field, ['purok', 'barangay'], true),
                false
            );
            foreach ($r['errors'] as $e) { $field_errors[$field][] = $e; }
        }

        $r = validate_contact_number($contact_number);
        foreach ($r['errors'] as $e) { $field_errors['contact_number'][] = $e; }

        $r = validate_zip_code($zip_code);
        foreach ($r['errors'] as $e) { $field_errors['zip_code'][] = $e; }

        // ── STEP 0q: Handbook security questions (§5) ──────────────────────
        $qIdxs = array_map('intval', $security_questions);
        if (count($qIdxs) !== 3 || in_array(0, $qIdxs, true) || count(array_unique($qIdxs)) !== 3
            || array_filter($qIdxs, fn($i) => !validate_question_index($i))) {
            $field_errors['security_questions'] = ['Please choose three different security questions from the bank.'];
        }
        foreach (['a', 'b', 'c'] as $slot) {
            $r = validate_security_answer($security_answers[$slot]);
            foreach ($r['errors'] as $e) {
                $field_errors["security_answer_{$slot}"][] = $e;
            }
        }

        // Display name for the email and session; users stores only the parts.
        // (Age is not stored either: validate_birthdate() already enforces 18+.)
        $full_name = format_user_name($first_name, $middle_name, $family_name, $name_ext);

        // ── STEP 1: Account fields. Every problem goes under its own field
        //    (handbook §3.3), so one submit shows them all. ─────────────────
        if ($id_number === '') {
            $field_errors['id_number'][] = 'Student ID is required.';
        } elseif (!is_valid_id_number($id_number, $role)) {
            $field_errors['id_number'][] = ($role === 'student')
                ? 'Student ID must follow the format 0000-0000 or 000-00000.'
                : 'Employee ID may contain letters, digits and hyphens only (3–20 characters).';
        }
        if ($email === '') {
            $field_errors['email'][] = 'Email is required.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $field_errors['email'][] = 'Please enter a valid email address.';
        }
        // Any email domain is accepted. A CSU address decides the campus; any
        // other address needs the Campus dropdown.
        $campus = csu_campus_from_email($email);
        if ($campus === null) {
            if (!in_array($campus_choice, ['Main', 'Cabadbaran'], true)) {
                $field_errors['campus'][] = 'Please select your campus.';
            } else {
                $campus = $campus_choice;
            }
        }
        $campusDepartments = get_campus_departments()[$campus] ?? [];
        if (!is_string($departmentInput) || ($department !== '' && !in_array($department, $campusDepartments, true))) {
            $field_errors['department'][] = 'Please choose a department from the list for your campus.';
        }
        if ($password === '') {
            $field_errors['password'][] = 'Password is required.';
        } else {
            foreach (validate_password_strength($password)['errors'] as $e) {
                $field_errors['password'][] = $e;
            }
        }
        if ($confirm_password === '') {
            $field_errors['confirm_password'][] = 'Please re-enter your password.';
        } elseif ($password !== $confirm_password) {
            $field_errors['confirm_password'][] = 'Passwords do not match.';
        }

        // ── STEP 2: Data Privacy Act consent ─────────────────────────────────
        if (!$privacy_consent) {
            $field_errors['privacy_consent'][] = 'You must agree to the Privacy Notice to register.';
        }

        // ── STEP 3: CAPTCHA, checked once everything else is right (the page
        //    always shows a new image, so it has to be retyped anyway) ───────
        if (empty($field_errors) && !verify_captcha(trim($_POST['captcha'] ?? ''))) {
            $field_errors['captcha'][] = 'The characters did not match. Please type the new ones shown.';
        }

        if (empty($field_errors)) {
            try {
                // ── STEP 7: Unverified accounts that give way ────────────────
                //    - older than a day: someone who registered but never
                //      entered the code (or used another person's ID or
                //      email) must not block the real owner forever;
                //    - this browser's own unverified registration: going
                //      Back to fix a typo and submitting again redoes it
                //      instead of being refused as "already registered".
                //    Only reached when the new registration is otherwise
                //    valid (CAPTCHA included).
                $ownPendingId = (string) ($_SESSION['own_registration']['id'] ?? '');
                $staleStmt = $pdo->prepare(
                    "SELECT id_number FROM users
                     WHERE status = 'pending'
                       AND (created_at < (CURRENT_TIMESTAMP - INTERVAL ? HOUR) OR id_number = ?)
                       AND (id_number = ? OR email = ? OR username = ?)"
                );
                $staleStmt->execute([(int) PENDING_ACCOUNT_TTL_HOURS, $ownPendingId, $id_number, $email_lower, $username]);
                foreach ($staleStmt->fetchAll(PDO::FETCH_COLUMN) as $staleId) {
                    $del = $pdo->prepare("DELETE FROM users WHERE id_number = ? AND status = 'pending'");
                    $del->execute([$staleId]);
                    if ($del->rowCount() === 0) {
                        continue;
                    }
                    if ($ownPendingId !== '' && (string) $staleId === $ownPendingId) {
                        log_event($pdo, 'own_pending_registration_replaced', 'user', $staleId, null, [
                            'replaced_by' => $id_number,
                        ]);
                        unset($_SESSION['own_registration']);
                        if (($_SESSION['pending_otp']['user_id'] ?? null) === $staleId) {
                            unset($_SESSION['pending_otp']);
                        }
                    } else {
                        log_event($pdo, 'stale_pending_account_removed', 'user', $staleId, null, [
                            'replaced_by' => $id_number,
                            'older_than_hours' => (int) PENDING_ACCOUNT_TTL_HOURS,
                        ]);
                    }
                }

                // ── STEP 7a: ID uniqueness in users table ────────────────────
                //    An account still waiting for its code says so, with the
                //    way on: signing in to it sends a new code.
                $idSql = "SELECT status FROM users WHERE id_number = ? LIMIT 1";
                $stmt = $pdo->prepare($idSql);
                $stmt->execute([$id_number]);
                if ($taken = $stmt->fetch()) {
                    $label = ($role === 'student') ? 'Student ID' : 'Employee ID';
                    $field_errors['id_number'][] = ($taken['status'] === 'pending')
                        ? "This {$label} has an account that is waiting for email verification. If it is yours, sign in to get a new code."
                        : "This {$label} is already registered.";
                }

                // ── STEP 7b: Email uniqueness ────────────────────────────────
                if (empty($field_errors)) {
                    $emailSql = "SELECT status FROM users WHERE email = ? LIMIT 1";
                    $stmt = $pdo->prepare($emailSql);
                    $stmt->execute([$email_lower]);
                    if ($taken = $stmt->fetch()) {
                        $field_errors['email'][] = ($taken['status'] === 'pending')
                            ? 'This email address has an account that is waiting for verification. If it is yours, sign in to get a new code.'
                            : 'This email address is already registered.';
                    }
                }

                // ── STEP 7c: Username uniqueness (handbook §4.9) ─────────────
                if (empty($field_errors) && $username !== '' && !username_is_available($pdo, $username)) {
                    $field_errors['username'][] = 'This username is already taken.';
                }

                // ── STEP 8: Insert new user with DPA consent metadata ─────────
                if (empty($field_errors)) {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $now  = date('Y-m-d H:i:s');
                    $ip   = client_ip();
                    $ver  = PRIVACY_POLICY_VERSION;

                    // Encrypt contact number at rest (handbook protection 13,
                    // AES-256-GCM via crypto.php). Never displayed back.
                    $phoneNorm = normalize_phone($contact_number);
                    $phoneBlob = ['ciphertext' => null, 'iv' => null, 'tag' => null];
                    $phoneBindex = '';
                    if ($phoneNorm !== false) {
                        try {
                            $phoneBlob = encrypt_sensitive_data($phoneNorm);
                            $phoneBindex = phone_blind_index($phoneNorm);
                        } catch (RuntimeException $e) {
                            error_log('[GP Collective] encrypt contact number failed: ' . $e->getMessage());
                        }
                    }

                    $insertSql = "INSERT INTO users
                                    (id_number, email, password, campus, role, department, status, privacy_consent_at, privacy_consent_ip, privacy_consent_version,
                                     first_name, middle_name, family_name, name_ext, birthdate, purok, barangay, municipality, province, country, zip_code, year_level, username, phone_encrypted, phone_iv, phone_tag, phone_bindex)
                                 VALUES
                                    (?, ?, ?, ?, ?, ?, 'pending', ?, ?, ?,
                                     ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

                    $pdo->beginTransaction();
                    $stmt = $pdo->prepare($insertSql);
                    $stmt->execute([
                        $id_number,
                        $email_lower,
                        $hash,
                        $campus,
                        $role,
                        $department_value,
                        $now,
                        $ip,
                        $ver,
                        // Handbook fields (§4.5–4.9)
                        $first_name,
                        $middle_name,
                        $family_name,
                        $name_ext,
                        $birthdate,
                        $purok,
                        $barangay,
                        $municipality,
                        $province,
                        $country,
                        $zip_code,
                        $role === 'student' ? $year_level : null,   // ENUM('1'..'4'); faculty/staff have none
                        $username,
                        $phoneBlob['ciphertext'],
                        $phoneBlob['iv'],
                        $phoneBlob['tag'],
                        $phoneBindex
                    ]);

                    $newUserId = $id_number;
                    $pdo->commit();

                    // Store handbook security answers (§5), keyed by question index
                    $answersByIndex = [];
                    foreach ($security_questions as $slot => $qIdx) {
                        if (validate_question_index($qIdx) && !empty($security_answers[$slot])) {
                            $answersByIndex[$qIdx] = $security_answers[$slot];
                        }
                    }
                    if (count($answersByIndex) === 3) {
                        set_security_answers($pdo, $newUserId, $answersByIndex);
                    }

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
                        if ($otpCode === '') {
                            flash_set('warning', otp_limit_message());
                        } else {
                            send_otp_email($email_lower, $otpCode, 'registration', $full_name);
                            log_event($pdo, 'otp_issued', 'user', $newUserId, $email_lower, ['purpose' => 'registration']);
                        }
                    } catch (\Throwable $e) {
                        error_log('[GP Collective] Failed to generate/dispatch OTP: ' . $e->getMessage());
                    }

                    // Stage pending verification state in session
                    $_SESSION['pending_otp'] = [
                        'email'     => $email_lower,
                        'purpose'   => 'registration',
                        'user_id'   => $newUserId,
                        'full_name' => $full_name,
                    ];
                    // Remember which unverified account this browser made,
                    // and from which answers: the same form again resumes
                    // it, a changed one replaces it (STEP 3 and STEP 7).
                    $_SESSION['own_registration'] = [
                        'id'  => $newUserId,
                        'key' => $submission_key,
                    ];

                    header("Location: verify_otp.php");
                    exit();
                }
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('[GP Collective] Register error: ' . $e->getMessage());
                $error_message = "We couldn't create your account. Please try again.";
            }
        }

        if (!empty($field_errors)) {
            $error_message = fix_fields_message(count($field_errors));
        }
    }
}
