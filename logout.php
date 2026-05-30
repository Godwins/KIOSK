<?php
// logout.php
session_start();
require_once 'config/db.php';

// Log the logout action
if (isset($_SESSION['user_id']) && isset($_SESSION['kiosk_id'])) {
    try {
        $stmt = $pdo->prepare("
            INSERT INTO kiosk_operators_log (user_id, username, kiosk_id, action, ip_address, user_agent)
            VALUES (?, ?, ?, 'logout', ?, ?)
        ");
        $stmt->execute([
            $_SESSION['user_id'],
            $_SESSION['username'],
            $_SESSION['kiosk_id'],
            $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
        ]);
    } catch (Exception $e) {
        // Silently fail logging
    }
}

// Destroy session
session_destroy();

// Redirect to login
header('Location: login.php');
exit;
?>