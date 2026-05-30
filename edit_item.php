<?php
session_start();
require_once 'db.php';
require_once 'functions.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

if (!isset($_GET['id'])) {
    header("Location: dashboard.php");
    exit();
}

$item_id = intval($_GET['id']);
$user_id = $_SESSION['user_id'];

// Check if item belongs to user
$stmt = $conn->prepare("SELECT * FROM items WHERE id = ? AND user_id = ?");
$stmt->bind_param("ii", $item_id, $user_id);
$stmt->execute();
$item = $stmt->get_result()->fetch_assoc();

if (!$item) {
    header("Location: dashboard.php");
    exit();
}
$stmt->close();

$unread_count = getUnreadMessageCount($conn, $user_id);
$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $errors[] = "Security token invalid.";
    }
    
    $name = trim($_POST['name']);
    $description = trim($_POST['description']);
    $category = trim($_POST['category']);
    $price_per_day = floatval($_POST['price_per_day']);
    $location = trim($_POST['location']);
    $contact_phone = trim($_POST['contact_phone'] ?? '');
    $is_available = isset($_POST['is_available']) ? 1 : 0;
    
    // Validation
    if (empty($name) || strlen($name) > 100) $errors[] = "Item name must be between 1-100 characters.";
    if (empty($description) || strlen($description) > 1000) $errors[] = "Description must be between 1-1000 characters.";
    $allowed_categories = ['tools', 'electronics', 'furniture', 'sports', 'outdoor', 'clothing', 'vehicles', 'party'];
    if (!in_array($category, $allowed_categories)) $errors[] = "Please select a valid category.";
    if ($price_per_day <= 0 || $price_per_day > 100000) $errors[] = "Price must be between NPR 1 and 100,000.";
    if (empty($location)) $errors[] = "Location is required.";
    
    // Handle image upload
    $final_image_url = $item['image_url'];
    
    if (!empty($_FILES['image_file']['name'])) {
        $allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        $max_size = 5 * 1024 * 1024;
        $file = $_FILES['image_file'];
        
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime_type = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);
        
        if (!in_array($mime_type, $allowed_types)) {
            $errors[] = "Only JPG, PNG, GIF, and WebP images are allowed.";
        } elseif ($file['size'] > $max_size) {
            $errors[] = "Image size must be less than 5MB.";
        } else {
            $upload_dir = 'uploads/';
            if (!file_exists($upload_dir)) mkdir($upload_dir, 0755, true);
            
            $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
            $filename = uniqid() . '_' . time() . '.' . $extension;
            $upload_path = $upload_dir . $filename;
            
            if (move_uploaded_file($file['tmp_name'], $upload_path)) {
                // Delete old image if it was uploaded
                if (!empty($item['image_url']) && strpos($item['image_url'], 'uploads/') === 0 && file_exists($item['image_url'])) {
                    unlink($item['image_url']);
                }
                $final_image_url = $upload_path;
            } else {
                $errors[] = "Failed to upload image.";
            }
        }
    }
    
    if (empty($errors)) {
        $update = $conn->prepare("UPDATE items SET name=?, description=?, category=?, price_per_day=?, location=?, contact_phone=?, image_url=?, is_available=? WHERE id=? AND user_id=?");
        $update->bind_param("sssdsssiii", $name, $description, $category, $price_per_day, $location, $contact_phone, $final_image_url, $is_available, $item_id, $user_id);
        
        if ($update->execute()) {
            $success = "Item updated successfully!";
            log_activity($conn, $user_id, 'edit_item', "Edited item: $name");
            // Refresh item data
            $item['name'] = $name;
            $item['description'] = $description;
            $item['category'] = $category;
            $item['price_per_day'] = $price_per_day;
            $item['location'] = $location;
            $item['contact_phone'] = $contact_phone;
            $item['image_url'] = $final_image_url;
            $item['is_available'] = $is_available;
        } else {
            $errors[] = "Database error: " . $update->error;
        }
        $update->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Item - Rentify</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .form-container {
            max-width: 700px;
            margin: 100px auto 50px;
            background: white;
            padding: 3rem;
            border-radius: 24px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.08);
        }
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.5rem;
        }
        .image-preview {
            margin-top: 1rem;
            text-align: center;
        }
        .image-preview img {
            max-width: 200px;
            border-radius: 12px;
        }
        @media (max-width: 768px) {
            .form-container { padding: 1.5rem; margin-top: 80px; }
            .form-row { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <header class="header">
        <div class="container">
            <a href="index.php" class="brand">
                <div class="logo">RH</div>
                <div class="brand-text"><h1>Rentify</h1><p>Edit Item</p></div>
            </a>
            <nav class="nav">
                <a href="index.php" class="nav-link">Home</a>
                <a href="dashboard.php" class="nav-link">Dashboard</a>
                <a href="messages.php" class="nav-link"><i class="fas fa-envelope"></i> Messages<?php if($unread_count>0): ?><span class="unread-badge"><?= $unread_count ?></span><?php endif; ?></a>
                <span class="welcome-text">Hello, <?= htmlspecialchars($_SESSION['fullname']) ?> 👋</span>
                <button class="theme-toggle"><i class="fas fa-sun"></i> <span>Light</span></button>
                <a href="logout.php" class="btn btn-primary">Logout</a>
            </nav>
        </div>
    </header>

    <main>
        <div class="container">
            <div class="form-container">
                <h1 class="section-title" style="text-align:center; margin-bottom:2rem;">Edit Item</h1>
                
                <?php if($success): ?>
                    <div class="message success" style="margin-bottom:1rem;"><i class="fas fa-check-circle"></i> <?= $success ?></div>
                <?php endif; ?>
                
                <?php if(!empty($errors)): ?>
                    <div class="message error" style="margin-bottom:1rem;">
                        <strong><i class="fas fa-exclamation-triangle"></i> Please fix:</strong>
                        <ul><?php foreach($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul>
                    </div>
                <?php endif; ?>
                
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                    
                    <div class="form-group">
                        <label class="form-label">Item Name *</label>
                        <input type="text" name="name" class="form-control" value="<?= htmlspecialchars($item['name']) ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Description *</label>
                        <textarea name="description" class="form-control" rows="4" required><?= htmlspecialchars($item['description']) ?></textarea>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Category *</label>
                            <select name="category" class="form-control" required>
                                <option value="tools" <?= $item['category']=='tools'?'selected':'' ?>>Tools & Equipment</option>
                                <option value="electronics" <?= $item['category']=='electronics'?'selected':'' ?>>Electronics</option>
                                <option value="furniture" <?= $item['category']=='furniture'?'selected':'' ?>>Furniture</option>
                                <option value="sports" <?= $item['category']=='sports'?'selected':'' ?>>Sports Equipment</option>
                                <option value="outdoor" <?= $item['category']=='outdoor'?'selected':'' ?>>Outdoor Gear</option>
                                <option value="clothing" <?= $item['category']=='clothing'?'selected':'' ?>>Clothing</option>
                                <option value="vehicles" <?= $item['category']=='vehicles'?'selected':'' ?>>Vehicles</option>
                                <option value="party" <?= $item['category']=='party'?'selected':'' ?>>Party Supplies</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Price per Day (NPR) *</label>
                            <input type="number" name="price_per_day" class="form-control" step="0.01" min="1" max="100000" value="<?= htmlspecialchars($item['price_per_day']) ?>" required>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Location *</label>
                            <input type="text" name="location" class="form-control" value="<?= htmlspecialchars($item['location']) ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Contact Phone</label>
                            <input type="tel" name="contact_phone" class="form-control" value="<?= htmlspecialchars($item['contact_phone'] ?? '') ?>">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Current Image</label>
                        <?php if(!empty($item['image_url'])): ?>
                            <div class="image-preview">
                                <img src="<?= htmlspecialchars($item['image_url']) ?>" alt="Current">
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Upload New Image (optional)</label>
                        <input type="file" name="image_file" class="form-control" accept="image/*">
                        <small>Leave empty to keep current image. Max 5MB.</small>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-checkbox">
                            <input type="checkbox" name="is_available" value="1" <?= $item['is_available'] ? 'checked' : '' ?>> Item is available for rent
                        </label>
                    </div>
                    
                    <div class="form-actions" style="display: flex; gap: 1rem;">
                        <button type="submit" class="btn btn-primary">Update Item</button>
                        <a href="dashboard.php" class="btn btn-outline">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </main>
    
    <script src="assets/js/app.js"></script>
</body>
</html>