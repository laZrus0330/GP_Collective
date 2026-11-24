<?php
declare(strict_types=1);

/**
 * includes/core/flash.php — GP Collective Flash Message & Notification System
 * ─────────────────────────────────────────────────────────────────────────────
 * Provides unified flash notifications stored in the session that survive
 * exactly one HTTP redirect. Supports rendering for both the Storefront
 * (.alert) and Admin Portal (.flash) design systems without conflicts.
 */

if (session_status() === PHP_SESSION_NONE) {
    if (file_exists(__DIR__ . '/security.php')) {
        require_once __DIR__ . '/security.php';
        if (function_exists('secure_session_start')) {
            secure_session_start();
        } else {
            session_start();
        }
    } else {
        session_start();
    }
}

if (!function_exists('flash_set')) {
    /**
     * Set a flash message for the subsequent page render.
     *
     * @param string $key     Identifier key (e.g. 'success', 'error', 'login_notice')
     * @param string $message User-facing message content
     * @param string $type    Semantic type: 'success' | 'danger' | 'error' | 'warning' | 'info'
     */
    function flash_set(string $key, string $message, string $type = 'success'): void
    {
        // Normalize error/danger synonyms
        $normalizedType = $type;
        if ($normalizedType === 'error') {
            $normalizedType = 'danger';
        }
        if ($key === 'error' && $type === 'success') {
            $normalizedType = 'danger';
        }

        $_SESSION['flash'][$key] = [
            'message' => $message,
            'type'    => $normalizedType,
        ];
    }
}

if (!function_exists('flash_get')) {
    /**
     * Retrieve and remove a specific flash message from the session.
     *
     * @param string $key Identifier key
     * @return array{message: string, type: string}|null
     */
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

if (!function_exists('flash_has')) {
    /**
     * Check if a flash message with the given key is queued.
     *
     * @param string $key Identifier key
     * @return bool
     */
    function flash_has(string $key): bool
    {
        return isset($_SESSION['flash'][$key]);
    }
}

if (!function_exists('render_storefront_alerts')) {
    /**
     * Render all queued flash messages using the Storefront design system:
     * .alert .alert-success / .alert-danger / .alert-warning / .alert-info
     * with matching Lucide icons. Clears displayed messages.
     */
    function render_storefront_alerts(): void
    {
        if (empty($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
            return;
        }

        $iconMap = [
            'success' => 'check-circle',
            'danger'  => 'alert-circle',
            'warning' => 'alert-triangle',
            'info'    => 'info',
        ];

        foreach ($_SESSION['flash'] as $key => $item) {
            $type = $item['type'] ?? 'info';
            // Storefront CSS uses .alert-danger and .alert-success
            $cssClass = ($type === 'error' || $type === 'danger') ? 'alert-danger' : 'alert-' . $type;
            $icon = $iconMap[$type] ?? ($type === 'danger' ? 'alert-circle' : 'info');
            $msg = htmlspecialchars((string)($item['message'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

            echo '<div class="alert ' . htmlspecialchars($cssClass, ENT_QUOTES, 'UTF-8') . '" role="alert">';
            echo '<i data-lucide="' . htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') . '" width="17" height="17"></i>';
            echo '<span>' . $msg . '</span>';
            echo '</div>';
        }

        unset($_SESSION['flash']);
    }
}

if (!function_exists('render_flash')) {
    /**
     * Render all queued flash messages using the Admin Portal design system:
     * .flash .flash--success / .flash--error / .flash--warning / .flash--info
     * with dismiss button. Preserves full backward-compatibility with admin pages.
     */
    function render_flash(): void
    {
        if (empty($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
            return;
        }

        foreach ($_SESSION['flash'] as $key => $item) {
            $type = $item['type'] ?? 'info';
            $adminType = ($type === 'danger' || $type === 'error') ? 'error' : $type;
            if (!in_array($adminType, ['success', 'error', 'warning', 'info'], true)) {
                $adminType = 'info';
            }

            $msg = htmlspecialchars((string)($item['message'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

            echo '<div class="flash flash--' . htmlspecialchars($adminType, ENT_QUOTES, 'UTF-8') . '" role="alert">';
            echo '<span class="flash__message">' . $msg . '</span>';
            echo '<button class="flash__close" onclick="this.parentElement.remove()" aria-label="Dismiss">&times;</button>';
            echo '</div>';
        }

        unset($_SESSION['flash']);
    }
}

