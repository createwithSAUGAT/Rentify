<?php
function getCategoryIcon($category) {
    $icons = [
        'tools' => 'tools',
        'electronics' => 'tv',
        'furniture' => 'couch',
        'sports' => 'basketball-ball',
        'outdoor' => 'campground',
        'clothing' => 'tshirt',
        'vehicles' => 'car',
        'party' => 'glass-cheers'
    ];
    return $icons[$category] ?? 'box';
}

function getStarRating($rating) {
    $rating = floatval($rating);
    $fullStars = floor($rating);
    $halfStar = ($rating - $fullStars) >= 0.5;
    $emptyStars = 5 - $fullStars - ($halfStar ? 1 : 0);
    $stars = '';
    
    for ($i = 0; $i < $fullStars; $i++) {
        $stars .= '<span class="star filled">★</span>';
    }
    if ($halfStar) {
        $stars .= '<span class="star half">★</span>';
    }
    for ($i = 0; $i < $emptyStars; $i++) {
        $stars .= '<span class="star empty">★</span>';
    }
    return $stars;
}

function timeAgo($datetime) {
    $time = strtotime($datetime);
    $now = time();
    $diff = $now - $time;
    
    if ($diff < 0) return 'just now';
    if ($diff < 60) return $diff . ' second' . ($diff != 1 ? 's' : '') . ' ago';
    if ($diff < 3600) {
        $mins = floor($diff / 60);
        return $mins . ' minute' . ($mins > 1 ? 's' : '') . ' ago';
    }
    if ($diff < 86400) {
        $hours = floor($diff / 3600);
        return $hours . ' hour' . ($hours > 1 ? 's' : '') . ' ago';
    }
    if ($diff < 2592000) {
        $days = floor($diff / 86400);
        return $days . ' day' . ($days > 1 ? 's' : '') . ' ago';
    }
    if ($diff < 31536000) {
        $months = floor($diff / 2592000);
        return $months . ' month' . ($months > 1 ? 's' : '') . ' ago';
    }
    $years = floor($diff / 31536000);
    return $years . ' year' . ($years > 1 ? 's' : '') . ' ago';
}

function formatNPR($amount) {
    return 'NPR ' . number_format($amount, 0, '.', ',');
}

function truncateText($text, $length = 100) {
    if (strlen($text) <= $length) return $text;
    return substr($text, 0, $length) . '...';
}

function sanitize($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data);
    return $data;
}

function generateCSRFToken() {
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function getCurrentUserId() {
    return $_SESSION['user_id'] ?? null;
}

function getUnreadMessageCount($conn, $user_id) {
    $stmt = $conn->prepare("SELECT COUNT(*) FROM messages WHERE receiver_id = ? AND is_read = 0");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $count = $stmt->get_result()->fetch_row()[0];
    $stmt->close();
    return $count;
}
?>