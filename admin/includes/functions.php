<?php
declare(strict_types=1);

/**
 * admin/includes/functions.php — GP Collective Admin Helper Functions
 *
 * Include this file AFTER session_start() and AFTER db.php.
 * auth_guard.php handles both of those inclusions.
 *
 * Usage in any admin page:
 *   (functions.php is auto-included by auth_guard.php)
 */

require_once __DIR__ . '/../../includes/core/security.php';
require_once __DIR__ . '/../../includes/core/flash.php';

/**
 * Return an HTML status badge for an order status.
 * Uses CSS classes defined in admin.css — never inline styles.
 */
function order_status_badge(string $status): string
{
    $map = [
        'pending'          => ['badge--warning',  'Pending'],
        'processing'       => ['badge--info',     'Processing'],
        'ready_for_pickup' => ['badge--primary',  'Ready for Pickup'],
        'completed'        => ['badge--success',  'Completed'],
        'cancelled'        => ['badge--danger',   'Cancelled'],
    ];
    [$class, $label] = $map[$status] ?? ['badge--neutral', e($status)];
    return '<span class="badge ' . $class . '">' . $label . '</span>';
}

/**
 * Return an HTML badge for a payment status.
 */
function payment_status_badge(string $status): string
{
    $map = [
        'pending'  => ['badge-payment--pending', 'Pending'],
        'paid'     => ['badge-payment--paid',     'Paid'],
        'refunded' => ['badge-payment--refunded', 'Refunded'],
    ];
    [$class, $label] = $map[$status] ?? ['badge-payment--pending', e($status)];
    return '<span class="badge-payment ' . $class . '">' . $label . '</span>';
}

/**
 * Return an HTML badge for a user role.
 */
function role_badge(string $role): string
{
    $map = [
        'student'       => ['badge-role--student',    'Student'],
        'faculty_staff' => ['badge-role--faculty',    'Faculty / Staff'],
        'super_admin'   => ['badge-role--admin',      'Admin'],
        'moderator'     => ['badge-role--moderator',  'Moderator'],
    ];
    [$class, $label] = $map[$role] ?? ['badge-role--student', e($role)];
    return '<span class="badge-role ' . $class . '">' . $label . '</span>';
}

/**
 * Return an HTML badge for a campus.
 */
function campus_badge(string $campus): string
{
    $slug  = strtolower($campus) === 'main' ? 'main' : 'cabadbaran';
    return '<span class="badge-campus badge-campus--' . $slug . '">' . e($campus) . '</span>';
}

/**
 * Return an HTML badge for account status (active / suspended / inactive).
 */
function account_status_badge(string $status): string
{
    $map = [
        'active'    => ['badge--success', 'Active'],
        'suspended' => ['badge--danger',  'Suspended'],
        'inactive'  => ['badge--neutral', 'Inactive'],
    ];
    [$class, $label] = $map[$status] ?? ['badge--neutral', e($status)];
    return '<span class="badge ' . $class . '">' . $label . '</span>';
}

/**
 * Render star rating as text (e.g. ★★★☆☆).
 */
function star_rating(int $rating): string
{
    $rating = max(1, min(5, $rating));
    $filled = str_repeat('★', $rating);
    $empty  = str_repeat('☆', 5 - $rating);
    return '<span class="star-rating" title="' . $rating . ' out of 5">'
        . '<span class="stars-filled">' . $filled . '</span>'
        . '<span class="stars-empty">' . $empty . '</span>'
        . '</span>';
}


// ============================================================================
// SECURITY — CSRF
// ============================================================================

/**
 * Verify the CSRF token submitted in a POST request.
 * Kills the request with 403 if invalid. Call at the top of every POST handler.
 */
function csrf_check(): void
{
    if (!csrf_verify()) {
        http_response_code(403);
        error_log('[GP Collective] CSRF check failed. IP: ' . client_ip());
        // Show minimal error — do not expose internal details
        echo '<p>Invalid or expired form token. Please go back and try again.</p>';
        exit();
    }
}


// ============================================================================
// SECURITY — ROLE / PERMISSION CHECK
// ============================================================================

