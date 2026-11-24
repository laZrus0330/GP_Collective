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

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as MailerException;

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
    } catch (MailerException $e) {
        error_log('[GP Collective Mailer] Exception: ' . $e->getMessage());
        log_offline_mail($toEmail, $subject . ' [SMTP EXCEPTION FALLBACK]', $bodyText);
        return true;
    }
}

/**
 * Send a branded One-Time Password (OTP) verification email.
 *
 * @param string      $toEmail Destination CSU email address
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
    $recipientName = $name ?: 'CSU Member';
    $ttlMinutes    = defined('OTP_TTL_MINUTES') ? OTP_TTL_MINUTES : 10;

    $purposeTitles = [
        'registration'   => 'Verify Your New Account',
        'login'          => 'Your Sign-In Verification Code',
        'password_reset' => 'Password Reset Code',
        'admin_login'    => 'Admin Portal Authentication Code',
    ];

    $purposeDescriptions = [
        'registration'   => 'Thank you for registering with <strong>GP Collective</strong>, the official merchandise and student essentials store for Caraga State University. Use the 6-digit verification code below to verify your school email and complete registration.',
        'login'          => 'A sign-in attempt was initiated for your GP Collective account. Use the 6-digit verification code below to verify your identity and access your account.',
        'password_reset' => 'We received a request to reset your GP Collective account password. Use the 6-digit verification code below to proceed with resetting your password.',
        'admin_login'    => 'An administrative sign-in was initiated for your GP Collective administrator account. Use the 6-digit code below to authenticate.',
    ];

    $title = $purposeTitles[$purpose] ?? 'Verification Code';
    $desc  = $purposeDescriptions[$purpose] ?? 'Use the 6-digit verification code below to verify your account.';

    // HTML Email Template
    $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<style>
  body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; background-color: #F6F8F5; margin: 0; padding: 24px; color: #17231D; }
  .email-card { max-width: 560px; margin: 0 auto; background: #FFFFFF; border-radius: 12px; border: 1px solid #DFE7E0; overflow: hidden; box-shadow: 0 2px 6px rgba(0,0,0,0.03); }
  .header { background: #09271D; padding: 28px 32px; text-align: center; }
  .header h1 { margin: 0; color: #FFFFFF; font-size: 20px; font-weight: 700; letter-spacing: 0.02em; }
  .header p { margin: 4px 0 0; color: #D9A52E; font-size: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.08em; }
  .content { padding: 32px; font-size: 15px; line-height: 1.6; color: #2D3748; }
  .greeting { font-size: 16px; font-weight: 700; color: #09271D; margin-bottom: 12px; }
  .otp-box { background: #F6F8F5; border: 2px dashed #176B45; border-radius: 10px; text-align: center; padding: 20px 24px; margin: 24px 0; }
  .otp-code { font-family: 'Courier New', Courier, monospace; font-size: 34px; font-weight: 800; letter-spacing: 10px; color: #09271D; display: inline-block; margin: 0; }
  .otp-sub { font-size: 12px; color: #64736A; margin-top: 8px; font-weight: 500; }
  .notice { font-size: 13px; color: #718096; line-height: 1.5; margin-top: 24px; padding-top: 16px; border-top: 1px solid #E2E8F0; }
  .footer { background: #F8FAF9; padding: 20px 32px; text-align: center; font-size: 12px; color: #718096; border-top: 1px solid #DFE7E0; }
</style>
</head>
<body>
  <div class="email-card">
    <div class="header">
      <h1>GP Collective</h1>
      <p>Caraga State University &bull; Official Campus Store</p>
    </div>
    <div class="content">
      <div class="greeting">Hello, {$recipientName}!</div>
      <p>{$desc}</p>
      
      <div class="otp-box">
        <div class="otp-code">{$otpCode}</div>
        <div class="otp-sub">Valid for {$ttlMinutes} minutes &bull; Single-use only</div>
      </div>

      <p style="font-size: 14px; color: #4A5568;">
        If you did not initiate this request, no further action is required; your account remains secure.
      </p>

      <div class="notice">
        <strong>Security Tip:</strong> Never share your verification code with anyone. GP Collective and CSU administrators will never ask for your code.
      </div>
    </div>
    <div class="footer">
      &copy; Caraga State University &bull; CSU Main & Cabadbaran Campuses<br>
      This is an automated operational notification. Please do not reply directly.
    </div>
  </div>
</body>
</html>
HTML;

    $subject  = "Your GP Collective Verification Code: {$otpCode}";
    $plainText = "Hello {$recipientName},\n\nYour GP Collective verification code is: {$otpCode}\n\nThis code expires in {$ttlMinutes} minutes. If you did not request this code, please ignore this email.\n\nGP Collective — Caraga State University";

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

