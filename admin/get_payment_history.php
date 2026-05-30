<?php
// admin/get_payment_history.php - Get payment history for a taxpayer
session_start();
require_once '../config/db.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$nin = isset($_GET['nin']) ? $_GET['nin'] : '';

if (empty($nin)) {
    echo json_encode([]);
    exit;
}

$stmt = $pdo->prepare("
    SELECT t.*, ty.year as tax_year
    FROM transactions t
    LEFT JOIN tax_years ty ON t.tax_year_id = ty.id
    WHERE t.nin = ? AND t.status = 'paid'
    ORDER BY t.created_at DESC
");
$stmt->execute([$nin]);
echo json_encode($stmt->fetchAll());
?>