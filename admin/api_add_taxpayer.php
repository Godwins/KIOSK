<?php
// admin/api_add_taxpayer.php - Add new taxpayer with business size
session_start();
require_once '../config/db.php';

// Enable error reporting for debugging
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

header('Content-Type: application/json');

// Create a log function
function logDebug($message) {
    error_log("[api_add_taxpayer] " . $message);
}

logDebug("Script started");

// Check if user is logged in
if (!isset($_SESSION['user_id']) || !isset($_SESSION['kiosk_id'])) {
    logDebug("Authentication failed - user_id: " . (isset($_SESSION['user_id']) ? 'set' : 'not set') . ", kiosk_id: " . (isset($_SESSION['kiosk_id']) ? 'set' : 'not set'));
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit;
}

logDebug("User authenticated - user_id: " . $_SESSION['user_id'] . ", kiosk_id: " . $_SESSION['kiosk_id']);

$kiosk_id = $_SESSION['kiosk_id'];
$operator_id = $_SESSION['user_id'];

// Get POST data
$nin = isset($_POST['nin']) ? strtoupper(trim($_POST['nin'])) : '';
$full_name = isset($_POST['full_name']) ? trim($_POST['full_name']) : '';
$phone = isset($_POST['phone']) ? trim($_POST['phone']) : '';
$email = isset($_POST['email']) ? trim($_POST['email']) : '';
$business_name = isset($_POST['business_name']) ? trim($_POST['business_name']) : '';
$business_category_id = isset($_POST['business_category_id']) ? intval($_POST['business_category_id']) : 2;
$employee_count = isset($_POST['employee_count']) ? intval($_POST['employee_count']) : 0;
$business_address = isset($_POST['business_address']) ? trim($_POST['business_address']) : '';

logDebug("Received data - NIN: $nin, Name: $full_name, Phone: $phone, Category: $business_category_id");

if (empty($nin) || empty($full_name) || empty($phone)) {
    logDebug("Validation failed - missing required fields");
    echo json_encode(['success' => false, 'message' => 'NIN, Name, and Phone are required']);
    exit;
}

// Validate NIN format
if (!preg_match('/^(CM|CF|CO)[A-Z0-9]{10,15}$/', $nin)) {
    logDebug("Invalid NIN format: $nin");
    echo json_encode(['success' => false, 'message' => 'Invalid NIN format. Should start with CM (Male), CF (Female), or CO (Organization) followed by 10-15 characters']);
    exit;
}

// Check if taxpayer exists
$stmt = $pdo->prepare("SELECT * FROM registered_clients WHERE nin = ?");
$stmt->execute([$nin]);

if ($stmt->fetch()) {
    logDebug("Taxpayer already exists: $nin");
    echo json_encode(['success' => false, 'message' => 'Taxpayer with this NIN already exists']);
    exit;
}

// Get business category multiplier
$catStmt = $pdo->prepare("SELECT * FROM business_categories WHERE id = ? AND is_active = 1");
$catStmt->execute([$business_category_id]);
$category = $catStmt->fetch();

if (!$category) {
    logDebug("Category not found, using default Small category");
    $business_category_id = 2;
    $category = ['tax_multiplier' => 1.0];
}

logDebug("Category found - multiplier: " . $category['tax_multiplier']);

// Insert taxpayer with business info
$stmt = $pdo->prepare("
    INSERT INTO registered_clients (
        nin, full_name, phone_number, email, 
        business_name, business_category_id, employee_count, business_address,
        registered_by_kiosk, registered_by_operator, created_at
    ) 
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
");

$result = $stmt->execute([
    $nin, $full_name, $phone, $email,
    $business_name, $business_category_id, $employee_count, $business_address,
    $kiosk_id, $operator_id
]);

if (!$result) {
    logDebug("Insert failed: " . print_r($stmt->errorInfo(), true));
    echo json_encode(['success' => false, 'message' => 'Database error: Could not add taxpayer']);
    exit;
}

logDebug("Taxpayer inserted successfully");

// Get current active tax year
$taxYearStmt = $pdo->query("SELECT id, tax_amount, end_date FROM tax_years WHERE is_active = 1 LIMIT 1");
$currentTaxYear = $taxYearStmt->fetch();

if ($currentTaxYear) {
    logDebug("Current tax year found - id: " . $currentTaxYear['id'] . ", amount: " . $currentTaxYear['tax_amount']);
    
    // Calculate tax amount based on business size multiplier
    $baseTax = $currentTaxYear['tax_amount'];
    $adjustedTax = $baseTax * $category['tax_multiplier'];
    
    logDebug("Adjusted tax: $adjustedTax (base: $baseTax, multiplier: " . $category['tax_multiplier'] . ")");
    
    // Create obligation for current tax year
    $stmt = $pdo->prepare("
        INSERT INTO taxpayer_obligations (
            client_nin, business_category_id, applied_tax_multiplier,
            tax_year_id, total_amount, balance, due_date, status
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')
    ");
    
    $obligationResult = $stmt->execute([
        $nin, 
        $business_category_id,
        $category['tax_multiplier'],
        $currentTaxYear['id'], 
        $adjustedTax, 
        $adjustedTax,
        $currentTaxYear['end_date']
    ]);
    
    if (!$obligationResult) {
        logDebug("Obligation insert failed: " . print_r($stmt->errorInfo(), true));
    } else {
        logDebug("Obligation created successfully");
    }
} else {
    logDebug("No active tax year found");
}

logDebug("Script completed successfully");
echo json_encode(['success' => true, 'message' => 'Taxpayer added successfully']);
?>