<?php
// admin/get_installments.php - Get payment installments for an obligation
session_start();
require_once '../config/db.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$obligationId = isset($_GET['obligation_id']) ? intval($_GET['obligation_id']) : 0;

if ($obligationId <= 0) {
    echo json_encode([]);
    exit;
}

$stmt = $pdo->prepare("
    SELECT pi.*, t.transaction_id
    FROM payment_installments pi
    JOIN transactions t ON pi.transaction_id = t.transaction_id
    WHERE pi.obligation_id = ?
    ORDER BY pi.paid_date DESC
");
$stmt->execute([$obligationId]);
echo json_encode($stmt->fetchAll());
?>