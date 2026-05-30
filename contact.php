<?php
session_start();
require_once 'db.php';
require_once 'functions.php';

$isLogged = isset($_SESSION['user_id']);
$fullname = $isLogged ? $_SESSION['fullname'] : null;
$unread_count = 0;

if ($isLogged) {
    $unread_count = getUnreadMessageCount($conn, $_SESSION['user_id']);
}

$success = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $success = "Thank you for your message! We'll get back to you soon.";
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Contact Us - Rentify</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .contact-hero {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            padding: 4rem 2rem;
            border-radius: 24px;
            text-align: center;
            margin-bottom: 3rem;
            margin-top: 100px;
        }
        .contact-layout {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 3rem;
            margin-bottom: 4rem;
        }
        .contact-form-section, .contact-info-section {
            background: white;
            padding: 2rem;
            border-radius: 24px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.05);
        }
        .contact-method {
            display: flex;
            gap: 1rem;
            margin-bottom: 1.5rem;
            padding-bottom: 1.5rem;
            border-bottom: 1px solid #e2e8f0;
        }
        .contact-icon {
            width: 50px;
            height: 50px;
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
        }
        .success-message {
            background: #d4edda;
            color: #155724;
            padding: 1rem;
            border-radius: 12px;
            margin-bottom: 1rem;
            border-left: 4px solid #28a745;
        }
        @media (max-width: 768px) {
            .contact-hero { margin-top: 80px; padding: 2rem; }
            .contact-layout { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <header class="header">
        <div class="container">
            <a href="index.php" class="brand">
                <div class="logo">RH</div>
                <div class="brand-text"><h1>Rentify</h1><p>Contact</p></div>
            </a>
            <nav class="nav">
                <a href="index.php" class="nav-link">Home</a>
                <a href="#categories" class="nav-link">Categories</a>
                <a href="contact.php" class="nav-link active">Contact</a>
                <?php if (!$isLogged): ?>
                    <a href="login.php" class="btn btn-primary">Sign In</a>
                    <a href="signup.php" class="btn btn-outline">Sign Up</a>
                <?php else: ?>
                    <a href="messages.php" class="nav-link"><i class="fas fa-envelope"></i> Messages<?php if($unread_count>0): ?><span class="unread-badge"><?= $unread_count ?></span><?php endif; ?></a>
                    <span class="welcome-text">Hello, <?= htmlspecialchars($fullname) ?> 👋</span>
                    <a href="dashboard.php" class="btn btn-outline">Dashboard</a>
                    <a href="logout.php" class="btn btn-primary">Logout</a>
                <?php endif; ?>
                <button class="theme-toggle"><i class="fas fa-sun"></i> <span>Light</span></button>
            </nav>
        </div>
    </header>

    <main class="container">
        <div class="contact-hero">
            <h1 style="font-size: 2.5rem;">Get In Touch</h1>
            <p>We're here to help you with any questions about renting items or using our platform.</p>
        </div>

        <div class="contact-layout">
            <div class="contact-form-section">
                <h2>Send us a Message</h2>
                <?php if($success): ?>
                    <div class="success-message"><i class="fas fa-check-circle"></i> <?= $success ?></div>
                <?php endif; ?>
                <form method="POST">
                    <div class="form-group">
                        <label class="form-label">Name *</label>
                        <input type="text" name="name" class="form-control" value="<?= $isLogged ? htmlspecialchars($fullname) : '' ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Email *</label>
                        <input type="email" name="email" class="form-control" value="<?= $isLogged ? htmlspecialchars($_SESSION['email']) : '' ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Subject *</label>
                        <input type="text" name="subject" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Message *</label>
                        <textarea name="message" class="form-control" rows="6" required></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary btn-block">Send Message</button>
                </form>
            </div>

            <div class="contact-info-section">
                <h2>Contact Information</h2>
                <div class="contact-method">
                    <div class="contact-icon"><i class="fas fa-map-marker-alt"></i></div>
                    <div><strong>Visit Us</strong><br>Putalisadak, Kathmandu, Nepal</div>
                </div>
                <div class="contact-method">
                    <div class="contact-icon"><i class="fas fa-phone"></i></div>
                    <div><strong>Call Us</strong><br>+977 1-1234567</div>
                </div>
                <div class="contact-method">
                    <div class="contact-icon"><i class="fas fa-envelope"></i></div>
                    <div><strong>Email Us</strong><br>info@Rentify.com</div>
                </div>
                <div class="contact-method">
                    <div class="contact-icon"><i class="fas fa-clock"></i></div>
                    <div><strong>Office Hours</strong><br>Sun-Fri: 9AM-6PM</div>
                </div>
            </div>
        </div>
    </main>

    <script src="assets/js/app.js"></script>
</body>
</html>