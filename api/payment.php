<?php
// api/payment.php - Complete working version with proper client update

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

require_once '../config/db.php';

// Helper function
if (!function_exists('generateTransactionId')) {
    function generateTransactionId() {
        return 'TXN-' . date('Ymd') . '-' . strtoupper(uniqid());
    }
}

// Get input data
$rawInput = file_get_contents('php://input');
$data = json_decode($rawInput, true);

if (!$data) {
    echo json_encode(['success' => false, 'message' => 'Invalid request data']);
    exit;
}

// Extract data
$nin = isset($data['nin']) ? trim($data['nin']) : '';
$name = isset($data['name']) ? trim($data['name']) : '';
$amount = isset($data['amount']) ? floatval($data['amount']) : 0;
$paymentMethod = isset($data['payment_method']) ? $data['payment_method'] : 'mobile_money';
$kioskId = isset($data['kiosk_id']) ? $data['kiosk_id'] : 'K001';
$tempTransactionId = isset($data['transaction_id']) ? $data['transaction_id'] : null;
$phone = isset($data['phone']) ? trim($data['phone']) : null;

// Client registration fields
$saveClient = isset($data['save_client']) ? filter_var($data['save_client'], FILTER_VALIDATE_BOOLEAN) : false;
$clientPhone = isset($data['client_phone']) ? trim($data['client_phone']) : null;
$clientEmail = isset($data['client_email']) ? trim($data['client_email']) : null;
$businessName = isset($data['business_name']) ? trim($data['business_name']) : null;

// Validate
if (empty($nin)) {
    echo json_encode(['success' => false, 'message' => 'NIN is required']);
    exit;
}

if ($amount <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid payment amount']);
    exit;
}

// Get active tax year
$taxYearStmt = $pdo->query("SELECT id, tax_amount, year FROM tax_years WHERE is_active = 1 LIMIT 1");
$currentTaxYear = $taxYearStmt->fetch();

if (!$currentTaxYear) {
    echo json_encode(['success' => false, 'message' => 'No active tax year configured. Please contact administrator.']);
    exit;
}

// ============================================
// REGISTER OR UPDATE CLIENT WITH PROPER TOTALS
// ============================================
$clientRegistered = false;
$businessCategoryId = isset($data['business_category_id']) ? intval($data['business_category_id']) : 2;

if ($saveClient && ($clientPhone || $phone)) {
    $finalPhone = $clientPhone ?: $phone;
    $finalEmail = $clientEmail ?: null;
    $finalBusinessName = isset($data['business_name']) ? trim($data['business_name']) : null;
    $finalCategoryId = isset($data['business_category_id']) ? intval($data['business_category_id']) : $businessCategoryId;
    
    // Check if client exists
    $stmt = $pdo->prepare("SELECT * FROM registered_clients WHERE nin = ?");
    $stmt->execute([$nin]);
    $existing = $stmt->fetch();
    
    if ($existing) {
        // Update existing client - INCREMENT totals
        $newTotalTransactions = $existing['total_transactions'] + 1;
        $newTotalSpent = $existing['total_spent'] + $amount;
        
        $updateFields = [];
        $params = [];
        
        if ($finalPhone) {
            $updateFields[] = "phone_number = ?";
            $params[] = $finalPhone;
        }
        if ($finalEmail) {
            $updateFields[] = "email = ?";
            $params[] = $finalEmail;
        }
        if ($finalBusinessName) {
            $updateFields[] = "business_name = ?";
            $params[] = $finalBusinessName;
        }
        if ($finalCategoryId) {
            $updateFields[] = "business_category_id = ?";
            $params[] = $finalCategoryId;
            $businessCategoryId = $finalCategoryId;
        }
        
        // Always update these
        $updateFields[] = "total_transactions = ?";
        $params[] = $newTotalTransactions;
        $updateFields[] = "total_spent = ?";
        $params[] = $newTotalSpent;
        $updateFields[] = "last_visit = NOW()";
        $params[] = $nin;
        
        $updateSql = "UPDATE registered_clients SET " . implode(", ", $updateFields) . " WHERE nin = ?";
        $updateStmt = $pdo->prepare($updateSql);
        $updateStmt->execute($params);
        $clientRegistered = true;
        error_log("Updated client totals: Transactions=$newTotalTransactions, Spent=$newTotalSpent");
    } else {
        // Create new client with initial totals
        $insertStmt = $pdo->prepare("
            INSERT INTO registered_clients (nin, full_name, phone_number, email, business_name, business_category_id, total_transactions, total_spent, registered_by_kiosk, created_at, last_visit)
            VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?, NOW(), NOW())
        ");
        $insertStmt->execute([$nin, $name, $finalPhone, $finalEmail, $finalBusinessName, $finalCategoryId, $amount, $kioskId]);
        $clientRegistered = true;
        $businessCategoryId = $finalCategoryId;
        error_log("Created new client with initial totals: Transactions=1, Spent=$amount");
    }
}

