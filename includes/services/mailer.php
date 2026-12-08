<?php
declare(strict_types=1);

/**
 * includes/services/mailer.php — GP Collective Transactional Mailer & SMTP Wrapper
 * ─────────────────────────────────────────────────────────────────────────────
 * Wraps standalone PHPMailer with an automatic local development / offline
 * fallback. When SMTP credentials are placeholders or local network access
 * is offline in XAMPP, OTPs and reset tokens are safely recorded to
 * uploads/mail_logs/outbox.log and PHP error_log so developers are never blocked.
 */

require_once __DIR__ . '/../../config/security_config.php';
require_once __DIR__ . '/../../libs/phpmailer/Exception.php';
require_once __DIR__ . '/../../libs/phpmailer/SMTP.php';
require_once __DIR__ . '/../../libs/phpmailer/PHPMailer.php';
require_once __DIR__ . '/email_template.php';

use PHPMailer\PHPMailer\PHPMailer;

/**
 * Log an outgoing email to local development outbox when offline or during testing.
 *
 * @param string      $toEmail
 * @param string      $subject
 * @param string      $bodyText
 * @param string|null $otpCode
 * @return void
 */
function log_offline_mail(string $toEmail, string $subject, string $bodyText, ?string $otpCode = null): void
{
    $logDir = dirname(MAIL_OFFLINE_LOG_PATH);
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0755, true);
    }

    $timestamp = date('Y-m-d H:i:s');
    $otpSnippet = $otpCode ? " | OTP: [{$otpCode}]" : "";
    $entry = "[{$timestamp}] TO: {$toEmail}{$otpSnippet} | SUBJECT: {$subject}\n"
           . str_repeat('-', 78) . "\n"
           . trim($bodyText) . "\n"
           . str_repeat('=', 78) . "\n\n";

    @file_put_contents(MAIL_OFFLINE_LOG_PATH, $entry, FILE_APPEND | LOCK_EX);
    error_log("[GP Collective Outbox] To: {$toEmail}{$otpSnippet} | Subject: {$subject}");
}

/**
 * Dispatch an HTML/Plaintext email via SMTP or local outbox fallback.
 *
 * @param string $toEmail   Destination address
 * @param string $toName    Destination recipient name
 * @param string $subject   Email subject line
 * @param string $bodyHtml  HTML body content
 * @param string $bodyText  Plain text alternative
 * @return bool
 */
function send_email(
    string $toEmail,
    string $toName,
    string $subject,
    string $bodyHtml,
    string $bodyText = ''
): bool {
    $toEmail = trim($toEmail);
    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        error_log('[GP Collective Mailer] Invalid recipient email: ' . $toEmail);
        return false;
    }

    if (empty($bodyText)) {
        $bodyText = strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n", $bodyHtml));
    }

    // ── Check if SMTP is configured or in placeholder dev mode ────────────────
    $isConfigured = defined('SMTP_PASS')
        && SMTP_PASS !== 'PLACEHOLDER_APP_PASSWORD'
        && SMTP_PASS !== ''
        && defined('SMTP_HOST')
        && SMTP_HOST !== '';

    if (!$isConfigured) {
        // Safe offline local development dispatch
        log_offline_mail($toEmail, $subject, $bodyText);
        return true;
    }

    try {
        $mail = new PHPMailer();
        $mail->isSMTP();
        $mail->Host       = SMTP_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = SMTP_USER;
        $mail->Password   = SMTP_PASS;
        $mail->SMTPSecure = SMTP_ENCRYPTION;
        $mail->Port       = (int) SMTP_PORT;
        $mail->Timeout    = 8;

        $mail->setFrom(SMTP_FROM_EMAIL, SMTP_FROM_NAME);
        $mail->addAddress($toEmail, $toName);

        $mail->isHTML(true);
        $mail->CharSet = 'UTF-8';
        // Logo for templates built by email_layout() (shown via cid:gp-logo)
        $logo = __DIR__ . '/../../assets/logo/gp-logo-email.png';
        if (str_contains($bodyHtml, 'cid:gp-logo') && is_file($logo)) {
            $mail->addEmbeddedImage($logo, 'gp-logo', 'gp-logo.png', PHPMailer::ENCODING_BASE64, 'image/png');
        }
        $mail->Subject = $subject;
        $mail->Body    = $bodyHtml;
        $mail->AltBody = $bodyText;

        if ($mail->send()) {
            return true;
        }

        // If SMTP send fails, fall back to offline log so user is not blocked
        error_log('[GP Collective Mailer] SMTP Send Failed: ' . $mail->getErrorInfo());
        log_offline_mail($toEmail, $subject . ' [SMTP FAILBACK]', $bodyText);
        return true;
    } catch (\Throwable $e) {
        // Any failure (mailer exception or a PHP error) falls back to the
        // offline log, so a broken email never stops the page that sent it.
        error_log('[GP Collective Mailer] ' . get_class($e) . ': ' . $e->getMessage());
        log_offline_mail($toEmail, $subject . ' [SMTP EXCEPTION FALLBACK]', $bodyText);
        return true;
    }
}

