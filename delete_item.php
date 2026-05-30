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

$item_id = intval($_GET['id']);
$user_id = $_SESSION['user_id'];

// Check if item belongs to user
$check = $conn->prepare("SELECT id, image_url, name FROM items WHERE id = ? AND user_id = ?");
$check->bind_param("ii", $item_id, $user_id);
$check->execute();
$item = $check->get_result()->fetch_assoc();

if (!$item) {
    header("Location: dashboard.php");
    exit();
}
$check->close();

// Delete item
$delete = $conn->prepare("DELETE FROM items WHERE id = ?");
$delete->bind_param("i", $item_id);

if ($delete->execute()) {
    // Delete image if it was uploaded
    if (!empty($item['image_url']) && strpos($item['image_url'], 'uploads/') === 0 && file_exists($item['image_url'])) {
        unlink($item['image_url']);
    }
    log_activity($conn, $user_id, 'delete_item', "Deleted item: {$item['name']}");
    $_SESSION['admin_message'] = "Item deleted successfully!";
} else {
    $_SESSION['admin_message'] = "Error deleting item.";
}
$delete->close();

header("Location: dashboard.php");
exit();
?>