// ============================================
// GET OR CREATE OBLIGATION
// ============================================
$obligationStmt = $pdo->prepare("
    SELECT id, balance, paid_amount, total_amount, status 
    FROM taxpayer_obligations 
    WHERE client_nin = ? AND tax_year_id = ?
");
$obligationStmt->execute([$nin, $currentTaxYear['id']]);
$obligation = $obligationStmt->fetch();

if (!$obligation) {
    // Get client business category
    $clientStmt = $pdo->prepare("SELECT business_category_id FROM registered_clients WHERE nin = ?");
    $clientStmt->execute([$nin]);
    $client = $clientStmt->fetch();
    $categoryId = $client ? $client['business_category_id'] : $businessCategoryId;
    
    // Get multiplier
    $catStmt = $pdo->prepare("SELECT tax_multiplier FROM business_categories WHERE id = ?");
    $catStmt->execute([$categoryId]);
    $category = $catStmt->fetch();
    $multiplier = $category ? $category['tax_multiplier'] : 1.0;
    
    $adjustedTax = $currentTaxYear['tax_amount'] * $multiplier;
    
    // Create obligation
    $createObligation = $pdo->prepare("
        INSERT INTO taxpayer_obligations (
            client_nin, tax_year_id, total_amount, balance, due_date, status
        ) VALUES (?, ?, ?, ?, DATE_ADD(CURDATE(), INTERVAL 30 DAY), 'pending')
    ");
    $createObligation->execute([$nin, $currentTaxYear['id'], $adjustedTax, $adjustedTax]);
    
    // Fetch new obligation
    $obligationStmt->execute([$nin, $currentTaxYear['id']]);
    $obligation = $obligationStmt->fetch();
}

// Check if already completed
if ($obligation['status'] == 'completed' || $obligation['balance'] <= 0) {
    echo json_encode([
        'success' => false, 
        'code' => 'ALREADY_PAID',
        'message' => '✓ Your tax for the ' . $currentTaxYear['year'] . ' tax year is already fully paid. No payment needed.'
    ]);
    exit;
}

// Check if amount exceeds balance
if ($amount > $obligation['balance']) {
    echo json_encode([
        'success' => false, 
        'code' => 'AMOUNT_EXCEEDS',
        'message' => '⚠️ Payment amount (UGX ' . number_format($amount) . ') exceeds your outstanding balance of UGX ' . number_format($obligation['balance']) . '.',
        'max_payment' => $obligation['balance']
    ]);
    exit;
}

// Generate payment reference
$paymentReference = 'PAY-' . date('Ymd') . '-' . strtoupper(uniqid());

// Update obligation
$newPaid = $obligation['paid_amount'] + $amount;
$newBalance = $obligation['balance'] - $amount;
$newStatus = $newBalance <= 0 ? 'completed' : 'partial';

$updateObligation = $pdo->prepare("
    UPDATE taxpayer_obligations 
    SET paid_amount = ?, balance = ?, status = ?, last_payment_date = NOW()
    WHERE id = ?
");
$updateObligation->execute([$newPaid, $newBalance, $newStatus, $obligation['id']]);

// Update or insert transaction
if ($tempTransactionId) {
    $stmt = $pdo->prepare("
        UPDATE transactions 
        SET amount = ?, payment_method = ?, payment_reference = ?, phone_number = ?, status = 'paid' 
        WHERE transaction_id = ?
    ");
    $stmt->execute([$amount, $paymentMethod, $paymentReference, $phone, $tempTransactionId]);
} else {
    $newTransactionId = generateTransactionId();
    $stmt = $pdo->prepare("
        INSERT INTO transactions (transaction_id, kiosk_id, nin, client_name, amount, payment_method, payment_reference, phone_number, status)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'paid')
    ");
    $stmt->execute([$newTransactionId, $kioskId, $nin, $name, $amount, $paymentMethod, $paymentReference, $phone]);
}

// Return success
echo json_encode([
    'success' => true,
    'code' => 'SUCCESS',
    'reference' => $paymentReference,
    'amount' => $amount,
    'balance_remaining' => $newBalance,
    'payment_complete' => ($newBalance <= 0),
    'client_registered' => $clientRegistered,
    'message' => ($newBalance <= 0) 
        ? '✓ Payment successful! Your tax for ' . $currentTaxYear['year'] . ' is now fully paid.' 
        : '✓ Payment successful! Remaining balance: UGX ' . number_format($newBalance)
]);
?>