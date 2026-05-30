<?php
// api/sync-transaction.php - Receive offline transactions

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');

require_once '../config/db.php';

$data = json_decode(file_get_contents('php://input'), true);

if (!$data) {
    echo json_encode(['success' => false, 'message' => 'No data received']);
    exit;
}

// Check if transaction already exists
$checkStmt = $pdo->prepare("SELECT id FROM transactions WHERE offline_id = ?");
$checkStmt->execute([$data['offline_transaction_id'] ?? '']);

if ($checkStmt->fetch()) {
    echo json_encode(['success' => true, 'message' => 'Transaction already synced']);
    exit;
}

// Generate real transaction ID
$realTransactionId = 'TXN-' . date('Ymd') . '-' . strtoupper(uniqid());

// Insert transaction
$stmt = $pdo->prepare("
    INSERT INTO transactions (
        transaction_id, offline_id, kiosk_id, operator_id, operator_name,
        nin, client_name, amount, payment_method, phone_number, status, 
        offline_created_at, created_at
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'paid', ?, NOW())
");

$result = $stmt->execute([
    $realTransactionId,
    $data['offline_transaction_id'] ?? null,
    $data['kiosk_id'],
    $data['operator_id'],
    $data['operator_name'],
    $data['nin'],
    $data['name'],
    $data['amount'],
    $data['payment_method'],
    $data['phone'],
    $data['created_at']
]);

if ($result) {
    echo json_encode([
        'success' => true,
        'transaction_id' => $realTransactionId,
        'message' => 'Transaction synced successfully'
    ]);
} else {
    echo json_encode(['success' => false, 'message' => 'Failed to save transaction']);
}
?>