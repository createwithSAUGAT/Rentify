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

// Verify that the user is the renter
$check = $conn->prepare("SELECT id, renter_user_id FROM rental_requests WHERE id = ?");
$check->bind_param("i", $request_id);
$check->execute();
$request = $check->get_result()->fetch_assoc();

if (!$request || $request['renter_user_id'] != $user_id) {
    header("Location: dashboard.php");
    exit();
}
$check->close();

$update = $conn->prepare("UPDATE rental_requests SET status = 'cancelled' WHERE id = ?");
$update->bind_param("i", $request_id);
$update->execute();
$update->close();

log_activity($conn, $user_id, 'cancel_rental', "Cancelled rental request #$request_id");

$_SESSION['admin_message'] = "Rental request cancelled!";
header("Location: dashboard.php");
exit();
?>