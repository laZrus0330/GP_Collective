<?php
declare(strict_types=1);

/**
 * includes/views/head.php — Shared <head> for standalone pages
 * ─────────────────────────────────────────────────────────────────────────────
 * Used by the storefront pages and the admin sign-in pages (login, invite
 * registration, OTP). Admin dashboard pages use admin/includes/views/header.php.
 *
 * Set before including:
 *   $page_title       (string)   Plain text; escaped here.
 *   $page_stylesheet  (string)   e.g. 'assets/css/styles.css' or '../assets/css/admin.css'
 *   $page_fonts       (string[]) Google Fonts families, e.g. 'Inter:wght@400;500;600;700'
 *   $page_description (string, optional)
 *   $page_extra_css   (string[], optional) more stylesheets, e.g. login.css
 *
 * ui.css (shared type, surfaces and focus styles) is loaded first,
 * from the same folder as $page_stylesheet.
 *
 * Requires includes/core/security.php (for e()).
 */

$page_fonts = $page_fonts ?? ['Plus+Jakarta+Sans:wght@500;600;700;800', 'Inter:wght@400;500;600;700'];
$css_dir    = dirname($page_stylesheet);
$page_css   = array_merge([$css_dir . '/ui.css', $page_stylesheet], $page_extra_css ?? []);
$fonts_url  = 'https://fonts.googleapis.com/css2?family=' . implode('&family=', $page_fonts) . '&display=swap';
?>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($page_title) ?></title>
<?php if (!empty($page_description)): ?>
    <meta name="description" content="<?= e($page_description) ?>">
<?php endif; ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="<?= e($fonts_url) ?>" rel="stylesheet">
    <script src="https://unpkg.com/lucide@1.76.0/dist/umd/lucide.min.js"></script>
<?php if (isset($GLOBALS['session_ends_in'])): ?>
    <script>
        // Session ends in <?= (int) $GLOBALS['session_ends_in'] ?> s: load the page again then, and the
        // server signs the person out with its message (GET, so no form is resent).
        setTimeout(function () { window.location.replace(window.location.href.split('#')[0]); },
                   <?= (int) $GLOBALS['session_ends_in'] * 1000 + 1000 ?>);
        // A page brought back by Back/Forward from the browser's memory is
        // loaded again from the server, which sends a signed-out person to login.
        window.addEventListener('pageshow', function (e) { if (e.persisted) { window.location.reload(); } });
    </script>
<?php endif; ?>
<?php foreach ($page_css as $css): ?>
    <link rel="stylesheet" href="<?= e(asset_url($css)) ?>">
<?php endforeach; ?>
</head>
