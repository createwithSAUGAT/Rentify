<?php
session_start();
require_once 'db.php';
require_once 'functions.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
update_last_seen($conn, $user_id);

$other_user_id = isset($_GET['user']) ? intval($_GET['user']) : 0;
$item_id = isset($_GET['item']) ? intval($_GET['item']) : 0;

// Mark messages as read when viewing conversation
if ($other_user_id > 0) {
    $mark_read = $conn->prepare("UPDATE messages SET is_read = 1 WHERE sender_id = ? AND receiver_id = ? AND is_read = 0");
    $mark_read->bind_param("ii", $other_user_id, $user_id);
    $mark_read->execute();
    $mark_read->close();
}

// Send message
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_message'])) {
    $receiver_id = intval($_POST['receiver_id']);
    $item_id_msg = !empty($_POST['item_id']) ? intval($_POST['item_id']) : null;
    $message = trim($_POST['message']);
    
    if (empty($message)) {
        $error = "Message cannot be empty";
    } elseif ($receiver_id == $user_id) {
        $error = "You cannot message yourself";
    } else {
        $conn->begin_transaction();
        
        try {
            // Insert message
            $insert = $conn->prepare("INSERT INTO messages (sender_id, receiver_id, item_id, message) VALUES (?, ?, ?, ?)");
            $insert->bind_param("iiis", $user_id, $receiver_id, $item_id_msg, $message);
            $insert->execute();
            $message_id = $conn->insert_id;
            $insert->close();
            
            // Update or create conversation
            $user1 = min($user_id, $receiver_id);
            $user2 = max($user_id, $receiver_id);
            
            $conv_check = $conn->prepare("SELECT id FROM conversations WHERE user1_id = ? AND user2_id = ? AND (item_id = ? OR (item_id IS NULL AND ? IS NULL))");
            $conv_check->bind_param("iiii", $user1, $user2, $item_id_msg, $item_id_msg);
            $conv_check->execute();
            $conv_result = $conv_check->get_result();
            
            if ($conv_result->num_rows > 0) {
                $conv = $conv_result->fetch_assoc();
                $update_conv = $conn->prepare("UPDATE conversations SET last_message_id = ?, last_message_time = NOW() WHERE id = ?");
                $update_conv->bind_param("ii", $message_id, $conv['id']);
                $update_conv->execute();
                $update_conv->close();
            } else {
                $insert_conv = $conn->prepare("INSERT INTO conversations (user1_id, user2_id, item_id, last_message_id, last_message_time) VALUES (?, ?, ?, ?, NOW())");
                $insert_conv->bind_param("iiii", $user1, $user2, $item_id_msg, $message_id);
                $insert_conv->execute();
                $insert_conv->close();
            }
            
            $conn->commit();
            header("Location: messages.php?user=" . $receiver_id . "&item=" . $item_id_msg . "&sent=1");
            exit();
            
        } catch (Exception $e) {
            $conn->rollback();
            $error = "Failed to send message. Please try again.";
        }
    }
}

