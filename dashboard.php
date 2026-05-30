<?php
session_start();
require_once 'db.php';
require_once 'functions.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$fullname = $_SESSION['fullname'];

$unread_count = getUnreadMessageCount($conn, $user_id);

// Get user's items
$items_stmt = $conn->prepare("SELECT * FROM items WHERE user_id = ? ORDER BY created_at DESC");
$items_stmt->bind_param("i", $user_id);
$items_stmt->execute();
$items = $items_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$items_stmt->close();

// Get rental requests for user's items
$requests_stmt = $conn->prepare("SELECT rr.*, i.name as item_name, u.fullname as renter_name FROM rental_requests rr JOIN items i ON rr.item_id = i.id JOIN users u ON rr.renter_user_id = u.id WHERE i.user_id = ? ORDER BY rr.requested_at DESC");
$requests_stmt->bind_param("i", $user_id);
$requests_stmt->execute();
$requests = $requests_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$requests_stmt->close();

// Get user's own rentals
$my_rentals_stmt = $conn->prepare("SELECT rr.*, i.name as item_name, i.image_url, u.fullname as owner_name FROM rental_requests rr JOIN items i ON rr.item_id = i.id JOIN users u ON i.user_id = u.id WHERE rr.renter_user_id = ? ORDER BY rr.requested_at DESC");
$my_rentals_stmt->bind_param("i", $user_id);
$my_rentals_stmt->execute();
$my_rentals = $my_rentals_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$my_rentals_stmt->close();

// Calculate stats
$total_items = count($items);
$pending_requests = 0;
$approved_requests = 0;
$total_earnings = 0;

foreach($requests as $req) {
    if($req['status'] == 'pending') $pending_requests++;
    if(in_array($req['status'], ['approved', 'completed'])) {
        $approved_requests++;
        $total_earnings += $req['total_cost'];
    }
}

$my_pending_rentals = 0;
$my_approved_rentals = 0;
$my_total_spent = 0;

