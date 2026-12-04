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
 *
 * Requires includes/core/security.php (for e()).
 */

$page_fonts = $page_fonts ?? ['Inter:wght@400;500;600;700', 'Playfair+Display:wght@700'];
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
    <link rel="stylesheet" href="<?= e($page_stylesheet) ?>">
</head>
