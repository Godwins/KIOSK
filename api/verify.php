<?php
// api/verify.php - Enhanced with client recognition and obligation creation

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

require_once '../config/db.php';

$data = json_decode(file_get_contents('php://input'), true);
$nin = isset($data['nin']) ? strtoupper(trim($data['nin'])) : '';
$kioskId = isset($data['kiosk_id']) ? $data['kiosk_id'] : (isset($KIOSK_ID) ? $KIOSK_ID : 'K001');
$operatorId = isset($data['operator_id']) ? $data['operator_id'] : null;

if (empty($nin)) {
    echo json_encode(['success' => false, 'message' => 'NIN is required']);
    exit;
}

// Mock NIRA database for prototype
$mockNiraDatabase = [
    'CM00000000001XX' => ['name' => 'JOHN MUKASA', 'dob' => '1985-03-15', 'status' => 'active', 'gender' => 'Male'],
    'CM00000000002XX' => ['name' => 'ROBERT KAYONDO', 'dob' => '1978-11-08', 'status' => 'active', 'gender' => 'Male'],
    'CM84027103652K' => ['name' => 'GODWIN TWESIGYE', 'dob' => '1984-09-16', 'status' => 'active', 'gender' => 'Male', 'phone' => '0771234567'],
    'CF00000000001XX' => ['name' => 'SARAH NAMUGGA', 'dob' => '1990-07-22', 'status' => 'active', 'gender' => 'Female'],
    'CF00000000002XX' => ['name' => 'GRACE AKULLU', 'dob' => '1982-05-12', 'status' => 'active', 'gender' => 'Female'],
    'CO12345678901X' => ['name' => 'KAMPALA CITY TRADERS ASSOC', 'dob' => '2000-01-01', 'status' => 'active', 'gender' => 'Organization'],
    'CM12345678901XX' => ['name' => 'TEST USER MALE', 'dob' => '1995-01-01', 'status' => 'active', 'gender' => 'Male'],
    'CF12345678901XX' => ['name' => 'TEST USER FEMALE', 'dob' => '1995-06-15', 'status' => 'active', 'gender' => 'Female'],
];

// Check if NIN exists in mock NIRA
if (!isset($mockNiraDatabase[$nin])) {
    echo json_encode([
        'success' => false, 
        'message' => 'NIN not found in NIRA database. Please check your ID.'
    ]);
    exit;
}

$userData = $mockNiraDatabase[$nin];

// Check if client is already registered
$stmt = $pdo->prepare("SELECT * FROM registered_clients WHERE nin = ?");
$stmt->execute([$nin]);
$registeredClient = $stmt->fetch();

$isReturning = false;
$clientData = [];
$obligationExists = false;
$currentTaxYear = null;

// Get current active tax year
$taxYearStmt = $pdo->query("SELECT id, tax_amount, end_date FROM tax_years WHERE is_active = 1 LIMIT 1");
$currentTaxYear = $taxYearStmt->fetch();

if (!$currentTaxYear) {
    echo json_encode([
        'success' => false,
        'message' => 'No active tax year configured. Please contact administrator.'
    ]);
    exit;
}

