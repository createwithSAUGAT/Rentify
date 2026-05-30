<?php
session_start();
require_once 'db.php';
require_once 'functions.php';

// Admin credentials
$admin_credentials = [
    'Admin' => ['password' => 'rentify@321', 'role' => 'super_admin', 'fullname' => 'Administrator', 'email' => 'admin@rentify.com']
];

// Login handling
if (!isset($_SESSION['admin_id']) && isset($_POST['login'])) {
    $username = trim($_POST['username']);
    $password = $_POST['password'];
    
    if (isset($admin_credentials[$username]) && $admin_credentials[$username]['password'] === $password) {
        $_SESSION['admin_id'] = $username;
        $_SESSION['admin_fullname'] = $admin_credentials[$username]['fullname'];
        $_SESSION['admin_role'] = $admin_credentials[$username]['role'];
        $_SESSION['admin_email'] = $admin_credentials[$username]['email'];
        $_SESSION['admin_last_login'] = date('Y-m-d H:i:s');
        
        header("Location: admin.php?page=dashboard");
        exit();
    } else {
        $login_error = "Invalid username or password";
    }
}

// Logout
if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: admin.php");
    exit();
}

// If not logged in, show login page
if (!isset($_SESSION['admin_id'])) {
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Admin Login - Rentify</title>
        <link rel="stylesheet" href="assets/css/style.css">
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
        <style>
            body {
                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                min-height: 100vh;
                display: flex;
                align-items: center;
                justify-content: center;
                font-family: 'Inter', sans-serif;
            }
            .login-container {
                max-width: 420px;
                width: 90%;
                animation: fadeIn 0.5s ease;
            }
            .login-card {
                background: white;
                border-radius: 24px;
                padding: 2.5rem;
                box-shadow: 0 25px 50px -12px rgba(0,0,0,0.25);
            }
            .login-logo {
                text-align: center;
                margin-bottom: 2rem;
            }
            .login-logo h1 {
                font-size: 2rem;
                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                -webkit-background-clip: text;
                background-clip: text;
                -webkit-text-fill-color: transparent;
            }
            .input-group {
                position: relative;
                margin-bottom: 1.5rem;
            }
            .input-group i {
                position: absolute;
                left: 15px;
                top: 50%;
                transform: translateY(-50%);
                color: #94a3b8;
            }
            .input-group input {
                width: 100%;
                padding: 14px 14px 14px 45px;
                border: 2px solid #e2e8f0;
                border-radius: 12px;
                font-size: 1rem;
                transition: all 0.3s;
            }
            .input-group input:focus {
                outline: none;
                border-color: #667eea;
                box-shadow: 0 0 0 3px rgba(102,126,234,0.1);
            }
            .error-message {
                background: #fee;
                color: #c33;
                padding: 12px;
                border-radius: 12px;
                margin-bottom: 1rem;
                border-left: 4px solid #c33;
            }
            @keyframes fadeIn {
                from { opacity: 0; transform: translateY(-20px); }
                to { opacity: 1; transform: translateY(0); }
            }
        </style>
    </head>
    <body>
        <div class="login-container">
            <div class="login-card">
                <div class="login-logo">
                    <h1><i class="fas fa-shield-alt"></i> Rentify Admin</h1>
                    <p>Enterprise Administrative Control Panel</p>
                </div>
                <?php if(isset($login_error)): ?>
                    <div class="error-message">
                        <i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($login_error) ?>
                    </div>
                <?php endif; ?>
                <form method="POST">
                    <div class="input-group">
                        <i class="fas fa-user"></i>
                        <input type="text" name="username" placeholder="Username" required>
                    </div>
                    <div class="input-group">
                        <i class="fas fa-lock"></i>
                        <input type="password" name="password" placeholder="Password" required>
                    </div>
                    <button type="submit" name="login" class="btn btn-primary btn-block" style="padding: 14px; font-size: 1.1rem;">
                        <i class="fas fa-sign-in-alt"></i> Access Admin Panel
                    </button>
                </form>
                <div style="text-align: center; margin-top: 1.5rem;">
                    <a href="index.php" style="color: #667eea; text-decoration: none;">
                        <i class="fas fa-arrow-left"></i> Return to Main Site
                    </a>
                </div>
            </div>
        </div>
    </body>
    </html>
    <?php
    exit();
}

// Get current page
$page = isset($_GET['page']) ? $_GET['page'] : 'dashboard';

// Get statistics
$stats = [];