// Get conversations
$conversations = $conn->prepare("
    SELECT 
        c.*,
        CASE WHEN c.user1_id = ? THEN u2.fullname ELSE u1.fullname END as other_user_name,
        CASE WHEN c.user1_id = ? THEN u2.email ELSE u1.email END as other_user_email,
        CASE WHEN c.user1_id = ? THEN u2.last_seen ELSE u1.last_seen END as other_user_last_seen,
        CASE WHEN c.user1_id = ? THEN u2.id ELSE u1.id END as other_user_id,
        i.name as item_name,
        m.message as last_message,
        m.created_at as last_message_time,
        m.sender_id as last_sender_id,
        (SELECT COUNT(*) FROM messages m2 WHERE m2.receiver_id = ? AND m2.sender_id = CASE WHEN c.user1_id = ? THEN u2.id ELSE u1.id END AND m2.is_read = 0) as unread_count
    FROM conversations c
    JOIN users u1 ON c.user1_id = u1.id
    JOIN users u2 ON c.user2_id = u2.id
    LEFT JOIN items i ON c.item_id = i.id
    LEFT JOIN messages m ON c.last_message_id = m.id
    WHERE c.user1_id = ? OR c.user2_id = ?
    ORDER BY c.last_message_time DESC
");
$conversations->bind_param("iiiiiiii", $user_id, $user_id, $user_id, $user_id, $user_id, $user_id, $user_id, $user_id);
$conversations->execute();
$conversations_result = $conversations->get_result();
$conversations->close();

// Get messages for specific conversation
$messages = [];
$other_user = null;
$item_info = null;

if ($other_user_id > 0) {
    // Get other user info
    $user_info = $conn->prepare("SELECT id, fullname, email, phone, last_seen FROM users WHERE id = ?");
    $user_info->bind_param("i", $other_user_id);
    $user_info->execute();
    $other_user = $user_info->get_result()->fetch_assoc();
    $user_info->close();
    
    // Get item info if specified
    if ($item_id > 0) {
        $item_info_stmt = $conn->prepare("SELECT id, name, price_per_day, image_url FROM items WHERE id = ?");
        $item_info_stmt->bind_param("i", $item_id);
        $item_info_stmt->execute();
        $item_info = $item_info_stmt->get_result()->fetch_assoc();
        $item_info_stmt->close();
    }
    
    // Get messages
    $msg_query = $conn->prepare("
        SELECT m.*, u_sender.fullname as sender_name, u_receiver.fullname as receiver_name, i.name as item_name
        FROM messages m
        JOIN users u_sender ON m.sender_id = u_sender.id
        JOIN users u_receiver ON m.receiver_id = u_receiver.id
        LEFT JOIN items i ON m.item_id = i.id
        WHERE (m.sender_id = ? AND m.receiver_id = ?) OR (m.sender_id = ? AND m.receiver_id = ?)
        ORDER BY m.created_at ASC
    ");
    $msg_query->bind_param("iiii", $user_id, $other_user_id, $other_user_id, $user_id);
    $msg_query->execute();
    $messages = $msg_query->get_result()->fetch_all(MYSQLI_ASSOC);
    $msg_query->close();
}

$total_unread = getUnreadMessageCount($conn, $user_id);
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Messages - Rentify</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .messages-container {
            height: calc(100vh - 80px);
            margin-top: 80px;
            display: flex;
            background: white;
            border-radius: 24px;
            overflow: hidden;
            box-shadow: 0 4px 20px rgba(0,0,0,0.05);
        }
        .conversations-list {
            width: 320px;
            border-right: 1px solid #e2e8f0;
            display: flex;
            flex-direction: column;
            background: #f8fafc;
        }
        .conversations-header {
            padding: 1.5rem;
            border-bottom: 1px solid #e2e8f0;
        }
        .conversations-header h2 {
            font-size: 1.2rem;
        }
        .conversations-items {
            flex: 1;
            overflow-y: auto;
        }
        .conversation-item {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 1rem;
            border-bottom: 1px solid #e2e8f0;
            cursor: pointer;
            text-decoration: none;
            color: inherit;
            transition: background 0.3s;
        }
        .conversation-item:hover {
            background: #f1f5f9;
        }
        .conversation-item.active {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
        }
        .conversation-avatar {
            width: 48px;
            height: 48px;
            background: linear-gradient(135deg, #667eea, #764ba2);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 700;
            font-size: 1.2rem;
            flex-shrink: 0;
        }
        .conversation-info {
            flex: 1;
            min-width: 0;
        }
        .conversation-info h4 {
            font-size: 1rem;
            margin-bottom: 0.25rem;
        }
        .conversation-info p {
            font-size: 0.85rem;
            color: #64748b;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .conversation-item.active .conversation-info p {
            color: rgba(255,255,255,0.8);
        }
        .unread-count {
            background: #ef4444;
            color: white;
            padding: 2px 8px;
            border-radius: 20px;
            font-size: 0.7rem;
            font-weight: 600;
        }
        .chat-area {
            flex: 1;
            display: flex;
            flex-direction: column;
        }
        .chat-header {
            padding: 1.5rem;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        .chat-messages {
            flex: 1;
            padding: 1.5rem;
            overflow-y: auto;
            display: flex;
            flex-direction: column;
            gap: 1rem;
            background: #f8fafc;
        }
        .message-item {
            display: flex;
            flex-direction: column;
            max-width: 70%;
        }
        .message-item.sent {
            align-self: flex-end;
        }
        .message-item.received {
            align-self: flex-start;
        }
        .message-bubble {
            padding: 0.75rem 1rem;
            border-radius: 18px;
            word-wrap: break-word;
        }
        .message-item.sent .message-bubble {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            border-bottom-right-radius: 4px;
        }
        .message-item.received .message-bubble {
            background: white;
            border: 1px solid #e2e8f0;
            border-bottom-left-radius: 4px;
        }
        .message-meta {
            font-size: 0.7rem;
            margin-top: 0.25rem;
            color: #94a3b8;
        }
        .chat-footer {
            padding: 1.5rem;
            border-top: 1px solid #e2e8f0;
            background: white;
        }
        .message-form {
            display: flex;
            gap: 1rem;
        }
        .message-form input {
            flex: 1;
            padding: 0.75rem;
            border: 2px solid #e2e8f0;
            border-radius: 40px;
            font-size: 1rem;
        }
        .message-form input:focus {
            outline: none;
            border-color: #667eea;
        }
        .message-form button {
            padding: 0.75rem 1.5rem;
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            border: none;
            border-radius: 40px;
            cursor: pointer;
            font-weight: 600;
        }
        .empty-state {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            color: #94a3b8;
            text-align: center;
        }
        @media (max-width: 768px) {
            .messages-container { flex-direction: column; height: auto; }
            .conversations-list { width: 100%; height: 300px; }
        }
    </style>
</head>
<body>
    <header class="header">
        <div class="container">
            <a href="index.php" class="brand">
                <div class="logo">RH</div>
                <div class="brand-text"><h1>Rentify</h1><p>Messages</p></div>
            </a>
            <nav class="nav">
                <a href="index.php" class="nav-link">Home</a>
                <a href="dashboard.php" class="nav-link">Dashboard</a>
                <a href="messages.php" class="nav-link active"><i class="fas fa-envelope"></i> Messages<?php if($total_unread>0): ?><span class="unread-badge"><?= $total_unread ?></span><?php endif; ?></a>
                <span class="welcome-text">Hello, <?= htmlspecialchars($_SESSION['fullname']) ?> 👋</span>
                <button class="theme-toggle"><i class="fas fa-sun"></i> <span>Light</span></button>
                <a href="logout.php" class="btn btn-primary">Logout</a>
            </nav>
        </div>
    </header>

    <main class="container">
        <div class="messages-container">
            <div class="conversations-list">
                <div class="conversations-header">
                    <h2><i class="fas fa-comments"></i> Conversations</h2>
                </div>
                <div class="conversations-items">
                    <?php if($conversations_result->num_rows > 0): ?>
                        <?php while($conv = $conversations_result->fetch_assoc()): ?>
                            <a href="messages.php?user=<?= $conv['other_user_id'] ?><?= $conv['item_id'] ? '&item=' . $conv['item_id'] : '' ?>" 
                               class="conversation-item <?= $conv['other_user_id'] == $other_user_id ? 'active' : '' ?>">
                                <div class="conversation-avatar">
                                    <?= strtoupper(substr($conv['other_user_name'], 0, 1)) ?>
                                </div>
                                <div class="conversation-info">
                                    <h4><?= htmlspecialchars($conv['other_user_name']) ?>
                                        <?php if($conv['unread_count'] > 0): ?>
                                            <span class="unread-count"><?= $conv['unread_count'] ?></span>
                                        <?php endif; ?>
                                    </h4>
                                    <p><?= htmlspecialchars(substr($conv['last_message'] ?? 'No messages', 0, 40)) ?></p>
                                </div>
                            </a>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div style="padding: 2rem; text-align: center; color: #94a3b8;">
                            <i class="fas fa-inbox" style="font-size: 2rem;"></i>
                            <p>No conversations yet</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="chat-area">
                <?php if($other_user_id > 0 && $other_user): ?>
                    <div class="chat-header">
                        <div class="conversation-avatar">
                            <?= strtoupper(substr($other_user['fullname'], 0, 1)) ?>
                        </div>
                        <div>
                            <h3><?= htmlspecialchars($other_user['fullname']) ?></h3>
                            <?php if($item_info): ?>
                                <small><i class="fas fa-box"></i> Re: <?= htmlspecialchars($item_info['name']) ?></small>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="chat-messages" id="chatMessages">
                        <?php foreach($messages as $msg): 
                            $is_sent = $msg['sender_id'] == $user_id;
                        ?>
                            <div class="message-item <?= $is_sent ? 'sent' : 'received' ?>">
                                <div class="message-bubble"><?= nl2br(htmlspecialchars($msg['message'])) ?></div>
                                <div class="message-meta">
                                    <?= date('M d, H:i', strtotime($msg['created_at'])) ?>
                                    <?php if($is_sent && $msg['is_read']): ?> • Read <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        <div id="newMessagesContainer"></div>
                    </div>
                    
                    <div class="chat-footer">
                        <form method="POST" class="message-form" id="messageForm">
                            <input type="hidden" name="receiver_id" value="<?= $other_user_id ?>">
                            <input type="hidden" name="item_id" value="<?= $item_id ?>">
                            <input type="text" name="message" id="messageInput" placeholder="Type a message..." required autocomplete="off">
                            <button type="submit" name="send_message"><i class="fas fa-paper-plane"></i> Send</button>
                        </form>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-comments" style="font-size: 4rem; margin-bottom: 1rem;"></i>
                        <h3>Select a conversation</h3>
                        <p>Choose a user from the left to start chatting</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>
    
    <script>
        // Scroll to bottom
        const chatMessages = document.getElementById('chatMessages');
        if (chatMessages) {
            chatMessages.scrollTop = chatMessages.scrollHeight;
        }
        
        // Enter to send
        const messageInput = document.getElementById('messageInput');
        if (messageInput) {
            messageInput.addEventListener('keypress', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    document.getElementById('messageForm').submit();
                }
            });
        }
        
        // Auto-refresh messages
        let lastMessageCount = <?= count($messages) ?>;
        const otherUserId = <?= $other_user_id ?: 0 ?>;
        const currentUserId = <?= $user_id ?>;
        
        function checkForNewMessages() {
            if (otherUserId === 0) return;
            
            fetch('get_new_messages.php?user=' + otherUserId)
                .then(response => response.json())
                .then(data => {
                    if (data.new_messages && data.new_messages.length > 0) {
                        data.new_messages.forEach(msg => {
                            const isSent = msg.sender_id == currentUserId;
                            const messageDiv = document.createElement('div');
                            messageDiv.className = 'message-item ' + (isSent ? 'sent' : 'received');
                            messageDiv.innerHTML = `
                                <div class="message-bubble">${msg.message.replace(/\n/g, '<br>')}</div>
                                <div class="message-meta">${new Date(msg.created_at).toLocaleTimeString()}</div>
                            `;
                            document.getElementById('chatMessages').appendChild(messageDiv);
                            document.getElementById('chatMessages').scrollTop = document.getElementById('chatMessages').scrollHeight;
                        });
                    }
                })
                .catch(err => console.log('Error:', err));
        }
        
        if (otherUserId > 0) {
            setInterval(checkForNewMessages, 3000);
        }
    </script>
    <script src="assets/js/app.js"></script>
</body>
</html>