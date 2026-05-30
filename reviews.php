<?php
session_start();
require_once 'db.php';
require_once 'functions.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

if (!isset($_GET['item_id'])) {
    header("Location: index.php");
    exit();
}

$item_id = intval($_GET['item_id']);


$item_stmt = $conn->prepare("SELECT i.*, u.fullname as owner_name, u.id as owner_id FROM items i JOIN users u ON i.user_id = u.id WHERE i.id = ?");
$item_stmt->bind_param("i", $item_id);
$item_stmt->execute();
$item_result = $item_stmt->get_result();

if ($item_result->num_rows == 0) {
    header("Location: index.php");
    exit();
}

$item = $item_result->fetch_assoc();
$item_stmt->close();


$rental_check = $conn->prepare("SELECT id, status, start_date, end_date FROM rental_requests 
                                WHERE item_id = ? AND renter_user_id = ? AND status = 'completed' 
                                ORDER BY end_date DESC");
$rental_check->bind_param("ii", $item_id, $user_id);
$rental_check->execute();
$rental_result = $rental_check->get_result();
$has_completed_rental = $rental_result->num_rows > 0;
$rental_data = $has_completed_rental ? $rental_result->fetch_assoc() : null;
$rental_check->close();

$any_rental_check = $conn->prepare("SELECT id FROM rental_requests WHERE item_id = ? AND renter_user_id = ?");
$any_rental_check->bind_param("ii", $item_id, $user_id);
$any_rental_check->execute();
$has_any_rental = $any_rental_check->get_result()->num_rows > 0;
$any_rental_check->close();

$existing_review = $conn->prepare("SELECT id, rating, comment, created_at FROM reviews WHERE item_id = ? AND user_id = ?");
$existing_review->bind_param("ii", $item_id, $user_id);
$existing_review->execute();
$existing_result = $existing_review->get_result();
$has_reviewed = $existing_result->num_rows > 0;
$user_review = $has_reviewed ? $existing_result->fetch_assoc() : null;
$existing_review->close();

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['review_action'])) {
    $action = $_POST['review_action'];
    
    if (!$has_completed_rental && $action !== 'delete') {
        $error = "You need to have completed a rental for this item to write a review.";
    } 
    elseif ($item['owner_id'] == $user_id && $action !== 'delete') {
        $error = "You cannot review your own item.";
    }
    else {
       
        $rating = floatval($_POST['rating']);
        $comment = trim($_POST['comment']);
        
     
        if ($action !== 'delete') {
            if ($rating < 0.5 || $rating > 5 || ($rating * 2) != floor($rating * 2)) {
                $error = "Please select a valid rating (0.5 to 5 stars in half-star increments).";
            } 
   
            elseif (empty($comment)) {
                $error = "Please write a review comment.";
            } elseif (strlen($comment) < 10) {
                $error = "Review comment must be at least 10 characters.";
            } elseif (strlen($comment) > 1000) {
                $error = "Review comment cannot exceed 1000 characters.";
            }
        }
        
        if (empty($error)) {
            if ($action === 'submit' && !$has_reviewed) {
                // Insert new review
                $insert = $conn->prepare("INSERT INTO reviews (item_id, user_id, rental_request_id, rating, comment) VALUES (?, ?, ?, ?, ?)");
                $insert->bind_param("iiids", $item_id, $user_id, $rental_data['id'], $rating, $comment);
                if ($insert->execute()) {
                    $success = "Your review has been submitted successfully! Thank you for your feedback.";
                    $has_reviewed = true;
                    // Refresh user review data
                    $new_review = $conn->prepare("SELECT id, rating, comment, created_at FROM reviews WHERE item_id = ? AND user_id = ?");
                    $new_review->bind_param("ii", $item_id, $user_id);
                    $new_review->execute();
                    $user_review = $new_review->get_result()->fetch_assoc();
                    $new_review->close();
                } else {
                    $error = "Error submitting review. Please try again.";
                }
                $insert->close();
            } 
            elseif ($action === 'update' && $has_reviewed) {
                // Update existing review
                $update = $conn->prepare("UPDATE reviews SET rating = ?, comment = ?, created_at = CURRENT_TIMESTAMP WHERE id = ? AND user_id = ?");
                $update->bind_param("dsii", $rating, $comment, $user_review['id'], $user_id);
                if ($update->execute()) {
                    $success = "Your review has been updated successfully!";
                    // Refresh user review data
                    $updated_review = $conn->prepare("SELECT id, rating, comment, created_at FROM reviews WHERE id = ?");
                    $updated_review->bind_param("i", $user_review['id']);
                    $updated_review->execute();
                    $user_review = $updated_review->get_result()->fetch_assoc();
                    $updated_review->close();
                } else {
                    $error = "Error updating review. Please try again.";
                }
                $update->close();
            }
            elseif ($action === 'delete' && $has_reviewed) {
                // Delete review (helpful votes will be deleted automatically by CASCADE)
                $delete = $conn->prepare("DELETE FROM reviews WHERE id = ? AND user_id = ?");
                $delete->bind_param("ii", $user_review['id'], $user_id);
                if ($delete->execute()) {
                    $success = "Your review has been deleted.";
                    $has_reviewed = false;
                    $user_review = null;
                } else {
                    $error = "Error deleting review. Please try again.";
                }
                $delete->close();
            }
        }
    }
}

