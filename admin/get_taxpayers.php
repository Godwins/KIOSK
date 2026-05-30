<?php
// admin/get_taxpayers.php - Fetch all taxpayers with business info
session_start();
require_once '../config/db.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

function getGenderFromNIN($nin) {
    if (strpos($nin, 'CM') === 0) return 'Male';
    if (strpos($nin, 'CF') === 0) return 'Female';
    if (strpos($nin, 'CO') === 0) return 'Organization';
    return 'Unknown';
}

// Get current active tax year ID
$taxYearStmt = $pdo->query("SELECT id, tax_amount, end_date FROM tax_years WHERE is_active = 1 LIMIT 1");
$currentTaxYear = $taxYearStmt->fetch();
$currentYearId = $currentTaxYear ? $currentTaxYear['id'] : 0;

// Fetch all taxpayers with business info
if ($currentYearId > 0) {
    $stmt = $pdo->prepare("
        SELECT 
            rc.nin,
            rc.full_name,
            rc.phone_number,
            rc.email,
            rc.business_name,
            rc.business_category_id,
            rc.employee_count,
            rc.business_address,
            rc.registered_by_kiosk,
            rc.created_at,
            bc.category_name as business_category,
            bc.tax_multiplier,
            ob.id as obligation_id,
            ob.tax_year_id as current_year_id,
            ob.balance as current_balance,
            ob.status as obligation_status,
            ob.paid_amount,
            ob.total_amount as total_tax_amount,
            CASE WHEN ob.balance > 0 AND ob.balance IS NOT NULL THEN 1 ELSE 0 END as has_balance
        FROM registered_clients rc
        LEFT JOIN business_categories bc ON rc.business_category_id = bc.id
        LEFT JOIN taxpayer_obligations ob ON rc.nin = ob.client_nin AND ob.tax_year_id = ?
        ORDER BY rc.full_name
    ");
    $stmt->execute([$currentYearId]);
} else {
    $stmt = $pdo->query("
        SELECT 
            rc.nin,
            rc.full_name,
            rc.phone_number,
            rc.email,
            rc.business_name,
            rc.business_category_id,
            rc.employee_count,
            rc.business_address,
            rc.registered_by_kiosk,
            rc.created_at,
            bc.category_name as business_category,
            bc.tax_multiplier,
            NULL as obligation_id,
            NULL as current_year_id,
            0 as current_balance,
            'pending' as obligation_status,
            0 as paid_amount,
            0 as total_tax_amount,
            0 as has_balance
        FROM registered_clients rc
        LEFT JOIN business_categories bc ON rc.business_category_id = bc.id
        ORDER BY rc.full_name
    ");
}

$taxpayers = $stmt->fetchAll();

$result = [];
foreach ($taxpayers as $tp) {
    // Get kiosk info
    $kioskInfo = ['kiosk_id' => 'N/A', 'location' => ''];
    if (!empty($tp['registered_by_kiosk'])) {
        $kioskStmt = $pdo->prepare("SELECT kiosk_id, location FROM kiosks WHERE kiosk_id = ?");
        $kioskStmt->execute([$tp['registered_by_kiosk']]);
        $kioskInfo = $kioskStmt->fetch();
        if (!$kioskInfo) {
            $kioskInfo = ['kiosk_id' => $tp['registered_by_kiosk'], 'location' => ''];
        }
    }
    
    $result[] = [
        'nin' => $tp['nin'],
        'full_name' => $tp['full_name'],
        'gender' => getGenderFromNIN($tp['nin']),
        'phone_number' => $tp['phone_number'],
        'email' => $tp['email'],
        'business_name' => $tp['business_name'],
        'business_category' => $tp['business_category'] ?? 'Small',
        'employee_count' => intval($tp['employee_count'] ?? 0),
        'total_tax_amount' => floatval($tp['total_tax_amount'] ?? 0),
        'current_balance' => floatval($tp['current_balance'] ?? 0),
        'obligation_status' => $tp['obligation_status'] ?? 'pending',
        'has_balance' => intval($tp['has_balance'] ?? 0),
        'obligation_id' => $tp['obligation_id'],
        'current_year_id' => $tp['current_year_id'],
        'paid_amount' => floatval($tp['paid_amount'] ?? 0),
        'registered_kiosk' => $kioskInfo['kiosk_id'],
        'kiosk_location' => $kioskInfo['location'] ?? '',
        'registered_at' => $tp['created_at']
    ];
}

echo json_encode($result);
?>