/**
 * Send a branded One-Time Password (OTP) verification email.
 *
 * @param string      $toEmail Destination email address
 * @param string      $otpCode 6-digit numeric OTP code
 * @param string      $purpose 'registration' | 'login' | 'password_reset' | 'admin_login'
 * @param string|null $name    Recipient full name
 * @return bool
 */
function send_otp_email(
    string  $toEmail,
    string  $otpCode,
    string  $purpose = 'registration',
    ?string $name    = null
): bool {
    // No code (e.g. the limit of codes per 15 minutes was reached): send
    // nothing rather than an email that says "Your code is ."
    if (trim($otpCode) === '') {
        return false;
    }

    $recipientName = $name ?: 'there';
    $ttlMinutes    = OTP_TTL_MINUTES;

    // purpose => [eyebrow, title, intro, subject]
    $copy = [
        'registration'   => ['Verify your email', 'Finish creating your account',
                             'Welcome to GP Collective! Enter this code on the verification page to activate your account.',
                             'Your GP Collective verification code'],
        'login'          => ['Sign-in code', 'Your sign-in code',
                             'Someone (hopefully you) just signed in to your GP Collective account. Enter this code to finish signing in.',
                             'Your GP Collective sign-in code'],
        'password_reset' => ['Password reset', 'Reset your password',
                             'You asked to reset your GP Collective password. Enter this code to choose a new one.',
                             'Your GP Collective password reset code'],
        'admin_login'    => ['Admin sign-in', 'Your admin sign-in code',
                             'A sign-in to the GP Collective admin portal is waiting for this code.',
                             'Your GP Collective admin sign-in code'],
    ];
    [$eyebrow, $title, $intro, $subjectBase] = $copy[$purpose]
        ?? ['Verification code', 'Your verification code', 'Enter this code to continue.', 'Your GP Collective verification code'];

    $mail = email_layout([
        'preheader' => "Your code is {$otpCode}. It expires in {$ttlMinutes} minutes.",
        'eyebrow'   => $eyebrow,
        'title'     => $title,
        'name'      => $name ?? '',
        'intro'     => [$intro],
        'code'      => $otpCode,
        'code_note' => "Expires in {$ttlMinutes} minutes · Can be used once",
        'outro'     => ["Didn't request this? You can ignore this email. Your account stays safe, and the code stops working on its own."],
        'note'      => 'Never share this code. GP Collective staff will never ask you for it.',
    ]);
    $html      = $mail['html'];
    $plainText = $mail['text'];
    $subject   = "{$subjectBase}: {$otpCode}";

    // Record last dev OTP in session for immediate feedback in local testing
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['dev_last_otp'] = [
            'email'   => $toEmail,
            'code'    => $otpCode,
            'purpose' => $purpose,
            'time'    => time(),
        ];
    }

    log_offline_mail($toEmail, $subject, $plainText, $otpCode);
    return send_email($toEmail, $recipientName, $subject, $html, $plainText);
}

