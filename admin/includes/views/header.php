<?php
declare(strict_types=1);

/**
 * admin/includes/views/header.php — Admin Dashboard Shell Header
 *
 * Included by every admin page after auth_guard.php.
 * Expected optional page variables:
 *   $page_title (string) - Page title in <title> and top bar
 *   $active_page (string) - Key identifying active navigation item
 */

// Determine active page identifier if not explicitly passed
if (!isset($active_page)) {
    $active_page = basename($_SERVER['PHP_SELF'], '.php');
}

$page_title_text = isset($page_title) ? $page_title . ' — ' . APP_NAME : APP_NAME;
$current_role    = $current_admin['role'] ?? 'admin';
$is_super_admin  = ($current_role === 'super_admin');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title><?= e($page_title_text) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(asset_url('../assets/css/ui.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('../assets/css/admin.css')) ?>">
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
</head>
<body class="admin-body">
<div class="admin-layout" id="admin-layout">

    <!-- ── Mobile Backdrop ── -->
    <div class="admin-sidebar-backdrop" id="sidebar-backdrop" aria-hidden="true"></div>

    <!-- ── Sidebar Navigation ── -->
    <aside class="admin-sidebar" id="admin-sidebar" aria-label="Main Navigation">
        <div class="admin-sidebar__header">
            <a href="overview.php" class="admin-sidebar__brand">
                <span class="admin-sidebar__logo-mark">GP</span>
                <div class="admin-sidebar__brand-text">
                    <span class="admin-sidebar__brand-name">GP Collective</span>
                    <span class="admin-sidebar__brand-badge">Admin Portal</span>
                </div>
            </a>
            <button type="button" class="admin-sidebar__close-btn" id="sidebar-close-btn" aria-label="Close navigation">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <line x1="18" y1="6" x2="6" y2="18"></line>
                    <line x1="6" y1="6" x2="18" y2="18"></line>
                </svg>
            </button>
        </div>

        <div class="admin-sidebar__campus-banner">
            <span class="campus-indicator campus-indicator--<?= strtolower($current_admin['campus'] ?? 'main') ?>">
                CSU <?= e($current_admin['campus'] ?? 'Main') ?> Campus
            </span>
        </div>

        <nav class="admin-sidebar__nav">
            <div class="nav-section-label">General</div>

            <a href="overview.php" class="nav-item <?= $active_page === 'overview' ? 'nav-item--active' : '' ?>">
                <svg class="nav-item__icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="3" y="3" width="7" height="7"></rect>
                    <rect x="14" y="3" width="7" height="7"></rect>
                    <rect x="14" y="14" width="7" height="7"></rect>
                    <rect x="3" y="14" width="7" height="7"></rect>
                </svg>
                <span class="nav-item__label">Overview</span>
            </a>

            <a href="orders.php" class="nav-item <?= $active_page === 'orders' ? 'nav-item--active' : '' ?>">
                <svg class="nav-item__icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="9" cy="21" r="1"></circle>
                    <circle cx="20" cy="21" r="1"></circle>
                    <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path>
                </svg>
                <span class="nav-item__label">Orders</span>
            </a>

            <div class="nav-section-label">Store Catalog</div>

            <a href="products.php" class="nav-item <?= $active_page === 'products' ? 'nav-item--active' : '' ?>">
                <svg class="nav-item__icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path>
                    <polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline>
                    <line x1="12" y1="22.08" x2="12" y2="12"></line>
                </svg>
                <span class="nav-item__label">Products</span>
            </a>

            <a href="categories.php" class="nav-item <?= $active_page === 'categories' ? 'nav-item--active' : '' ?>">
                <svg class="nav-item__icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"></path>
                    <line x1="7" y1="7" x2="7.01" y2="7"></line>
                </svg>
                <span class="nav-item__label">Categories</span>
            </a>

            <div class="nav-section-label">Community & Users</div>

            <a href="customers.php" class="nav-item <?= $active_page === 'customers' ? 'nav-item--active' : '' ?>">
                <svg class="nav-item__icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                    <circle cx="9" cy="7" r="4"></circle>
                    <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                    <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                </svg>
                <span class="nav-item__label">Customers</span>
            </a>

            <a href="reviews.php" class="nav-item <?= $active_page === 'reviews' ? 'nav-item--active' : '' ?>">
                <svg class="nav-item__icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon>
                </svg>
                <span class="nav-item__label">Reviews</span>
            </a>

            <div class="nav-section-label">Administration</div>

            <a href="admins.php" class="nav-item <?= $active_page === 'admins' ? 'nav-item--active' : '' ?>">
                <svg class="nav-item__icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                </svg>
                <span class="nav-item__label">Admin Management</span>
                <?php if ($is_super_admin): ?>
                    <span class="nav-item__pill">Root</span>
                <?php endif; ?>
            </a>

            <?php if ($is_super_admin): ?>
            <div class="nav-section-label">Security</div>

            <a href="monitoring.php" class="nav-item <?= $active_page === 'monitoring' ? 'nav-item--active' : '' ?>">
                <svg class="nav-item__icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                    <polyline points="9 12 11 14 15 10"></polyline>
                </svg>
                <span class="nav-item__label">Security Monitoring</span>
            </a>

            <a href="login_activity.php" class="nav-item <?= $active_page === 'login_activity' ? 'nav-item--active' : '' ?>">
                <svg class="nav-item__icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"></path>
                    <polyline points="10 17 15 12 10 7"></polyline>
                    <line x1="15" y1="12" x2="3" y2="12"></line>
                </svg>
                <span class="nav-item__label">Login Activity</span>
            </a>

            <a href="security_settings.php" class="nav-item <?= $active_page === 'security_settings' ? 'nav-item--active' : '' ?>">
                <svg class="nav-item__icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="3"></circle>
                    <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path>
                </svg>
                <span class="nav-item__label">Security Settings</span>
            </a>
            <?php endif; ?>

            <a href="change_password.php" class="nav-item <?= $active_page === 'change_password' ? 'nav-item--active' : '' ?>">
                <svg class="nav-item__icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                    <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                </svg>
                <span class="nav-item__label">Change Password</span>
            </a>
        </nav>

        <div class="admin-sidebar__footer">
            <div class="admin-user-profile">
                <div class="admin-user-profile__avatar">
                    <?= strtoupper(substr($current_admin['full_name'] ?? 'A', 0, 1)) ?>
                </div>
                <div class="admin-user-profile__details">
                    <div class="admin-user-profile__name"><?= e($current_admin['full_name'] ?? 'Admin') ?></div>
                    <div class="admin-user-profile__role"><?= role_badge($current_admin['role'] ?? 'admin') ?></div>
                </div>
            </div>
            <a href="logout.php" class="admin-sidebar__logout-link" title="Sign Out">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                    <polyline points="16 17 21 12 16 7"></polyline>
                    <line x1="21" y1="12" x2="9" y2="12"></line>
                </svg>
            </a>
        </div>
    </aside>

    <!-- ── Main Workspace Area ── -->
    <div class="admin-main-wrapper">
        <!-- ── Top Header Bar ── -->
        <header class="admin-topbar">
            <div class="admin-topbar__left">
                <button type="button" class="admin-topbar__toggle" id="sidebar-toggle-btn" aria-label="Toggle Navigation">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="3" y1="12" x2="21" y2="12"></line>
                        <line x1="3" y1="6" x2="21" y2="6"></line>
                        <line x1="3" y1="18" x2="21" y2="18"></line>
                    </svg>
                </button>
                <h1 class="admin-topbar__title"><?= e($page_title ?? 'Dashboard') ?></h1>
            </div>

            <div class="admin-topbar__right">
                <div class="admin-topbar__badges">
                    <?= campus_badge($current_admin['campus'] ?? 'Main') ?>
                    <?= role_badge($current_admin['role'] ?? 'admin') ?>
                </div>

                <div class="admin-topbar__user-chip">
                    <span class="user-chip__name"><?= e($current_admin['username'] ?? '') ?></span>
                </div>

                <a href="../index.php" target="_blank" class="btn btn--outline btn--sm" aria-label="Open storefront in a new tab">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M18 13v6a2 2 0 0 1-2-2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path>
                        <polyline points="15 3 21 3 21 9"></polyline>
                        <line x1="10" y1="14" x2="21" y2="3"></line>
                    </svg>
                    <span>Storefront ↗</span>
                </a>

                <a href="logout.php" class="btn btn--outline btn--sm btn--logout" aria-label="Sign out of admin">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                        <polyline points="16 17 21 12 16 7"></polyline>
                        <line x1="21" y1="12" x2="9" y2="12"></line>
                    </svg>
                    <span>Logout</span>
                </a>
            </div>
        </header>

        <!-- ── Page Content Container ── -->
        <main class="admin-main" id="main-content">
            <div class="admin-content-inner">
                <?php render_flash(); ?>