/**
 * Enforce that the current admin has one of the allowed roles.
 * If not, sets a flash error and redirects to the overview page.
 * This is SERVER-SIDE enforcement — hiding a button is not security.
 *
 * Usage: require_role('super_admin');
 *        require_role('super_admin', 'moderator');
 */
function require_role(string ...$allowed): void
{
    $role = $_SESSION['admin_role'] ?? '';
    if (!in_array($role, $allowed, true)) {
        flash_set('error', 'You do not have permission to perform that action.');
        redirect('index.php');
    }
}


// Flash rendering for admin pages (render_flash) lives in includes/core/flash.php.


// ============================================================================
// ACTIVITY LOGGING
// ============================================================================

/**
 * Write an entry to admin_activity_log using PDO.
 * Silently fails on DB error (logging must never break the main action).
 *
 * @param PDO         $pdo         Database connection
 * @param string      $action      Short descriptor e.g. 'order_status_changed'
 * @param string|null $target_type Entity type e.g. 'order', 'product', 'user'
 * @param int|null    $target_id   Primary key of the affected record
 * @param string|null $detail      Extra context (plain text or JSON string)
 * @param int|null    $actor_id    Acting admin; defaults to the signed-in admin.
 *                                 Pass it when no admin session exists yet
 *                                 (e.g. invite registration).
 */
function log_activity(
    PDO $pdo,
    string $action,
    ?string $target_type = null,
    int|string|null $target_id = null,   // record id, or a user's school ID
    ?string $detail      = null,
    ?int    $actor_id    = null
): void {
    $admin_id = $actor_id ?? (int) ($_SESSION['admin_id'] ?? 0);
    $ip       = client_ip();

    $sql = 'INSERT INTO admin_activity_log
                (admin_id, action, target_type, target_id, detail, ip_address)
            VALUES
                (?, ?, ?, ?, ?, ?)';

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$admin_id, $action, $target_type, $target_id, $detail, $ip]);
    } catch (PDOException $e) {
        error_log('[GP Collective] Activity log insert failed: ' . $e->getMessage());
    }
}


// ============================================================================
// ORDER STATUS TRANSITIONS
// ============================================================================

/**
 * Define the allowed order status transitions.
 * Key = current status, Value = array of statuses it may transition TO.
 *
 * Flow: pending → processing → ready_for_pickup → completed
 *       pending → ready_for_pickup (skip processing)
 *       any non-terminal status → cancelled
 */
function order_transitions(): array
{
    return [
        'pending'          => ['processing', 'ready_for_pickup', 'cancelled'],
        'processing'       => ['ready_for_pickup', 'cancelled'],
        'ready_for_pickup' => ['completed', 'cancelled'],
        'completed'        => [],   // terminal — no further transitions
        'cancelled'        => [],   // terminal — no further transitions
    ];
}

/**
 * Check whether a status transition is permitted.
 */
function can_transition(string $from, string $to): bool
{
    $map = order_transitions();
    return isset($map[$from]) && in_array($to, $map[$from], true);
}

/**
 * Return the allowed next statuses for a given current status.
 */
function next_statuses(string $current): array
{
    return order_transitions()[$current] ?? [];
}


// ============================================================================
// FORMATTING
// ============================================================================

/**
 * Format a decimal amount as Philippine Peso currency.
 * Example: 1234.5 → "₱1,234.50"
 */
function format_currency(int|float $amount): string
{
    return '₱' . number_format((float) $amount, 2);
}

/**
 * Format a datetime string as a readable date.
 * Example: "2026-10-13 22:00:00" → "Oct 13, 2026"
 */
function format_date(?string $datetime): string
{
    if (empty($datetime)) {
        return '—';
    }
    try {
        return (new DateTimeImmutable($datetime))->format('M j, Y');
    } catch (Exception) {
        return '—';
    }
}

/**
 * Format a datetime string as a readable date + time.
 * Example: "2026-10-13 22:00:00" → "Oct 13, 2026 10:00 PM"
 */
