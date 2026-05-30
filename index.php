<?php
session_start();
require_once 'db.php';
require_once 'functions.php';

if (!$conn) {
    die("Database connection failed. Please try again later.");
}

// User Session
$isLogged = isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
$fullname = $isLogged ? sanitize($_SESSION['fullname']) : '';
$unread_count = 0;
if ($isLogged) {
    $unread_count = getUnreadMessageCount($conn, $_SESSION['user_id']);
}

// Search & Filter
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';
$category_filter = isset($_GET['category']) ? $_GET['category'] : '';

$sql = "SELECT i.*, u.fullname as owner_name,
        (SELECT AVG(rating) FROM reviews WHERE item_id = i.id) as avg_rating
        FROM items i 
        JOIN users u ON i.user_id = u.id 
        WHERE i.is_available = 1";
if ($search_query) {
    $search_query = mysqli_real_escape_string($conn, $search_query);
    $sql .= " AND (i.name LIKE '%$search_query%' OR i.description LIKE '%$search_query%' OR i.location LIKE '%$search_query%')";
}
if ($category_filter) {
    $category_filter = mysqli_real_escape_string($conn, $category_filter);
    $sql .= " AND i.category = '$category_filter'";
}
$sql .= " ORDER BY i.created_at DESC LIMIT 12";
$items_result = mysqli_query($conn, $sql);

// Statistics
$total_items = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as count FROM items WHERE is_available = 1"))['count'];
$total_users = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as count FROM users"))['count'];
$total_rentals = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as count FROM rental_requests WHERE status IN ('approved', 'completed')"))['count'];

// Categories
$categories = [
    'tools' => ['name' => 'Tools', 'icon' => 'tools', 'color' => '#f59e0b'],
    'electronics' => ['name' => 'Electronics', 'icon' => 'tv', 'color' => '#3b82f6'],
    'furniture' => ['name' => 'Furniture', 'icon' => 'couch', 'color' => '#8b5cf6'],
    'sports' => ['name' => 'Sports', 'icon' => 'basketball-ball', 'color' => '#10b981'],
    'outdoor' => ['name' => 'Outdoor', 'icon' => 'campground', 'color' => '#14b8a6'],
    'clothing' => ['name' => 'Clothing', 'icon' => 'tshirt', 'color' => '#ec4899'],
    'vehicles' => ['name' => 'Vehicles', 'icon' => 'car', 'color' => '#6b7280'],
    'party' => ['name' => 'Party', 'icon' => 'glass-cheers', 'color' => '#f43f5e']
];

