<?php
declare(strict_types=1);

/**
 * includes/core/security.php — GP Collective Core Security Library
 * ─────────────────────────────────────────────────────────────────────────────
 * Provides the application-wide security foundation:
 *   - Secure session initialization & cookie configuration
 *   - CSRF protection (generation, hidden field, and verification)
 *   - HTML escaping (e())
 *   - Client IP & User Agent detection
 *   - HTTP security and anti-caching headers
 *   - Route protection helpers (require_login, require_guest)
 *   - Structured security event logging (log_event)
 *
 * Can be required safely anywhere across the storefront and admin portals.
 */

require_once __DIR__ . '/../../config/security_config.php';

// ============================================================================
// 1. OUTPUT SANITIZATION
// ============================================================================

if (!function_exists('e')) {
    /**
     * Context-aware HTML escaping for user-supplied data.
     * Prevents Reflected & Stored Cross-Site Scripting (XSS).
     *
     * @param mixed $value Dynamic string or scalar to escape
     * @return string
     */
    function e(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

// ============================================================================
// 2. NETWORK & CLIENT RECOGNITION
// ============================================================================

if (!function_exists('client_ip')) {
    /**
     * Determine the real client IP address from REMOTE_ADDR.
     * Filters for valid IPv4/IPv6 format to resist header injection.
     *
     * @return string
     */
    function client_ip(): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        if (filter_var($ip, FILTER_VALIDATE_IP)) {
            return $ip;
        }
        return '127.0.0.1';
    }
}

if (!function_exists('user_agent')) {
    /**
     * Safely retrieve and truncate the client User-Agent string.
     *
     * @return string
     */
    function user_agent(): string
    {
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
        return substr(trim($ua), 0, 255);
    }
}

// ============================================================================
// 3. SECURE SESSION MANAGEMENT
// ============================================================================

if (!function_exists('secure_session_start')) {
    /**
     * Start the PHP session with strict security flags if not already active:
     * - Uses custom session cookie name (GPC_SESS_ID)
     * - Disallows uninitialized session IDs (use_strict_mode)
     * - Restricts cookie access from JavaScript (HttpOnly)
     * - Applies SameSite=Lax for CSRF mitigation
     * - Enables Secure flag when served over HTTPS
     */
    function secure_session_start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.cookie_httponly', '1');

        $is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);

        if (!headers_sent()) {
            session_name(SECURITY_SESSION_NAME);
            session_set_cookie_params([
                'lifetime' => 0,              // Browser session lifetime
                'path'     => '/',
                'domain'   => '',
                'secure'   => $is_https,      // Auto-detected HTTPS
                'httponly' => true,           // Inaccessible via client JS
                'samesite' => 'Lax',          // CSRF protection
            ]);
        }

        session_start();
    }
}

if (!function_exists('destroy_session')) {
    /**
     * Fully end the current session: clear its data, expire the session
     * cookie, destroy the server-side record, then start a fresh empty
     * session so a flash message can still reach the next page.
     * The fresh session carries one mark, 'session_ended': the sign-in page
     * shown next holds the Back button (see take_session_ended_mark()).
     */
    function destroy_session(): void
    {
        secure_session_start();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
        secure_session_start();
        $_SESSION['session_ended'] = true;
    }
}

if (!function_exists('take_session_ended_mark')) {
    /**
     * Whether this request comes right after a session ended (sign-out,
     * idle timeout, revoked access). The mark is used once: the sign-in page
     * that reads it holds the Back button (data-lock-history on <body>,
     * handled in script.js), so Back does not lead to the signed-in pages.
     */
    function take_session_ended_mark(): bool
    {
        secure_session_start();
        $ended = !empty($_SESSION['session_ended']);
        unset($_SESSION['session_ended']);
        return $ended;
    }
}

if (!function_exists('end_session_and_redirect')) {
    /**
     * destroy_session(), queue one flash message, and redirect.
     * Callers must have loaded includes/core/flash.php (both auth guards
     * and the logout handlers do).
     *
     * @param string $location  Redirect target (relative to the current portal)
     * @param string $flashType 'success' | 'danger' | 'warning' | 'info'
     * @param string $message   User-facing message
     */
    function end_session_and_redirect(string $location, string $flashType, string $message): never
    {
        // Every sign-out (button, timeout, time limit, revoked) tells the
        // browser to drop its saved copies of the signed-in pages, so Back
        // cannot bring them up again.
        if (!headers_sent()) {
            header('Clear-Site-Data: "cache", "storage"');
        }
        send_no_cache_headers();
        destroy_session();
        flash_set($flashType, $message);
        header('Location: ' . $location);
        exit();
    }
}

// ============================================================================
// 4. CSRF (CROSS-SITE REQUEST FORGERY) DEFENSE
// ============================================================================