foreach($my_rentals as $rental) {
    if($rental['status'] == 'pending') $my_pending_rentals++;
    if(in_array($rental['status'], ['approved', 'completed'])) {
        $my_approved_rentals++;
        $my_total_spent += $rental['total_cost'];
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Rentify</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .dashboard-main {
            padding: 100px 0 60px;
            background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
            min-height: 100vh;
        }
        .dashboard-header {
            text-align: center;
            margin-bottom: 3rem;
        }
        .dashboard-title {
            font-size: 2.5rem;
            font-weight: 900;
            background: linear-gradient(135deg, #667eea, #764ba2);
            -webkit-background-clip: text;
            background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-bottom: 3rem;
        }
        .stat-card {
            background: white;
            padding: 1.5rem;
            border-radius: 20px;
            text-align: center;
            box-shadow: 0 4px 20px rgba(0,0,0,0.05);
            transition: transform 0.3s;
        }
        .stat-card:hover {
            transform: translateY(-5px);
        }
        .stat-icon {
            width: 60px;
            height: 60px;
            background: linear-gradient(135deg, #e0e7ff, #c7d2fe);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1rem;
            font-size: 1.5rem;
            color: #667eea;
        }
        .stat-number {
            font-size: 2rem;
            font-weight: 800;
            color: #1e293b;
        }
        .stat-label {
            color: #64748b;
            font-weight: 600;
        }
        .dashboard-tabs {
            display: flex;
            gap: 1rem;
            margin-bottom: 2rem;
            border-bottom: 2px solid #e2e8f0;
            padding-bottom: 1rem;
        }
        .tab-btn {
            padding: 10px 24px;
            border: none;
            background: none;
            font-weight: 600;
            color: #64748b;
            cursor: pointer;
            border-radius: 30px;
            transition: all 0.3s;
        }
        .tab-btn:hover {
            background: #f1f5f9;
        }
        .tab-btn.active {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
        }
        .tab-content {
            display: none;
        }
        .tab-content.active {
            display: block;
        }
        .items-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
            gap: 1.5rem;
        }
        .request-card {
            background: white;
            padding: 1.5rem;
            border-radius: 20px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.05);
            margin-bottom: 1rem;
            border-left: 4px solid #667eea;
        }
        .request-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
            margin-bottom: 1rem;
        }
        .request-details {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 1rem;
        }
        .empty-state {
            text-align: center;
            padding: 3rem;
            color: #64748b;
        }
        .empty-state i {
            font-size: 3rem;
            margin-bottom: 1rem;
            opacity: 0.5;
        }
        @media (max-width: 768px) {
            .stats-grid { grid-template-columns: 1fr; }
            .items-grid { grid-template-columns: 1fr; }
            .dashboard-tabs { flex-direction: column; }
            .tab-btn { text-align: center; }
        }
    </style>
</head>
<body>
    <header class="header">
        <div class="container">
            <a href="index.php" class="brand">
                <div class="logo">Rentify</div>
                <div class="brand-text">
                    <h1>Rentify</h1>
                    <p>Dashboard</p>
                </div>
            </a>
            
            <button class="menu-toggle" aria-label="Menu">
                <span></span><span></span><span></span>
            </button>
            
            <nav class="nav">
                <a href="index.php" class="nav-link">Home</a>
                <a href="post_item.php" class="nav-link">Post Item</a>
                <a href="messages.php" class="nav-link">
                    <i class="fas fa-envelope"></i> Messages
                    <?php if($unread_count > 0): ?>
                        <span class="unread-badge"><?= $unread_count ?></span>
                    <?php endif; ?>
                </a>
                <span class="welcome-text">Hello, <?= htmlspecialchars($fullname) ?> 👋</span>
                <button class="theme-toggle"><i class="fas fa-sun"></i> <span>Light</span></button>
                <a href="logout.php" class="btn btn-primary">Logout</a>
            </nav>
        </div>
    </header>
    
    <main class="dashboard-main">
        <div class="container">
            <div class="dashboard-header">
                <h1 class="dashboard-title">Welcome Back, <?= htmlspecialchars(explode(' ', $fullname)[0]) ?>!</h1>
                <p>Manage your rentals, track earnings, and connect with renters</p>
            </div>
            
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon"><i class="fas fa-box"></i></div>
                    <div class="stat-number"><?= $total_items ?></div>
                    <div class="stat-label">Items Listed</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><i class="fas fa-clock"></i></div>
                    <div class="stat-number"><?= $pending_requests ?></div>
                    <div class="stat-label">Pending Requests</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><i class="fas fa-check-circle"></i></div>
                    <div class="stat-number"><?= $approved_requests ?></div>
                    <div class="stat-label">Approved Rentals</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><i class="fas fa-money-bill"></i></div>
                    <div class="stat-number">NPR <?= number_format($total_earnings) ?></div>
                    <div class="stat-label">Total Earnings</div>
                </div>
            </div>
            
            <div class="dashboard-tabs">
                <button type="button" class="tab-btn active" onclick="showTab('my-items', this)">My Items (<?= $total_items ?>)</button>
                <button type="button" class="tab-btn" onclick="showTab('incoming', this)">Incoming Requests (<?= count($requests) ?>)</button>
                <button type="button" class="tab-btn" onclick="showTab('my-rentals', this)">My Rentals (<?= count($my_rentals) ?>)</button>
            </div>
            
            <div id="my-items" class="tab-content active">
                <div class="items-grid">
                    <?php if(!empty($items)): ?>
                        <?php foreach($items as $item): ?>
                            <div class="item-card">
                                <div class="item-image">
                                    <?php if(!empty($item['image_url'])): ?>
                                        <img src="<?= htmlspecialchars($item['image_url']) ?>" alt="<?= htmlspecialchars($item['name']) ?>">
                                    <?php else: ?>
                                        <div class="no-image"><i class="fas fa-box"></i></div>
                                    <?php endif; ?>
                                </div>
                                <div class="item-content">
                                    <?php $itemDesc = $item['description'] ?? ''; ?>
                                    <h3><?= htmlspecialchars($item['name']) ?></h3>
                                    <p><?= htmlspecialchars(strlen($itemDesc) > 80 ? substr($itemDesc, 0, 80) . '...' : $itemDesc) ?></p>
                                    <div class="item-meta">
                                        <span class="item-price">NPR <?= number_format($item['price_per_day']) ?>/day</span>
                                        <span class="item-category"><?= ucfirst($item['category']) ?></span>
                                    </div>
                                    <div class="item-footer">
                                        <span class="item-location"><i class="fas fa-map-marker-alt"></i> <?= htmlspecialchars($item['location']) ?></span>
                                        <div class="item-actions">
                                            <a href="edit_item.php?id=<?= $item['id'] ?>" class="btn btn-primary btn-small">Edit</a>
                                            <a href="delete_item.php?id=<?= $item['id'] ?>" class="btn btn-danger btn-small" onclick="return confirm('Delete this item?')">Delete</a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="fas fa-box-open"></i>
                            <h3>No Items Listed Yet</h3>
                            <p>Start earning by listing your first item for rent</p>
                            <a href="post_item.php" class="btn btn-primary">Post Your First Item</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <div id="incoming" class="tab-content">
                <?php if(!empty($requests)): ?>
                    <?php foreach($requests as $request): ?>
                        <div class="request-card">
                            <div class="request-header">
                                <h3><?= htmlspecialchars($request['item_name']) ?></h3>
                                <span class="status-badge status-<?= $request['status'] ?>"><?= ucfirst($request['status']) ?></span>
                            </div>
                            <div class="request-details">
                                <div>
                                    <strong>Renter:</strong> <?= htmlspecialchars($request['renter_name']) ?>
                                </div>
                                <div>
                                    <strong>Period:</strong> <?= date('d M Y', strtotime($request['start_date'])) ?> - <?= date('d M Y', strtotime($request['end_date'])) ?>
                                </div>
                                <div>
                                    <strong>Total:</strong> NPR <?= number_format($request['total_cost']) ?>
                                </div>
                            </div>
                            <?php if($request['status'] == 'pending'): ?>
                                <div class="request-actions" style="display: flex; gap: 1rem;">
                                    <a href="approve_request.php?id=<?= $request['id'] ?>" class="btn btn-success btn-small">Approve</a>
                                    <a href="reject_request.php?id=<?= $request['id'] ?>" class="btn btn-danger btn-small">Reject</a>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-handshake"></i>
                        <h3>No Rental Requests Yet</h3>
                        <p>When someone requests to rent your items, they'll appear here</p>
                    </div>
                <?php endif; ?>
            </div>
            
            <div id="my-rentals" class="tab-content">
                <?php if(!empty($my_rentals)): ?>
                    <?php foreach($my_rentals as $rental): ?>
                        <div class="request-card" style="border-left-color: #f59e0b;">
                            <div class="request-header">
                                <h3><?= htmlspecialchars($rental['item_name']) ?></h3>
                                <span class="status-badge status-<?= $rental['status'] ?>"><?= ucfirst($rental['status']) ?></span>
                            </div>
                            <div class="request-details">
                                <div>
                                    <strong>Owner:</strong> <?= htmlspecialchars($rental['owner_name']) ?>
                                </div>
                                <div>
                                    <strong>Period:</strong> <?= date('d M Y', strtotime($rental['start_date'])) ?> - <?= date('d M Y', strtotime($rental['end_date'])) ?>
                                </div>
                                <div>
                                    <strong>Total:</strong> NPR <?= number_format($rental['total_cost']) ?>
                                </div>
                            </div>
                            <?php if($rental['status'] == 'pending'): ?>
                                <div>
                                    <a href="cancel_request.php?id=<?= $rental['id'] ?>" class="btn btn-danger btn-small" onclick="return confirm('Cancel this request?')">Cancel Request</a>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-shopping-cart"></i>
                        <h3>No Rentals Yet</h3>
                        <p>You haven't requested to rent any items yet</p>
                        <a href="index.php" class="btn btn-primary">Browse Items</a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>
    
    <script>
        function showTab(tabId, btn) {
            document.querySelectorAll('.tab-content').forEach(tab => tab.classList.remove('active'));
            document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
            document.getElementById(tabId).classList.add('active');
            if (btn) btn.classList.add('active');
        }
    </script>
    <script src="assets/js/app.js"></script>
</body>
</html>