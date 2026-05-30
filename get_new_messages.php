<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    exit();
}

$user_id = $_SESSION['user_id'];
$other_user = isset($_GET['user']) ? intval($_GET['user']) : 0;

if ($other_user) {
    // Get new messages from the last few seconds
    $stmt = $conn->prepare("SELECT m.*, u_sender.fullname as sender_name 
                            FROM messages m
                            JOIN users u_sender ON m.sender_id = u_sender.id
                            WHERE ((m.sender_id = ? AND m.receiver_id = ?) OR (m.sender_id = ? AND m.receiver_id = ?))
                            AND m.created_at > DATE_SUB(NOW(), INTERVAL 5 SECOND) 
                            AND m.sender_id != ?
                            ORDER BY m.created_at ASC");
    $stmt->bind_param("iiiii", $other_user, $user_id, $user_id, $other_user, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $new_messages = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    // Mark as read
    if (!empty($new_messages)) {
        $mark = $conn->prepare("UPDATE messages SET is_read = 1 WHERE sender_id = ? AND receiver_id = ? AND is_read = 0");
        $mark->bind_param("ii", $other_user, $user_id);
        $mark->execute();
        $mark->close();
    }
    
    header('Content-Type: application/json');
    echo json_encode(['new_messages' => $new_messages]);
} else {
    echo json_encode(['new_messages' => []]);
}
?>