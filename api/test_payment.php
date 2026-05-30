<?php
// api/test_payment.php - Test payment endpoint
header('Content-Type: application/json');
error_log("=== TEST PAYMENT STARTED ===");

// Test 1: Check if we can reach this file
$response = ['step1' => 'File reached'];

// Test 2: Check database connection
try {
    require_once '../config/db.php';
    $response['step2'] = 'Database connected';
    
    // Test 3: Check if tables exist
    $stmt = $pdo->query("SHOW TABLES LIKE 'tax_years'");
    $response['tax_years_table'] = $stmt->rowCount() > 0 ? 'EXISTS' : 'MISSING';
    
    $stmt = $pdo->query("SHOW TABLES LIKE 'taxpayer_obligations'");
    $response['obligations_table'] = $stmt->rowCount() > 0 ? 'EXISTS' : 'MISSING';
    
    $stmt = $pdo->query("SHOW TABLES LIKE 'transactions'");
    $response['transactions_table'] = $stmt->rowCount() > 0 ? 'EXISTS' : 'MISSING';
    
    // Test 4: Check active tax year
    $stmt = $pdo->query("SELECT * FROM tax_years WHERE is_active = 1");
    $activeYear = $stmt->fetch();
    $response['active_tax_year'] = $activeYear ? $activeYear['year'] : 'NONE';
    
    // Test 5: Check test NIN
    $testNin = 'CM84027103652K';
    $stmt = $pdo->prepare("SELECT * FROM registered_clients WHERE nin = ?");
    $stmt->execute([$testNin]);
    $client = $stmt->fetch();
    $response['client_exists'] = $client ? 'YES' : 'NO';
    
    if ($client) {
        $response['client_business_category'] = $client['business_category_id'] ?? 'Not set';
    }
    
} catch (Exception $e) {
    $response['error'] = $e->getMessage();
}

echo json_encode($response, JSON_PRETTY_PRINT);
?>