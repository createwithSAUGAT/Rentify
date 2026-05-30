<?php
$host = 'localhost';
$username = 'root';
$password = '';
$database = 'Rentify';

$conn = @mysqli_connect($host, $username, $password);

if (!$conn) {
    die("<div style='text-align:center;padding:50px;font-family:Arial;'>
            <h1 style='color:#dc2626'>🔌 Database Connection Error</h1>
            <p>Could not connect to MySQL. Please make sure MySQL is running.</p>
            <div style='background:#f3f4f6;padding:20px;border-radius:8px;display:inline-block;'>
                <strong>Quick Fix:</strong><br>
                1. Open XAMPP Control Panel<br>
                2. Click Start next to MySQL<br>
                3. Refresh this page
            </div>
         </div>");
}

mysqli_query($conn, "CREATE DATABASE IF NOT EXISTS $database");
mysqli_select_db($conn, $database);
mysqli_set_charset($conn, "utf8mb4");

// Create tables if they don't exist
$tables = [
    "CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        fullname VARCHAR(100) NOT NULL,
        email VARCHAR(100) UNIQUE NOT NULL,
        password VARCHAR(255) NOT NULL,
        phone VARCHAR(20),
        address TEXT,
        profile_image VARCHAR(500),
        is_active BOOLEAN DEFAULT TRUE,
        last_seen TIMESTAMP NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )",
    "CREATE TABLE IF NOT EXISTS items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        name VARCHAR(255) NOT NULL,
        description TEXT,
        category VARCHAR(50),
        price_per_day DECIMAL(10,2) NOT NULL,
        location VARCHAR(255) NOT NULL,
        contact_phone VARCHAR(20),
        image_url VARCHAR(500),
        is_available BOOLEAN DEFAULT TRUE,
        views_count INT DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )",
    "CREATE TABLE IF NOT EXISTS rental_requests (
        id INT AUTO_INCREMENT PRIMARY KEY,
        item_id INT NOT NULL,
        renter_user_id INT NOT NULL,
        start_date DATE NOT NULL,
        end_date DATE NOT NULL,
        total_days INT NOT NULL,
        total_cost DECIMAL(10,2) NOT NULL,
        status ENUM('pending','approved','rejected','completed','cancelled') DEFAULT 'pending',
        message TEXT,
        requested_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE,
        FOREIGN KEY (renter_user_id) REFERENCES users(id) ON DELETE CASCADE
    )",
    "CREATE TABLE IF NOT EXISTS messages (
        id INT AUTO_INCREMENT PRIMARY KEY,
        sender_id INT NOT NULL,
        receiver_id INT NOT NULL,
        item_id INT,
        message TEXT NOT NULL,
        is_read BOOLEAN DEFAULT FALSE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (receiver_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE SET NULL
    )",
    "CREATE TABLE IF NOT EXISTS conversations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user1_id INT NOT NULL,
        user2_id INT NOT NULL,
        item_id INT,
        last_message_id INT,
        last_message_time TIMESTAMP NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (user1_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (user2_id) REFERENCES users(id) ON DELETE CASCADE,
        UNIQUE KEY unique_conversation (user1_id, user2_id, item_id)
    )",
    "CREATE TABLE IF NOT EXISTS reviews (
        id INT AUTO_INCREMENT PRIMARY KEY,
        item_id INT NOT NULL,
        user_id INT NOT NULL,
        rental_request_id INT,
        rating DECIMAL(2,1) NOT NULL,
        comment TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )",
    "CREATE TABLE IF NOT EXISTS admin_users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(50) UNIQUE NOT NULL,
        password VARCHAR(255) NOT NULL,
        fullname VARCHAR(100) NOT NULL,
        email VARCHAR(100) UNIQUE NOT NULL,
        role ENUM('super_admin','moderator','support') DEFAULT 'moderator',
        is_active BOOLEAN DEFAULT TRUE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )",
    "CREATE TABLE IF NOT EXISTS audit_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT,
        admin_username VARCHAR(50),
        action_type VARCHAR(50) NOT NULL,
        description TEXT NOT NULL,
        ip_address VARCHAR(45),
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )",
    "CREATE TABLE IF NOT EXISTS admin_notifications (
        id INT AUTO_INCREMENT PRIMARY KEY,
        type VARCHAR(50) DEFAULT 'info',
        title VARCHAR(255) NOT NULL,
        message TEXT NOT NULL,
        priority ENUM('low','medium','high','critical') DEFAULT 'medium',
        is_read BOOLEAN DEFAULT FALSE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )",
    "CREATE TABLE IF NOT EXISTS user_reports (
        id INT AUTO_INCREMENT PRIMARY KEY,
        reporter_id INT NOT NULL,
        reported_user_id INT NOT NULL,
        item_id INT,
        reason VARCHAR(100) NOT NULL,
        description TEXT,
        status ENUM('pending','investigating','resolved','dismissed') DEFAULT 'pending',
        resolved_by VARCHAR(50),
        resolved_at TIMESTAMP NULL,
        admin_action TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (reporter_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (reported_user_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE SET NULL
    )"
];