// Users stats
$users_result = $conn->query("SELECT COUNT(*) as total, SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active FROM users");
$users_data = $users_result->fetch_assoc();
$stats['total_users'] = $users_data['total'];
$stats['active_users'] = $users_data['active'];

// Items stats
$items_result = $conn->query("SELECT COUNT(*) as total, SUM(CASE WHEN is_available = 1 THEN 1 ELSE 0 END) as available FROM items");
$items_data = $items_result->fetch_assoc();
$stats['total_items'] = $items_data['total'];
$stats['available_items'] = $items_data['available'];

// Rentals stats
$rentals_result = $conn->query("SELECT COUNT(*) as total, SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending FROM rental_requests");
$rentals_data = $rentals_result->fetch_assoc();
$stats['total_rentals'] = $rentals_data['total'];
$stats['pending_rentals'] = $rentals_data['pending'];

// Revenue stats
$revenue_result = $conn->query("SELECT COALESCE(SUM(total_cost), 0) as total FROM rental_requests WHERE status IN ('approved','completed')");
$revenue_data = $revenue_result->fetch_assoc();
$stats['total_revenue'] = $revenue_data['total'];

// Handle actions
if (isset($_POST['action'])) {
    $action = $_POST['action'];
    
    if ($action === 'block_user') {
        $user_id = intval($_POST['user_id']);
        $conn->query("UPDATE users SET is_active = 0 WHERE id = $user_id");
        $_SESSION['admin_message'] = "User blocked successfully";
    }
    
    if ($action === 'unblock_user') {
        $user_id = intval($_POST['user_id']);
        $conn->query("UPDATE users SET is_active = 1 WHERE id = $user_id");
        $_SESSION['admin_message'] = "User unblocked successfully";
    }
    
    if ($action === 'delete_user') {
        $user_id = intval($_POST['user_id']);
        $conn->query("DELETE FROM users WHERE id = $user_id");
        $_SESSION['admin_message'] = "User deleted permanently";
    }
    
    if ($action === 'hide_item') {
        $item_id = intval($_POST['item_id']);
        $conn->query("UPDATE items SET is_available = 0 WHERE id = $item_id");
        $_SESSION['admin_message'] = "Item hidden successfully";
    }
    
    if ($action === 'show_item') {
        $item_id = intval($_POST['item_id']);
        $conn->query("UPDATE items SET is_available = 1 WHERE id = $item_id");
        $_SESSION['admin_message'] = "Item shown successfully";
    }
    
    header("Location: admin.php?page=$page");
    exit();
}

// Get data for tables
$users = null;
$items = null;
$rentals = null;

$per_page = 20;
$offset = (isset($_GET['p']) ? intval($_GET['p']) - 1 : 0) * $per_page;

