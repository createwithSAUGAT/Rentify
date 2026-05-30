<?php
session_start();
require_once 'db.php';
require_once 'functions.php';

if (!isset($_GET['id'])) {
    header("Location: index.php");
    exit();
}

$item_id = intval($_GET['id']);
$isLogged = isset($_SESSION['user_id']);
$current_user_id = $isLogged ? $_SESSION['user_id'] : 0;

$stmt = $conn->prepare("SELECT i.*, u.fullname as owner_name, u.email as owner_email, u.phone as owner_phone, u.id as owner_id FROM items i JOIN users u ON i.user_id = u.id WHERE i.id = ?");
$stmt->bind_param("i", $item_id);
$stmt->execute();
$item = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$item) {
    header("Location: index.php");
    exit();
}

// Increment views
$conn->query("UPDATE items SET views_count = views_count + 1 WHERE id = $item_id");

// Get unread messages count
$unread_count = 0;
if ($isLogged) {
    $unread_count = getUnreadMessageCount($conn, $current_user_id);
}

// Get ratings
$rating_stmt = $conn->prepare("SELECT AVG(rating) as avg, COUNT(*) as cnt FROM reviews WHERE item_id = ?");
$rating_stmt->bind_param("i", $item_id);
$rating_stmt->execute();
$rating = $rating_stmt->get_result()->fetch_assoc();
$avg_rating = $rating['avg'] ? round($rating['avg'], 1) : 0;
$review_count = $rating['cnt'];
$rating_stmt->close();

// Get booked dates
$booked_dates = [];
$booked_stmt = $conn->prepare("SELECT start_date, end_date FROM rental_requests WHERE item_id = ? AND status IN ('approved','pending')");
$booked_stmt->bind_param("i", $item_id);
$booked_stmt->execute();
$booked_result = $booked_stmt->get_result();
while ($booking = $booked_result->fetch_assoc()) {
    $start = new DateTime($booking['start_date']);
    $end = new DateTime($booking['end_date']);
    $interval = new DateInterval('P1D');
    $period = new DatePeriod($start, $interval, $end->modify('+1 day'));
    foreach ($period as $date) {
        $booked_dates[] = $date->format('Y-m-d');
    }
}
$booked_stmt->close();
$booked_dates = array_unique($booked_dates);
sort($booked_dates);

// Handle rental request
$rental_success = '';
$rental_error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isLogged && isset($_POST['rent']) && $item['owner_id'] != $current_user_id) {
    $start = $_POST['start_date'];
    $end = $_POST['end_date'];
    $msg = trim($_POST['rental_message'] ?? '');
    
    if (empty($start) || empty($end)) {
        $rental_error = "Please select both start and end dates.";
    } elseif ($start < date('Y-m-d')) {
        $rental_error = "Start date cannot be in the past.";
    } elseif ($end <= $start) {
        $rental_error = "End date must be after start date.";
    } else {
        $check = $conn->prepare("SELECT id FROM rental_requests WHERE item_id = ? AND status IN ('approved','pending') AND (start_date <= ? AND end_date >= ?)");
        $check->bind_param("iss", $item_id, $end, $start);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            $rental_error = "Item is not available for the selected dates.";
        } else {
            $start_dt = new DateTime($start);
            $end_dt = new DateTime($end);
            $days = $start_dt->diff($end_dt)->days;
            $cost = $days * $item['price_per_day'];
            
            $insert = $conn->prepare("INSERT INTO rental_requests (item_id, renter_user_id, start_date, end_date, total_days, total_cost, message) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $insert->bind_param("iissids", $item_id, $current_user_id, $start, $end, $days, $cost, $msg);
            if ($insert->execute()) {
                $rental_success = "Rental request sent successfully! The owner will review it shortly.";
            } else {
                $rental_error = "Error sending request. Please try again.";
            }
            $insert->close();
        }
        $check->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($item['name']) ?> - Rentify</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <style>
        .item-detail-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 3rem;
            background: white;
            border-radius: 24px;
            padding: 2rem;
            margin-top: 100px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.05);
        }
        .main-image {
            width: 100%;
            height: 400px;
            border-radius: 16px;
            overflow: hidden;
            background: #f1f5f9;
        }
        .main-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .price-tag {
            font-size: 2rem;
            font-weight: 800;
            color: #667eea;
            margin: 1rem 0;
        }
        .meta-info {
            background: #f8fafc;
            border-radius: 16px;
            padding: 1.5rem;
            margin: 1.5rem 0;
        }
        .meta-item {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 0.75rem 0;
            border-bottom: 1px solid #e2e8f0;
        }
        .meta-item:last-child {
            border-bottom: none;
        }
        .rental-form {
            background: white;
            border-radius: 24px;
            padding: 2rem;
            margin-top: 2rem;
            box-shadow: 0 4px 20px rgba(0,0,0,0.05);
        }
        .cost-calculation {
            background: #f8fafc;
            padding: 1rem;
            border-radius: 12px;
            margin: 1rem 0;
            text-align: center;
            font-weight: 600;
        }
        .message-success {
            background: #d4edda;
            color: #155724;
            padding: 1rem;
            border-radius: 12px;
            margin-bottom: 1rem;
            border-left: 4px solid #28a745;
        }
        .message-error {
            background: #f8d7da;
            color: #721c24;
            padding: 1rem;
            border-radius: 12px;
            margin-bottom: 1rem;
            border-left: 4px solid #dc3545;
        }
        @media (max-width: 768px) {
            .item-detail-grid {
                grid-template-columns: 1fr;
                margin-top: 80px;
            }
            .main-image {
                height: 250px;
            }
        }
    </style>
