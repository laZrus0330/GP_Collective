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
    /** Inline images: [path, cid, name, type] (shown in the HTML as cid:...) */
    protected $embedded = [];
    /** MIME header lines and body, built once per send() */
    protected $mimeHeaders = [];
    protected $mimeBody = '';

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

    /**
     * Attach an image to show inside the HTML body as <img src="cid:$cid">.
     * Same signature as the real PHPMailer method.
     */
    public function addEmbeddedImage(
        string $path,
        string $cid,
        string $name = '',
        string $encoding = self::ENCODING_BASE64,
        string $type = ''
    ): bool {
        if (!is_file($path) || !is_readable($path)) {
            $this->ErrorInfo = 'Could not access file: ' . $path;
            return false;
        }
        $this->embedded[] = [
            $path,
            $cid,
            $name !== '' ? $name : basename($path),
            $type !== '' ? $type : (mime_content_type($path) ?: 'application/octet-stream'),
        ];
        return true;
    }

    public function send(): bool
    {
        if (empty($this->to)) {
            $this->ErrorInfo = 'You must provide at least one recipient email address.';
            return false;
        }

        $this->buildMime();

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
        foreach ($this->mimeHeaders as $h) {
            $headers[] = $h;
        }
        $headers[] = 'X-Mailer: GP Collective Mailer';

        return implode("\r\n", $headers);
    }

    protected function createBody(): string
    {
        return $this->mimeBody;
    }

    /**
     * Build the message structure:
     *   one body only              -> a single part
     *   HTML + plain-text version  -> multipart/alternative
     *   + inline images            -> multipart/related around that
     * Text parts are base64 so long HTML lines are never cut by mail servers.
     */
    protected function buildMime(): void
    {
        $charset = $this->CharSet;
        $b64 = static fn(string $data): string => rtrim(chunk_split(base64_encode($data), 76, "\r\n"));
        $isHtml = $this->ContentType === 'text/html';

        // 1. The readable content: one part, or HTML + plain-text alternative
        if ($isHtml && $this->AltBody !== '') {
            $alt = 'alt_' . bin2hex(random_bytes(12));
            $contentHeader = 'Content-Type: multipart/alternative; boundary="' . $alt . '"';
            $content = "--{$alt}\r\n"
                . "Content-Type: text/plain; charset={$charset}\r\nContent-Transfer-Encoding: base64\r\n\r\n"
                . $b64($this->AltBody) . "\r\n"
                . "--{$alt}\r\n"
                . "Content-Type: text/html; charset={$charset}\r\nContent-Transfer-Encoding: base64\r\n\r\n"
                . $b64($this->Body) . "\r\n"
                . "--{$alt}--";
        } else {
            $contentHeader = 'Content-Type: ' . $this->ContentType . '; charset=' . $charset;
            $content = null;   // single part: body goes straight in
        }

        // 2. No inline images: done
        if (!$this->embedded) {
            if ($content === null) {
                $this->mimeHeaders = [$contentHeader, 'Content-Transfer-Encoding: base64'];
                $this->mimeBody = $b64($this->Body);
            } else {
                $this->mimeHeaders = [$contentHeader];
                $this->mimeBody = $content;
            }
            return;
        }

        // 3. Inline images: wrap the content and the images in multipart/related
        $rel = 'rel_' . bin2hex(random_bytes(12));
        $body = "--{$rel}\r\n" . $contentHeader . "\r\n";
        $body .= $content === null
            ? "Content-Transfer-Encoding: base64\r\n\r\n" . $b64($this->Body) . "\r\n"
            : "\r\n" . $content . "\r\n";
        foreach ($this->embedded as [$path, $cid, $name, $type]) {
            $body .= "--{$rel}\r\n"
                . "Content-Type: {$type}; name=\"{$name}\"\r\n"
                . "Content-Transfer-Encoding: base64\r\n"
                . "Content-ID: <{$cid}>\r\n"
                . "Content-Disposition: inline; filename=\"{$name}\"\r\n\r\n"
                . $b64((string) file_get_contents($path)) . "\r\n";
        }
        $body .= "--{$rel}--";
        $this->mimeHeaders = ['Content-Type: multipart/related; boundary="' . $rel . '"'];
        $this->mimeBody = $body;
    }

    public function getErrorInfo(): string
    {
        return $this->ErrorInfo;
    }
}