foreach ($categories as $key => $cat) {
    $cat_count = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as count FROM items WHERE category = '$key' AND is_available = 1"))['count'];
    $categories[$key]['count'] = $cat_count;
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Rentify - Modern Rental Marketplace in Nepal</title>
    <meta name="description" content="Rent everything you need in Nepal. Modern, fast, and secure rental marketplace.">
    
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    
    <style>
        .gradient-text {
            background: linear-gradient(135deg, #3b82f6, #8b5cf6);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }
        .counter-number {
            display: inline-block;
        }
    </style>
</head>
<body>
    <div class="scroll-progress" id="scrollProgress"></div>
    
    <header class="header">
        <div class="container">
            <a href="index.php" class="brand">
                <div class="logo">
                    <i class="fas fa-bolt"></i>
                </div>
                <div class="brand-text">
                    <h1>Rentify</h1>
                    <p>Modern Rental Marketplace</p>
                </div>
            </a>
            
            <button class="menu-toggle" aria-label="Menu">
                <span></span><span></span><span></span>
            </button>
            
            <div class="search-bar">
                <form action="index.php" method="GET">
                    <input type="text" name="search" placeholder="Search items, categories, locations..." value="<?= htmlspecialchars($search_query) ?>">
                    <button type="submit"><i class="fas fa-search"></i> Search</button>
                </form>
            </div>
            
            <nav class="nav">
                <a href="index.php" class="nav-link <?= !$search_query && !$category_filter ? 'active' : '' ?>">Home</a>
                
                <div class="category-dropdown">
                    <button class="category-btn"><i class="fas fa-th-large"></i> Categories <i class="fas fa-chevron-down"></i></button>
                    <div class="category-menu">
                        <?php foreach($categories as $key => $cat): ?>
                        <a href="index.php?category=<?= $key ?>">
                            <i class="fas fa-<?= $cat['icon'] ?>" style="color: <?= $cat['color'] ?>"></i> 
                            <?= $cat['name'] ?>
                        </a>
                        <?php endforeach; ?>
                    </div>
                </div>
                
                <a href="contact.php" class="nav-link">Contact</a>
                
                <?php if (!$isLogged): ?>
                    <a href="login.php" class="btn btn-primary"><i class="fas fa-sign-in-alt"></i> Sign In</a>
                    <a href="signup.php" class="btn btn-outline"><i class="fas fa-user-plus"></i> Sign Up</a>
                <?php else: ?>
                    <a href="messages.php" class="nav-link">
                        <i class="fas fa-envelope"></i> Messages
                        <?php if($unread_count > 0): ?>
                            <span class="unread-badge"><?= $unread_count ?></span>
                        <?php endif; ?>
                    </a>
                    <span class="welcome-text"><i class="fas fa-user-circle"></i> <?= $fullname ?></span>
                    <a href="dashboard.php" class="btn btn-outline"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                    <a href="logout.php" class="btn btn-primary"><i class="fas fa-sign-out-alt"></i> Logout</a>
                <?php endif; ?>
                
                <button class="theme-toggle" id="themeToggleBtn">
                    <i class="fas fa-sun"></i> <span>Light</span>
                </button>
                
                <a href="<?= $isLogged ? 'post_item.php' : 'login.php' ?>" class="btn btn-success">
                    <i class="fas fa-plus"></i> List Item
                </a>
            </nav>
        </div>
    </header>
    
    <?php if(!$search_query && !$category_filter): ?>
    <section class="hero">
        <div class="container">
            <div class="hero-content">
                <h1 class="hero-title">Rent Everything You Need<br>in <span class="gradient-text">Nepal</span></h1>
                <p class="hero-subtitle">From tools to electronics, furniture to sports gear - find what you need in your community. Save money, reduce waste, and connect with neighbors.</p>
                
                <div class="hero-stats">
                    <div class="hero-stat">
                        <h3 class="counter-number" data-target="<?= $total_items ?>">0</h3>
                        <p>Items Available</p>
                    </div>
                    <div class="hero-stat">
                        <h3 class="counter-number" data-target="<?= $total_users ?>">0</h3>
                        <p>Happy Renters</p>
                    </div>
                    <div class="hero-stat">
                        <h3 class="counter-number" data-target="<?= $total_rentals ?>">0</h3>
                        <p>Successful Rentals</p>
                    </div>
                </div>
                
                <div class="hero-buttons">
                    <a href="#categories" class="btn btn-primary btn-large">
                        <i class="fas fa-search"></i> Browse Items
                    </a>
                    <a href="<?= $isLogged ? 'post_item.php' : 'signup.php' ?>" class="btn btn-outline btn-large">
                        <i class="fas fa-plus"></i> Start Renting
                    </a>
                </div>
            </div>
        </div>
        
        <!-- Floating Categories on Right Side -->
        <div class="floating-categories">
            <?php 
            $floating_items = [
                ['name' => 'Tools', 'icon' => 'tools', 'color' => '#f59e0b', 'link' => 'tools'],
                ['name' => 'Electronics', 'icon' => 'tv', 'color' => '#3b82f6', 'link' => 'electronics'],
                ['name' => 'Furniture', 'icon' => 'couch', 'color' => '#8b5cf6', 'link' => 'furniture'],
                ['name' => 'Sports', 'icon' => 'basketball-ball', 'color' => '#10b981', 'link' => 'sports'],
                ['name' => 'Outdoor', 'icon' => 'campground', 'color' => '#14b8a6', 'link' => 'outdoor'],
                ['name' => 'Clothing', 'icon' => 'tshirt', 'color' => '#ec4899', 'link' => 'clothing'],
                ['name' => 'Vehicles', 'icon' => 'car', 'color' => '#6b7280', 'link' => 'vehicles'],
                ['name' => 'Party', 'icon' => 'glass-cheers', 'color' => '#f43f5e', 'link' => 'party']
            ];
            foreach($floating_items as $item): ?>
            <a href="index.php?category=<?= $item['link'] ?>" class="floating-item">
                <i class="fas fa-<?= $item['icon'] ?>" style="color: <?= $item['color'] ?>"></i>
                <span><?= $item['name'] ?></span>
            </a>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>
    
    <section id="categories" class="featured-section">
        <div class="container">
            <h2 class="section-title">
                <?php if($search_query): ?>
                    Search Results for "<span class="gradient-text"><?= htmlspecialchars($search_query) ?></span>"
                <?php elseif($category_filter): ?>
                    <span class="gradient-text"><?= ucfirst($category_filter) ?></span> Items
                <?php else: ?>
                    Discover Amazing Items
                <?php endif; ?>
            </h2>
            <p class="section-subtitle">
                <?php if($search_query): ?>
                    Found <?= mysqli_num_rows($items_result) ?> items matching your search
                <?php elseif($category_filter): ?>
                    Browse our premium collection of <?= $category_filter ?> equipment
                <?php else: ?>
                    Popular items available for rent right now
                <?php endif; ?>
            </p>
            
            <?php if(!$search_query && !$category_filter): ?>
            <div class="category-grid">
                <?php foreach($categories as $key => $cat): ?>
                <a href="index.php?category=<?= $key ?>" class="category-card">
                    <div class="category-icon">
                        <i class="fas fa-<?= $cat['icon'] ?>" style="color: <?= $cat['color'] ?>"></i>
                    </div>
                    <h4><?= $cat['name'] ?></h4>
                    <p><?= $cat['count'] ?> items</p>
                </a>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            
            <?php if(mysqli_num_rows($items_result) > 0): ?>
            <div class="items-grid">
                <?php while($item = mysqli_fetch_assoc($items_result)): 
                    $avg_rating = $item['avg_rating'] ?? 0;
                    $rating_display = $avg_rating > 0 ? number_format($avg_rating, 1) : 'New';
                ?>
                <div class="item-card">
                    <div class="item-image">
                        <?php if(!empty($item['image_url'])): ?>
                            <img src="<?= htmlspecialchars($item['image_url']) ?>" alt="<?= htmlspecialchars($item['name']) ?>" loading="lazy">
                        <?php else: ?>
                            <div class="no-image">
                                <i class="fas fa-<?= getCategoryIcon($item['category']) ?>" style="font-size: 3rem;"></i>
                            </div>
                        <?php endif; ?>
                        <div class="item-overlay">
                            <a href="view_item.php?id=<?= $item['id'] ?>" class="btn btn-primary btn-small">
                                <i class="fas fa-eye"></i> Quick View
                            </a>
                        </div>
                    </div>
                    <div class="item-content">
                        <h3 class="item-title"><?= htmlspecialchars($item['name']) ?></h3>
                        <p class="item-description"><?= htmlspecialchars(substr($item['description'], 0, 80)) ?>...</p>
                        <div class="item-meta">
                            <span class="item-price">NPR <?= number_format($item['price_per_day']) ?><small>/day</small></span>
                            <div class="item-rating-category">
                                <div style="display: flex; align-items: center; gap: 4px;">
                                    <?= getStarRating($avg_rating) ?>
                                    <span class="rating-value"><?= $rating_display ?></span>
                                </div>
                                <span class="item-category"><?= ucfirst($item['category']) ?></span>
                            </div>
                        </div>
                        <div class="item-footer">
                            <span class="item-location">
                                <i class="fas fa-map-marker-alt"></i> <?= htmlspecialchars($item['location']) ?>
                            </span>
                            <a href="view_item.php?id=<?= $item['id'] ?>" class="btn-rent">
                                <i class="fas fa-shopping-cart"></i> Rent Now
                            </a>
                        </div>
                    </div>
                </div>
                <?php endwhile; ?>
            </div>
            <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-box-open"></i>
                <h3>No items found</h3>
                <p>Try different search terms or browse categories</p>
                <a href="index.php" class="btn btn-primary">Browse All Items</a>
            </div>
            <?php endif; ?>
        </div>
    </section>
    
    <?php if(!$search_query && !$category_filter): ?>
    <section class="how-it-works">
        <div class="container">
            <h2 class="section-title">How It Works</h2>
            <p class="section-subtitle">Simple, fast, and secure - start renting in 4 easy steps</p>
            <div class="steps-grid">
                <div class="step-card">
                    <div class="step-number">1</div>
                    <div class="step-icon"><i class="fas fa-search"></i></div>
                    <h3>Browse & Search</h3>
                    <p>Find items you need in your local area</p>
                </div>
                <div class="step-card">
                    <div class="step-number">2</div>
                    <div class="step-icon"><i class="fas fa-user-plus"></i></div>
                    <h3>Sign Up Free</h3>
                    <p>Create your account in seconds</p>
                </div>
                <div class="step-card">
                    <div class="step-number">3</div>
                    <div class="step-icon"><i class="fas fa-handshake"></i></div>
                    <h3>Request to Rent</h3>
                    <p>Send rental requests to owners</p>
                </div>
                <div class="step-card">
                    <div class="step-number">4</div>
                    <div class="step-icon"><i class="fas fa-box-open"></i></div>
                    <h3>Use & Return</h3>
                    <p>Pick up, use, and return in good condition</p>
                </div>
            </div>
        </div>
    </section>
    
    <section class="why-choose-us">
        <div class="container">
            <h2 class="section-title">Why Choose Us</h2>
            <p class="section-subtitle">The modern rental marketplace trusted by thousands</p>
            <div class="benefits-grid">
                <div class="benefit-card">
                    <div class="benefit-icon"><i class="fas fa-wallet"></i></div>
                    <h3>Save Money</h3>
                    <p>Rent instead of buying expensive items</p>
                </div>
                <div class="benefit-card">
                    <div class="benefit-icon"><i class="fas fa-leaf"></i></div>
                    <h3>Eco-Friendly</h3>
                    <p>Reduce waste by sharing resources</p>
                </div>
                <div class="benefit-card">
                    <div class="benefit-icon"><i class="fas fa-shield-alt"></i></div>
                    <h3>Safe & Secure</h3>
                    <p>Verified users and secure platform</p>
                </div>
                <div class="benefit-card">
                    <div class="benefit-icon"><i class="fas fa-users"></i></div>
                    <h3>Community</h3>
                    <p>Connect with neighbors</p>
                </div>
            </div>
        </div>
    </section>
    
    <section class="cta-section">
        <div class="container">
            <div class="cta-content">
                <h2>Ready to Start Renting?</h2>
                <p>Join thousands of Nepalis who are saving money and reducing waste</p>
                <div class="cta-buttons">
                    <?php if (!$isLogged): ?>
                        <a href="signup.php" class="btn btn-primary btn-large"><i class="fas fa-user-plus"></i> Sign Up Free</a>
                        <a href="login.php" class="btn btn-outline btn-large"><i class="fas fa-sign-in-alt"></i> Sign In</a>
                    <?php else: ?>
                        <a href="post_item.php" class="btn btn-primary btn-large"><i class="fas fa-plus"></i> List Your Item</a>
                        <a href="#categories" class="btn btn-outline btn-large"><i class="fas fa-search"></i> Browse Items</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>
    <?php endif; ?>
    
    <footer class="footer">
        <div class="container">
            <div class="footer-content">
                <div class="footer-section">
                    <h3>Rentify</h3>
                    <p>Nepal's modern platform for renting everyday items.</p>
                    <div class="social-links">
                        <a href="https://facebook.com" target="_blank"><i class="fab fa-facebook-f"></i></a>
                        <a href="https://twitter.com" target="_blank"><i class="fab fa-x-twitter"></i></a>
                        <a href="https://instagram.com" target="_blank"><i class="fab fa-instagram"></i></a>
                        <a href="https://linkedin.com" target="_blank"><i class="fab fa-linkedin-in"></i></a>
                    </div>
                </div>
                <div class="footer-section">
                    <h4>Quick Links</h4>
                    <ul>
                        <li><a href="index.php">Home</a></li>
                        <li><a href="#categories">Categories</a></li>
                        <li><a href="contact.php">Contact</a></li>
                    </ul>
                </div>
                <div class="footer-section">
                    <h4>Categories</h4>
                    <ul>
                        <li><a href="index.php?category=tools">Tools</a></li>
                        <li><a href="index.php?category=electronics">Electronics</a></li>
                        <li><a href="index.php?category=furniture">Furniture</a></li>
                        <li><a href="index.php?category=sports">Sports</a></li>
                    </ul>
                </div>
                <div class="footer-section">
                    <h4>Contact</h4>
                    <ul>
                        <li><i class="fas fa-map-marker-alt"></i> Kathmandu, Nepal</li>
                        <li><i class="fas fa-envelope"></i> info@Rentify.com</li>
                    </ul>
                </div>
            </div>
            <div class="footer-bottom">
                <p>&copy; 2024 Rentify. Built with <i class="fas fa-heart" style="color: #f43f5e;"></i> for Nepal</p>
            </div>
        </div>
    </footer>
    
    <script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
    <script src="assets/js/app.js"></script>
    
    <script>
        // Initialize AOS
        AOS.init({ duration: 800, once: true, offset: 100 });
        
        // ============================================
        // WORKING THEME TOGGLE - FIXED AND COMPLETE
        // ============================================
        (function() {
            const themeToggle = document.getElementById('themeToggleBtn');
            const html = document.documentElement;
            
            // Load saved theme from localStorage
            let savedTheme = localStorage.getItem('theme');
            if (!savedTheme) {
                savedTheme = 'light';
            }
            html.setAttribute('data-theme', savedTheme);
            
            if (themeToggle) {
                const icon = themeToggle.querySelector('i');
                const span = themeToggle.querySelector('span');
                
                // Update button appearance based on current theme
                if (savedTheme === 'dark') {
                    icon.className = 'fas fa-moon';
                    span.textContent = 'Dark';
                } else {
                    icon.className = 'fas fa-sun';
                    span.textContent = 'Light';
                }
                
                // Toggle function - click handler
                themeToggle.addEventListener('click', function(e) {
                    e.preventDefault();
                    const currentTheme = html.getAttribute('data-theme');
                    const newTheme = currentTheme === 'light' ? 'dark' : 'light';
                    
                    // Apply new theme
                    html.setAttribute('data-theme', newTheme);
                    localStorage.setItem('theme', newTheme);
                    
                    // Update button icon and text
                    if (newTheme === 'dark') {
                        icon.className = 'fas fa-moon';
                        span.textContent = 'Dark';
                    } else {
                        icon.className = 'fas fa-sun';
                        span.textContent = 'Light';
                    }
                    
                    // Force reflow for Firefox compatibility
                    document.body.style.display = 'none';
                    document.body.offsetHeight;
                    document.body.style.display = '';
                    
                    console.log('Theme toggled to:', newTheme); // For debugging
                });
            }
        })();
        
        // Scroll Progress Bar
        window.addEventListener('scroll', function() {
            const winScroll = document.body.scrollTop || document.documentElement.scrollTop;
            const height = document.documentElement.scrollHeight - document.documentElement.clientHeight;
            const scrolled = (winScroll / height) * 100;
            const progressBar = document.getElementById('scrollProgress');
            if (progressBar) {
                progressBar.style.width = scrolled + '%';
            }
        });
        
        // Animated Counters
        const counters = document.querySelectorAll('.counter-number');
        const counterObserver = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    const counter = entry.target;
                    const target = parseInt(counter.getAttribute('data-target'));
                    let current = 0;
                    const increment = Math.ceil(target / 50);
                    const updateCount = () => {
                        if (current < target) {
                            current = Math.min(current + increment, target);
                            counter.textContent = current.toLocaleString();
                            setTimeout(updateCount, 20);
                        } else {
                            counter.textContent = target.toLocaleString();
                        }
                    };
                    updateCount();
                    counterObserver.unobserve(counter);
                }
            });
        }, { threshold: 0.5 });
        counters.forEach(counter => counterObserver.observe(counter));
        
        // Mobile Menu Toggle
        const menuToggle = document.querySelector('.menu-toggle');
        const nav = document.querySelector('.nav');
        if (menuToggle && nav) {
            menuToggle.addEventListener('click', function() {
                this.classList.toggle('active');
                nav.classList.toggle('active');
                document.body.style.overflow = nav.classList.contains('active') ? 'hidden' : '';
            });
            
            document.querySelectorAll('.nav-link').forEach(link => {
                link.addEventListener('click', () => {
                    menuToggle.classList.remove('active');
                    nav.classList.remove('active');
                    document.body.style.overflow = '';
                });
            });
        }
        
        // Header Scroll Effect
        const header = document.querySelector('.header');
        window.addEventListener('scroll', () => {
            if (window.scrollY > 50) {
                header.classList.add('scrolled');
            } else {
                header.classList.remove('scrolled');
            }
        });
    </script>
</body>
</html>