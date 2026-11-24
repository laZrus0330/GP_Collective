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


// ============================================================================
// OUTPUT HELPERS
// ============================================================================

/**
 * HTML-escape a string for safe output. Always use this for user data.
 */
if (!function_exists('e')) {
    function e(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

/**
 * Return an HTML status badge for an order status.
 * Uses CSS classes defined in admin.css — never inline styles.
 */
function order_status_badge(string $status): string
{
    $map = [
        'pending'          => ['badge--warning',  'Pending'],
        'processing'       => ['badge--info',     'Processing'],
        'confirmed'        => ['badge--info',     'Confirmed'],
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
        'super_admin'   => ['badge-role--admin',      'Super Admin'],
        'moderator'     => ['badge-role--moderator',  'Moderator'],
        'store_manager' => ['badge-role--moderator',  'Moderator'], // backward compatibility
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
 * Return the per-session CSRF token, generating it on first call.
 * Embed in every POST form: <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
 */
if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
}

/**
 * Verify the CSRF token submitted in a POST request.
 * Kills the request with 403 if invalid. Call at the top of every POST handler.
 */
function csrf_check(): void
{
    if (!csrf_verify()) {
        http_response_code(403);
        error_log('[GP Collective] CSRF check failed. IP: ' . (client_ip() ?? 'unknown'));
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
 *        require_role('super_admin', 'store_manager');
 */
function require_role(string ...$allowed): void
{
    $role = $_SESSION['admin_role'] ?? '';
    if (!in_array($role, $allowed, true)) {
        flash_set('error', 'You do not have permission to perform that action.');
        redirect('index.php');
    }
}


// ============================================================================
// FLASH MESSAGES
// ============================================================================

/**
 * Store a flash message in the session.
 * $type: 'success' | 'error' | 'warning' | 'info'
 */
if (!function_exists('flash_set')) {
    function flash_set(string $key, string $message, string $type = 'success'): void
    {
        $_SESSION['flash'][$key] = ['message' => $message, 'type' => $type];
    }
}

/**
 * Retrieve and clear a flash message from the session.
 * Returns null if no message with that key exists.
 */
if (!function_exists('flash_get')) {
    function flash_get(string $key): ?array
    {
        if (!isset($_SESSION['flash'][$key])) {
            return null;
        }
        $flash = $_SESSION['flash'][$key];
        unset($_SESSION['flash'][$key]);
        return $flash;
    }
}

/**
 * Render all pending flash messages as HTML and clear them.
 * Call inside header.php or at the top of the page content area.
 */
if (!function_exists('render_flash')) {
    function render_flash(): void
    {
        if (empty($_SESSION['flash'])) {
            return;
        }
        foreach ($_SESSION['flash'] as $key => $flash) {
            $type = in_array($flash['type'], ['success', 'error', 'warning', 'info'], true)
                ? $flash['type'] : 'info';
            echo '<div class="flash flash--' . $type . '" role="alert">'
                . '<span class="flash__message">' . e($flash['message']) . '</span>'
                . '<button class="flash__close" onclick="this.parentElement.remove()" aria-label="Dismiss">&times;</button>'
                . '</div>';
        }
        unset($_SESSION['flash']);
    }
}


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
 */
function log_activity(
    PDO $pdo,
    string $action,
    ?string $target_type = null,
    ?int    $target_id   = null,
    ?string $detail      = null
): void {
    $admin_id = (int) ($_SESSION['admin_id'] ?? 0);
    $ip       = $_SERVER['REMOTE_ADDR'] ?? null;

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
 * Flow: pending → confirmed → ready_for_pickup → completed
 *       pending → cancelled
 *       confirmed → cancelled
 */
function order_transitions(): array
{
    return [
        'pending'          => ['processing', 'ready_for_pickup', 'cancelled'],
        'processing'       => ['ready_for_pickup', 'cancelled'],
        'confirmed'        => ['ready_for_pickup', 'cancelled'],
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
