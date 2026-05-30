<?php
session_start();
require_once 'db.php';
require_once 'functions.php';

$isLogged = isset($_SESSION['user_id']);
$fullname = $isLogged ? $_SESSION['fullname'] : null;
$category = isset($_GET['cat']) ? mysqli_real_escape_string($conn, $_GET['cat']) : 'tools';

$unread_count = 0;
if ($isLogged) {
    $unread_stmt = $conn->prepare("SELECT COUNT(*) FROM messages WHERE receiver_id = ? AND is_read = 0");
    $unread_stmt->bind_param("i", $_SESSION['user_id']);
    $unread_stmt->execute();
    $unread_count = $unread_stmt->get_result()->fetch_row()[0];
    $unread_stmt->close();
}

$sql = "SELECT i.*, u.fullname as owner_name FROM items i JOIN users u ON i.user_id = u.id WHERE i.category = '$category' AND i.is_available = TRUE ORDER BY i.created_at DESC";
$result = mysqli_query($conn, $sql);
$total_items = mysqli_num_rows($result);
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= ucfirst($category) ?> - Rentify</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .category-header {
            text-align: center;
            margin-bottom: 3rem;
        }
        .category-title {
            font-size: 3rem;
            margin-bottom: 1rem;
            color: var(--dark);
        }
    </style>
</head>
<body>
    <header class="header">
        <div class="container">
            <div class="brand">
                <div class="logo">RH</div>
                <div class="brand-text"><h1>Rentify</h1><p><?= ucfirst($category) ?> Items</p></div>
            </div>
            <nav class="nav">
                <a href="index.php" class="nav-link">Home</a>
                <a href="#categories" class="nav-link">Categories</a>
                <a href="contact.php" class="nav-link">Contact</a>
                <?php if (!$isLogged): ?>
                    <a href="login.php" class="btn btn-primary">Sign In</a>
                    <a href="signup.php" class="btn btn-ghost">Sign Up</a>
                <?php else: ?>
                    <a href="messages.php" class="nav-link"><i class="fas fa-envelope"></i> Messages<?php if($unread_count>0): ?><span class="unread-badge"><?= $unread_count ?></span><?php endif; ?></a>
                    <span class="welcome-text">Hello, <?= htmlspecialchars($fullname) ?> 👋</span>
                    <a href="dashboard.php" class="btn btn-ghost">Dashboard</a>
                    <a href="logout.php" class="btn btn-primary">Logout</a>
                <?php endif; ?>
                <button class="theme-toggle"><i class="fas fa-sun"></i> <span>Light</span></button>
            </nav>
        </div>
    </header>

    <main class="container" style="padding: 2rem 0; margin-top: 80px;">
        <div class="category-header">
            <h1 class="category-title"><i class="fas fa-<?= getCategoryIcon($category) ?>"></i> <?= ucfirst($category) ?> Items</h1>
            <p><?= $total_items ?> items available</p>
        </div>

        <div class="items-grid">
            <?php if($total_items > 0): while($item = mysqli_fetch_assoc($result)): ?>
                <div class="item-card">
                    <div class="item-image">
                        <?php if(!empty($item['image_url'])): ?>
                            <img src="<?= htmlspecialchars($item['image_url']) ?>" alt="<?= htmlspecialchars($item['name']) ?>">
                        <?php else: ?>
                            <div class="no-image"><i class="fas fa-<?= getCategoryIcon($item['category']) ?>"></i></div>
                        <?php endif; ?>
                        <div class="item-overlay">
                            <a href="view_item.php?id=<?= $item['id'] ?>" class="btn btn-primary btn-small"><i class="fas fa-eye"></i> View Details</a>
                        </div>
                    </div>
                    <div class="item-content">
                        <h3 class="item-title"><?= htmlspecialchars($item['name']) ?></h3>
                        <p class="item-description"><?= htmlspecialchars(substr($item['description'], 0, 80)) ?>...</p>
                        <div class="item-meta">
                            <span class="item-price">NPR <?= number_format($item['price_per_day']) ?>/day</span>
                            <span class="item-category"><?= ucfirst($item['category']) ?></span>
                        </div>
                        <div class="item-footer">
                            <span class="item-location"><i class="fas fa-map-marker-alt"></i> <?= htmlspecialchars($item['location']) ?></span>
                            <a href="view_item.php?id=<?= $item['id'] ?>" class="btn-rent"><i class="fas fa-shopping-cart"></i> Rent Now</a>
                        </div>
                    </div>
                </div>
            <?php endwhile; else: ?>
                <p style="text-align:center; padding:2rem;">No items found in this category.</p>
            <?php endif; ?>
        </div>
    </main>

    <script src="assets/js/app.js"></script>
</body>
</html>