</head>
<body>
    <header class="header">
        <div class="container">
            <a href="index.php" class="brand">
                <div class="logo">RH</div>
                <div class="brand-text">
                    <h1>Rentify</h1>
                    <p>Item Details</p>
                </div>
            </a>
            
            <button class="menu-toggle" aria-label="Menu">
                <span></span><span></span><span></span>
            </button>
            
            <nav class="nav">
                <a href="index.php" class="nav-link">Home</a>
                <?php if ($isLogged): ?>
                    <a href="dashboard.php" class="nav-link">Dashboard</a>
                    <a href="messages.php" class="nav-link">
                        <i class="fas fa-envelope"></i> Messages
                        <?php if($unread_count > 0): ?>
                            <span class="unread-badge"><?= $unread_count ?></span>
                        <?php endif; ?>
                    </a>
                    <span class="welcome-text">Hello, <?= htmlspecialchars($_SESSION['fullname']) ?> 👋</span>
                    <button class="theme-toggle"><i class="fas fa-sun"></i> <span>Light</span></button>
                    <a href="logout.php" class="btn btn-primary">Logout</a>
                <?php else: ?>
                    <button class="theme-toggle"><i class="fas fa-sun"></i> <span>Light</span></button>
                    <a href="login.php" class="btn btn-primary">Sign In</a>
                    <a href="signup.php" class="btn btn-outline">Sign Up</a>
                <?php endif; ?>
            </nav>
        </div>
    </header>
    
    <main class="container">
        <div class="item-detail-grid">
            <div class="item-gallery">
                <div class="main-image">
                    <?php if(!empty($item['image_url'])): ?>
                        <img src="<?= htmlspecialchars($item['image_url']) ?>" alt="<?= htmlspecialchars($item['name']) ?>">
                    <?php else: ?>
                        <div class="no-image" style="height: 100%; display: flex; align-items: center; justify-content: center;">
                            <i class="fas fa-image" style="font-size: 4rem; opacity: 0.5;"></i>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="item-info">
                <h1><?= htmlspecialchars($item['name']) ?></h1>
                <div class="price-tag">NPR <?= number_format($item['price_per_day']) ?>/day</div>
                
                <?php if($review_count > 0): ?>
                    <div class="rating">
                        <?= getStarRating($avg_rating) ?>
                        <span class="rating-value">(<?= $review_count ?> reviews)</span>
                    </div>
                <?php endif; ?>
                
                <div class="meta-info">
                    <div class="meta-item">
                        <i class="fas fa-user"></i>
                        <div><strong>Owner:</strong> <?= htmlspecialchars($item['owner_name']) ?></div>
                    </div>
                    <div class="meta-item">
                        <i class="fas fa-tag"></i>
                        <div><strong>Category:</strong> <?= ucfirst($item['category']) ?></div>
                    </div>
                    <div class="meta-item">
                        <i class="fas fa-map-marker-alt"></i>
                        <div><strong>Location:</strong> <?= htmlspecialchars($item['location']) ?></div>
                    </div>
                    <div class="meta-item">
                        <i class="fas fa-phone"></i>
                        <div><strong>Contact:</strong> <?= htmlspecialchars($item['owner_phone'] ?? 'N/A') ?></div>
                    </div>
                    <div class="meta-item">
                        <i class="fas fa-info-circle"></i>
                        <div>
                            <strong>Status:</strong>
                            <span class="status-badge <?= $item['is_available'] ? 'status-active' : 'status-inactive' ?>">
                                <?= $item['is_available'] ? 'Available' : 'Unavailable' ?>
                            </span>
                        </div>
                    </div>
                </div>
                
                <div class="description">
                    <h3>Description</h3>
                    <p><?= nl2br(htmlspecialchars($item['description'])) ?></p>
                </div>
                
                <?php if($isLogged && $item['owner_id'] != $current_user_id && $item['is_available']): ?>
                    <div class="action-buttons">
                        <a href="messages.php?user=<?= $item['owner_id'] ?>&item=<?= $item_id ?>" class="btn btn-primary">
                            <i class="fas fa-comment"></i> Message Owner
                        </a>
                        <a href="#rental-form" class="btn btn-success">
                            <i class="fas fa-calendar-alt"></i> Request to Rent
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        
        <?php if($isLogged && $item['owner_id'] != $current_user_id && $item['is_available']): ?>
            <div class="rental-form" id="rental-form">
                <h3><i class="fas fa-calendar-alt"></i> Request to Rent</h3>
                
                <?php if($rental_success): ?>
                    <div class="message-success">
                        <i class="fas fa-check-circle"></i> <?= $rental_success ?>
                    </div>
                <?php endif; ?>
                
                <?php if($rental_error): ?>
                    <div class="message-error">
                        <i class="fas fa-exclamation-circle"></i> <?= $rental_error ?>
                    </div>
                <?php endif; ?>
                
                <form method="POST">
                    <input type="hidden" name="rent" value="1">
                    
                    <div class="form-row" style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                        <div class="form-group">
                            <label class="form-label">Start Date</label>
                            <input type="date" name="start_date" id="start_date" class="form-control" required min="<?= date('Y-m-d') ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label">End Date</label>
                            <input type="date" name="end_date" id="end_date" class="form-control" required>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Message to Owner (optional)</label>
                        <textarea name="rental_message" class="form-control" rows="3" placeholder="Introduce yourself and ask any questions..."></textarea>
                    </div>
                    
                    <div id="cost-calculation" class="cost-calculation">
                        Select dates to see total cost
                    </div>
                    
                    <button type="submit" class="btn btn-primary btn-block" style="padding: 1rem;">
                        <i class="fas fa-paper-plane"></i> Send Rental Request
                    </button>
                </form>
            </div>
        <?php endif; ?>
    </main>
    
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
    <script>
        const bookedDates = <?= json_encode($booked_dates) ?>;
        const pricePerDay = <?= $item['price_per_day'] ?>;
        
        const startInput = document.getElementById('start_date');
        const endInput = document.getElementById('end_date');
        const costDiv = document.getElementById('cost-calculation');
        
        function isDateBooked(date) {
            return bookedDates.includes(date.toISOString().split('T')[0]);
        }
        
        function updateCost() {
            if (!startInput.value || !endInput.value) {
                costDiv.innerHTML = 'Select dates to see total cost';
                return;
            }
            
            const start = new Date(startInput.value);
            const end = new Date(endInput.value);
            
            if (end <= start) {
                costDiv.innerHTML = 'End date must be after start date';
                return;
            }
            
            const diffTime = end - start;
            const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24));
            const total = diffDays * pricePerDay;
            
            costDiv.innerHTML = `<strong>Total:</strong> NPR ${total.toLocaleString()} for ${diffDays} day(s)`;
        }
        
        if (startInput && endInput) {
            startInput.addEventListener('change', updateCost);
            endInput.addEventListener('change', updateCost);
            
            flatpickr(startInput, {
                minDate: 'today',
                disable: bookedDates,
                onChange: function(selectedDates) {
                    if (selectedDates.length > 0 && endInput._flatpickr) {
                        endInput._flatpickr.set('minDate', selectedDates[0]);
                    }
                }
            });
            
            flatpickr(endInput, {
                minDate: new Date().fp_incr(1),
                disable: bookedDates
            });
        }
    </script>
    <script src="assets/js/app.js"></script>
</body>
</html>