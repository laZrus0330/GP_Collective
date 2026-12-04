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
     * @param string      $key     Identifier key (e.g. 'success', 'error', 'login_notice')
     * @param string      $message User-facing message content
     * @param string|null $type    Semantic type: 'success' | 'danger' | 'error' | 'warning' | 'info'.
     *                             Omitted: the key is used when it names a type
     *                             (flash_set('warning', ...) renders as a warning), else 'success'.
     */
    function flash_set(string $key, string $message, ?string $type = null): void
    {
        $knownTypes = ['success', 'danger', 'error', 'warning', 'info'];
        $normalizedType = $type ?? (in_array($key, $knownTypes, true) ? $key : 'success');

        // Normalize error/danger synonyms
        if ($normalizedType === 'error') {
            $normalizedType = 'danger';
        }

        $_SESSION['flash'][$key] = [
            'message' => $message,
            'type'    => $normalizedType,
        ];
    }
}

if (!function_exists('alert_type')) {
    /**
     * Normalise a message type to one of: success, danger, warning, info.
     * 'error' is a synonym for 'danger'; anything unknown becomes 'info'.
     */
    function alert_type(?string $type): string
    {
        $type = ($type === 'error') ? 'danger' : (string) $type;
        return in_array($type, ['success', 'danger', 'warning', 'info'], true) ? $type : 'info';
    }
}

if (!function_exists('render_alert')) {
    /**
     * Print one storefront-style alert (.alert .alert-{type}) with its icon and
     * a dismiss button. Prints nothing when $message is empty, so pages can call
     * it unconditionally: render_alert('danger', $error_message ?? '').
     *
     * Errors and warnings use role="alert" (announced at once); success and
     * info use role="status". The dismiss button is handled by script.js
     * ([data-dismiss="alert"]).
     */
    function render_alert(string $type, ?string $message): void
    {
        if ($message === null || trim($message) === '') {
            return;
        }
        $type = alert_type($type);
        $icon = [
            'success' => 'check-circle',
            'danger'  => 'alert-circle',
            'warning' => 'alert-triangle',
            'info'    => 'info',
        ][$type];
        $role = in_array($type, ['danger', 'warning'], true) ? 'alert' : 'status';
        $msg  = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        echo '<div class="alert alert-' . $type . '" role="' . $role . '">'
           . '<i data-lucide="' . $icon . '" width="17" height="17"></i>'
           . '<span class="alert__message">' . $msg . '</span>'
           . '<button type="button" class="alert__close" data-dismiss="alert" aria-label="Dismiss message">&times;</button>'
           . '</div>';
    }
}