// Get all reviews with user details and helpful counts
$reviews_stmt = $conn->prepare("
    SELECT r.*, u.fullname, u.email, u.profile_image,
           (SELECT COUNT(*) FROM review_helpful WHERE review_id = r.id AND is_helpful = 1) as helpful_count,
           (SELECT COUNT(*) FROM review_helpful WHERE review_id = r.id AND is_helpful = 0) as not_helpful_count,
           (SELECT is_helpful FROM review_helpful WHERE review_id = r.id AND user_id = ?) as user_helpful
    FROM reviews r 
    JOIN users u ON r.user_id = u.id 
    WHERE r.item_id = ? 
    ORDER BY 
        CASE WHEN r.user_id = ? THEN 0 ELSE 1 END,
        r.created_at DESC
");
$reviews_stmt->bind_param("iii", $user_id, $item_id, $user_id);
$reviews_stmt->execute();
$reviews_result = $reviews_stmt->get_result();
$reviews_stmt->close();

// Calculate average rating and distribution
$rating_stats = $conn->prepare("
    SELECT 
        AVG(rating) as avg_rating,
        COUNT(*) as total_reviews,
        SUM(CASE WHEN rating >= 4.5 THEN 1 ELSE 0 END) as five_star,
        SUM(CASE WHEN rating >= 3.5 AND rating < 4.5 THEN 1 ELSE 0 END) as four_star,
        SUM(CASE WHEN rating >= 2.5 AND rating < 3.5 THEN 1 ELSE 0 END) as three_star,
        SUM(CASE WHEN rating >= 1.5 AND rating < 2.5 THEN 1 ELSE 0 END) as two_star,
        SUM(CASE WHEN rating < 1.5 THEN 1 ELSE 0 END) as one_star
    FROM reviews 
    WHERE item_id = ?
");
$rating_stats->bind_param("i", $item_id);
$rating_stats->execute();
$stats = $rating_stats->get_result()->fetch_assoc();
$rating_stats->close();

$avg_rating = $stats['avg_rating'] ? round($stats['avg_rating'], 1) : 0;
$total_reviews = $stats['total_reviews'] ?? 0;

// Get unread messages count for header
$unread_stmt = $conn->prepare("SELECT COUNT(*) FROM messages WHERE receiver_id = ? AND is_read = 0");
$unread_stmt->bind_param("i", $user_id);
$unread_stmt->execute();
$unread_count = $unread_stmt->get_result()->fetch_row()[0];
$unread_stmt->close();

// Handle helpful/not helpful votes
if (isset($_POST['helpful_action']) && isset($_POST['review_id'])) {
    $review_id = intval($_POST['review_id']);
    $is_helpful = $_POST['helpful_action'] === 'helpful' ? 1 : 0;
    
    // Check if user already voted
    $check_vote = $conn->prepare("SELECT id, is_helpful FROM review_helpful WHERE review_id = ? AND user_id = ?");
    $check_vote->bind_param("ii", $review_id, $user_id);
    $check_vote->execute();
    $vote_result = $check_vote->get_result();
    
    if ($vote_result->num_rows > 0) {
        $vote = $vote_result->fetch_assoc();
        if ($vote['is_helpful'] == $is_helpful) {
            // Remove vote if same (toggle off)
            $delete_vote = $conn->prepare("DELETE FROM review_helpful WHERE id = ?");
            $delete_vote->bind_param("i", $vote['id']);
            $delete_vote->execute();
            $delete_vote->close();
        } else {
            // Update vote
            $update_vote = $conn->prepare("UPDATE review_helpful SET is_helpful = ? WHERE id = ?");
            $update_vote->bind_param("ii", $is_helpful, $vote['id']);
            $update_vote->execute();
            $update_vote->close();
        }
    } else {
        // Insert new vote
        $insert_vote = $conn->prepare("INSERT INTO review_helpful (review_id, user_id, is_helpful) VALUES (?, ?, ?)");
        $insert_vote->bind_param("iii", $review_id, $user_id, $is_helpful);
        $insert_vote->execute();
        $insert_vote->close();
    }
    $check_vote->close();
    
    // Redirect to prevent form resubmission
    header("Location: reviews.php?item_id=" . $item_id);
    exit();
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reviews for <?= htmlspecialchars($item['name']) ?> - Rentify</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* Enhanced Review Styles */
        :root {
            --star-color: #ffc107;
            --star-empty: #e4e5e9;
        }

        .reviews-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 2rem 0;
        }

        /* Item Header */
        .item-header {
            background: white;
            border-radius: var(--radius);
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: var(--shadow);
            display: flex;
            align-items: center;
            gap: 2rem;
            flex-wrap: wrap;
        }

        .item-header-image {
            width: 100px;
            height: 100px;
            border-radius: 12px;
            overflow: hidden;
            background: var(--light);
            flex-shrink: 0;
        }

        .item-header-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .item-header-info {
            flex: 1;
            min-width: 250px;
        }

        .item-header-info h1 {
            font-size: 2rem;
            margin-bottom: 0.5rem;
            color: var(--dark);
        }

        .item-header-meta {
            display: flex;
            gap: 1.5rem;
            color: var(--muted);
            font-size: 0.95rem;
            flex-wrap: wrap;
        }

        /* Contact Buttons */
        .contact-buttons {
            display: flex;
            gap: 0.5rem;
            margin-top: 1rem;
        }

        .contact-btn {
            padding: 0.5rem 1rem;
            border-radius: 8px;
            text-decoration: none;
            font-size: 0.9rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.3s;
        }

        .contact-btn.message {
            background: var(--primary);
            color: white;
        }

        .contact-btn.whatsapp {
            background: #25D366;
            color: white;
        }

        .contact-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 10px rgba(0,0,0,0.1);
        }

        /* Rating Summary */
        .rating-summary {
            background: white;
            border-radius: var(--radius);
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: var(--shadow);
            display: grid;
            grid-template-columns: auto 1fr;
            gap: 3rem;
        }

        .average-rating-box {
            text-align: center;
            min-width: 200px;
        }

        .big-rating {
            font-size: 4rem;
            font-weight: 900;
            color: var(--dark);
            line-height: 1;
        }

        .big-rating small {
            font-size: 1.5rem;
            color: var(--muted);
        }

        .rating-stars-large {
            display: flex;
            gap: 5px;
            justify-content: center;
            margin: 0.5rem 0;
            font-size: 1.5rem;
        }

        .rating-stars-large .star {
            cursor: default;
        }

        .total-reviews {
            color: var(--muted);
            font-size: 0.9rem;
        }

        .rating-distribution {
            flex: 1;
        }

        .rating-bar-row {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 0.75rem;
        }

        .rating-label {
            width: 60px;
            display: flex;
            align-items: center;
            gap: 4px;
            font-weight: 600;
        }

        .rating-label i {
            color: var(--star-color);
        }

        .progress-bar-container {
            flex: 1;
            height: 10px;
            background: var(--star-empty);
            border-radius: 5px;
            overflow: hidden;
        }

        .progress-bar-fill {
            height: 100%;
            background: linear-gradient(90deg, var(--star-color), #ff9f00);
            border-radius: 5px;
        }

        .rating-count {
            width: 50px;
            color: var(--muted);
            font-size: 0.9rem;
        }

        /* Review Form */
        .review-form-section {
            background: white;
            border-radius: var(--radius);
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: var(--shadow);
        }

        .review-form-section h2 {
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .half-star-rating {
            display: flex;
            flex-direction: row-reverse;
            justify-content: flex-end;
            gap: 5px;
            margin-bottom: 1.5rem;
        }

        .half-star-rating input {
            display: none;
        }

        .half-star-rating label {
            cursor: pointer;
            font-size: 2rem;
            color: var(--star-empty);
            transition: color 0.2s;
            position: relative;
        }

        .half-star-rating label.full:hover,
        .half-star-rating label.full:hover ~ label,
        .half-star-rating input:checked ~ label.full {
            color: var(--star-color);
        }

        .half-star-rating label.half {
            position: relative;
        }

        .half-star-rating label.half:after {
            content: '½';
            font-size: 1.5rem;
            position: absolute;
            left: 50%;
            transform: translateX(-50%);
            color: inherit;
        }

        .half-star-rating label.half:hover,
        .half-star-rating label.half:hover ~ label,
        .half-star-rating input:checked ~ label.half {
            color: var(--star-color);
        }

        .rating-preview {
            margin-top: 0.5rem;
            font-size: 1.1rem;
            color: var(--muted);
            font-weight: 500;
        }

        /* Reviews List */
        .reviews-list {
            background: white;
            border-radius: var(--radius);
            padding: 2rem;
            box-shadow: var(--shadow);
        }

        .reviews-list h2 {
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .review-item {
            border-bottom: 1px solid #e2e8f0;
            padding: 1.5rem 0;
            transition: all 0.3s ease;
        }

        .review-item:last-child {
            border-bottom: none;
        }

        .review-item.own-review {
            background: #f0f9ff;
            margin: -1.5rem -1.5rem 0;
            padding: 1.5rem;
            border-radius: var(--radius) var(--radius) 0 0;
        }

        .review-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 1rem;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .reviewer-info {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .reviewer-avatar {
            width: 50px;
            height: 50px;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 700;
            font-size: 1.2rem;
            flex-shrink: 0;
        }

        .reviewer-avatar img {
            width: 100%;
            height: 100%;
            border-radius: 50%;
            object-fit: cover;
        }

        .reviewer-details h4 {
            margin-bottom: 0.25rem;
            color: var(--dark);
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 5px;
        }

        .verified-badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            background: #10b981;
            color: white;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 0.7rem;
            font-weight: 600;
        }

        .owner-badge {
            background: var(--primary);
        }

        .rental-dates {
            font-size: 0.8rem;
            color: var(--muted);
        }

        .review-rating {
            display: flex;
            gap: 5px;
            font-size: 1.2rem;
            margin: 0.5rem 0;
        }

        .review-rating .star {
            cursor: default;
        }

        .review-rating .star.filled {
            color: var(--star-color);
        }

        .review-rating .star.half {
            color: var(--star-color);
            position: relative;
        }

        .review-rating .star.half:after {
            content: '½';
            font-size: 0.8rem;
            position: absolute;
            top: -2px;
            right: -5px;
        }

        .review-rating .star.empty {
            color: var(--star-empty);
        }

        .review-comment {
            color: var(--dark);
            line-height: 1.6;
            padding: 1rem 0;
        }

        .review-meta {
            display: flex;
            align-items: center;
            gap: 2rem;
            margin-top: 1rem;
            padding-top: 1rem;
            border-top: 1px solid #f1f5f9;
            font-size: 0.9rem;
            flex-wrap: wrap;
        }

        .helpful-buttons {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .helpful-btn {
            display: flex;
            align-items: center;
            gap: 5px;
            padding: 5px 12px;
            border: 1px solid #e2e8f0;
            border-radius: 20px;
            background: white;
            color: var(--muted);
            cursor: pointer;
            transition: all 0.3s;
            font-size: 0.85rem;
        }

        .helpful-btn:hover {
            background: var(--light);
            border-color: var(--primary);
            transform: translateY(-2px);
        }

        .helpful-btn.active {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
        }

        .helpful-btn.active i {
            color: white;
        }

        .helpful-btn i {
            font-size: 0.9rem;
        }

        .review-actions {
            display: flex;
            gap: 10px;
            margin-left: auto;
        }

        .edit-review-btn,
        .delete-review-btn {
            padding: 5px 12px;
            border: none;
            border-radius: 20px;
            cursor: pointer;
            font-size: 0.85rem;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .edit-review-btn {
            background: var(--primary);
            color: white;
        }

        .delete-review-btn {
            background: var(--danger);
            color: white;
        }

        .edit-review-btn:hover,
        .delete-review-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 10px rgba(0,0,0,0.1);
        }

        /* Modal */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.5);
            z-index: 2000;
            align-items: center;
            justify-content: center;
        }

        .modal.active {
            display: flex;
        }

        .modal-content {
            background: white;
            border-radius: var(--radius);
            padding: 2rem;
            max-width: 500px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
            animation: modalSlideIn 0.3s ease;
        }

        @keyframes modalSlideIn {
            from {
                transform: translateY(-50px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
        }

        .modal-close {
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: var(--muted);
            transition: color 0.3s;
        }

        .modal-close:hover {
            color: var(--danger);
        }

        .char-counter {
            text-align: right;
            font-size: 0.85rem;
            color: var(--muted);
            margin-top: 0.25rem;
        }

        .char-counter.warning {
            color: var(--warning);
        }

        .char-counter.danger {
            color: var(--danger);
        }

        /* Message styles */
        .message {
            padding: 1rem 1.5rem;
            border-radius: 8px;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 10px;
            animation: slideIn 0.3s ease;
        }

        .message.success {
            background: #d4edda;
            color: #155724;
            border-left: 4px solid #28a745;
        }

        .message.error {
            background: #f8d7da;
            color: #721c24;
            border-left: 4px solid #dc3545;
        }

        .message.info {
            background: #d1edff;
            color: #0c5460;
            border-left: 4px solid #17a2b8;
        }

        @keyframes slideIn {
            from {
                transform: translateY(-20px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        /* Empty state */
        .empty-state {
            text-align: center;
            padding: 4rem 2rem;
            color: var(--muted);
        }

        .empty-state i {
            font-size: 4rem;
            margin-bottom: 1rem;
            opacity: 0.5;
        }

        .empty-state h3 {
            font-size: 1.5rem;
            margin-bottom: 0.5rem;
            color: var(--dark);
        }

        /* Responsive */
        @media (max-width: 768px) {
            .rating-summary {
                grid-template-columns: 1fr;
                gap: 1.5rem;
            }
            
            .item-header {
                flex-direction: column;
                text-align: center;
            }
            
            .item-header-meta {
                justify-content: center;
            }
            
            .contact-buttons {
                justify-content: center;
            }
            
            .review-header {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .review-actions {
                margin-left: 0;
                width: 100%;
            }
            
            .edit-review-btn,
            .delete-review-btn {
                flex: 1;
                justify-content: center;
            }
            
            .review-meta {
                flex-direction: column;
                align-items: flex-start;
                gap: 1rem;
            }
            
            .helpful-buttons {
                width: 100%;
            }
            
            .helpful-btn {
                flex: 1;
                justify-content: center;
            }
        }
    </style>
</head>
<body>
    <header class="header">
        <div class="container">
            <div class="brand">
                <div class="logo">RH</div>
                <div class="brand-text">
                    <h1>Rentify</h1>
                    <p>Reviews</p>
                </div>
            </div>
            <nav class="nav">
                <a href="index.php" class="nav-link">Home</a>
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
            </nav>
        </div>
    </header>

    <main class="container reviews-container">
        <!-- Item Header with Contact Buttons -->
        <div class="item-header">
            <div class="item-header-image">
                <?php if(!empty($item['image_url'])): ?>
                    <img src="<?= htmlspecialchars($item['image_url']) ?>" alt="<?= htmlspecialchars($item['name']) ?>">
                <?php else: ?>
                    <div style="width:100%; height:100%; background:var(--gradient); display:flex; align-items:center; justify-content:center; color:white; font-size:2rem;">
                        <i class="fas fa-box"></i>
                    </div>
                <?php endif; ?>
            </div>
            <div class="item-header-info">
                <h1><?= htmlspecialchars($item['name']) ?></h1>
                <div class="item-header-meta">
                    <span><i class="fas fa-user"></i> Owner: <?= htmlspecialchars($item['owner_name']) ?></span>
                    <span><i class="fas fa-tag"></i> <?= ucfirst($item['category']) ?></span>
                    <span><i class="fas fa-map-marker-alt"></i> <?= htmlspecialchars($item['location']) ?></span>
                </div>
                
                <!-- ================ NEW: Contact Buttons for Trust Building ================ -->
                <?php if($user_id != $item['owner_id']): ?>
                <div class="contact-buttons">
                    <a href="messages.php?user=<?= $item['owner_id'] ?>&item=<?= $item_id ?>" class="contact-btn message">
                        <i class="fas fa-envelope"></i> Message Owner
                    </a>
                    <?php if(!empty($item['contact_phone'])): ?>
                        <a href="https://wa.me/977<?= preg_replace('/[^0-9]/', '', $item['contact_phone']) ?>?text=Hi, I'm interested in your item: <?= urlencode($item['name']) ?>" target="_blank" class="contact-btn whatsapp">
                            <i class="fab fa-whatsapp"></i> WhatsApp
                        </a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
            <a href="view_item.php?id=<?= $item_id ?>" class="btn btn-ghost">
                <i class="fas fa-arrow-left"></i> Back to Item
            </a>
        </div>

        <!-- Rating Summary -->
        <?php if($total_reviews > 0): ?>
        <div class="rating-summary">
            <div class="average-rating-box">
                <div class="big-rating">
                    <?= number_format($avg_rating, 1) ?><small>/5</small>
                </div>
                <div class="rating-stars-large">
                    <?= displayStarRating($avg_rating, 'large') ?>
                </div>
                <div class="total-reviews">
                    Based on <?= $total_reviews ?> <?= $total_reviews == 1 ? 'review' : 'reviews' ?>
                </div>
            </div>
            <div class="rating-distribution">
                <?php 
                for($i = 5; $i >= 1; $i--):
                    $count = $stats[$i . '_star'] ?? 0;
                    $percentage = $total_reviews > 0 ? round(($count / $total_reviews) * 100) : 0;
                ?>
                <div class="rating-bar-row">
                    <span class="rating-label">
                        <?= $i ?> <i class="fas fa-star"></i>
                    </span>
                    <div class="progress-bar-container">
                        <div class="progress-bar-fill" style="width: <?= $percentage ?>%;"></div>
                    </div>
                    <span class="rating-count"><?= $count ?></span>
                </div>
                <?php endfor; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Success/Error Messages -->
        <?php if($error): ?>
            <div class="message error">
                <i class="fas fa-exclamation-circle"></i>
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <?php if($success): ?>
            <div class="message success">
                <i class="fas fa-check-circle"></i>
                <?= htmlspecialchars($success) ?>
            </div>
        <?php endif; ?>

        <!-- ================ FIXED: Review Form - Now shows for users with COMPLETED rentals ================ -->
        <?php if($has_completed_rental && !$has_reviewed && $item['owner_id'] != $user_id): ?>
            <div class="review-form-section">
                <h2><i class="fas fa-star"></i> Write Your Review</h2>
                <p style="color: var(--success); margin-bottom: 1rem;">
                    <i class="fas fa-check-circle"></i> You've completed a rental for this item. Thank you for sharing your experience!
                </p>
                <form method="POST" id="reviewForm" onsubmit="return validateReviewForm()">
                    <input type="hidden" name="review_action" value="submit">
                    
                    <div class="form-group">
                        <label class="form-label">Your Rating</label>
                        <div class="half-star-rating" id="starRating">
                            <input type="radio" name="rating" id="star5" value="5">
                            <label for="star5" class="full" title="5 stars">★</label>
                            
                            <input type="radio" name="rating" id="star4half" value="4.5">
                            <label for="star4half" class="half" title="4.5 stars">★</label>
                            
                            <input type="radio" name="rating" id="star4" value="4">
                            <label for="star4" class="full" title="4 stars">★</label>
                            
                            <input type="radio" name="rating" id="star3half" value="3.5">
                            <label for="star3half" class="half" title="3.5 stars">★</label>
                            
                            <input type="radio" name="rating" id="star3" value="3">
                            <label for="star3" class="full" title="3 stars">★</label>
                            
                            <input type="radio" name="rating" id="star2half" value="2.5">
                            <label for="star2half" class="half" title="2.5 stars">★</label>
                            
                            <input type="radio" name="rating" id="star2" value="2">
                            <label for="star2" class="full" title="2 stars">★</label>
                            
                            <input type="radio" name="rating" id="star1half" value="1.5">
                            <label for="star1half" class="half" title="1.5 stars">★</label>
                            
                            <input type="radio" name="rating" id="star1" value="1">
                            <label for="star1" class="full" title="1 star">★</label>
                            
                            <input type="radio" name="rating" id="starhalf" value="0.5">
                            <label for="starhalf" class="half" title="0.5 stars">★</label>
                        </div>
                        <div class="rating-preview" id="ratingPreview">Select your rating</div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Your Review</label>
                        <textarea name="comment" id="reviewComment" class="form-control" rows="5" 
                                  placeholder="Share your experience with this item. What did you like? Was the owner responsive? How was the condition?" 
                                  required maxlength="1000"></textarea>
                        <div class="char-counter" id="charCounter">0/1000 characters</div>
                    </div>
                    
                    <button type="submit" name="submit_review" class="btn btn-primary">
                        <i class="fas fa-paper-plane"></i> Submit Review
                    </button>
                </form>
            </div>
        <?php endif; ?>

        <!-- Edit Review Modal -->
        <?php if($has_reviewed && $user_review): ?>
        <div class="modal" id="editReviewModal">
            <div class="modal-content">
                <div class="modal-header">
                    <h3>Edit Your Review</h3>
                    <button class="modal-close" onclick="closeEditModal()">&times;</button>
                </div>
                <form method="POST" id="editReviewForm">
                    <input type="hidden" name="review_action" value="update">
                    
                    <div class="form-group">
                        <label class="form-label">Your Rating</label>
                        <div class="half-star-rating" id="editStarRating">
                            <input type="radio" name="rating" id="edit_star5" value="5" <?= $user_review['rating'] == 5 ? 'checked' : '' ?>>
                            <label for="edit_star5" class="full">★</label>
                            
                            <input type="radio" name="rating" id="edit_star4half" value="4.5" <?= $user_review['rating'] == 4.5 ? 'checked' : '' ?>>
                            <label for="edit_star4half" class="half">★</label>
                            
                            <input type="radio" name="rating" id="edit_star4" value="4" <?= $user_review['rating'] == 4 ? 'checked' : '' ?>>
                            <label for="edit_star4" class="full">★</label>
                            
                            <input type="radio" name="rating" id="edit_star3half" value="3.5" <?= $user_review['rating'] == 3.5 ? 'checked' : '' ?>>
                            <label for="edit_star3half" class="half">★</label>
                            
                            <input type="radio" name="rating" id="edit_star3" value="3" <?= $user_review['rating'] == 3 ? 'checked' : '' ?>>
                            <label for="edit_star3" class="full">★</label>
                            
                            <input type="radio" name="rating" id="edit_star2half" value="2.5" <?= $user_review['rating'] == 2.5 ? 'checked' : '' ?>>
                            <label for="edit_star2half" class="half">★</label>
                            
                            <input type="radio" name="rating" id="edit_star2" value="2" <?= $user_review['rating'] == 2 ? 'checked' : '' ?>>
                            <label for="edit_star2" class="full">★</label>
                            
                            <input type="radio" name="rating" id="edit_star1half" value="1.5" <?= $user_review['rating'] == 1.5 ? 'checked' : '' ?>>
                            <label for="edit_star1half" class="half">★</label>
                            
                            <input type="radio" name="rating" id="edit_star1" value="1" <?= $user_review['rating'] == 1 ? 'checked' : '' ?>>
                            <label for="edit_star1" class="full">★</label>
                            
                            <input type="radio" name="rating" id="edit_starhalf" value="0.5" <?= $user_review['rating'] == 0.5 ? 'checked' : '' ?>>
                            <label for="edit_starhalf" class="half">★</label>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Your Review</label>
                        <textarea name="comment" id="editComment" class="form-control" rows="5" 
                                  required maxlength="1000"><?= htmlspecialchars($user_review['comment']) ?></textarea>
                        <div class="char-counter" id="editCharCounter"><?= strlen($user_review['comment']) ?>/1000 characters</div>
                    </div>
                    
                    <div style="display: flex; gap: 1rem;">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Update Review
                        </button>
                        <button type="button" class="btn btn-ghost" onclick="closeEditModal()">Cancel</button>
                    </div>
                </form>
                
                <hr style="margin: 2rem 0 1rem;">
                
                <form method="POST" onsubmit="return confirm('Are you sure you want to delete your review? This cannot be undone.')">
                    <input type="hidden" name="review_action" value="delete">
                    <button type="submit" class="btn btn-danger" style="width: 100%;">
                        <i class="fas fa-trash"></i> Delete My Review
                    </button>
                </form>
            </div>
        </div>
        <?php endif; ?>

        <!-- Reviews List -->
        <div class="reviews-list">
            <h2><i class="fas fa-comments"></i> Customer Reviews (<?= $total_reviews ?>)</h2>
            
            <?php if($reviews_result->num_rows > 0): ?>
                <?php while($review = $reviews_result->fetch_assoc()): ?>
                    <div class="review-item <?= $review['user_id'] == $user_id ? 'own-review' : '' ?>">
                        <div class="review-header">
                            <div class="reviewer-info">
                                <div class="reviewer-avatar">
                                    <?php if(!empty($review['profile_image'])): ?>
                                        <img src="<?= htmlspecialchars($review['profile_image']) ?>" alt="">
                                    <?php else: ?>
                                        <?= strtoupper(substr($review['fullname'], 0, 1)) ?>
                                    <?php endif; ?>
                                </div>
                                <div class="reviewer-details">
                                    <h4>
                                        <?= htmlspecialchars($review['fullname']) ?>
                                        <?php if($review['user_id'] == $item['owner_id']): ?>
                                            <span class="verified-badge owner-badge">
                                                <i class="fas fa-crown"></i> Owner
                                            </span>
                                        <?php elseif($has_completed_rental): ?>
                                            <span class="verified-badge">
                                                <i class="fas fa-check-circle"></i> Verified Purchase
                                            </span>
                                        <?php endif; ?>
                                    </h4>
                                    <div class="rental-dates">
                                        Reviewed on <?= date('F j, Y', strtotime($review['created_at'])) ?>
                                    </div>
                                </div>
                            </div>
                            
                            <?php if($review['user_id'] == $user_id): ?>
                                <div class="review-actions">
                                    <button class="edit-review-btn" onclick="openEditModal()">
                                        <i class="fas fa-edit"></i> Edit
                                    </button>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="review-rating">
                            <?= displayStarRating($review['rating']) ?>
                        </div>

                        <div class="review-comment">
                            <?= nl2br(htmlspecialchars($review['comment'])) ?>
                        </div>

                        <div class="review-meta">
                            <div class="helpful-buttons">
                                <form method="POST" style="display: inline;">
                                    <input type="hidden" name="review_id" value="<?= $review['id'] ?>">
                                    <input type="hidden" name="helpful_action" value="helpful">
                                    <button type="submit" class="helpful-btn <?= isset($review['user_helpful']) && $review['user_helpful'] == 1 ? 'active' : '' ?>">
                                        <i class="fas fa-thumbs-up"></i> Helpful (<?= $review['helpful_count'] ?? 0 ?>)
                                    </button>
                                </form>
                                <form method="POST" style="display: inline;">
                                    <input type="hidden" name="review_id" value="<?= $review['id'] ?>">
                                    <input type="hidden" name="helpful_action" value="not_helpful">
                                    <button type="submit" class="helpful-btn <?= isset($review['user_helpful']) && $review['user_helpful'] == 0 ? 'active' : '' ?>">
                                        <i class="fas fa-thumbs-down"></i> Not Helpful (<?= $review['not_helpful_count'] ?? 0 ?>)
                                    </button>
                                </form>
                            </div>
                            <?php if($review['user_id'] == $user_id): ?>
                                <span style="color: var(--primary); font-weight: 600;">
                                    <i class="fas fa-pen"></i> Your Review
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-star"></i>
                    <h3>No Reviews Yet</h3>
                    <p>Be the first to share your experience with this item!</p>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <script>
        // Star rating preview
        const starInputs = document.querySelectorAll('input[name="rating"]');
        const ratingPreview = document.getElementById('ratingPreview');
        
        if (starInputs.length > 0 && ratingPreview) {
            starInputs.forEach(input => {
                input.addEventListener('change', function() {
                    const value = parseFloat(this.value);
                    let text = '';
                    if (value === 5) text = 'Excellent!';
                    else if (value >= 4) text = 'Very Good';
                    else if (value >= 3) text = 'Good';
                    else if (value >= 2) text = 'Fair';
                    else if (value >= 1) text = 'Poor';
                    else text = 'Very Poor';
                    
                    ratingPreview.textContent = `You selected: ${value} stars - ${text}`;
                });
            });
        }

        // Character counter for review
        const reviewComment = document.getElementById('reviewComment');
        const charCounter = document.getElementById('charCounter');
        
        if (reviewComment && charCounter) {
            reviewComment.addEventListener('input', function() {
                const length = this.value.length;
                charCounter.textContent = length + '/1000 characters';
                
                charCounter.classList.remove('warning', 'danger');
                if (length > 900) {
                    charCounter.classList.add('warning');
                }
                if (length > 980) {
                    charCounter.classList.add('danger');
                }
            });
        }

        // Edit comment character counter
        const editComment = document.getElementById('editComment');
        const editCharCounter = document.getElementById('editCharCounter');
        
        if (editComment && editCharCounter) {
            editComment.addEventListener('input', function() {
                const length = this.value.length;
                editCharCounter.textContent = length + '/1000 characters';
                
                editCharCounter.classList.remove('warning', 'danger');
                if (length > 900) {
                    editCharCounter.classList.add('warning');
                }
                if (length > 980) {
                    editCharCounter.classList.add('danger');
                }
            });
        }

        // Form validation
        function validateReviewForm() {
            const rating = document.querySelector('input[name="rating"]:checked');
            const comment = document.getElementById('reviewComment');
            
            if (!rating) {
                alert('Please select a rating');
                return false;
            }
            
            if (!comment.value.trim()) {
                alert('Please write a review comment');
                comment.focus();
                return false;
            }
            
            if (comment.value.trim().length < 10) {
                alert('Review comment must be at least 10 characters long');
                comment.focus();
                return false;
            }
            
            return true;
        }

        // Modal functions
        function openEditModal() {
            document.getElementById('editReviewModal').classList.add('active');
            document.body.style.overflow = 'hidden';
        }

        function closeEditModal() {
            document.getElementById('editReviewModal').classList.remove('active');
            document.body.style.overflow = '';
        }

        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('editReviewModal');
            if (event.target == modal) {
                closeEditModal();
            }
        }

        // Auto-hide messages after 5 seconds
        setTimeout(() => {
            document.querySelector('.message')?.remove();
        }, 5000);

        // Highlight own review
        const ownReview = document.querySelector('.own-review');
        if (ownReview) {
            ownReview.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    </script>
    <script src="assets/js/app.js"></script>
</body>
</html>

<?php
// Star rating display function
function displayStarRating($rating, $size = 'normal') {
    $rating = floatval($rating);
    $fullStars = floor($rating);
    $remainder = $rating - $fullStars;
    
    $starSize = $size === 'large' ? '1.5rem' : '1rem';
    $stars = '';
    
    // Full stars
    for ($i = 0; $i < $fullStars; $i++) {
        $stars .= '<span class="star filled" style="font-size: ' . $starSize . ';">★</span>';
    }
    
    // Half star if remainder is 0.5
    if ($remainder >= 0.25 && $remainder < 0.75) {
        $stars .= '<span class="star half" style="font-size: ' . $starSize . ';">★</span>';
        $emptyStars = 5 - $fullStars - 1;
    } 
    // Three quarter star (special case - display as filled with visual indicator)
    elseif ($remainder >= 0.75) {
        $stars .= '<span class="star filled" style="font-size: ' . $starSize . ';">★</span>';
        $emptyStars = 5 - $fullStars - 1;
    }
    else {
        $emptyStars = 5 - $fullStars;
    }
    
    // Empty stars
    for ($i = 0; $i < $emptyStars; $i++) {
        $stars .= '<span class="star empty" style="font-size: ' . $starSize . ';">★</span>';
    }
    
    return $stars;
}
?>