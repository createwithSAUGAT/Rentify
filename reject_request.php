<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

if (!isset($_GET['id'])) {
    header("Location: dashboard.php");
    exit();
}

$request_id = intval($_GET['id']);
$user_id = $_SESSION['user_id'];

// Verify ownership
$check = $conn->prepare("SELECT rr.id, i.user_id, i.name FROM rental_requests rr JOIN items i ON rr.item_id = i.id WHERE rr.id = ?");
$check->bind_param("i", $request_id);
$check->execute();
$request = $check->get_result()->fetch_assoc();

if (!$request || $request['user_id'] != $user_id) {
    header("Location: dashboard.php");
    exit();
}
$check->close();

$update = $conn->prepare("UPDATE rental_requests SET status = 'rejected' WHERE id = ?");
$update->bind_param("i", $request_id);
$update->execute();
$update->close();

log_activity($conn, $user_id, 'reject_rental', "Rejected rental request for item: {$request['name']}");

$_SESSION['admin_message'] = "Rental request rejected!";
header("Location: dashboard.php");
exit();
?>