function format_datetime(?string $datetime): string
{
    if (empty($datetime)) {
        return '—';
    }
    try {
        return (new DateTimeImmutable($datetime))->format('M j, Y g:i A');
    } catch (Exception) {
        return '—';
    }
}

/**
 * Return a human-readable relative time string.
 * Example: "3 hours ago", "2 days ago", "just now"
 */
function time_ago(string $datetime): string
{
    try {
        $then = new DateTimeImmutable($datetime);
        $now  = new DateTimeImmutable();
        $diff = $now->getTimestamp() - $then->getTimestamp();
    } catch (Exception) {
        return '—';
    }

    if ($diff < 60)        return 'just now';
    if ($diff < 3600)      return (int)($diff / 60) . ' min ago';
    if ($diff < 86400)     return (int)($diff / 3600) . ' hr ago';
    if ($diff < 604800)    return (int)($diff / 86400) . ' days ago';
    return format_date($datetime);
}


// ============================================================================
// PAGINATION
// ============================================================================

/**
 * Calculate pagination metadata.
 *
 * @param int $total    Total number of records
 * @param int $per_page Records per page
 * @param int $page     Current page number (1-indexed)
 * @return array {total, per_page, page, total_pages, offset, has_prev, has_next}
 */
function paginate(int $total, int $per_page, int $page): array
{
    $per_page    = max(1, $per_page);
    $total_pages = max(1, (int) ceil($total / $per_page));
    $page        = max(1, min($page, $total_pages));
    $offset      = ($page - 1) * $per_page;

    return [
        'total'       => $total,
        'per_page'    => $per_page,
        'page'        => $page,
        'total_pages' => $total_pages,
        'offset'      => $offset,
        'has_prev'    => $page > 1,
        'has_next'    => $page < $total_pages,
    ];
}

/**
 * Render HTML pagination links.
 * $params should be the current GET parameters (so filters are preserved).
 *
 * Usage:
 *   $pager = paginate($total, $per_page, $page);
 *   echo pagination_links($pager, $_GET);
 */
function pagination_links(array $pager, array $params = []): string
{
    if ($pager['total_pages'] <= 1) {
        return '';
    }

    $build = static function(int $p) use ($params): string {
        return '?' . http_build_query(array_merge($params, ['page' => $p]));
    };

    $html  = '<nav class="pagination" aria-label="Pagination">';
    $html .= '<span class="pagination__info">Showing '
        . ($pager['offset'] + 1) . '–'
        . min($pager['offset'] + $pager['per_page'], $pager['total'])
        . ' of ' . $pager['total'] . '</span>';
    $html .= '<div class="pagination__links">';

    // Previous
    if ($pager['has_prev']) {
        $html .= '<a class="pagination__btn" href="' . $build($pager['page'] - 1) . '">&#8592; Prev</a>';
    } else {
        $html .= '<span class="pagination__btn pagination__btn--disabled">&#8592; Prev</span>';
    }

    // Page numbers (show up to 7 pages around current)
    $start = max(1, $pager['page'] - 3);
    $end   = min($pager['total_pages'], $pager['page'] + 3);

    if ($start > 1) {
        $html .= '<a class="pagination__btn" href="' . $build(1) . '">1</a>';
        if ($start > 2) $html .= '<span class="pagination__ellipsis">…</span>';
    }

    for ($i = $start; $i <= $end; $i++) {
        $active = $i === $pager['page'] ? ' pagination__btn--active' : '';
        $html  .= '<a class="pagination__btn' . $active . '" href="' . $build($i) . '">' . $i . '</a>';
    }

    if ($end < $pager['total_pages']) {
        if ($end < $pager['total_pages'] - 1) $html .= '<span class="pagination__ellipsis">…</span>';
        $html .= '<a class="pagination__btn" href="' . $build($pager['total_pages']) . '">' . $pager['total_pages'] . '</a>';
    }

    // Next
    if ($pager['has_next']) {
        $html .= '<a class="pagination__btn" href="' . $build($pager['page'] + 1) . '">Next &#8594;</a>';
    } else {
        $html .= '<span class="pagination__btn pagination__btn--disabled">Next &#8594;</span>';
    }

    $html .= '</div></nav>';
    return $html;
}


