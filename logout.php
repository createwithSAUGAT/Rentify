<?php
session_start();
$username = $_SESSION['fullname'] ?? 'User';

if (isset($_SESSION['user_id'])) {
    require_once 'db.php';
    log_activity($conn, $_SESSION['user_id'], 'logout', 'User logged out');
}

$_SESSION = array();

if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params["path"], $params["domain"], $params["secure"], $params["httponly"]);
}

session_destroy();
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Logged Out - Rentify</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .logout-container {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 2rem;
        }
        .logout-card {
            background: white;
            border-radius: 24px;
            padding: 3rem;
            text-align: center;
            box-shadow: 0 25px 50px -12px rgba(0,0,0,0.25);
            max-width: 500px;
            width: 100%;
        }
        .logout-icon {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, #10b981, #059669);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 2rem;
            color: white;
            font-size: 2rem;
        }
        .btn-group {
            display: flex;
            gap: 1rem;
            margin: 2rem 0;
            justify-content: center;
            flex-wrap: wrap;
        }
        @media (max-width: 768px) {
            .logout-card { padding: 2rem; }
            .btn-group { flex-direction: column; }
        }
    </style>
</head>
<body>
    <div class="logout-container">
        <div class="logout-card">
            <div class="logout-icon">
                <i class="fas fa-check"></i>
            </div>
            <h1>You've Been Logged Out</h1>
            <p>Goodbye, <strong><?= htmlspecialchars($username) ?></strong>! You have been successfully logged out.</p>
            <div class="btn-group">
                <a href="login.php" class="btn btn-primary">Sign In Again</a>
                <a href="index.php" class="btn btn-outline">Return to Homepage</a>
            </div>
        </div>
    </div>
    <script>setTimeout(() => window.location.href = 'login.php', 5000);</script>
</body>
</html>