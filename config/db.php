<?php
// config/db.php - Enhanced for multi-kiosk

$host = 'localhost';
$dbname = 'kiosk_prototype';
$username = 'root';
$password = '';

$KIOSK_ID = 'K001';  // IMPORTANT: Define this!

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec("SET time_zone = '+03:00'");
} catch(PDOException $e) {
    error_log("Database connection failed: " . $e->getMessage());
    die(json_encode(['success' => false, 'message' => 'Database connection failed']));
}

// Helper functions
function generateTransactionId() {
    return 'TXN-' . date('Ymd') . '-' . strtoupper(uniqid());
}

function logPaymentAttempt($transactionId, $paymentMethod, $request, $response, $status) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("
            INSERT INTO payment_logs (transaction_id, payment_method, request_payload, response_payload, status, created_at) 
            VALUES (?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([
            $transactionId, 
            $paymentMethod, 
            json_encode($request), 
            json_encode($response), 
            $status
        ]);
    } catch (Exception $e) {
        error_log("Failed to log payment: " . $e->getMessage());
    }
}
?>