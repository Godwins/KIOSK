<?php
// api/get_categories.php - Get business categories
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

require_once '../config/db.php';

$stmt = $pdo->query("SELECT id, category_name, tax_multiplier, description FROM business_categories WHERE is_active = 1 ORDER BY sort_order");
$categories = $stmt->fetchAll();

echo json_encode($categories);
?>