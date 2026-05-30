<?php
// admin/get_stats.php - Get dashboard statistics
session_start();
require_once '../config/db.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

// Total taxpayers
$stmt = $pdo->query("SELECT COUNT(*) as count FROM registered_clients");
$totalTaxpayers = $stmt->fetch()['count'];

// Total revenue (all paid transactions)
$stmt = $pdo->query("SELECT SUM(amount) as total FROM transactions WHERE status = 'paid'");
$totalRevenue = $stmt->fetch()['total'] ?? 0;

// Get current active tax year
$taxYearStmt = $pdo->query("SELECT id, tax_amount FROM tax_years WHERE is_active = 1 LIMIT 1");
$currentTaxYear = $taxYearStmt->fetch();

// Total pending payments for current tax year
$pendingAmount = 0;
if ($currentTaxYear) {
    $stmt = $pdo->prepare("SELECT SUM(balance) as total FROM taxpayer_obligations WHERE tax_year_id = ? AND status != 'completed'");
    $stmt->execute([$currentTaxYear['id']]);
    $pendingAmount = $stmt->fetch()['total'] ?? 0;
}

echo json_encode([
    'total_taxpayers' => $totalTaxpayers,
    'total_revenue' => floatval($totalRevenue),
    'pending_amount' => floatval($pendingAmount),
    'current_tax_amount' => floatval($currentTaxYear['tax_amount'] ?? 0)
]);
?>