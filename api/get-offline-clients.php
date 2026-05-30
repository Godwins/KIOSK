<?php
// api/get-offline-clients.php - Download clients for offline registry

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

require_once '../config/db.php';

// Get all registered clients for offline use
$stmt = $pdo->query("
    SELECT nin, full_name, phone_number, email, preferred_payment, total_transactions, total_spent 
    FROM registered_clients 
    WHERE is_active = 1 
    ORDER BY total_transactions DESC 
    LIMIT 10000
");

$clients = $stmt->fetchAll();

echo json_encode([
    'success' => true,
    'count' => count($clients),
    'data' => $clients,
    'last_updated' => date('Y-m-d H:i:s')
]);
?>