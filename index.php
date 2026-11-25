<?php
require_once __DIR__ . '/includes/auth_guard.php';

// Session status check
$is_logged_in = !empty($_SESSION['user_id']);
$student_name = $_SESSION['full_name'] ?? 'Student';
$student_email = $_SESSION['email'] ?? '';
$student_campus = $_SESSION['campus'] ?? 'Main';
$student_course = $_SESSION['course'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GP Campus Merch &amp; Essentials — Caraga State University</title>
    <meta name="description" content="Official campus merchandise and everyday student essentials for CSU Main Campus (Ampayon) and CSU Cabadbaran Campus.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <link rel="stylesheet" href="assets/css/styles.css">
</head>
<body>

<!-- ── Announcement Top Bar ── -->
<div class="announcement-bar">
    <i data-lucide="graduation-cap" width="15" height="15"></i>
    <span>Official Store for Caraga State University Students &bull; Free Campus Pickup at CSU Main &amp; Cabadbaran</span>
</div>

<!-- ── Header / Navigation ── -->
<header class="main-header" id="top">
    <div class="header-container">
        
        <!-- Logo & Brand Title -->
        <a href="index.php" class="brand-link" title="GP Campus Merch & Essentials">
            <img src="assets/logo/gp-logo.png" alt="GP Collective Logo" class="header-logo">
            <div class="brand-text-group">
                <span class="brand-title">GP Collective</span>
                <span class="brand-subtitle">Merch &amp; Essentials</span>
            </div>
        </a>

        <!-- Desktop Navigation Links -->
        <nav>
            <ul class="nav-menu">
                <li><a href="index.php" class="nav-link active">Home</a></li>
                <li><a href="#shop" class="nav-link">Shop</a></li>
                <li><a href="#categories" class="nav-link">Categories</a></li>
                <li><a href="#essentials" class="nav-link">Essentials</a></li>
                <li><a href="#about" class="nav-link">About</a></li>
            </ul>
        </nav>

        <!-- Right Header Actions -->
        <div class="header-actions">
            <!-- Search Button -->
            <button type="button" class="icon-btn" onclick="openSearchModal()" title="Search merchandise" aria-label="Search">
                <i data-lucide="search" width="19" height="19"></i>
            </button>

            <!-- Shopping Cart Button -->
            <button type="button" class="icon-btn cart-nav-btn" onclick="openCartDrawer()" title="View Shopping Cart" aria-label="Cart">
                <i data-lucide="shopping-bag" width="19" height="19"></i>
                <span class="cart-badge" id="cart-badge-count">0</span>
            </button>

            <!-- Student Account Profile or Auth Buttons -->
            <?php if ($is_logged_in): ?>
                <div class="user-menu-wrap">
                    <button type="button" class="user-pill-btn" aria-label="User profile">
                        <div class="user-avatar"><?php echo strtoupper(substr($student_name, 0, 1)); ?></div>
                        <span class="user-name"><?php echo htmlspecialchars(explode(' ', $student_name)[0]); ?></span>
                        <i data-lucide="chevron-down" width="14" height="14" style="color:var(--green-dark);"></i>
                    </button>
                    <div class="account-dropdown">
                        <div class="dropdown-header-info">
                            <p><?php echo htmlspecialchars($student_name); ?></p>
                            <span class="campus-scope-pill" style="font-size:0.68rem;margin-top:0.25rem;display:inline-block;">
                                CSU <?php echo htmlspecialchars($student_campus); ?> Campus
                            </span>
                        </div>
                        <a href="change_password.php" class="dropdown-item">
                            <i data-lucide="key-round" width="15" height="15"></i> Change Password
                        </a>
                        <a href="logout.php" class="dropdown-item danger">
                            <i data-lucide="log-out" width="15" height="15"></i> Logout
                        </a>
                    </div>
                </div>
            <?php else: ?>
                <div style="display:flex;gap:0.5rem;align-items:center;">
                    <a href="login.php" class="btn btn-secondary" style="padding:0.45rem 1rem;font-size:0.85rem;">Log In</a>
                    <a href="register.php" class="btn btn-primary" style="padding:0.45rem 1.1rem;font-size:0.85rem;">Register</a>
                </div>
            <?php endif; ?>
        </div>

    </div>
</header>

<?php if (!empty($_SESSION['flash'])): ?>
    <div style="max-width: 1200px; margin: 1.25rem auto 0 auto; padding: 0 1.25rem;">
        <?php render_storefront_alerts(); ?>
    </div>
<?php endif; ?>

<!-- ── Hero Section ── -->
<section class="hero-section">
    <div class="hero-container">
        <!-- Hero Text Content -->
        <div class="hero-content">
            <div class="hero-badge">
                <i data-lucide="sparkles" width="14" height="14"></i>
                <span>Official CSU Student Store</span>
            </div>
            <h1 class="hero-title">Your Campus.<br>Your Essentials.</h1>
            <p class="hero-subtitle">
                Shop campus merchandise and everyday essentials made specifically for students of Caraga State University.
            </p>

            <div class="hero-actions">
                <a href="#shop" class="btn-hero-primary">
                    <span>Shop Now</span>
                    <i data-lucide="arrow-right" width="18" height="18"></i>
                </a>
                <a href="#categories" class="btn-hero-secondary">
                    <i data-lucide="grid" width="18" height="18"></i>
                    <span>Browse Categories</span>
                </a>
            </div>

            <div class="hero-campus-meta">
                <div class="meta-pill">
                    <i data-lucide="map-pin" width="15" height="15" style="color:var(--gold-light);"></i>
                    <span>CSU Main (Ampayon, Butuan)</span>
                </div>
                <div class="meta-pill">
                    <i data-lucide="map-pin" width="15" height="15" style="color:var(--gold-light);"></i>
                    <span>CSU Cabadbaran Campus</span>
                </div>
            </div>
        </div>

        <!-- Hero Visual Showcase -->
        <div class="hero-visual-wrap">
            <div class="hero-card-showcase">
                <div class="floating-badge badge-top">
                    <i data-lucide="award" width="18" height="18" style="color:var(--gold-dark);"></i>
                    <div>
                        <div style="font-size:0.7rem;text-transform:uppercase;color:var(--text-secondary);">Quality Guaranteed</div>
                        <div>Official CSU Gear</div>
                    </div>
                </div>

                <div class="hero-product-preview">
                    <span class="hero-prod-tag">Best Seller</span>
                    <svg width="220" height="180" viewBox="0 0 200 160" style="margin:0 auto 0.5rem;display:block;">
                        <rect width="200" height="160" rx="14" fill="#F4F1E8"/>
                        <!-- Hoodie SVG Graphic -->
                        <path d="M60 40 Q100 25 140 40 L165 75 L145 90 L135 75 L135 140 L65 140 L65 75 L55 90 L35 75 Z" fill="#2D6B1F"/>
                        <path d="M85 45 Q100 55 115 45 Q100 35 85 45" fill="#C8972A"/>
                        <text x="100" y="95" font-family="sans-serif" font-size="14" font-weight="bold" fill="#FFFFFF" text-anchor="middle">GP</text>
                    </svg>
                    <div class="hero-prod-name">GP Classic Campus Hoodie</div>
                    <div style="font-size:0.8rem;color:var(--text-secondary);margin-bottom:0.4rem;">Heavyweight Cotton &bull; Forest Green</div>
                    <div class="hero-prod-price">₱750.00</div>
                </div>

                <div class="floating-badge badge-bottom">
                    <i data-lucide="truck" width="18" height="18" style="color:var(--green);"></i>
                    <div>
                        <div style="font-size:0.7rem;text-transform:uppercase;color:var(--text-secondary);">Convenient Pickup</div>
                        <div>On-Campus Fulfillment</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ── Shop by Category ── -->
<section id="categories" class="section-wrapper">
    <div class="section-header-group">
        <span class="section-tag">Collections</span>
        <h2 class="section-title">Shop by Category</h2>
        <p class="section-subtitle">Explore student-focused campus collections tailored for your daily university life.</p>
    </div>

    <div class="category-grid">
        <!-- Category 1: Apparel -->
        <a href="#shop" onclick="filterCategory('apparel', null)" class="category-card">
            <div class="category-icon-box">
                <i data-lucide="shirt" width="30" height="30"></i>
            </div>
            <div>
                <h3 class="category-name">Apparel</h3>
                <div class="category-count">Hoodies, Tees &amp; Jackets</div>
            </div>
            <div class="category-btn">
                <span>View Products</span>
                <i data-lucide="arrow-right" width="14" height="14"></i>
            </div>
        </a>

        <!-- Category 2: School Supplies -->
        <a href="#shop" onclick="filterCategory('supplies', null)" class="category-card">
            <div class="category-icon-box">
                <i data-lucide="book-open" width="30" height="30"></i>
            </div>
            <div>
                <h3 class="category-name">School Supplies</h3>
                <div class="category-count">Notebooks, Pens &amp; Kits</div>
            </div>
            <div class="category-btn">
                <span>View Products</span>
                <i data-lucide="arrow-right" width="14" height="14"></i>
            </div>
        </a>

        <!-- Category 3: Bags -->
        <a href="#shop" onclick="filterCategory('bags', null)" class="category-card">
            <div class="category-icon-box">
                <i data-lucide="shopping-bag" width="30" height="30"></i>
            </div>
            <div>
                <h3 class="category-name">Bags</h3>
                <div class="category-count">Totes, Backpacks &amp; Pouches</div>
            </div>
            <div class="category-btn">
                <span>View Products</span>
                <i data-lucide="arrow-right" width="14" height="14"></i>
            </div>
        </a>

        <!-- Category 4: Accessories -->
        <a href="#shop" onclick="filterCategory('accessories', null)" class="category-card">
            <div class="category-icon-box">
                <i data-lucide="tag" width="30" height="30"></i>
            </div>
            <div>
                <h3 class="category-name">Accessories</h3>
                <div class="category-count">Lanyards, Pins &amp; ID Holders</div>
            </div>
            <div class="category-btn">
                <span>View Products</span>
                <i data-lucide="arrow-right" width="14" height="14"></i>
            </div>
        </a>

        <!-- Category 5: Campus Essentials -->
        <a href="#shop" onclick="filterCategory('essentials', null)" class="category-card">
            <div class="category-icon-box">
                <i data-lucide="coffee" width="30" height="30"></i>
            </div>
            <div>
                <h3 class="category-name">Campus Essentials</h3>
                <div class="category-count">Tumblers, Flasks &amp; Daily Gear</div>
            </div>
            <div class="category-btn">
                <span>View Products</span>
                <i data-lucide="arrow-right" width="14" height="14"></i>
            </div>
        </a>

        <!-- Category 6: Other Merchandise -->
        <a href="#shop" onclick="filterCategory('other', null)" class="category-card">
            <div class="category-icon-box">
                <i data-lucide="sparkles" width="30" height="30"></i>
            </div>
            <div>
                <h3 class="category-name">Other Merch</h3>
                <div class="category-count">Decals, Stickers &amp; Souvenirs</div>
            </div>
            <div class="category-btn">
                <span>View Products</span>
                <i data-lucide="arrow-right" width="14" height="14"></i>
            </div>
        </a>
    </div>
</section>

<!-- ── Featured Products Grid ── -->
<section id="shop" class="section-wrapper" style="background:var(--white);border-top:1px solid var(--border-color);border-bottom:1px solid var(--border-color);">
    <div class="section-header-group">
        <span class="section-tag">Popular Items</span>
        <h2 class="section-title">Featured Products</h2>
        <p class="section-subtitle">Browse quality merchandise and essentials chosen by students across both campuses.</p>
    </div>

    <!-- Category Filter Tabs -->
    <div class="product-filter-tabs">
        <button type="button" class="tab-btn active" onclick="filterCategory('all', this)">All Products</button>
        <button type="button" class="tab-btn" onclick="filterCategory('apparel', this)">Apparel</button>
        <button type="button" class="tab-btn" onclick="filterCategory('supplies', this)">School Supplies</button>
        <button type="button" class="tab-btn" onclick="filterCategory('bags', this)">Bags</button>
        <button type="button" class="tab-btn" onclick="filterCategory('accessories', this)">Accessories</button>
        <button type="button" class="tab-btn" onclick="filterCategory('essentials', this)">Essentials</button>
    </div>

    <!-- Products Grid -->
    <div class="products-grid" id="products-container">
        
        <!-- Product 1: GP Hoodie -->
        <div class="product-card" data-category="apparel">
            <div class="product-img-wrap">
                <span class="product-badge-tag bestseller">Best Seller</span>
                <svg width="180" height="150" viewBox="0 0 200 160">
                    <rect width="200" height="160" rx="10" fill="#F4F1E8"/>
                    <path d="M60 35 Q100 20 140 35 L165 70 L145 85 L135 70 L135 140 L65 140 L65 70 L55 85 L35 70 Z" fill="#2D6B1F"/>
                    <circle cx="100" cy="85" r="22" fill="#C8972A"/>
                    <text x="100" y="90" font-family="sans-serif" font-size="12" font-weight="bold" fill="#FFFFFF" text-anchor="middle">GP</text>
                </svg>
            </div>
            <div class="product-details">
                <div class="product-meta-row">
                    <span class="product-category-lbl">Apparel</span>
                    <span class="campus-scope-pill">Main &amp; Cabadbaran</span>
                </div>
                <h3 class="product-title">GP Official Campus Hoodie</h3>
                <div class="product-rating">★ 4.9 &bull; <span>(128 reviews)</span></div>
                <div class="product-variants-row">
                    <span class="variant-chip">Size: S, M, L, XL</span>
                    <span class="variant-chip">Forest Green</span>
                </div>
                <div class="product-bottom-row">
                    <div class="product-price-box">
                        <span class="product-price">₱750.00</span>
                        <span class="stock-status">✓ In Stock</span>
                    </div>
                    <div class="product-actions-btn-group">
                        <button type="button" class="btn-quick-view" onclick="openQuickView('GP Official Campus Hoodie', '750', 'Apparel', 'Cozy heavyweight cotton blend campus hoodie with gold GP Collective embroidery.', 'Best Seller')" title="Quick View">
                            <i data-lucide="eye" width="16" height="16"></i>
                        </button>
                        <button type="button" class="btn-add-cart" onclick="addToCart('gp-hoodie', 'GP Official Campus Hoodie', 750, 'M / Forest Green')">
                            <i data-lucide="plus" width="15" height="15"></i> Add
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Product 2: CSU Gold Crest Classic Tee -->
        <div class="product-card" data-category="apparel">
            <div class="product-img-wrap">
                <span class="product-badge-tag new">New Arrival</span>
                <svg width="180" height="150" viewBox="0 0 200 160">
                    <rect width="200" height="160" rx="10" fill="#F4F1E8"/>
                    <path d="M50 40 Q100 28 150 40 L170 70 L145 80 L135 65 L135 140 L65 140 L65 65 L55 80 L30 70 Z" fill="#1A1A18"/>
                    <path d="M85 70 H115 V100 H85 Z" fill="#C8972A"/>
                    <text x="100" y="90" font-family="sans-serif" font-size="11" font-weight="bold" fill="#FFFFFF" text-anchor="middle">CSU</text>
                </svg>
            </div>
            <div class="product-details">
                <div class="product-meta-row">
                    <span class="product-category-lbl">Apparel</span>
                    <span class="campus-scope-pill">Main &amp; Cabadbaran</span>
                </div>
                <h3 class="product-title">CSU Gold Crest Classic Tee</h3>
                <div class="product-rating">★ 4.8 &bull; <span>(94 reviews)</span></div>
                <div class="product-variants-row">
                    <span class="variant-chip">Size: XS to XL</span>
                    <span class="variant-chip">Black / Gold</span>
                </div>
                <div class="product-bottom-row">
                    <div class="product-price-box">
                        <span class="product-price">₱380.00</span>
                        <span class="stock-status">✓ In Stock</span>
                    </div>
                    <div class="product-actions-btn-group">
                        <button type="button" class="btn-quick-view" onclick="openQuickView('CSU Gold Crest Classic Tee', '380', 'Apparel', '100% breathable premium cotton graphic t-shirt featuring official CSU gold emblem.', 'New Arrival')" title="Quick View">
                            <i data-lucide="eye" width="16" height="16"></i>
                        </button>
                        <button type="button" class="btn-add-cart" onclick="addToCart('csu-classic-tee', 'CSU Gold Crest Classic Tee', 380, 'L / Black')">
                            <i data-lucide="plus" width="15" height="15"></i> Add
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Product 3: GP Heavy Canvas Tote Bag -->
        <div class="product-card" data-category="bags">
            <div class="product-img-wrap">
                <span class="product-badge-tag essential">Essential</span>
                <svg width="180" height="150" viewBox="0 0 200 160">
                    <rect width="200" height="160" rx="10" fill="#F4F1E8"/>
                    <path d="M80 30 Q100 15 120 30 L120 50 H80 Z" fill="none" stroke="#2D6B1F" stroke-width="6"/>
                    <rect x="60" y="50" width="80" height="90" rx="6" fill="#EDE4CE" stroke="#C8972A" stroke-width="2"/>
                    <circle cx="100" cy="90" r="18" fill="#2D6B1F"/>
                    <text x="100" y="94" font-family="sans-serif" font-size="10" font-weight="bold" fill="#FFFFFF" text-anchor="middle">GP</text>
                </svg>
            </div>
            <div class="product-details">
                <div class="product-meta-row">
                    <span class="product-category-lbl">Bags</span>
                    <span class="campus-scope-pill">Main &amp; Cabadbaran</span>
                </div>
                <h3 class="product-title">GP Heavy Canvas Tote Bag</h3>
                <div class="product-rating">★ 4.9 &bull; <span>(156 reviews)</span></div>
                <div class="product-variants-row">
                    <span class="variant-chip">Natural Cream</span>
                    <span class="variant-chip">Laptop Pocket</span>
                </div>
                <div class="product-bottom-row">
                    <div class="product-price-box">
                        <span class="product-price">₱290.00</span>
                        <span class="stock-status">✓ In Stock</span>
                    </div>
                    <div class="product-actions-btn-group">
                        <button type="button" class="btn-quick-view" onclick="openQuickView('GP Heavy Canvas Tote Bag', '290', 'Bags', 'Durable heavy-duty canvas tote with interior laptop compartment and magnetic closure.', 'Essential')" title="Quick View">
                            <i data-lucide="eye" width="16" height="16"></i>
                        </button>
                        <button type="button" class="btn-add-cart" onclick="addToCart('gp-canvas-tote', 'GP Heavy Canvas Tote Bag', 290, 'Natural Cream')">
                            <i data-lucide="plus" width="15" height="15"></i> Add
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Product 4: CSU Grid Notebook Set -->
        <div class="product-card" data-category="supplies">
            <div class="product-img-wrap">
                <span class="product-badge-tag bestseller">Best Seller</span>
                <svg width="180" height="150" viewBox="0 0 200 160">
                    <rect width="200" height="160" rx="10" fill="#F4F1E8"/>
                    <rect x="65" y="30" width="70" height="100" rx="4" fill="#2D6B1F"/>
                    <line x1="75" y1="30" x2="75" y2="130" stroke="#C8972A" stroke-width="4"/>
                    <text x="105" y="80" font-family="sans-serif" font-size="11" font-weight="bold" fill="#E6B84A" text-anchor="middle">NOTEBOOK</text>
                </svg>
            </div>
            <div class="product-details">
                <div class="product-meta-row">
                    <span class="product-category-lbl">Supplies</span>
                    <span class="campus-scope-pill">Main &amp; Cabadbaran</span>
                </div>
                <h3 class="product-title">CSU Premium Grid Notebook &amp; Pen</h3>
                <div class="product-rating">★ 4.9 &bull; <span>(210 reviews)</span></div>
                <div class="product-variants-row">
                    <span class="variant-chip">100 GSM Paper</span>
                    <span class="variant-chip">Hardbound</span>
                </div>
                <div class="product-bottom-row">
                    <div class="product-price-box">
                        <span class="product-price">₱180.00</span>
                        <span class="stock-status">✓ In Stock</span>
                    </div>
                    <div class="product-actions-btn-group">
                        <button type="button" class="btn-quick-view" onclick="openQuickView('CSU Premium Grid Notebook & Pen', '180', 'Supplies', 'High quality 100 GSM dotted/grid journal notebook with smooth gel pen.', 'Best Seller')" title="Quick View">
                            <i data-lucide="eye" width="16" height="16"></i>
                        </button>
                        <button type="button" class="btn-add-cart" onclick="addToCart('csu-grid-notebook', 'CSU Premium Grid Notebook & Pen', 180, 'Forest Green')">
                            <i data-lucide="plus" width="15" height="15"></i> Add
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Product 5: GP Insulated Tumbler -->
        <div class="product-card" data-category="essentials">
            <div class="product-img-wrap">
                <span class="product-badge-tag essential">Essential</span>
                <svg width="180" height="150" viewBox="0 0 200 160">
                    <rect width="200" height="160" rx="10" fill="#F4F1E8"/>
                    <rect x="80" y="30" width="40" height="105" rx="10" fill="#1A3D10"/>
                    <rect x="76" y="25" width="48" height="12" rx="4" fill="#C8972A"/>
                    <text x="100" y="85" font-family="sans-serif" font-size="10" font-weight="bold" fill="#FFFFFF" text-anchor="middle">GP</text>
                </svg>
            </div>
            <div class="product-details">
                <div class="product-meta-row">
                    <span class="product-category-lbl">Essentials</span>
                    <span class="campus-scope-pill">Main &amp; Cabadbaran</span>
                </div>
                <h3 class="product-title">GP Stainless Insulated Tumbler (750ml)</h3>
                <div class="product-rating">★ 5.0 &bull; <span>(182 reviews)</span></div>
                <div class="product-variants-row">
                    <span class="variant-chip">12hr Cold / 8hr Hot</span>
                    <span class="variant-chip">BPA-Free</span>
                </div>
                <div class="product-bottom-row">
                    <div class="product-price-box">
                        <span class="product-price">₱450.00</span>
                        <span class="stock-status">✓ In Stock</span>
                    </div>
                    <div class="product-actions-btn-group">
                        <button type="button" class="btn-quick-view" onclick="openQuickView('GP Stainless Insulated Tumbler (750ml)', '450', 'Essentials', 'Double-wall vacuum insulated stainless steel water bottle keeps drinks ice-cold all day.', 'Essential')" title="Quick View">
                            <i data-lucide="eye" width="16" height="16"></i>
                        </button>
                        <button type="button" class="btn-add-cart" onclick="addToCart('gp-tumbler', 'GP Stainless Insulated Tumbler (750ml)', 450, 'Forest Green')">
                            <i data-lucide="plus" width="15" height="15"></i> Add
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Product 6: CSU Official Lanyard -->
        <div class="product-card" data-category="accessories">
            <div class="product-img-wrap">
                <span class="product-badge-tag bestseller">Best Seller</span>
                <svg width="180" height="150" viewBox="0 0 200 160">
                    <rect width="200" height="160" rx="10" fill="#F4F1E8"/>
                    <path d="M70 20 L100 100 L130 20" fill="none" stroke="#2D6B1F" stroke-width="12"/>
                    <rect x="85" y="100" width="30" height="40" rx="4" fill="#C8972A"/>
                    <text x="100" y="125" font-family="sans-serif" font-size="9" font-weight="bold" fill="#FFFFFF" text-anchor="middle">ID</text>
                </svg>
            </div>
            <div class="product-details">
                <div class="product-meta-row">
                    <span class="product-category-lbl">Accessories</span>
                    <span class="campus-scope-pill">Main &amp; Cabadbaran</span>
                </div>
                <h3 class="product-title">CSU Official Lanyard &amp; Card Holder</h3>
                <div class="product-rating">★ 4.9 &bull; <span>(320 reviews)</span></div>
                <div class="product-variants-row">
                    <span class="variant-chip">Sublimated Satin</span>
                    <span class="variant-chip">Clear Case</span>
                </div>
                <div class="product-bottom-row">
                    <div class="product-price-box">
                        <span class="product-price">₱95.00</span>
                        <span class="stock-status">✓ In Stock</span>
                    </div>
                    <div class="product-actions-btn-group">
                        <button type="button" class="btn-quick-view" onclick="openQuickView('CSU Official Lanyard & Card Holder', '95', 'Accessories', 'Official premium woven campus lanyard with metal breakaway hook and rigid ID sleeve.', 'Best Seller')" title="Quick View">
                            <i data-lucide="eye" width="16" height="16"></i>
                        </button>
                        <button type="button" class="btn-add-cart" onclick="addToCart('csu-lanyard', 'CSU Official Lanyard & Card Holder', 95, 'Green/Gold Ribbon')">
                            <i data-lucide="plus" width="15" height="15"></i> Add
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Product 7: GP Drawstring Backpack -->
        <div class="product-card" data-category="bags">
            <div class="product-img-wrap">
                <span class="product-badge-tag new">New Arrival</span>
                <svg width="180" height="150" viewBox="0 0 200 160">
                    <rect width="200" height="160" rx="10" fill="#F4F1E8"/>
                    <path d="M60 40 Q100 25 140 40 L150 135 Q100 145 50 135 Z" fill="#1F4D15"/>
                    <circle cx="100" cy="85" r="16" fill="#C8972A"/>
                    <text x="100" y="89" font-family="sans-serif" font-size="10" font-weight="bold" fill="#FFFFFF" text-anchor="middle">GP</text>
                </svg>
            </div>
            <div class="product-details">
                <div class="product-meta-row">
                    <span class="product-category-lbl">Bags</span>
                    <span class="campus-scope-pill">Main &amp; Cabadbaran</span>
                </div>
                <h3 class="product-title">GP Campus Drawstring Backpack</h3>
                <div class="product-rating">★ 4.7 &bull; <span>(62 reviews)</span></div>
                <div class="product-variants-row">
                    <span class="variant-chip">Water-Resistant</span>
                    <span class="variant-chip">Zip Pocket</span>
                </div>
                <div class="product-bottom-row">
                    <div class="product-price-box">
                        <span class="product-price">₱220.00</span>
                        <span class="stock-status">✓ In Stock</span>
                    </div>
                    <div class="product-actions-btn-group">
                        <button type="button" class="btn-quick-view" onclick="openQuickView('GP Campus Drawstring Backpack', '220', 'Bags', 'Lightweight water-resistant nylon drawstring bag for PE gear and campus errands.', 'New Arrival')" title="Quick View">
                            <i data-lucide="eye" width="16" height="16"></i>
                        </button>
                        <button type="button" class="btn-add-cart" onclick="addToCart('gp-drawstring', 'GP Campus Drawstring Backpack', 220, 'Dark Green')">
                            <i data-lucide="plus" width="15" height="15"></i> Add
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Product 8: CSU Student Sticker Pack -->
        <div class="product-card" data-category="other">
            <div class="product-img-wrap">
                <span class="product-badge-tag new">New Arrival</span>
                <svg width="180" height="150" viewBox="0 0 200 160">
                    <rect width="200" height="160" rx="10" fill="#F4F1E8"/>
                    <circle cx="75" cy="80" r="28" fill="#2D6B1F"/>
                    <rect x="115" y="55" width="45" height="45" rx="8" fill="#C8972A"/>
                    <text x="75" y="85" font-family="sans-serif" font-size="10" font-weight="bold" fill="#FFFFFF" text-anchor="middle">CSU</text>
                    <text x="137" y="82" font-family="sans-serif" font-size="10" font-weight="bold" fill="#FFFFFF" text-anchor="middle">GP</text>
                </svg>
            </div>
            <div class="product-details">
                <div class="product-meta-row">
                    <span class="product-category-lbl">Other Merch</span>
                    <span class="campus-scope-pill">Main &amp; Cabadbaran</span>
                </div>
                <h3 class="product-title">CSU Student Waterproof Sticker Pack (5-pc)</h3>
                <div class="product-rating">★ 4.9 &bull; <span>(140 reviews)</span></div>
                <div class="product-variants-row">
                    <span class="variant-chip">Vinyl Waterproof</span>
                    <span class="variant-chip">Laptop &amp; Flask</span>
                </div>
                <div class="product-bottom-row">
                    <div class="product-price-box">
                        <span class="product-price">₱65.00</span>
                        <span class="stock-status">✓ In Stock</span>
                    </div>
                    <div class="product-actions-btn-group">
                        <button type="button" class="btn-quick-view" onclick="openQuickView('CSU Student Waterproof Sticker Pack (5-pc)', '65', 'Other Merch', 'Set of 5 premium vinyl matte die-cut stickers for laptops, tumblers, and notebooks.', 'New Arrival')" title="Quick View">
                            <i data-lucide="eye" width="16" height="16"></i>
                        </button>
                        <button type="button" class="btn-add-cart" onclick="addToCart('csu-sticker-pack', 'CSU Student Waterproof Sticker Pack (5-pc)', 65, '5-Piece Set')">
                            <i data-lucide="plus" width="15" height="15"></i> Add
                        </button>
                    </div>
                </div>
            </div>
        </div>

    </div>
</section>

<!-- ── Student Essentials Section ── -->
<section id="essentials" class="section-wrapper">
    <div class="essentials-banner">
        <div style="text-align:center;max-width:620px;margin:0 auto;">
            <span class="section-tag" style="background:#EAF5E8;color:var(--green-dark);">Campus Life</span>
            <h2 class="section-title">Everything You Need for Campus Life</h2>
            <p class="section-subtitle">
                From early morning lectures to late-night study sessions — stay equipped with quality gear built specifically for student convenience.
            </p>
        </div>

        <div class="essentials-grid">
            <div class="essential-card">
                <div class="essential-icon">
                    <i data-lucide="book-marked" width="26" height="26"></i>
                </div>
                <h4>Academic Supplies</h4>
                <p>High-grade notebooks, smooth gel pens, document holders, and course study kits ready for exams.</p>
            </div>

            <div class="essential-card">
                <div class="essential-icon">
                    <i data-lucide="shirt" width="26" height="26"></i>
                </div>
                <h4>Everyday Apparel</h4>
                <p>Comfortable campus hoodies and breathable cotton tees designed for air-conditioned lecture halls.</p>
            </div>

            <div class="essential-card">
                <div class="essential-icon">
                    <i data-lucide="package-check" width="26" height="26"></i>
                </div>
                <h4>Daily Carry Essentials</h4>
                <p>Insulated tumblers, heavy-duty canvas totes, lanyard ID holders, and durable drawstring bags.</p>
            </div>
        </div>
    </div>
</section>

<!-- ── Why Shop With GP? ── -->
<section id="about" class="section-wrapper">
    <div class="section-header-group">
        <span class="section-tag">Student Benefits</span>
        <h2 class="section-title">Why Shop With GP?</h2>
        <p class="section-subtitle">Created specifically for Caraga State University students to make purchasing campus gear effortless.</p>
    </div>

    <div class="why-us-grid">
        <div class="why-card">
            <div class="why-icon">
                <i data-lucide="graduation-cap" width="24" height="24"></i>
            </div>
            <h4>Student-Focused</h4>
            <p>Designed and curated specifically around CSU student routines and academic needs.</p>
        </div>

        <div class="why-card">
            <div class="why-icon">
                <i data-lucide="mouse-pointer-click" width="24" height="24"></i>
            </div>
            <h4>Easy Online Order</h4>
            <p>Order in seconds using your official school email account with automatic campus scoping.</p>
        </div>

        <div class="why-card">
            <div class="why-icon">
                <i data-lucide="shield-check" width="24" height="24"></i>
            </div>
            <h4>Quality Guarantee</h4>
            <p>Official university merchandise with durable fabrics, strong prints, and quality supplies.</p>
        </div>

        <div class="why-card">
            <div class="why-icon">
                <i data-lucide="truck" width="24" height="24"></i>
            </div>
            <h4>Campus Pickup</h4>
            <p>Convenient order status tracking and direct pickup on your designated campus.</p>
        </div>

        <div class="why-card">
            <div class="why-icon">
                <i data-lucide="building-2" width="24" height="24"></i>
            </div>
            <h4>Dual Campus Support</h4>
            <p>Scoped specifically for CSU Main Campus (Ampayon) &amp; CSU Cabadbaran Campus.</p>
        </div>
    </div>
</section>

<!-- ── Shopping Cart Drawer ── -->
<div class="drawer-backdrop" id="drawer-backdrop" onclick="closeCartDrawer()"></div>
<aside class="cart-drawer" id="cart-drawer">
    <div class="drawer-header">
        <h3><i data-lucide="shopping-bag" width="20" height="20"></i> My Shopping Cart</h3>
        <button type="button" class="close-drawer-btn" onclick="closeCartDrawer()">&times;</button>
    </div>
    <div class="drawer-body">
        <div class="cart-items-list" id="cart-items-list">
            <!-- Items rendered via JS -->
        </div>
    </div>
    <div class="drawer-footer">
        <div class="subtotal-row">
            <span>Subtotal:</span>
            <span id="cart-subtotal-val" style="color:var(--green-dark);">₱0.00</span>
        </div>
        <p style="font-size:0.78rem;color:var(--text-secondary);margin-bottom:1rem;">
            * Campus fulfillment pickup available at your registered CSU campus.
        </p>
        <?php if ($is_logged_in): ?>
            <a href="dashboard.php" class="btn btn-primary btn-block" style="text-align:center;">Proceed to Checkout</a>
        <?php else: ?>
            <a href="login.php" class="btn btn-primary btn-block" style="text-align:center;">Log In to Checkout</a>
        <?php endif; ?>
    </div>
</aside>

<!-- ── Quick View Modal ── -->
<div class="modal-overlay" id="quick-view-modal">
    <div class="modal-card">
        <button type="button" class="close-modal-btn" onclick="closeQuickView()">&times;</button>
        <div style="display:flex;gap:1.5rem;flex-wrap:wrap;align-items:center;">
            <div style="flex:1;min-width:200px;background:var(--bg-subtle);border-radius:14px;padding:2rem;text-align:center;">
                <i data-lucide="shopping-bag" width="60" height="60" style="color:var(--green);"></i>
            </div>
            <div style="flex:1.5;min-width:240px;">
                <span id="qv-category" class="product-category-lbl">CATEGORY</span>
                <h2 id="qv-title" class="product-title" style="font-size:1.5rem;margin:0.25rem 0 0.5rem;">Product Name</h2>
                <div id="qv-price" class="product-price" style="font-size:1.35rem;margin-bottom:0.85rem;">₱0.00</div>
                <p id="qv-desc" style="font-size:0.88rem;color:var(--text-secondary);line-height:1.5;margin-bottom:1.25rem;"></p>
                <div style="display:flex;gap:0.75rem;">
                    <button type="button" id="qv-add-btn" class="btn btn-primary" style="flex:1;">
                        <i data-lucide="shopping-bag" width="16" height="16"></i> Add to Cart
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ── Live Search Modal ── -->
<div class="modal-overlay" id="search-modal">
    <div class="modal-card" style="max-width:520px;">
        <button type="button" class="close-modal-btn" onclick="closeSearchModal()">&times;</button>
        <h3 style="font-family:var(--font-display);font-size:1.2rem;margin-bottom:1rem;">Search Campus Store</h3>
        <div class="input-wrapper" style="margin-bottom:1rem;">
            <input type="text" id="search-input" class="form-control" placeholder="Search hoodies, notebooks, lanyards..." oninput="handleLiveSearch()">
        </div>
        <div id="search-results-list" style="max-height:300px;overflow-y:auto;">
            <p style="color:var(--text-secondary);font-size:0.85rem;">Start typing to search campus products...</p>
        </div>
    </div>
</div>

<!-- ── Main Footer ── -->
<footer class="main-footer">
    <div class="footer-container">
        <!-- Brand Column -->
        <div>
            <img src="assets/logo/gp-logo.png" alt="GP Collective Logo" class="footer-brand-logo">
            <div style="font-family:var(--font-display);font-size:1.2rem;font-weight:800;color:var(--white);margin-bottom:0.25rem;">
                GP Campus Merch &amp; Essentials
            </div>
            <p class="footer-brand-desc">
                The official online merchandise and student essentials store for Caraga State University. Empowering student life across both campuses.
            </p>
        </div>

        <!-- Quick Links -->
        <div class="footer-col">
            <h4>Quick Links</h4>
            <ul class="footer-links">
                <li><a href="index.php">Home</a></li>
                <li><a href="#shop">Shop Merchandise</a></li>
                <li><a href="#categories">Category Collections</a></li>
                <li><a href="#essentials">Student Essentials</a></li>
                <li><a href="#about">Why Shop With GP</a></li>
            </ul>
        </div>

        <!-- Student Account -->
        <div class="footer-col">
            <h4>Student Services</h4>
            <ul class="footer-links">
                <?php if ($is_logged_in): ?>
                    <li><a href="logout.php">Sign Out</a></li>
                <?php else: ?>
                    <li><a href="login.php">Student Login</a></li>
                    <li><a href="register.php">Student Registration</a></li>
                <?php endif; ?>
                <li><a href="admin/login.php">Staff / Admin Access</a></li>
            </ul>
        </div>

        <!-- Campus Info -->
        <div class="footer-col">
            <h4>Campus Locations</h4>
            <div class="footer-campus-info">
                <strong style="color:var(--gold-light);">CSU Main Campus</strong><br>
                Ampayon, Butuan City, Agusan del Norte 8600
            </div>
            <div class="footer-campus-info" style="margin-top:1rem;">
                <strong style="color:var(--gold-light);">CSU Cabadbaran Campus</strong><br>
                T. Curato St, Cabadbaran City, Agusan del Norte 8605
            </div>
        </div>
    </div>

    <div class="footer-bottom">
        <div>&copy; <?php echo date('Y'); ?> GP Campus Merch &amp; Essentials. Caraga State University. All rights reserved.</div>
        <div style="display:flex;gap:1rem;">
            <span>Official Student Store</span> &bull; <span>Privacy Policy</span> &bull; <span>Terms of Service</span>
        </div>
    </div>
</footer>

<script src="assets/js/script.js"></script>
<script>lucide.createIcons();</script>
</body>
</html>
