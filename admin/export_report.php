<?php
// admin/export_report.php - Export report as CSV
session_start();
require_once '../config/db.php';

if (!isset($_SESSION['user_id'])) {
    die('Unauthorized');
}

$startDate = isset($_GET['start_date']) && !empty($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01');
$endDate = isset($_GET['end_date']) && !empty($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d');
$taxYearId = isset($_GET['tax_year_id']) ? intval($_GET['tax_year_id']) : 0;

$sql = "
    SELECT t.created_at, t.transaction_id, t.nin, t.client_name, t.amount, t.payment_method, ty.year as tax_year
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
$data = $stmt->fetchAll();

header('Content-Type: text/csv');
header('Content-Disposition: attachment; filename="tax_report_' . date('Y-m-d') . '.csv"');

$output = fopen('php://output', 'w');
fputcsv($output, ['Date', 'Transaction ID', 'NIN', 'Name', 'Amount (UGX)', 'Payment Method', 'Tax Year']);

foreach ($data as $row) {
    fputcsv($output, [
        $row['created_at'],
        $row['transaction_id'],
        $row['nin'],
        $row['client_name'],
        $row['amount'],
        $row['payment_method'],
        $row['tax_year'] ?? 'N/A'
    ]);
}
fclose($output);
?>