foreach ($tables as $sql) {
    mysqli_query($conn, $sql);
}

// Check if admin exists
$check_admin = mysqli_query($conn, "SELECT COUNT(*) as count FROM admin_users");
$admin_row = mysqli_fetch_assoc($check_admin);
if ($admin_row['count'] == 0) {
    $hashed = password_hash('Admin@321', PASSWORD_DEFAULT);
    mysqli_query($conn, "INSERT INTO admin_users (username, password, fullname, email, role) VALUES 
        ('Admin', '$hashed', 'Administrator', 'admin@Rentify.com', 'super_admin')");
}

// Check if users exist
$check_users = mysqli_query($conn, "SELECT COUNT(*) as count FROM users");
$user_row = mysqli_fetch_assoc($check_users);
if ($user_row['count'] < 3) {
    $demo_users = [
        "INSERT INTO users (fullname, email, password, phone, address, last_seen) VALUES 
        ('John Doe', 'john@Rentify.com', '" . password_hash('password123', PASSWORD_DEFAULT) . "', '9841000001', 'Kathmandu', NOW())",
        "INSERT INTO users (fullname, email, password, phone, address, last_seen) VALUES 
        ('Jane Smith', 'jane@Rentify.com', '" . password_hash('password123', PASSWORD_DEFAULT) . "', '9841000002', 'Lalitpur', NOW())",
        "INSERT INTO users (fullname, email, password, phone, address, last_seen) VALUES 
        ('Bob Wilson', 'bob@Rentify.com', '" . password_hash('password123', PASSWORD_DEFAULT) . "', '9841000003', 'Bhaktapur', NOW())"
    ];
    foreach ($demo_users as $sql) {
        mysqli_query($conn, $sql);
    }
}

// Check if items exist
$check_items = mysqli_query($conn, "SELECT COUNT(*) as count FROM items");
$item_row = mysqli_fetch_assoc($check_items);
if ($item_row['count'] < 6) {
    $demo_items = [
        "(1, 'Bosch Power Drill', 'Professional grade hammer drill with carrying case', 'tools', 500, 'Kathmandu', '9841000001', 'https://images.unsplash.com/photo-1504148455328-c376907d081c?w=500', 1)",
        "(1, 'Canon DSLR Camera', 'EOS 1500D with 18-55mm lens and accessories', 'electronics', 800, 'Kathmandu', '9841000001', 'https://images.unsplash.com/photo-1516035069371-29a1b244cc32?w=500', 1)",
        "(2, 'Mountain Bike', 'Trek 27.5 inch mountain bike with 21 gears', 'sports', 400, 'Lalitpur', '9841000002', 'https://images.unsplash.com/photo-1576435728678-68d0fbf94e91?w=500', 1)",
        "(2, 'Camping Tent', '4-person dome tent with rainfly, easy setup', 'outdoor', 300, 'Lalitpur', '9841000002', 'https://images.unsplash.com/photo-1504280390367-361c6d9f38f4?w=500', 1)",
        "(3, 'Leather Sofa', 'Comfortable 3-seater leather sofa, like new', 'furniture', 600, 'Bhaktapur', '9841000003', 'https://images.unsplash.com/photo-1555041469-a586c61ea9bc?w=500', 1)",
        "(3, 'Sony Headphones', 'Noise cancelling wireless headphones, 30hr battery', 'electronics', 300, 'Bhaktapur', '9841000003', 'https://images.unsplash.com/photo-1505740420928-5e560c06d30e?w=500', 1)"
    ];
    foreach ($demo_items as $sql) {
        mysqli_query($conn, "INSERT INTO items (user_id, name, description, category, price_per_day, location, contact_phone, image_url, is_available) VALUES $sql");
    }
}

function log_activity($conn, $user_id, $action, $description) {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
    $stmt = $conn->prepare("INSERT INTO audit_logs (user_id, action_type, description, ip_address) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("isss", $user_id, $action, $description, $ip);
    $stmt->execute();
    $stmt->close();
}

function update_last_seen($conn, $user_id) {
    $stmt = $conn->prepare("UPDATE users SET last_seen = NOW() WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $stmt->close();
}

register_shutdown_function(function() use ($conn) {
    if ($conn) mysqli_close($conn);
});
?>