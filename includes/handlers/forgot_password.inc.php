<?php
declare(strict_types=1);

/**
 * includes/handlers/forgot_password.inc.php — Forgot-password flow: identifier + CAPTCHA, security questions, OTP
 * ─────────────────────────────────────────────────────────────────────────────
 * Request logic for forgot_password.php (moved verbatim from the page; see docs/STRUCTURE.md §2).
 * Variables it sets are consumed by the page template.
 */

/**
 * forgot_password.php — Forgot Password, §10 (IT 107 Handbook)
 * ─────────────────────────────────────────────────────────────────────────────
 * Flow (handbook order):
 *   Step 1 — identify: email, Student ID, or username + CAPTCHA
 *   Step 2 — ask questions: the account's own three security questions
 *            (answers stored hashed at registration); wrong answers count
 *            toward the account lockout (one attempt per submission)
 *   Step 3 — OTP: existing flow (verify_otp.php; cannot be skipped by URL).
 *
 * Accounts without questions on file (admins and legacy users) use the email
 * code only, with the same messaging.
 *
 * Enumeration rule (handbook §10): unknown identifiers get a stable decoy set
 * of questions, so the page never reveals whether an account exists.
 */
declare(strict_types=1);

require_once __DIR__ . '/../core/security.php';
require_once __DIR__ . '/../core/flash.php';
require_once __DIR__ . '/../services/otp.php';
require_once __DIR__ . '/../services/mailer.php';
require_once __DIR__ . '/../services/lockout.php';
require_once __DIR__ . '/../services/questions.php';
require_once __DIR__ . '/../services/answers.php';
require_once __DIR__ . '/../core/db.php';

secure_session_start();
send_security_headers();
send_no_cache_headers();
require_guest('index.php');

/**
 * Send the reset code and move to the OTP page. On failure, sets $error and
 * leaves the caller on the current page.
 */
function begin_reset_otp(PDO $pdo, array $stage, string &$error): void
{
    $uid         = (string) ($stage['user_id'] ?? '') ?: null;
    $adminId     = (int) ($stage['admin_id'] ?? 0) ?: null;
    $targetEmail = (string) ($stage['targetEmail'] ?? '');
    $targetName  = (string) ($stage['targetName'] ?? 'CSU Member');
    $actorType   = (($stage['actor_type'] ?? 'user') === 'admin') ? 'admin' : 'user';

    $otpCode = generate_otp($pdo, $targetEmail, 'password_reset', $uid, $adminId);
    if ($otpCode === '') {
        $error = 'Too many reset codes requested recently. Please try again in a few minutes.';
        return;
    }

    send_otp_email($targetEmail, $otpCode, 'password_reset', $targetName);
    log_event($pdo, 'password_reset_requested', $actorType, $uid ?: $adminId, $targetEmail);

    $_SESSION['pending_otp'] = [
        'actor_type' => $actorType,
        'user_id'    => $uid,
        'admin_id'   => $adminId,
        'email'      => $targetEmail,
        'full_name'  => $targetName,
        'purpose'    => 'password_reset',
    ];
    unset($_SESSION['reset_stage']);

    flash_set('info', 'Enter the code to reset your password.');
    header('Location: verify_otp.php');
    exit();
}

/**
 * Stable fake question set for identifiers that do not exist, so repeated
 * attempts show the same questions (anti-enumeration).
 *
 * @return array{a: int, b: int, c: int}|array{}
 */
function decoy_reset_questions(string $identifier): array
{
    $keys  = array_keys(get_question_bank()); // question indices are 1-8
    $count = count($keys);
    if ($count === 0) {
        return [];
    }

    $picked = [];
    foreach (str_split(hash('sha256', strtolower(trim($identifier)), true)) as $byte) {
        $idx = $keys[ord($byte) % $count];
        if (!in_array($idx, $picked, true)) {
            $picked[] = $idx;
        }
        if (count($picked) === 3) {
            break;
        }
    }
    for ($i = 0; count($picked) < 3 && $i < $count; $i++) {
        if (!in_array($keys[$i], $picked, true)) {
            $picked[] = $keys[$i];
        }
    }

    return ['a' => $picked[0], 'b' => $picked[1], 'c' => $picked[2]];
}

$error_message   = '';
$success_message = '';
$identifier_val  = '';
$field_errors    = []; // field => messages, printed under each input
$bank            = get_question_bank();
$stageLock       = null;