// ============================================================================
// VALIDATION UTILITIES
// ============================================================================

/**
 * Return $value if it is in the $allowed whitelist, otherwise $default.
 * Use for validating GET/POST parameters like sort column, status, role.
 */
function whitelisted(mixed $value, array $allowed, mixed $default): mixed
{
    return in_array($value, $allowed, true) ? $value : $default;
}

/**
 * Cast a value to a positive integer (e.g. a record ID).
 * Returns 0 if the value is missing, invalid, or not positive.
 */
function safe_id(mixed $value): int
{
    $id = (int) $value;
    return $id > 0 ? $id : 0;
}

/**
 * Clean a user's school ID (users.id_number) from a request value.
 * Returns '' if it is missing or not shaped like an ID (letters, digits, dashes).
 */
function safe_school_id(mixed $value): string
{
    $id = is_string($value) ? trim($value) : '';
    return preg_match('/^[A-Za-z0-9-]{1,15}$/', $id) ? $id : '';
}

/**
 * Cast and validate a per-page value against the ALLOWED_PER_PAGE constant.
 */
function safe_per_page(mixed $value): int
{
    $n = (int) $value;
    return in_array($n, ALLOWED_PER_PAGE, true) ? $n : DEFAULT_PER_PAGE;
}


// ============================================================================
// NAVIGATION
// ============================================================================

/**
 * Redirect to a URL and exit. Path is relative to the admin/ directory.
 */
function redirect(string $url): never
{
    header('Location: ' . $url);
    exit();
}


// ============================================================================
// SECURITY EVENT FILTERS (monitoring.php and export_monitoring.php)
// ============================================================================

/**
 * Read the security-event filters from a query string ($_GET) and build the
 * matching WHERE clause. monitoring.php and export_monitoring.php both use
 * this, so the CSV export always contains exactly the events the page shows.
 *
 * @return array{severity:string, event_type:string, search:string,
 *               username:string, date_from:string, date_to:string,
 *               where_sql:string, values:list<string>, filtered:bool}
 */
function security_event_filters(array $get, bool $loginOnly = false): array
{
    $isDate = static fn(mixed $v): bool => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1;

    $severity  = whitelisted(trim((string) ($get['severity'] ?? 'all')), ['all', 'info', 'warning', 'critical'], 'all');
    $eventType = trim((string) ($get['event_type'] ?? ''));
    $eventType = ($eventType === '') ? 'all' : $eventType; // blank box = any type
    $search    = trim((string) ($get['search'] ?? ''));
    $username  = trim((string) ($get['username'] ?? ''));
    $dateFrom  = $isDate($get['date_from'] ?? null) ? $get['date_from'] : '';
    $dateTo    = $isDate($get['date_to'] ?? null) ? $get['date_to'] : '';
    $portal    = whitelisted(trim((string) ($get['portal'] ?? 'all')), ['all', 'user', 'admin'], 'all');
    $ip        = trim((string) ($get['ip'] ?? ''));
    // Result groups come from security_dashboard.php (loaded by the pages that use them)
    $groups    = function_exists('security_event_groups') ? security_event_groups() : [];
    $outcome   = whitelisted(trim((string) ($get['outcome'] ?? 'all')), array_merge(['all'], array_keys($groups)), 'all');

    $where  = ['1=1'];
    $values = [];

    // Login Activity: only sign-in, code, sign-out and lockout events
    if ($loginOnly && $groups) {
        $types    = login_activity_types();
        $where[]  = 'event_type IN (' . sql_placeholders(count($types)) . ')';
        array_push($values, ...$types);
    }
    if ($outcome !== 'all') {
        $where[]  = 'event_type IN (' . sql_placeholders(count($groups[$outcome])) . ')';
        array_push($values, ...$groups[$outcome]);
    }
    if ($portal !== 'all') {
        $where[]  = 'actor_type = ?';
        $values[] = $portal;
    }
    if ($ip !== '') {
        $where[]  = 'ip_address LIKE ?';
        $values[] = '%' . $ip . '%';
    }

    if ($severity !== 'all') {
        $where[]  = 'severity = ?';
        $values[] = $severity;
    }
    if ($eventType !== 'all') {
        $where[]  = 'event_type = ?';
        $values[] = $eventType;
    }
    if ($search !== '') {
        // security_events keeps the account identifier in `email`
        $where[] = '(email LIKE ? OR ip_address LIKE ? OR event_type LIKE ?)';
        $q       = '%' . $search . '%';
        array_push($values, $q, $q, $q);
    }
    if ($username !== '') {
        $where[]  = 'email LIKE ?';
        $values[] = '%' . $username . '%';
    }
    if ($dateFrom !== '') {
        $where[]  = 'created_at >= ?';
        $values[] = $dateFrom . ' 00:00:00';
    }
    if ($dateTo !== '') {
        $where[]  = 'created_at < DATE_ADD(?, INTERVAL 1 DAY)';
        $values[] = $dateTo;
    }

    return [
        'severity'   => $severity,
        'event_type' => $eventType,
        'search'     => $search,
        'username'   => $username,
        'date_from'  => $dateFrom,
        'date_to'    => $dateTo,
        'portal'     => $portal,
        'outcome'    => $outcome,
        'ip'         => $ip,
        'where_sql'  => implode(' AND ', $where),
        'values'     => $values,
        // The login-only scope is the page itself, not a filter the admin set
        'filtered'   => count($where) > ($loginOnly && $groups ? 2 : 1),
    ];
}

