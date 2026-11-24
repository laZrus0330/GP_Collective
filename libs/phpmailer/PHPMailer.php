<?php
declare(strict_types=1);

namespace PHPMailer\PHPMailer;

/**
 * PHPMailer — Modern standalone mail creation and transport class.
 */
class PHPMailer
{
    const CHARSET_UTF8 = 'utf-8';
    const ENCODING_BASE64 = 'base64';

    public $CharSet = self::CHARSET_UTF8;
    public $ContentType = 'text/html';
    public $Encoding = '8bit';
    public $From = '';
    public $FromName = '';
    public $Subject = '';
    public $Body = '';
    public $AltBody = '';
    public $Host = 'localhost';
    public $Port = 25;
    public $SMTPSecure = ''; // 'tls' or 'ssl'
    public $SMTPAuth = false;
    public $Username = '';
    public $Password = '';
    public $Timeout = 10;
    public $Mailer = 'smtp'; // 'smtp' or 'mail'

    protected $to = [];
    protected $ErrorInfo = '';
    protected $smtp = null;

    public function isSMTP(): void
    {
        $this->Mailer = 'smtp';
    }

    public function isHTML(bool $isHtml = true): void
    {
        $this->ContentType = $isHtml ? 'text/html' : 'text/plain';
    }

    public function setFrom(string $address, string $name = ''): bool
    {
        $this->From = trim($address);
        $this->FromName = trim($name);
        return true;
    }

    public function addAddress(string $address, string $name = ''): bool
    {
        $this->to[] = [trim($address), trim($name)];
        return true;
    }

    public function clearAddresses(): void
    {
        $this->to = [];
    }

    public function send(): bool
    {
        if (empty($this->to)) {
            $this->ErrorInfo = 'You must provide at least one recipient email address.';
            return false;
        }

        if ($this->Mailer === 'smtp') {
            return $this->smtpSend();
        }

        return $this->mailSend();
    }

    protected function smtpSend(): bool
    {
        $smtp = new SMTP();
        $this->smtp = $smtp;
        $smtp->Timeout = $this->Timeout;

        $host = $this->Host;
        $port = (int) $this->Port;

        if (str_starts_with($host, 'ssl://')) {
            $host = substr($host, 6);
        }

        $options = [
            'ssl' => [
                'verify_peer' => false,
                'verify_peer_name' => false,
                'allow_self_signed' => true,
            ],
        ];

        if (!$smtp->connect(($this->SMTPSecure === 'ssl' ? 'ssl://' : '') . $host, $port, $this->Timeout, $options)) {
            $this->ErrorInfo = 'SMTP connect() failed: ' . json_encode($smtp->getLastError());
            return false;
        }

        if (!$smtp->hello(gethostname() ?: 'localhost')) {
            $this->ErrorInfo = 'SMTP EHLO failed: ' . json_encode($smtp->getLastError());
            $smtp->close();
            return false;
        }

        if ($this->SMTPSecure === 'tls') {
            if (!$smtp->startTLS()) {
                $this->ErrorInfo = 'SMTP STARTTLS failed: ' . json_encode($smtp->getLastError());
                $smtp->close();
                return false;
            }
            if (!$smtp->hello(gethostname() ?: 'localhost')) {
                $this->ErrorInfo = 'SMTP EHLO after STARTTLS failed: ' . json_encode($smtp->getLastError());
                $smtp->close();
                return false;
            }
        }

        if ($this->SMTPAuth) {
            if (!$smtp->authenticate($this->Username, $this->Password)) {
                $this->ErrorInfo = 'SMTP authentication failed: ' . json_encode($smtp->getLastError());
                $smtp->close();
                return false;
            }
        }

        if (!$smtp->mail($this->From)) {
            $this->ErrorInfo = 'SMTP MAIL FROM failed: ' . json_encode($smtp->getLastError());
            $smtp->close();
            return false;
        }

        foreach ($this->to as $recipient) {
            if (!$smtp->recipient($recipient[0])) {
                $this->ErrorInfo = 'SMTP RCPT TO failed for ' . $recipient[0] . ': ' . json_encode($smtp->getLastError());
                $smtp->close();
                return false;
            }
        }

        $headers = $this->createHeaders();
        $body = $this->createBody();

        if (!$smtp->data($headers . "\r\n\r\n" . $body)) {
            $this->ErrorInfo = 'SMTP DATA failed: ' . json_encode($smtp->getLastError());
            $smtp->close();
            return false;
        }

        $smtp->quit();
        $smtp->close();
        return true;
    }

    protected function mailSend(): bool
    {
        $toArr = [];
        foreach ($this->to as $r) {
            $toArr[] = empty($r[1]) ? $r[0] : '"' . addslashes($r[1]) . '" <' . $r[0] . '>';
        }
        $to = implode(', ', $toArr);
        $subject = '=?UTF-8?B?' . base64_encode($this->Subject) . '?=';
        $body = $this->createBody();
        $headers = $this->createHeaders(false);

        return @mail($to, $subject, $body, $headers);
    }

    protected function createHeaders(bool $includeTo = true): string
    {
        $headers = [];
        $headers[] = 'Date: ' . date('r');
        $fromName = empty($this->FromName) ? $this->From : '=?UTF-8?B?' . base64_encode($this->FromName) . '?= <' . $this->From . '>';
        $headers[] = 'From: ' . $fromName;
        $headers[] = 'Reply-To: ' . $this->From;

        if ($includeTo) {
            $toArr = [];
            foreach ($this->to as $r) {
                $toArr[] = empty($r[1]) ? $r[0] : '=?UTF-8?B?' . base64_encode($r[1]) . '?= <' . $r[0] . '>';
            }
            $headers[] = 'To: ' . implode(', ', $toArr);
            $headers[] = 'Subject: =?UTF-8?B?' . base64_encode($this->Subject) . '?=';
        }

        $headers[] = 'MIME-Version: 1.0';
        $headers[] = 'Content-Type: ' . $this->ContentType . '; charset=' . $this->CharSet;
        $headers[] = 'Content-Transfer-Encoding: 8bit';
        $headers[] = 'X-Mailer: GP Collective Mailer';

        return implode("\r\n", $headers);
    }

    protected function createBody(): string
    {
        return $this->Body;
    }

    public function getErrorInfo(): string
    {
        return $this->ErrorInfo;
    }
}