if (!function_exists('render_storefront_alerts')) {
    /**
     * Render all queued flash messages with render_alert(), then clear them.
     * Used by storefront pages and the admin sign-in pages.
     */
    function render_storefront_alerts(): void
    {
        if (empty($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
            return;
        }
        foreach ($_SESSION['flash'] as $item) {
            render_alert((string) ($item['type'] ?? 'info'), (string) ($item['message'] ?? ''));
        }
        unset($_SESSION['flash']);
    }
}

if (!function_exists('render_flash_message')) {
    /**
     * Print one admin-portal flash (.flash .flash--{success|error|warning|info})
     * with a dismiss button. Prints nothing when $message is empty. The admin
     * footer script wires the close button and auto-hides success messages.
     */
    function render_flash_message(string $type, ?string $message): void
    {
        if ($message === null || trim($message) === '') {
            return;
        }
        $type      = alert_type($type);
        $adminType = ($type === 'danger') ? 'error' : $type;
        $role      = in_array($type, ['danger', 'warning'], true) ? 'alert' : 'status';
        $msg       = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        echo '<div class="flash flash--' . $adminType . '" role="' . $role . '">'
           . '<span class="flash__message">' . $msg . '</span>'
           . '<button type="button" class="flash__close" aria-label="Dismiss message">&times;</button>'
           . '</div>';
    }
}

if (!function_exists('render_flash')) {
    /**
     * Render all queued flash messages with render_flash_message(), then clear
     * them. Called once by admin/includes/views/header.php.
     */
    function render_flash(): void
    {
        if (empty($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
            return;
        }
        foreach ($_SESSION['flash'] as $item) {
            render_flash_message((string) ($item['type'] ?? 'info'), (string) ($item['message'] ?? ''));
        }
        unset($_SESSION['flash']);
    }
}

/* ===========================================================================
 * Field-level errors (UI/UX plan U2; handbook §3.3: each error under its field)
 * ========================================================================= */

if (!function_exists('field_error')) {
    /**
     * Print the error slot under one input: <div id="{inputId}-error">.
     * With messages it is visible; without, it is an empty hidden slot that
     * assets/js/forms.js fills in. forms.js also marks the input
     * (is-invalid, aria-invalid, aria-describedby) and focuses the first one.
     *
     * @param string               $inputId  The input's id attribute
     * @param string|string[]|null $messages One message or a list
     */
    function field_error(string $inputId, string|array|null $messages = []): void
    {
        $list = array_values(array_filter(
            array_map('strval', (array) $messages),
            static fn(string $m): bool => trim($m) !== ''
        ));
        $html = implode('<br>', array_map(
            static fn(string $m): string => htmlspecialchars($m, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            $list
        ));
        echo '<div class="field-error-msg' . ($list ? ' is-visible' : '') . '" id="'
           . htmlspecialchars($inputId . '-error', ENT_QUOTES, 'UTF-8') . '">'
           . '<i data-lucide="alert-circle"></i><span>' . $html . '</span></div>' . "\n";
    }
}

if (!function_exists('fix_fields_message')) {
    /** The one-line summary shown above a form whose fields have errors. */
    function fix_fields_message(int $count): string
    {
        return $count === 1
            ? 'Please fix the highlighted field.'
            : "Please fix the {$count} highlighted fields.";
    }
}

if (!function_exists('form_state_set')) {
    /**
     * Keep a form's field errors and typed values across a redirect (admin
     * handlers redirect after every POST). Read back once with form_state().
     * Never put passwords in $old.
     *
     * @param array<string, string[]> $errors field name => messages
     * @param array<string, string>   $old    field name => submitted value
     */
    function form_state_set(string $form, array $errors, array $old = []): void
    {
        $_SESSION['form_state'][$form] = ['errors' => $errors, 'old' => $old];
    }
}

if (!function_exists('form_state')) {
    /**
     * Read (and clear) what form_state_set() stored for $form. Returns
     * ['errors' => [...], 'old' => [...]], empty when nothing was stored.
     * Safe to call more than once per request.
     */
    function form_state(string $form): array
    {
        static $cache = [];
        if (!array_key_exists($form, $cache)) {
            $cache[$form] = $_SESSION['form_state'][$form] ?? ['errors' => [], 'old' => []];
            unset($_SESSION['form_state'][$form]);
        }
        return $cache[$form];
    }
}

/* ===========================================================================
 * Empty states (UI/UX plan U4)
 * ========================================================================= */

if (!function_exists('render_empty_state')) {
    /**
     * Print an admin empty state (.empty-state): a short title, an optional
     * line of help, and an optional action link. Use it when a list has
     * nothing in it yet; use render_no_matches() when filters emptied it.
     */
    function render_empty_state(
        string $title,
        string $desc = '',
        ?string $actionLabel = null,
        ?string $actionHref = null,
        bool $primaryAction = true
    ): void {
        $esc = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        echo '<div class="empty-state">'
           . '<p class="empty-state__title">' . $esc($title) . '</p>'
           . ($desc !== '' ? '<p class="empty-state__desc">' . $esc($desc) . '</p>' : '');
        if ($actionLabel !== null && $actionHref !== null) {
            echo '<a href="' . $esc($actionHref) . '" class="btn ' . ($primaryAction ? 'btn--primary' : 'btn--outline')
               . ' btn--sm">' . $esc($actionLabel) . '</a>';
        }
        echo "</div>\n";
    }
}

if (!function_exists('render_no_matches')) {
    /**
     * Print the "filtered to nothing" empty state: it names the search (if
     * any) and offers Clear filters. $things is plural, e.g. "products".
     */
    function render_no_matches(string $things, string $clearHref, string $search = ''): void
    {
        $title = ($search !== '')
            ? "No {$things} match \"{$search}\"."
            : "No {$things} match these filters.";
        render_empty_state($title, 'Try a different search, or clear the filters to see everything.',
            'Clear filters', $clearHref, false);
    }
}