/**
 * Make a value safe for a CSV cell that Excel or Sheets will open: a cell
 * starting with = + - @ (or a tab / carriage return) is run as a formula, so
 * prefix it with a quote. Sign-in attempts store attacker-typed text
 * (email, user agent), so every exported field goes through this.
 */
function csv_safe(mixed $value): string
{
    $value = (string) ($value ?? '');
    return ($value !== '' && strpbrk($value[0], "=+-@\t\r") !== false) ? "'" . $value : $value;
}


// ============================================================================
// READABLE SECURITY EVENTS (monitoring.php)
// ============================================================================

/**
 * Plain-language name for a security_events.event_type code, e.g.
 * 'admin_login_failed' → "Admin sign-in failed". Unknown codes are shown as
 * words ("some_new_event" → "Some new event"). The CSV export keeps raw codes.
 */
function event_label(string $code): string
{
    static $labels = [
        'account_locked_manual'           => 'Account locked by an admin',
        'account_unlocked_manual'         => 'Account unlocked by an admin',
        'admin_access_denied'             => 'Admin page access denied',
        'admin_captcha_failed'            => 'Admin CAPTCHA failed',
        'admin_login_attempt_deactivated' => 'Sign-in to a deactivated admin account',
        'admin_login_blocked_locked'      => 'Admin sign-in blocked (locked out)',
        'admin_login_failed'              => 'Admin sign-in failed',
        'admin_login_success'             => 'Admin signed in',
        'admin_otp_failed'                => 'Admin entered a wrong code',
        'admin_otp_issued'                => 'Admin code sent',
        'admin_otp_resend'                => 'Admin code resent',
        'admin_viewed_dashboard'          => 'Admin viewed monitoring',
        'alert_email_sent'                => 'Security alert email sent',
        'captcha_failed_login'            => 'CAPTCHA failed at sign-in',
        'global_session_invalidated'      => 'Signed out by global reset',
        'global_session_invalidation'     => 'Everyone signed out (global reset)',
        'ip_blocked'                      => 'IP address blocked',
        'login_attempt_suspended'         => 'Sign-in to a suspended account',
        'login_blocked_locked'            => 'Sign-in blocked (locked out)',
        'login_failed'                    => 'Sign-in failed',
        'login_otp_issued'                => 'Sign-in code sent',
        'login_success'                   => 'Signed in',
        'logout'                          => 'Signed out',
        'maintenance_completed'           => 'Security monitor run',
        'otp_failed'                      => 'Wrong code entered',
        'otp_issued'                      => 'Code sent',
        'otp_resend'                      => 'Code resent',
        'otp_verified'                    => 'Code verified',
        'password_change_failed'          => 'Password change failed',
        'password_change_success'         => 'Password changed',
        'password_reset_requested'        => 'Password reset requested',
        'password_reset_success'          => 'Password reset',
        'privacy_consent_granted'         => 'Privacy notice accepted',
        'security_settings_updated'       => 'Security settings changed',
        'session_expired'                 => 'Session timed out',
        'session_lifetime_expired'        => 'Session time limit reached',
        'session_revoked'                 => 'Session ended by the system',
        'user_registered_pending_otp'     => 'Registered, waiting for code',
        'registration_resubmitted'        => 'Registration sent again, sent to code page',
        'own_pending_registration_replaced' => 'Unverified registration redone',
        'stale_pending_account_removed'   => 'Old unverified account cleared',
    ];
    $key = strtolower(trim($code));
    if (isset($labels[$key])) {
        return $labels[$key];
    }
    if (preg_match('/^lockout_tier_(\d+)$/', $key, $m)) {
        return "Account locked out (level {$m[1]})";
    }
    return ucfirst(str_replace('_', ' ', $key));
}

