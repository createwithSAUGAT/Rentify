<?php
session_start();
require_once 'db.php';
require_once 'functions.php';

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$errors = [];
$success = '';

$unread_count = getUnreadMessageCount($conn, $user_id);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $errors[] = "Security token invalid. Please try again.";
    }
    
    $name = trim($_POST['name']);
    $description = trim($_POST['description']);
    $category = trim($_POST['category']);
    $price_per_day = floatval($_POST['price_per_day']);
    $location = trim($_POST['location']);
    $contact_phone = trim($_POST['contact_phone'] ?? '');
    $image_url = trim($_POST['image_url'] ?? '');
    
    // Validation
    if (empty($name) || strlen($name) > 100) {
        $errors[] = "Item name must be between 1-100 characters.";
    }
    
    if (empty($description) || strlen($description) > 1000) {
        $errors[] = "Description must be between 1-1000 characters.";
    }
    
    $allowed_categories = ['tools', 'electronics', 'furniture', 'sports', 'outdoor', 'clothing', 'vehicles', 'party'];
    if (empty($category) || !in_array($category, $allowed_categories)) {
        $errors[] = "Please select a valid category.";
    }
    
    if ($price_per_day <= 0 || $price_per_day > 100000) {
        $errors[] = "Price must be between NPR 1 and 100,000.";
    }
    
    if (empty($location) || strlen($location) > 100) {
        $errors[] = "Location must be between 1-100 characters.";
    }
    
    // Handle image upload
    $final_image_url = '';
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
            if (!file_exists($upload_dir)) {
                mkdir($upload_dir, 0755, true);
            }
            $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
            $filename = uniqid() . '_' . time() . '.' . $extension;
            $upload_path = $upload_dir . $filename;
            if (move_uploaded_file($file['tmp_name'], $upload_path)) {
                $final_image_url = $upload_path;
            } else {
                $errors[] = "Failed to upload image.";
            }
        }
    } elseif (!empty($image_url)) {
        $final_image_url = $image_url;
    } else {
        // Default images per category
        $default_images = [
            'tools' => 'https://images.unsplash.com/photo-1504148455328-c376907d081c?w=500',
            'electronics' => 'https://images.unsplash.com/photo-1498049794561-7780e7231661?w=500',
            'furniture' => 'https://images.unsplash.com/photo-1555041469-a586c61ea9bc?w=500',
            'sports' => 'https://images.unsplash.com/photo-1571019613454-1cb2f99b2d8b?w=500',
            'outdoor' => 'https://images.unsplash.com/photo-1504280390367-361c6d9f38f4?w=500',
            'clothing' => 'https://images.unsplash.com/photo-1445205170230-053b83016050?w=500',
            'vehicles' => 'https://images.unsplash.com/photo-1549317661-bd32c8ce0db2?w=500',
            'party' => 'https://images.unsplash.com/photo-1519671482749-fd09be7ccebf?w=500'
        ];
        $final_image_url = $default_images[$category] ?? 'https://images.unsplash.com/photo-1560472354-b33ff0c44a43?w=500';
    }
    
    if (empty($errors)) {
        $stmt = $conn->prepare("INSERT INTO items (user_id, name, description, category, price_per_day, location, contact_phone, image_url) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("isssdsss", $user_id, $name, $description, $category, $price_per_day, $location, $contact_phone, $final_image_url);
        
        if ($stmt->execute()) {
            $success = "Item posted successfully!";
            log_activity($conn, $user_id, 'post_item', "Posted item: $name");
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            $_POST = [];
        } else {
            $errors[] = "Database error: " . $stmt->error;
        }
        $stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Post Item - Rentify</title>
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
            max-width: 100%;
            max-height: 200px;
            border-radius: 12px;
        }
        .error-message {
            background: #fee;
            color: #c33;
            padding: 12px;
            border-radius: 12px;
            margin-bottom: 1rem;
            border-left: 4px solid #c33;
        }
        .success-message {
            background: #d4edda;
            color: #155724;
            padding: 12px;
            border-radius: 12px;
            margin-bottom: 1rem;
            border-left: 4px solid #28a745;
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
                <div class="brand-text"><h1>Rentify</h1><p>Post Item</p></div>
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
                <h1 class="section-title" style="text-align:center; margin-bottom:2rem;">Post New Item</h1>
                
                <?php if($success): ?>
                    <div class="success-message">
                        <i class="fas fa-check-circle"></i> <?= $success ?>
                        <br><a href="dashboard.php" class="btn btn-success btn-small" style="margin-top: 10px;">Go to Dashboard</a>
                    </div>
                <?php endif; ?>
                
                <?php if(!empty($errors)): ?>
                    <div class="error-message">
                        <strong><i class="fas fa-exclamation-triangle"></i> Please fix:</strong>
                        <ul style="margin: 8px 0 0 20px;"><?php foreach($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul>
                    </div>
                <?php endif; ?>
                
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                    
                    <div class="form-group">
                        <label class="form-label">Item Name *</label>
                        <input type="text" name="name" class="form-control" placeholder="e.g., Power Drill, DSLR Camera" value="<?= htmlspecialchars($_POST['name'] ?? '') ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Description *</label>
                        <textarea name="description" class="form-control" placeholder="Describe your item, its condition, and any important details" rows="4" required><?= htmlspecialchars($_POST['description'] ?? '') ?></textarea>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Category *</label>
                            <select name="category" class="form-control" required onchange="updatePreview()">
                                <option value="">Select Category</option>
                                <option value="tools" <?= ($_POST['category']??'')=='tools'?'selected':'' ?>>Tools & Equipment</option>
                                <option value="electronics" <?= ($_POST['category']??'')=='electronics'?'selected':'' ?>>Electronics</option>
                                <option value="furniture" <?= ($_POST['category']??'')=='furniture'?'selected':'' ?>>Furniture</option>
                                <option value="sports" <?= ($_POST['category']??'')=='sports'?'selected':'' ?>>Sports Equipment</option>
                                <option value="outdoor" <?= ($_POST['category']??'')=='outdoor'?'selected':'' ?>>Outdoor Gear</option>
                                <option value="clothing" <?= ($_POST['category']??'')=='clothing'?'selected':'' ?>>Clothing</option>
                                <option value="vehicles" <?= ($_POST['category']??'')=='vehicles'?'selected':'' ?>>Vehicles</option>
                                <option value="party" <?= ($_POST['category']??'')=='party'?'selected':'' ?>>Party Supplies</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Price per Day (NPR) *</label>
                            <input type="number" name="price_per_day" class="form-control" placeholder="e.g., 500" step="0.01" min="1" max="100000" value="<?= htmlspecialchars($_POST['price_per_day'] ?? '') ?>" required>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Location *</label>
                            <input type="text" name="location" class="form-control" placeholder="e.g., Kathmandu" value="<?= htmlspecialchars($_POST['location'] ?? '') ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Contact Phone</label>
                            <input type="tel" name="contact_phone" class="form-control" placeholder="e.g., 9841000001" value="<?= htmlspecialchars($_POST['contact_phone'] ?? '') ?>">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Image URL (optional)</label>
                        <input type="url" name="image_url" id="image_url" class="form-control" placeholder="https://example.com/image.jpg" value="<?= htmlspecialchars($_POST['image_url'] ?? '') ?>" oninput="updatePreview()">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Or Upload Image</label>
                        <input type="file" name="image_file" class="form-control" accept="image/*" onchange="handleFileUpload(this)">
                        <small>Max size: 5MB (JPG, PNG, GIF, WebP)</small>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Image Preview</label>
                        <div class="image-preview" id="imagePreview">
                            <div class="preview-placeholder" style="padding: 2rem; background: #f8fafc; border-radius: 12px; text-align: center; color: #64748b;">
                                <i class="fas fa-image" style="font-size: 3rem;"></i>
                                <p>Select a category or enter URL to see preview</p>
                            </div>
                        </div>
                    </div>
                    
                    <button type="submit" class="btn btn-primary btn-block" style="padding: 1rem;">
                        <i class="fas fa-plus"></i> Post Item
                    </button>
                </form>
            </div>
        </div>
    </main>
    
    <script>
        function updatePreview() {
            const category = document.querySelector('select[name="category"]').value;
            const imageUrl = document.getElementById('image_url').value;
            const preview = document.getElementById('imagePreview');
            
            const defaultImages = {
                'tools': 'https://images.unsplash.com/photo-1504148455328-c376907d081c?w=500',
                'electronics': 'https://images.unsplash.com/photo-1498049794561-7780e7231661?w=500',
                'furniture': 'https://images.unsplash.com/photo-1555041469-a586c61ea9bc?w=500',
                'sports': 'https://images.unsplash.com/photo-1571019613454-1cb2f99b2d8b?w=500',
                'outdoor': 'https://images.unsplash.com/photo-1504280390367-361c6d9f38f4?w=500',
                'clothing': 'https://images.unsplash.com/photo-1445205170230-053b83016050?w=500',
                'vehicles': 'https://images.unsplash.com/photo-1549317661-bd32c8ce0db2?w=500',
                'party': 'https://images.unsplash.com/photo-1519671482749-fd09be7ccebf?w=500'
            };
            
            let imgSrc = imageUrl;
            if (!imgSrc && category && defaultImages[category]) {
                imgSrc = defaultImages[category];
            }
            
            if (imgSrc) {
                preview.innerHTML = `<img src="${imgSrc}" alt="Preview" onerror="this.onerror=null; this.parentElement.innerHTML='<div style=\"padding:2rem;text-align:center;\"><i class=\"fas fa-exclamation-triangle\"></i><p>Image failed to load</p></div>'">`;
            } else {
                preview.innerHTML = '<div class="preview-placeholder" style="padding:2rem;background:#f8fafc;border-radius:12px;text-align:center;color:#64748b;"><i class="fas fa-image" style="font-size:3rem;"></i><p>Select a category or enter URL to see preview</p></div>';
            }
        }
        
        function handleFileUpload(input) {
            const preview = document.getElementById('imagePreview');
            const file = input.files[0];
            
            if (file) {
                document.getElementById('image_url').value = '';
                
                if (file.size > 5 * 1024 * 1024) {
                    alert('File is too large. Max size is 5MB.');
                    input.value = '';
                    return;
                }
                
                const reader = new FileReader();
                reader.onload = function(e) {
                    preview.innerHTML = `<img src="${e.target.result}" alt="Preview" style="max-width:100%; max-height:200px; border-radius:12px;">`;
                };
                reader.readAsDataURL(file);
            } else {
                updatePreview();
            }
        }
        
        document.querySelector('select[name="category"]').addEventListener('change', updatePreview);
        updatePreview();
    </script>
    <script src="assets/js/app.js"></script>
</body>
</html>