if ($page === 'users') {
    $users = $conn->query("SELECT * FROM users ORDER BY created_at DESC LIMIT $offset, $per_page");
    $total_users = $stats['total_users'];
    $total_pages = ceil($total_users / $per_page);
} elseif ($page === 'items') {
    $items = $conn->query("SELECT i.*, u.fullname as owner_name FROM items i JOIN users u ON i.user_id = u.id ORDER BY i.created_at DESC LIMIT $offset, $per_page");
    $total_items = $stats['total_items'];
    $total_pages = ceil($total_items / $per_page);
} elseif ($page === 'rentals') {
    $rentals = $conn->query("SELECT r.*, i.name as item_name, u.fullname as renter_name FROM rental_requests r JOIN items i ON r.item_id = i.id JOIN users u ON r.renter_user_id = u.id ORDER BY r.requested_at DESC LIMIT $offset, $per_page");
    $total_rentals = $stats['total_rentals'];
    $total_pages = ceil($total_rentals / $per_page);
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Panel - Rentify</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .admin-wrapper {
            display: flex;
            min-height: 100vh;
        }
        
        .admin-sidebar {
            width: 280px;
            background: linear-gradient(180deg, #1e293b 0%, #0f172a 100%);
            color: white;
            position: fixed;
            height: 100vh;
            overflow-y: auto;
        }
        
        .admin-sidebar-header {
            padding: 2rem;
            text-align: center;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }
        
        .admin-sidebar-header h2 {
            font-size: 1.5rem;
            background: linear-gradient(135deg, #667eea, #764ba2);
            -webkit-background-clip: text;
            background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        
        .admin-user-info {
            padding: 1.5rem;
            border-bottom: 1px solid rgba(255,255,255,0.1);
            background: rgba(0,0,0,0.2);
        }
        
        .admin-user-info h4 {
            margin-bottom: 0.25rem;
        }
        
        .admin-user-info p {
            font-size: 0.85rem;
            color: #94a3b8;
        }
        
        .admin-nav {
            padding: 1rem 0;
        }
        
        .admin-nav-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 0.75rem 1.5rem;
            color: #cbd5e1;
            text-decoration: none;
            transition: all 0.3s;
            border-left: 3px solid transparent;
        }
        
        .admin-nav-item:hover,
        .admin-nav-item.active {
            background: rgba(255,255,255,0.1);
            color: white;
            border-left-color: #667eea;
        }
        
        .admin-main {
            flex: 1;
            margin-left: 280px;
            padding: 2rem;
        }
        
        .admin-header {
            background: white;
            border-radius: 20px;
            padding: 1.5rem 2rem;
            margin-bottom: 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 4px 20px rgba(0,0,0,0.05);
        }
        
        .admin-header h1 {
            font-size: 1.8rem;
            color: #1e293b;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .stat-card {
            background: white;
            border-radius: 20px;
            padding: 1.5rem;
            display: flex;
            align-items: center;
            gap: 1.5rem;
            box-shadow: 0 4px 20px rgba(0,0,0,0.05);
        }
        
        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
        }
        
        .stat-icon.users { background: #e0e7ff; color: #667eea; }
        .stat-icon.items { background: #dcfce7; color: #10b981; }
        .stat-icon.rentals { background: #fff3e3; color: #f59e0b; }
        .stat-icon.revenue { background: #fce7f3; color: #ec4899; }
        
        .stat-info h3 {
            font-size: 0.85rem;
            color: #64748b;
            margin-bottom: 0.5rem;
        }
        
        .stat-info .number {
            font-size: 2rem;
            font-weight: 800;
            color: #1e293b;
        }
        
        .dashboard-card {
            background: white;
            border-radius: 20px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            box-shadow: 0 4px 20px rgba(0,0,0,0.05);
        }
        
        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
        }
        
        .card-header h2 {
            font-size: 1.3rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .data-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .data-table th,
        .data-table td {
            padding: 1rem;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
        }
        
        .data-table th {
            background: #f8fafc;
            font-weight: 700;
            color: #1e293b;
        }
        
        .data-table tr:hover {
            background: #f8fafc;
        }
        
        .status-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            display: inline-block;
        }
        
        .status-active { background: #d4edda; color: #155724; }
        .status-inactive { background: #f8d7da; color: #721c24; }
        .status-pending { background: #fff3cd; color: #856404; }
        
        .action-buttons {
            display: flex;
            gap: 8px;
        }
        
        .btn-sm {
            padding: 6px 12px;
            font-size: 0.8rem;
            border-radius: 8px;
            border: none;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .pagination {
            display: flex;
            gap: 8px;
            justify-content: center;
            margin-top: 2rem;
        }
        
        .page-btn {
            padding: 8px 16px;
            border: 2px solid #e2e8f0;
            background: white;
            border-radius: 8px;
            text-decoration: none;
            color: #475569;
            transition: all 0.3s;
        }
        
        .page-btn:hover,
        .page-btn.active {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            border-color: transparent;
        }
        
        .message {
            padding: 1rem;
            border-radius: 12px;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .message.success {
            background: #d4edda;
            color: #155724;
            border-left: 4px solid #28a745;
        }
        
        @media (max-width: 768px) {
            .admin-sidebar {
                transform: translateX(-100%);
                z-index: 1000;
            }
            .admin-sidebar.active {
                transform: translateX(0);
            }
            .admin-main {
                margin-left: 0;
            }
            .stats-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="admin-wrapper">
        <div class="admin-sidebar">
            <div class="admin-sidebar-header">
                <h2><i class="fas fa-shield-alt"></i> Rentify</h2>
                <p>Admin Panel</p>
            </div>
            <div class="admin-user-info">
                <h4><?= htmlspecialchars($_SESSION['admin_fullname']) ?></h4>
                <p><i class="fas fa-user-tag"></i> <?= ucfirst($_SESSION['admin_role']) ?></p>
                <p><i class="fas fa-envelope"></i> <?= htmlspecialchars($_SESSION['admin_email']) ?></p>
            </div>
            <div class="admin-nav">
                <a href="admin.php?page=dashboard" class="admin-nav-item <?= $page === 'dashboard' ? 'active' : '' ?>">
                    <i class="fas fa-tachometer-alt"></i> Dashboard
                </a>
                <a href="admin.php?page=users" class="admin-nav-item <?= $page === 'users' ? 'active' : '' ?>">
                    <i class="fas fa-users"></i> Manage Users
                </a>
                <a href="admin.php?page=items" class="admin-nav-item <?= $page === 'items' ? 'active' : '' ?>">
                    <i class="fas fa-boxes"></i> Manage Items
                </a>
                <a href="admin.php?page=rentals" class="admin-nav-item <?= $page === 'rentals' ? 'active' : '' ?>">
                    <i class="fas fa-handshake"></i> Manage Rentals
                </a>
                <hr style="border-color: rgba(255,255,255,0.1); margin: 1rem;">
                <a href="admin.php?logout=1" class="admin-nav-item" style="color: #f87171;">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </div>
        </div>
        
        <div class="admin-main">
            <div class="admin-header">
                <h1>
                    <?php
                    switch($page) {
                        case 'dashboard': echo '<i class="fas fa-tachometer-alt"></i> Dashboard Overview'; break;
                        case 'users': echo '<i class="fas fa-users"></i> User Management'; break;
                        case 'items': echo '<i class="fas fa-boxes"></i> Item Management'; break;
                        case 'rentals': echo '<i class="fas fa-handshake"></i> Rental Management'; break;
                        default: echo 'Admin Panel';
                    }
                    ?>
                </h1>
                <span class="admin-badge">
                    <i class="fas fa-calendar"></i> <?= date('F j, Y') ?>
                </span>
            </div>
            
            <?php if(isset($_SESSION['admin_message'])): ?>
                <div class="message success">
                    <i class="fas fa-check-circle"></i> <?= $_SESSION['admin_message'] ?>
                </div>
                <?php unset($_SESSION['admin_message']); ?>
            <?php endif; ?>
            
            <?php if($page === 'dashboard'): ?>
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-icon users"><i class="fas fa-users"></i></div>
                        <div class="stat-info">
                            <h3>Total Users</h3>
                            <div class="number"><?= $stats['total_users'] ?></div>
                            <small><?= $stats['active_users'] ?> active users</small>
                        </div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-icon items"><i class="fas fa-boxes"></i></div>
                        <div class="stat-info">
                            <h3>Total Items</h3>
                            <div class="number"><?= $stats['total_items'] ?></div>
                            <small><?= $stats['available_items'] ?> available</small>
                        </div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-icon rentals"><i class="fas fa-handshake"></i></div>
                        <div class="stat-info">
                            <h3>Total Rentals</h3>
                            <div class="number"><?= $stats['total_rentals'] ?></div>
                            <small><?= $stats['pending_rentals'] ?> pending</small>
                        </div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-icon revenue"><i class="fas fa-dollar-sign"></i></div>
                        <div class="stat-info">
                            <h3>Total Revenue</h3>
                            <div class="number">NPR <?= number_format($stats['total_revenue']) ?></div>
                        </div>
                    </div>
                </div>
            <?php elseif($page === 'users'): ?>
                <div class="dashboard-card">
                    <div class="card-header">
                        <h2><i class="fas fa-users"></i> User Directory</h2>
                        <span>Total: <?= $stats['total_users'] ?> users</span>
                    </div>
                    <table class="data-table">
                        <thead>
                            <tr><th>ID</th><th>User</th><th>Contact</th><th>Location</th><th>Joined</th><th>Status</th><th>Actions</th></tr>
                        </thead>
                        <tbody>
                            <?php if($users): while($user = $users->fetch_assoc()): ?>
                            <tr>
                                <td>#<?= $user['id'] ?></td>
                                <td><strong><?= htmlspecialchars($user['fullname']) ?></strong><br><small><?= htmlspecialchars($user['email']) ?></small></td>
                                <td><?= htmlspecialchars($user['phone'] ?? 'N/A') ?></td>
                                <td><?= htmlspecialchars($user['address'] ?? 'N/A') ?></td>
                                <td><?= date('M d, Y', strtotime($user['created_at'])) ?></td>
                                <td>
                                    <span class="status-badge <?= $user['is_active'] ? 'status-active' : 'status-inactive' ?>">
                                        <?= $user['is_active'] ? 'ACTIVE' : 'BLOCKED' ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="action-buttons">
                                        <?php if($user['is_active']): ?>
                                        <form method="POST">
                                            <input type="hidden" name="action" value="block_user">
                                            <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                                            <button type="submit" class="btn-sm btn-warning" onclick="return confirm('Block this user?')">
                                                <i class="fas fa-ban"></i>
                                            </button>
                                        </form>
                                        <?php else: ?>
                                        <form method="POST">
                                            <input type="hidden" name="action" value="unblock_user">
                                            <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                                            <button type="submit" class="btn-sm btn-success" onclick="return confirm('Unblock this user?')">
                                                <i class="fas fa-check"></i>
                                            </button>
                                        </form>
                                        <?php endif; ?>
                                        <?php if($_SESSION['admin_role'] === 'super_admin'): ?>
                                        <form method="POST">
                                            <input type="hidden" name="action" value="delete_user">
                                            <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                                            <button type="submit" class="btn-sm btn-danger" onclick="return confirm('Delete user permanently? This cannot be undone!')">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endwhile; endif; ?>
                        </tbody>
                    </table>
                    <?php if(isset($total_pages) && $total_pages > 1): ?>
                    <div class="pagination">
                        <?php for($i = 1; $i <= min($total_pages, 10); $i++): ?>
                            <a href="admin.php?page=users&p=<?= $i ?>" class="page-btn <?= (isset($_GET['p']) ? intval($_GET['p']) : 1) == $i ? 'active' : '' ?>"><?= $i ?></a>
                        <?php endfor; ?>
                    </div>
                    <?php endif; ?>
                </div>
            <?php elseif($page === 'items'): ?>
                <div class="dashboard-card">
                    <div class="card-header">
                        <h2><i class="fas fa-boxes"></i> Item Inventory</h2>
                        <span>Total: <?= $stats['total_items'] ?> items</span>
                    </div>
                    <table class="data-table">
                        <thead>
                            <tr><th>ID</th><th>Item</th><th>Owner</th><th>Category</th><th>Price/Day</th><th>Location</th><th>Status</th><th>Actions</th></tr>
                        </thead>
                        <tbody>
                            <?php if($items): while($item = $items->fetch_assoc()): ?>
                            <tr>
                                <td>#<?= $item['id'] ?></td>
                                <td><strong><?= htmlspecialchars($item['name']) ?></strong><br><small><?= htmlspecialchars(substr($item['description'], 0, 40)) ?>...</small></td>
                                <td><?= htmlspecialchars($item['owner_name']) ?></td>
                                <td><?= ucfirst($item['category']) ?></td>
                                <td>NPR <?= number_format($item['price_per_day']) ?></td>
                                <td><?= htmlspecialchars($item['location']) ?></td>
                                <td>
                                    <span class="status-badge <?= $item['is_available'] ? 'status-active' : 'status-inactive' ?>">
                                        <?= $item['is_available'] ? 'AVAILABLE' : 'HIDDEN' ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="action-buttons">
                                        <?php if($item['is_available']): ?>
                                        <form method="POST">
                                            <input type="hidden" name="action" value="hide_item">
                                            <input type="hidden" name="item_id" value="<?= $item['id'] ?>">
                                            <button type="submit" class="btn-sm btn-warning" onclick="return confirm('Hide this item?')">
                                                <i class="fas fa-eye-slash"></i>
                                            </button>
                                        </form>
                                        <?php else: ?>
                                        <form method="POST">
                                            <input type="hidden" name="action" value="show_item">
                                            <input type="hidden" name="item_id" value="<?= $item['id'] ?>">
                                            <button type="submit" class="btn-sm btn-success" onclick="return confirm('Show this item?')">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                        </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endwhile; endif; ?>
                        </tbody>
                    </table>
                </div>
            <?php elseif($page === 'rentals'): ?>
                <div class="dashboard-card">
                    <div class="card-header">
                        <h2><i class="fas fa-handshake"></i> Rental Requests</h2>
                    </div>
                    <table class="data-table">
                        <thead>
                            <tr><th>ID</th><th>Item</th><th>Renter</th><th>Period</th><th>Total Cost</th><th>Status</th><th>Requested</th></tr>
                        </thead>
                        <tbody>
                            <?php if($rentals): while($rental = $rentals->fetch_assoc()): ?>
                            <tr>
                                <td>#<?= $rental['id'] ?></td>
                                <td><?= htmlspecialchars($rental['item_name']) ?></td>
                                <td><?= htmlspecialchars($rental['renter_name']) ?></td>
                                <td><?= date('M d', strtotime($rental['start_date'])) ?> - <?= date('M d', strtotime($rental['end_date'])) ?></td>
                                <td>NPR <?= number_format($rental['total_cost']) ?></td>
                                <td>
                                    <span class="status-badge status-<?= $rental['status'] ?>">
                                        <?= ucfirst($rental['status']) ?>
                                    </span>
                                </td>
                                <td><?= date('M d, Y', strtotime($rental['requested_at'])) ?></td>
                            </tr>
                            <?php endwhile; endif; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>