<?php
// admin/get_obligations.php - Fetch tax obligations
session_start();
require_once '../config/db.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$yearId = isset($_GET['year_id']) ? intval($_GET['year_id']) : 0;
$status = isset($_GET['status']) ? $_GET['status'] : '';

// Fixed: Changed 'to' alias to 'ob' because 'to' is a reserved keyword
$sql = "
    SELECT 
        ob.*,
        rc.full_name,
        rc.phone_number,
        rc.email,
        ty.year as tax_year
    FROM taxpayer_obligations ob
    JOIN registered_clients rc ON ob.client_nin = rc.nin
    JOIN tax_years ty ON ob.tax_year_id = ty.id
    WHERE 1=1
";
$params = [];

if ($yearId > 0) {
    $sql .= " AND ob.tax_year_id = ?";
    $params[] = $yearId;
}
if (!empty($status)) {
    $sql .= " AND ob.status = ?";
    $params[] = $status;
}
$sql .= " ORDER BY rc.full_name";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$obligations = $stmt->fetchAll();

// Format the data
$result = [];
foreach ($obligations as $ob) {
    $result[] = [
        'id' => $ob['id'],
        'nin' => $ob['client_nin'],
        'full_name' => $ob['full_name'],
        'phone_number' => $ob['phone_number'],
        'email' => $ob['email'],
        'tax_year' => $ob['tax_year'],
        'total_amount' => floatval($ob['total_amount']),
        'paid_amount' => floatval($ob['paid_amount']),
        'balance' => floatval($ob['balance']),
        'due_date' => $ob['due_date'],
        'status' => $ob['status'],
        'penalty_amount' => floatval($ob['penalty_amount'] ?? 0),
        'penalty_applied' => $ob['penalty_applied'] ?? 0
    ];
}

echo json_encode($result);
?>