if ($registeredClient) {
    // Existing client - check if they have an obligation for current tax year
    $isReturning = true;
    
    $obligationStmt = $pdo->prepare("
        SELECT * FROM taxpayer_obligations 
        WHERE client_nin = ? AND tax_year_id = ?
    ");
    $obligationStmt->execute([$nin, $currentTaxYear['id']]);
    $obligation = $obligationStmt->fetch();
    
    if ($obligation) {
        $obligationExists = true;
        
            $clientData = [
                'phone' => $registeredClient['phone_number'],
                'email' => $registeredClient['email'],
                'business_name' => $registeredClient['business_name'],
                'business_category_id' => $registeredClient['business_category_id'],
                'preferred_payment' => $registeredClient['preferred_payment'],
                'total_transactions' => intval($registeredClient['total_transactions']),
                'total_spent' => floatval($registeredClient['total_spent']),
                'obligation_balance' => $obligation['balance'] ?? 0
            ];
    } else {
        // Client exists but no obligation for current year - CREATE ONE
        $defaultCategoryId = $registeredClient['business_category_id'] ?? 2;
        
        // Get business category multiplier
        $catStmt = $pdo->prepare("SELECT tax_multiplier FROM business_categories WHERE id = ?");
        $catStmt->execute([$defaultCategoryId]);
        $category = $catStmt->fetch();
        $multiplier = $category ? $category['tax_multiplier'] : 1.0;
        
        $adjustedTax = $currentTaxYear['tax_amount'] * $multiplier;
        
        $createObligation = $pdo->prepare("
            INSERT INTO taxpayer_obligations (
                client_nin, business_category_id, applied_tax_multiplier,
                tax_year_id, total_amount, balance, due_date, status
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')
        ");
        $createObligation->execute([
            $nin,
            $defaultCategoryId,
            $multiplier,
            $currentTaxYear['id'],
            $adjustedTax,
            $adjustedTax,
            $currentTaxYear['end_date']
        ]);
        
        $obligationExists = true;
        $clientData = [
            'phone' => $registeredClient['phone_number'],
            'email' => $registeredClient['email'],
            'preferred_payment' => $registeredClient['preferred_payment'],
            'total_transactions' => $registeredClient['total_transactions'],
            'total_spent' => $registeredClient['total_spent'],
            'business_category_id' => $defaultCategoryId,
            'obligation_balance' => $adjustedTax,
            'obligation_status' => 'pending',
            'obligation_created' => true
        ];
        
        error_log("Obligation created for existing client: $nin for tax year " . $currentTaxYear['id']);
    }
    
    // Update last visit
    $updateStmt = $pdo->prepare("UPDATE registered_clients SET last_visit = NOW() WHERE nin = ?");
    $updateStmt->execute([$nin]);
    
} else {
    // NEW CLIENT - Register from NIRA data
    $full_name = $userData['name'];
    $phone = isset($userData['phone']) ? $userData['phone'] : null;
    $defaultCategoryId = 2; // Small business default
    
    // Insert new client
    $insertStmt = $pdo->prepare("
        INSERT INTO registered_clients (
            nin, full_name, phone_number, business_category_id,
            registered_by_kiosk, registered_by_operator, created_at, last_visit
        ) 
        VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())
    ");
    
    $insertResult = $insertStmt->execute([
        $nin, 
        $full_name, 
        $phone, 
        $defaultCategoryId,
        $kioskId, 
        $operatorId
    ]);
    
    if ($insertResult) {
        // Get business category multiplier
        $catStmt = $pdo->prepare("SELECT tax_multiplier FROM business_categories WHERE id = ?");
        $catStmt->execute([$defaultCategoryId]);
        $category = $catStmt->fetch();
        $multiplier = $category ? $category['tax_multiplier'] : 1.0;
        
        $adjustedTax = $currentTaxYear['tax_amount'] * $multiplier;
        
        // Create obligation for current tax year
        $obligationStmt = $pdo->prepare("
            INSERT INTO taxpayer_obligations (
                client_nin, business_category_id, applied_tax_multiplier,
                tax_year_id, total_amount, balance, due_date, status
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')
        ");
        $obligationStmt->execute([
            $nin, 
            $defaultCategoryId,
            $multiplier,
            $currentTaxYear['id'], 
            $adjustedTax, 
            $adjustedTax,
            $currentTaxYear['end_date']
        ]);
        
        $obligationExists = true;
        
        // Fetch the newly created client data
        $stmt = $pdo->prepare("SELECT * FROM registered_clients WHERE nin = ?");
        $stmt->execute([$nin]);
        $registeredClient = $stmt->fetch();
        
        $clientData = [
            'phone' => $registeredClient['phone_number'],
            'email' => $registeredClient['email'],
            'preferred_payment' => $registeredClient['preferred_payment'],
            'total_transactions' => 0,
            'total_spent' => 0,
            'business_category_id' => $defaultCategoryId,
            'obligation_balance' => $adjustedTax,
            'obligation_status' => 'pending',
            'is_new_registration' => true
        ];
        
        error_log("New client registered with obligation: $nin");
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Failed to register client. Please try again.'
        ]);
        exit;
    }
}

// Verify obligation exists before proceeding
if (!$obligationExists) {
    echo json_encode([
        'success' => false,
        'message' => 'Tax obligation not found. Please contact administrator.'
    ]);
    exit;
}

// Generate transaction ID
$tempTransactionId = generateTransactionId();

// Insert verification transaction record
$stmt = $pdo->prepare("
    INSERT INTO transactions (transaction_id, kiosk_id, nin, client_name, amount, status, is_returning_client) 
    VALUES (?, ?, ?, ?, 0, 'verified', ?)
");
$stmt->execute([
    $tempTransactionId, 
    $kioskId, 
    $nin, 
    $userData['name'],
    $isReturning ? 1 : 0
]);

echo json_encode([
    'success' => true,
    'name' => $userData['name'],
    'nin' => $nin,
    'gender' => $userData['gender'],
    'status' => $userData['status'],
    'is_returning' => $isReturning,
    'client_data' => $clientData,
    'transaction_id' => $tempTransactionId,
    'obligation_exists' => true,
    'message' => $isReturning ? 'Identity verified successfully' : 'Identity verified and registered successfully'
]);
?>