if (!function_exists('csrf_token')) {
    /**
     * Generate or retrieve the cryptographic per-session CSRF token.
     *
     * @return string 64-character hexadecimal string
     */
    function csrf_token(): string
    {
        secure_session_start();
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
}

if (!function_exists('csrf_field')) {
    /**
     * Render an HTML hidden input containing the active CSRF token.
     * Usage: <?= csrf_field() ?>
     *
     * @return string
     */
    function csrf_field(): string
    {
        return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
    }
}

if (!function_exists('csrf_verify')) {
    /**
     * Verify the authenticity of a submitted CSRF token.
     * Uses hash_equals() for timing-attack resistance.
     *
     * @param string|null $submitted Optional explicit token; reads $_POST['csrf_token'] by default
     * @return bool
     */
    function csrf_verify(?string $submitted = null): bool
    {
        secure_session_start();
        $token = $submitted ?? ($_POST['csrf_token'] ?? '');
        $expected = $_SESSION['csrf_token'] ?? '';

        if (empty($token) || empty($expected)) {
            return false;
        }

        return hash_equals($expected, $token);
    }
}

// ============================================================================
// 5. HTTP SECURITY HEADERS & CACHE-CONTROL
// ============================================================================

if (!function_exists('send_security_headers')) {
    /**
     * Emit defense-in-depth HTTP response headers.
     * Allows Lucide CDN and Google Fonts while blocking clickjacking & MIME sniffing.
     */
    function send_security_headers(): void
    {
        if (headers_sent()) {
            return;
        }

        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: geolocation=(), camera=(), microphone=()');
        header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' https://unpkg.com; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; img-src 'self' data:; connect-src 'self';");
    }
}

if (!function_exists('send_no_cache_headers')) {
    /**
     * Emit anti-caching HTTP headers for authenticated pages.
     * Forces browsers to revalidate with the server upon pressing Back.
     */
    function send_no_cache_headers(): void
    {
        if (headers_sent()) {
            return;
        }

        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');
    }
}

if (!function_exists('format_duration')) {
    /** "10 seconds", "4 hours", "1 hour 30 minutes" from a number of seconds. */
    function format_duration(int $seconds): string
    {
        $seconds = max(0, $seconds);
        $parts   = [];
        foreach (['day' => 86400, 'hour' => 3600, 'minute' => 60, 'second' => 1] as $name => $size) {
            if ($seconds >= $size) {
                $n        = intdiv($seconds, $size);
                $seconds -= $n * $size;
                $parts[]  = $n . ' ' . $name . ($n === 1 ? '' : 's');
            }
        }
        return $parts ? implode(' ', $parts) : '0 seconds';
    }
}

if (!function_exists('asset_url')) {
    /**
     * A page's link to one of our CSS/JS files, with the file's change time
     * added (?v=...), so browsers fetch the new copy after every change
     * instead of running a cached old one.
     *
     * @param string $path Path as the page links it, e.g. 'assets/js/script.js'
     *                     or '../assets/js/script.js' from an admin page.
     */
    function asset_url(string $path): string
    {
        $file = dirname((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) . '/' . $path;
        $time = is_file($file) ? filemtime($file) : false;
        return $time ? $path . '?v=' . $time : $path;
    }
}

// ============================================================================
// 6. ROUTE GUARDS & ACCESS CONTROLS
// ============================================================================

if (!function_exists('require_login')) {
    /**
     * Restrict page access to authenticated students and faculty.
     * Redirects guests to login page.
     *
     * @param string $redirect Redirect destination for guests
     */
    function require_login(string $redirect = 'login.php'): void
    {
        secure_session_start();
        if (empty($_SESSION['user_id'])) {
            header('Location: ' . $redirect);
            exit();
        }
        send_no_cache_headers();
    }
}

if (!function_exists('require_guest')) {
    /**
     * Restrict page access to unauthenticated guests (e.g. login, register).
     * Redirects authenticated users to the storefront catalog.
     *
     * @param string $redirect Destination for authenticated users
     */
    function require_guest(string $redirect = 'index.php'): void
    {
        secure_session_start();
        if (!empty($_SESSION['user_id'])) {
            header('Location: ' . $redirect);
            exit();
        }
    }
}

if (!function_exists('require_admin_guest')) {
    /**
     * Restrict admin auth pages (admin/login.php) to unauthenticated visitors.
     * Redirects authenticated admins to the dashboard overview.
     *
     * @param string $redirect Destination for authenticated admins
     */
    function require_admin_guest(string $redirect = 'overview.php'): void
    {
        secure_session_start();
        if (!empty($_SESSION['admin_id'])) {
            header('Location: ' . $redirect);
            exit();
        }
    }
}

// ============================================================================
// 7. STRUCTURED SECURITY EVENT AUDIT LOGGING
// ============================================================================

if (!function_exists('log_event')) {
    /**
     * Persist a security audit record to the security_events table.
     * Silently logs to PHP error_log if database insertion fails so application
     * execution is never disrupted.
     *
     * @param PDO         $pdo       Active database connection
     * @param string      $eventType Descriptor (e.g. 'login_success', 'account_locked', 'otp_issued')
     * @param string      $actorType 'user' | 'admin' | 'system'
     * @param int|null    $actorId   user_id or admin_id
     * @param string|null $email     Associated email address
     * @param array|null  $details   Structured metadata context
     * @param string      $severity  'info' | 'warning' | 'critical'
     * @return bool
     */
    function log_event(
        PDO $pdo,
        string $eventType,
        string $actorType = 'system',
        int|string|null $actorId = null,   // admin id or user's school ID
        ?string $email    = null,
        ?array $details   = null,
        string $severity  = 'info'
    ): bool {
        $ip        = client_ip();
        $ua        = user_agent();
        $uri       = substr($_SERVER['REQUEST_URI'] ?? '', 0, 255);
        $json      = $details !== null ? json_encode($details, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null;
        $actorType = in_array($actorType, ['user', 'admin', 'system'], true) ? $actorType : 'system';
        $severity  = in_array($severity, ['info', 'warning', 'critical'], true) ? $severity : 'info';

        $sql = 'INSERT INTO security_events
                    (event_type, actor_type, actor_id, email, ip_address, user_agent, request_uri, details, severity)
                VALUES
                    (?, ?, ?, ?, ?, ?, ?, ?, ?)';

        try {
            $stmt = $pdo->prepare($sql);
            return $stmt->execute([
                $eventType,
                $actorType,
                $actorId,
                $email,
                $ip,
                $ua,
                $uri,
                $json,
                $severity
            ]);
        } catch (PDOException $e) {
            error_log('[GP Collective] Failed to log security_event (' . $eventType . '): ' . $e->getMessage());
            return false;
        }
    }
}