$resetStage     = is_array($_SESSION['reset_stage'] ?? null) ? $_SESSION['reset_stage'] : null;
$requestedStage = (string) ($_GET['stage'] ?? '');
$isPost         = (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST');

// Start over: drop the staged request and return to the identify form.
if (isset($_GET['restart']) && $_GET['restart'] === '1') {
    unset($_SESSION['reset_stage']);
    header('Location: forgot_password.php');
    exit();
}

// A staged reset always shows the questions step on a GET.
if (!$isPost && $resetStage !== null && $requestedStage !== 'questions') {
    header('Location: forgot_password.php?stage=questions');
    exit();
}

$question_stage = ($requestedStage === 'questions');
if ($question_stage && $resetStage === null) {
    flash_set('danger', 'Your reset session expired. Please start again.');
    header('Location: forgot_password.php');
    exit();
}

if ($question_stage && $resetStage !== null && !empty($resetStage['targetEmail'])) {
    $canonicalTarget = canonical_account_identifier($pdo, 'user', (string) $resetStage['targetEmail']);
    $stageLock = get_lockout_status($pdo, 'user', $canonicalTarget);
}

if ($isPost) {
    if (!empty($_POST['website'])) {
        exit();
    }

    $step = (string) ($_POST['step'] ?? 'identify');

    if (!csrf_verify()) {
        $error_message  = 'Security token expired. Please try submitting again.';
        $question_stage = ($step === 'questions' && $resetStage !== null);
    } elseif ($step === 'questions') {
        // ── Step 2: Answer the three security questions (§5) ────────────────
        if ($resetStage === null) {
            flash_set('danger', 'Your reset session expired. Please start again.');
            header('Location: forgot_password.php');
            exit();
        }

        $question_stage = true;
        $canonicalTarget = canonical_account_identifier($pdo, 'user', (string) ($resetStage['targetEmail'] ?? ''));
        $lock = get_lockout_status($pdo, 'user', $canonicalTarget);

        if (!empty($lock['locked'])) {
            $error_message = 'Too many incorrect answers. Please try again in ' . (int) $lock['retry_after'] . ' second(s).';
            $stageLock = $lock;
        } else {
            $answersOk   = true;
            $wrong       = 0;
            $formatError = false;
            $uid         = (string) ($resetStage['user_id'] ?? '');

            foreach (['a', 'b', 'c'] as $slot) {
                $qIdx  = (int) ($resetStage['questions'][$slot] ?? 0);
                $typed = trim((string) ($_POST["answer_{$slot}"] ?? ''));
                $r     = validate_security_answer($typed);

                if (!empty($r['errors'])) {
                    $answersOk   = false;
                    $formatError = true;
                    $field_errors["answer_{$slot}"] = $r['errors'];
                    continue;
                }
                if (!empty($resetStage['decoy']) || $uid === '') {
                    $answersOk = false;
                    $wrong++;
                    continue;
                }
                if (!verify_security_answer($pdo, $uid, $qIdx, $typed)) {
                    $answersOk = false;
                    $wrong++;
                }
            }

            // One failed attempt per submission, not one per wrong answer.
            $targetEmail = (string) ($resetStage['targetEmail'] ?? '');
            if ($wrong > 0 && $canonicalTarget !== '') {
                record_login_attempt($pdo, 'user', $canonicalTarget, $uid ?: null, false);
            }

            if ($answersOk) {
                begin_reset_otp($pdo, $resetStage, $error_message);
            } else {
                // Format problems show under their answers; whether an answer
                // was wrong stays vague on purpose (never say which one).
                $error_message = ($formatError && $wrong === 0)
                    ? fix_fields_message(count($field_errors))
                    : 'One or more answers were incorrect. Please try again.';

                $stageLock = get_lockout_status($pdo, 'user', $canonicalTarget);
                if (!empty($stageLock['locked'])) {
                    $error_message .= ' Please wait ' . (int) $stageLock['retry_after'] . ' second(s).';
                }
            }
        }
    } else {
        // ── Step 1: Identify account (email, Student ID, or username) ───────
        $captchaInput = trim((string) ($_POST['captcha'] ?? ''));

        $identifier_val = trim((string) ($_POST['identifier'] ?? ''));
        if ($identifier_val === '') {
            $field_errors['identifier'][] = 'Please enter your email, Student ID, or username.';
        }
        if (!verify_captcha($captchaInput)) {
            $field_errors['captcha'][] = 'The characters did not match. Please type the new ones shown.';
        }

        if (!empty($field_errors)) {
            $error_message = fix_fields_message(count($field_errors));
        } else {
            $identLower = strtolower($identifier_val);

            try {
                $stmt = $pdo->prepare(
                    'SELECT id_number, ' . user_name_sql() . ' AS full_name, email, status, username
                     FROM users
                     WHERE email = ? OR id_number = ? OR username = ?
                     LIMIT 1'
                );
                $stmt->execute([$identLower, $identifier_val, $identifier_val]);
                $user = $stmt->fetch();

                if ($user) {
                    $stage = [
                        'actor_type' => 'user',
                        'user_id'    => (string) $user['id_number'],
                        'admin_id'   => null,
                        'targetEmail'=> strtolower((string) $user['email']),
                        'targetName' => (string) $user['full_name'],
                        'questions'  => fetch_security_questions($pdo, (string) $user['id_number']),
                    ];

                    // Admins and legacy accounts have no questions on file:
                    // email-code verification is the available second factor.
                    if (count($stage['questions']) < 3) {
                        begin_reset_otp($pdo, $stage, $error_message);
                    } else {
                        $_SESSION['reset_stage'] = $stage;
                        header('Location: forgot_password.php?stage=questions');
                        exit();
                    }
                } else {
                    $stmt = $pdo->prepare(
                        'SELECT id, full_name, email, is_active
                         FROM admins
                         WHERE email = ? OR username = ?
                         LIMIT 1'
                    );
                    $stmt->execute([$identLower, $identifier_val]);
                    $admin = $stmt->fetch();

                    if ($admin) {
                        begin_reset_otp($pdo, [
                            'actor_type' => 'admin',
                            'user_id'    => null,
                            'admin_id'   => (int) $admin['id'],
                            'targetEmail'=> strtolower((string) $admin['email']),
                            'targetName' => (string) $admin['full_name'],
                            'questions'  => [],
                        ], $error_message);
                    } else {
                        // Same page and same (stable) questions for unknown IDs.
                        $_SESSION['reset_stage'] = [
                            'actor_type' => 'user',
                            'user_id'    => null,
                            'admin_id'   => null,
                            'targetEmail'=> '',
                            'targetName' => 'CSU Member',
                            'questions'  => decoy_reset_questions($identifier_val),
                            'decoy'      => true,
                        ];
                        header('Location: forgot_password.php?stage=questions');
                        exit();
                    }
                }
            } catch (PDOException $e) {
                error_log('[GP Collective] forgot_password error: ' . $e->getMessage());
                usleep(random_int(120000, 250000)); // timing-attack mitigation
                $error_message = "Something went wrong on our side. Please try again in a moment.";
            }
        }
    }
}

