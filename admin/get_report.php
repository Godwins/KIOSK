<?php
// admin/get_report.php - Generate revenue report
session_start();
require_once '../config/db.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$startDate = isset($_GET['start_date']) && !empty($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01');
$endDate = isset($_GET['end_date']) && !empty($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d');
$taxYearId = isset($_GET['tax_year_id']) ? intval($_GET['tax_year_id']) : 0;

$sql = "
    SELECT t.*, ty.year as tax_year
    FROM transactions t
    LEFT JOIN tax_years ty ON t.tax_year_id = ty.id
    WHERE t.status = 'paid' AND DATE(t.created_at) BETWEEN ? AND ?
";
$params = [$startDate, $endDate];

if ($taxYearId > 0) {
    $sql .= " AND t.tax_year_id = ?";
    $params[] = $taxYearId;
}
$sql .= " ORDER BY t.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
echo json_encode($stmt->fetchAll());
?>