/**
 * Turn an event's details JSON into short text: {"scanned":20,"flags_written":0}
 * → "Scanned: 20 · Flags written: 0". Text that is not a JSON object is
 * returned unchanged; an empty value returns ''.
 */
function event_details(?string $raw): string
{
    $raw = trim((string) $raw);
    if ($raw === '') {
        return '';
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        return $raw;
    }
    $parts = [];
    foreach ($data as $key => $value) {
        if (is_bool($value)) {
            $value = $value ? 'yes' : 'no';
        } elseif ($value === null) {
            $value = '—';
        } elseif (is_array($value)) {
            $value = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
        $label   = is_int($key) ? '' : preg_replace_callback(
            '/\b(ip|id|otp|url|uri)\b/i',
            static fn(array $m): string => strtoupper($m[1]),
            ucfirst(str_replace('_', ' ', (string) $key))
        ) . ': ';
        $parts[] = $label . $value;
    }
    return implode(' · ', $parts);
}


// ============================================================================
// ACCESS DENIED (handbook §13.1)
// ============================================================================

/**
 * Refuse the request with HTTP 403, log ADMIN_ACCESS_DENIED, and stop.
 * Used for a signed-in student who opens an admin page and for an admin
 * without the Admin role on admin-only pages. JSON endpoints (admin/api/)
 * get {"error":"Access denied"}; pages get a short explanation.
 */
function deny_admin_access(PDO $pdo, string $actorType, int|string|null $actorId, ?string $who, array $details = []): never
{
    $details['page'] = $details['page'] ?? basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''), '.php');
    log_event($pdo, 'ADMIN_ACCESS_DENIED', $actorType, $actorId, $who, $details, 'warning');

    http_response_code(403);
    if (str_contains(str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '')), '/admin/api/')) {
        header('Content-Type: application/json; charset=UTF-8');
        exit('{"error":"Access denied"}');
    }

    $isStudent = ($actorType === 'user');
    $back      = $isStudent ? APP_BASE_URL . '/index.php' : 'index.php';
    $backLabel = $isStudent ? 'Back to the store' : 'Back to the dashboard';
    $message   = $isStudent
        ? 'This page is for GP Collective admins only. Your attempt was recorded.'
        : 'Only Admins can open this page. Your attempt was recorded.';
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex">
<link rel="stylesheet" href="<?= e(APP_BASE_URL . '/assets/css/ui.css') ?>">
<title>Access denied — GP Collective</title>
</head>
<body class="access-denied-page">
  <main class="access-denied-card">
    <p class="access-denied-label">Error 403</p>
    <h1 class="access-denied-title">Access denied</h1>
    <p class="access-denied-message"><?= e($message) ?></p>
    <a class="access-denied-link" href="<?= e($back) ?>"><?= e($backLabel) ?></a>
  </main>
</body>
</html>
<?php
    exit();
}
