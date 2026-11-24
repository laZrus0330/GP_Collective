<?php
declare(strict_types=1);

namespace PHPMailer\PHPMailer;

/**
 * PHPMailer RFC821 / RFC2821 SMTP client implementation.
 */
class SMTP
{
    const VERSION = '6.9.1';
    const CRLF = "\r\n";
    const DEFAULT_PORT = 25;
    const MAX_LINE_LENGTH = 998;

    protected $smtp_conn = null;
    protected $error = [];
    protected $helo_rply = null;
    protected $server_caps = null;
    protected $last_reply = '';

    public $Timeout = 10;
    public $Timelimit = 30;

    public function connect(string $host, int $port = 0, int $timeout = 10, array $options = []): bool
    {
        $this->error = [];
        if ($this->connected()) {
            $this->error = ['error' => 'Already connected to a server'];
            return false;
        }

        if (empty($port)) {
            $port = self::DEFAULT_PORT;
        }

        $socket_context = stream_context_create($options);
        $errNo = 0;
        $errStr = '';

        $this->smtp_conn = @stream_socket_client(
            $host . ':' . $port,
            $errNo,
            $errStr,
            $timeout,
            STREAM_CLIENT_CONNECT,
            $socket_context
        );

        if (!is_resource($this->smtp_conn)) {
            $this->error = [
                'error' => 'Failed to connect to server',
                'detail' => $errStr,
                'errno' => $errNo,
            ];
            return false;
        }

        stream_set_timeout($this->smtp_conn, $timeout, 0);
        $announce = $this->get_lines();
        return true;
    }

    public function startTLS(): bool
    {
        if (!$this->sendCommand('STARTTLS', 'STARTTLS', 220)) {
            return false;
        }

        $crypto_method = STREAM_CRYPTO_METHOD_TLS_CLIENT
            | STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT
            | (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT') ? STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT : 0);

        if (!stream_socket_enable_crypto($this->smtp_conn, true, $crypto_method)) {
            return false;
        }

        return true;
    }

    public function authenticate(string $user, string $pass, string $authtype = 'LOGIN'): bool
    {
        if (!$this->sendCommand('AUTH LOGIN', 'AUTH LOGIN', 334)) {
            return false;
        }
        if (!$this->sendCommand('User', base64_encode($user), 334)) {
            return false;
        }
        if (!$this->sendCommand('Password', base64_encode($pass), 235)) {
            return false;
        }
        return true;
    }

    public function connected(): bool
    {
        if (is_resource($this->smtp_conn)) {
            $sock_status = stream_get_meta_data($this->smtp_conn);
            if ($sock_status['eof']) {
                $this->close();
                return false;
            }
            return true;
        }
        return false;
    }

    public function close(): void
    {
        $this->error = [];
        $this->server_caps = null;
        $this->helo_rply = null;
        if (is_resource($this->smtp_conn)) {
            fclose($this->smtp_conn);
            $this->smtp_conn = null;
        }
    }

    public function sendCommand(string $commandName, string $command, int|array $expect): bool
    {
        if (!$this->connected()) {
            $this->error = ['error' => 'Called ' . $commandName . '() without being connected'];
            return false;
        }

        $this->client_send($command . self::CRLF);
        $this->last_reply = $this->get_lines();

        $code = (int) substr($this->last_reply, 0, 3);
        if (!is_array($expect)) {
            $expect = [$expect];
        }

        if (in_array($code, $expect, true)) {
            return true;
        }

        $this->error = [
            'error' => $commandName . ' command failed',
            'smtp_code' => $code,
            'detail' => $this->last_reply,
        ];
        return false;
    }

    public function mail(string $from): bool
    {
        return $this->sendCommand('MAIL FROM', 'MAIL FROM:<' . $from . '>', 250);
    }

    public function recipient(string $address): bool
    {
        return $this->sendCommand('RCPT TO', 'RCPT TO:<' . $address . '>', [250, 251]);
    }

    public function data(string $msg_data): bool
    {
        if (!$this->sendCommand('DATA', 'DATA', 354)) {
            return false;
        }

        // Normalize line breaks
        $msg_data = str_replace(["\r\n", "\r"], "\n", $msg_data);
        $msg_data = str_replace("\n", self::CRLF, $msg_data);

        // Escape leading dots
        $msg_data = preg_replace('/^\./m', '..', $msg_data);

        $this->client_send($msg_data . self::CRLF . '.' . self::CRLF);
        $this->last_reply = $this->get_lines();

        $code = (int) substr($this->last_reply, 0, 3);
        if ($code !== 250) {
            $this->error = [
                'error' => 'DATA command failed',
                'smtp_code' => $code,
                'detail' => $this->last_reply,
            ];
            return false;
        }

        return true;
    }

    public function hello(string $host = ''): bool
    {
        if (empty($host)) {
            $host = 'localhost';
        }
        if ($this->sendCommand('EHLO', 'EHLO ' . $host, 250)) {
            return true;
        }
        return $this->sendCommand('HELO', 'HELO ' . $host, 250);
    }

    public function quit(): bool
    {
        return $this->sendCommand('QUIT', 'QUIT', 221);
    }

    protected function client_send(string $data): int
    {
        return fwrite($this->smtp_conn, $data);
    }

    protected function get_lines(): string
    {
        $data = '';
        $endtime = time() + $this->Timeout;
        while (is_resource($this->smtp_conn) && !feof($this->smtp_conn)) {
            $str = @fgets($this->smtp_conn, 515);
            $data .= $str;
            if (isset($str[3]) && $str[3] === ' ') {
                break;
            }
            if (time() > $endtime) {
                break;
            }
        }
        return $data;
    }

    public function getLastError(): array
    {
        return $this->error;
    }
}

