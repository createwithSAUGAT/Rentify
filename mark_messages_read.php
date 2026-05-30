<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id'])) {
    exit();
}

$user_id = $_SESSION['user_id'];
$other_user = isset($_GET['user']) ? intval($_GET['user']) : 0;

if ($other_user > 0) {
    $mark_read = $conn->prepare("UPDATE messages SET is_read = 1 WHERE sender_id = ? AND receiver_id = ? AND is_read = 0");
    $mark_read->bind_param("ii", $other_user, $user_id);
    $mark_read->execute();
    $mark_read->close();
}

header('Content-Type: application/json');
echo json_encode(['success' => true]);
?>