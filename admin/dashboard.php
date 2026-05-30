<?php
// admin/dashboard.php - Complete Tax Management System
session_start();
require_once '../config/db.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['kiosk_id'])) {
    header('Location: ../login.php');
    exit;
}

$username = $_SESSION['username'];
$full_name = $_SESSION['full_name'];
$kiosk_id = $_SESSION['kiosk_id'];
$role = $_SESSION['role'];

// Get current active tax year
$stmt = $pdo->query("SELECT * FROM tax_years WHERE is_active = 1 ORDER BY id DESC LIMIT 1");
$currentTaxYear = $stmt->fetch();

// Get all tax years for dropdown
$taxYearsStmt = $pdo->query("SELECT * FROM tax_years ORDER BY year DESC");
$taxYears = $taxYearsStmt->fetchAll();

// Handle AJAX requests
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    $action = $_POST['action'] ?? '';
    
        if ($action === 'add_taxpayer') {
        $nin = strtoupper(trim($_POST['nin']));
        $full_name = trim($_POST['full_name']);
        $phone = trim($_POST['phone']);
        $email = trim($_POST['email']);
        
        error_log("Adding taxpayer: NIN=$nin, Name=$full_name, Phone=$phone");
        
        // Check if taxpayer exists
        $stmt = $pdo->prepare("SELECT * FROM registered_clients WHERE nin = ?");
        $stmt->execute([$nin]);
        
        if ($stmt->fetch()) {
            echo json_encode(['success' => false, 'message' => 'Taxpayer already exists']);
            exit;
        }
        
        // Insert taxpayer
        $stmt = $pdo->prepare("
            INSERT INTO registered_clients (nin, full_name, phone_number, email, created_at) 
            VALUES (?, ?, ?, ?, NOW())
        ");
        $result = $stmt->execute([$nin, $full_name, $phone, $email]);
        
        if ($result) {
            // Get current active tax year
            $taxYearStmt = $pdo->query("SELECT id, tax_amount, end_date FROM tax_years WHERE is_active = 1 LIMIT 1");
            $currentTaxYear = $taxYearStmt->fetch();
            
            if ($currentTaxYear) {
                // Create obligation for current tax year
                $stmt = $pdo->prepare("
                    INSERT INTO taxpayer_obligations (client_nin, tax_year_id, total_amount, balance, due_date, status)
                    VALUES (?, ?, ?, ?, ?, 'pending')
                ");
                $stmt->execute([
                    $nin, 
                    $currentTaxYear['id'], 
                    $currentTaxYear['tax_amount'], 
                    $currentTaxYear['tax_amount'],
                    $currentTaxYear['end_date']
                ]);
                error_log("Obligation created for tax year: " . $currentTaxYear['id']);
            }
            
            echo json_encode(['success' => true, 'message' => 'Taxpayer added successfully']);
        } else {
            error_log("Failed to insert taxpayer: " . print_r($stmt->errorInfo(), true));
            echo json_encode(['success' => false, 'message' => 'Failed to add taxpayer']);
        }
        exit;
    }
    
    if ($action === 'update_tax_year') {
        $year_id = intval($_POST['year_id']);
        $tax_amount = floatval($_POST['tax_amount']);
        $penalty_rate = floatval($_POST['penalty_rate']);
        
        $stmt = $pdo->prepare("
            UPDATE tax_years 
            SET tax_amount = ?, penalty_rate = ? 
            WHERE id = ?
        ");
        $result = $stmt->execute([$tax_amount, $penalty_rate, $year_id]);
        
        echo json_encode(['success' => $result]);
        exit;
    }
    
    if ($action === 'create_new_tax_year') {
        $year = trim($_POST['year']);
        $tax_amount = floatval($_POST['tax_amount']);
        $start_date = $_POST['start_date'];
        $end_date = $_POST['end_date'];
        $penalty_rate = floatval($_POST['penalty_rate']);
        
        // Check if year already exists
        $stmt = $pdo->prepare("SELECT id FROM tax_years WHERE year = ?");
        $stmt->execute([$year]);
        if ($stmt->fetch()) {
            echo json_encode(['success' => false, 'message' => 'Tax year already exists']);
            exit;
        }
        
        $stmt = $pdo->prepare("
            INSERT INTO tax_years (year, tax_amount, start_date, end_date, penalty_rate, is_active)
            VALUES (?, ?, ?, ?, ?, 0)
        ");
        $result = $stmt->execute([$year, $tax_amount, $start_date, $end_date, $penalty_rate]);
        
        echo json_encode(['success' => $result, 'message' => 'Tax year created successfully']);
        exit;
    }
    
    if ($action === 'activate_tax_year') {
        $year_id = intval($_POST['year_id']);
        
        // Deactivate all years first
        $pdo->exec("UPDATE tax_years SET is_active = 0");
        
        // Activate selected year
        $stmt = $pdo->prepare("UPDATE tax_years SET is_active = 1 WHERE id = ?");
        $result = $stmt->execute([$year_id]);
        
        echo json_encode(['success' => $result]);
        exit;
    }
    
    if ($action === 'check_penalties') {
        // Check for overdue obligations and apply penalties
        $today = date('Y-m-d');
        
        // Get overdue obligations without penalty
        $stmt = $pdo->prepare("
            SELECT to.*, ty.penalty_rate, ty.penalty_period_days 
            FROM taxpayer_obligations to
            JOIN tax_years ty ON to.tax_year_id = ty.id
            WHERE to.status IN ('pending', 'partial')
            AND to.due_date < ?
            AND to.penalty_applied = 0
        ");
        $stmt->execute([$today]);
        $overdue = $stmt->fetchAll();
        
        $penaltiesApplied = 0;
        foreach ($overdue as $obligation) {
            $daysOverdue = (strtotime($today) - strtotime($obligation['due_date'])) / (60 * 60 * 24);
            if ($daysOverdue >= $obligation['penalty_period_days']) {
                $penaltyAmount = $obligation['balance'] * ($obligation['penalty_rate'] / 100);
                
                // Update obligation
                $updateStmt = $pdo->prepare("
                    UPDATE taxpayer_obligations 
                    SET penalty_applied = 1, 
                        penalty_amount = ?,
                        status = 'defaulted'
                    WHERE id = ?
                ");
                $updateStmt->execute([$penaltyAmount, $obligation['id']]);
                
                // Log penalty
                $logStmt = $pdo->prepare("
                    INSERT INTO penalty_logs (obligation_id, penalty_amount, applied_date)
                    VALUES (?, ?, ?)
                ");
                $logStmt->execute([$obligation['id'], $penaltyAmount, $today]);
                
                $penaltiesApplied++;
            }
        }
        
        echo json_encode(['success' => true, 'penalties_applied' => $penaltiesApplied]);
        exit;
    }
    
    if ($action === 'carry_forward') {
        $nin = $_POST['nin'];
        $current_year_id = intval($_POST['current_year_id']);
        $balance = floatval($_POST['balance']);
        
        // Get next tax year
        $stmt = $pdo->prepare("
            SELECT * FROM tax_years 
            WHERE year > (SELECT year FROM tax_years WHERE id = ?) 
            ORDER BY year ASC LIMIT 1
        ");
        $stmt->execute([$current_year_id]);
        $nextYear = $stmt->fetch();
        
        if ($nextYear) {
            // Create obligation for next year with carried forward balance
            $newTotal = $nextYear['tax_amount'] + $balance;
            $stmt = $pdo->prepare("
                INSERT INTO taxpayer_obligations (client_nin, tax_year_id, total_amount, balance, due_date, status)
                VALUES (?, ?, ?, ?, ?, 'pending')
            ");
            $stmt->execute([
                $nin,
                $nextYear['id'],
                $newTotal,
                $newTotal,
                $nextYear['end_date']
            ]);
            
            // Mark current obligation as completed (with note)
            $updateStmt = $pdo->prepare("
                UPDATE taxpayer_obligations 
                SET status = 'completed', notes = 'Balance carried forward to ' || ?
                WHERE id = ?
            ");
            $updateStmt->execute([$nextYear['year'], $_POST['obligation_id']]);
            
            echo json_encode(['success' => true, 'message' => 'Balance carried forward to ' . $nextYear['year']]);
        } else {
            echo json_encode(['success' => false, 'message' => 'No future tax year found']);
        }
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GovPay Admin - Tax Management System</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f0f2f5;
            padding: 20px;
        }
        .container {
            max-width: 1400px;
            margin: 0 auto;
        }
        .header {
            background: #0f9d58;
            color: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
        }
        .header h1 {
            font-size: 24px;
        }
        .user-info {
            background: rgba(255,255,255,0.2);
            padding: 8px 15px;
            border-radius: 20px;
        }
        .logout-btn {
            background: rgba(255,255,255,0.3);
            border: none;
            color: white;
            padding: 5px 10px;
            border-radius: 5px;
            cursor: pointer;
            margin-left: 10px;
        }
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }
        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            text-align: center;
        }
        .stat-card h3 {
            font-size: 14px;
            color: #666;
            margin-bottom: 10px;
        }
        .stat-card .number {
            font-size: 28px;
            font-weight: bold;
            color: #0f9d58;
        }
        .card {
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            margin-bottom: 20px;
            overflow: hidden;
        }
        .card-header {
            background: #1a1a2e;
            color: white;
            padding: 15px 20px;
            font-weight: bold;
        }
        .card-body {
            padding: 20px;
        }
        .form-group {
            margin-bottom: 15px;
        }
        label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
            color: #333;
        }
        input, select, textarea {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 14px;
        }
        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 14px;
            transition: all 0.2s;
        }
        .btn-primary {
            background: #0f9d58;
            color: white;
        }
        .btn-primary:hover {
            background: #0b7a45;
        }
        .btn-danger {
            background: #f44336;
            color: white;
        }
        .btn-warning {
            background: #ff6d00;
            color: white;
        }
        .btn-secondary {
            background: #607d8b;
            color: white;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        th, td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }
        th {
            background: #f5f5f5;
            font-weight: bold;
        }
        .status-pending { color: #ff6d00; font-weight: bold; }
        .status-partial { color: #2196f3; font-weight: bold; }
        .status-completed { color: #0f9d58; font-weight: bold; }
        .status-defaulted { color: #f44336; font-weight: bold; }
        .tabs {
            display: flex;
            border-bottom: 1px solid #ddd;
            margin-bottom: 20px;
        }
        .tab {
            padding: 10px 20px;
            cursor: pointer;
            background: #f5f5f5;
            border: none;
            margin-right: 5px;
            border-radius: 5px 5px 0 0;
        }
        .tab.active {
            background: #0f9d58;
            color: white;
        }
        .tab-content {
            display: none;
        }
        .tab-content.active {
            display: block;
        }
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
            justify-content: center;
            align-items: center;
        }
        .modal-content {
            background: white;
            border-radius: 10px;
            max-width: 500px;
            width: 90%;
            padding: 20px;
        }
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 1px solid #ddd;
        }
        .close-modal {
            cursor: pointer;
            font-size: 24px;
        }
        .search-box {
            margin-bottom: 15px;
        }
        .search-box input {
            width: 100%;
            padding: 10px;
        }
        .alert {
            padding: 12px;
            border-radius: 5px;
            margin-bottom: 15px;
        }
        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        .flex-row {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }
        .flex-row .flex-1 {
            flex: 1;
        }
        .payment-history {
            max-height: 400px;
            overflow-y: auto;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <div>
                <h1>🏛️ GovPay Tax Management System</h1>
                <p>Admin Dashboard | Kiosk: <?php echo htmlspecialchars($kiosk_id); ?></p>
            </div>
            <div class="user-info">
                👤 <?php echo htmlspecialchars($full_name); ?> (<?php echo htmlspecialchars($username); ?>)
                <button class="logout-btn" onclick="logout()">🚪 Logout</button>
            </div>
        </div>

        <!-- Stats Section -->
        <div class="stats-grid" id="statsContainer">
            <div class="stat-card">
                <h3>Current Tax Year</h3>
                <div class="number"><?php echo $currentTaxYear['year'] ?? 'N/A'; ?></div>
            </div>
            <div class="stat-card">
                <h3>Tax Amount</h3>
                <div class="number">UGX <?php echo number_format($currentTaxYear['tax_amount'] ?? 0); ?></div>
            </div>
            <div class="stat-card">
                <h3>Total Taxpayers</h3>
                <div class="number" id="totalTaxpayers">-</div>
            </div>
            <div class="stat-card">
                <h3>Total Revenue</h3>
                <div class="number" id="totalRevenue">-</div>
            </div>
        </div>

        <!-- Tabs -->
        <div class="tabs">
            <button class="tab active" data-tab="taxpayers">👥 Taxpayers</button>
            <button class="tab" data-tab="obligations">📋 Tax Obligations</button>
            <button class="tab" data-tab="taxyears">📅 Tax Years</button>
            <button class="tab" data-tab="reports">📊 Reports</button>
        </div>

        <!-- Tab: Taxpayers -->
        <div id="tab-taxpayers" class="tab-content active">
            <div class="card">
                <div class="card-header">
                    👥 Manage Taxpayers
                    <button class="btn btn-primary" style="float: right;" onclick="openAddTaxpayerModal()">+ Add Taxpayer</button>
                </div>
                <div class="card-body">
                    <div class="search-box">
                        <input type="text" id="searchTaxpayer" placeholder="Search by NIN, Name, or Phone..." onkeyup="filterTaxpayers()">
                    </div>
                    <div style="overflow-x: auto;">
                        <table id="taxpayersTable">
                            <thead>
                                <tr>
                                    <th>NIN</th>
                                    <th>Name</th>
                                    <th>Business</th>
                                    <th>Category</th>
                                    <th>Phone</th>
                                    <th>Tax Amount</th>
                                    <th>Balance</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody id="taxpayersList"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tab: Tax Obligations -->
        <div id="tab-obligations" class="tab-content">
            <div class="card">
                <div class="card-header">
                    📋 Tax Obligations by Year
                    <button class="btn btn-primary" style="float: right;" onclick="checkPenalties()">⚡ Check Penalties</button>
                </div>
                <div class="card-body">
                    <div class="flex-row" style="margin-bottom: 15px;">
                        <div class="flex-1">
                            <label>Filter by Tax Year:</label>
                            <select id="filterYear" onchange="loadObligations()">
                                <?php foreach ($taxYears as $ty): ?>
                                    <option value="<?php echo $ty['id']; ?>" <?php echo $ty['is_active'] ? 'selected' : ''; ?>>
                                        <?php echo $ty['year']; ?> <?php echo $ty['is_active'] ? '(Active)' : ''; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="flex-1">
                            <label>Filter by Status:</label>
                            <select id="filterStatus" onchange="loadObligations()">
                                <option value="">All</option>
                                <option value="pending">Pending</option>
                                <option value="partial">Partial</option>
                                <option value="completed">Completed</option>
                                <option value="defaulted">Defaulted</option>
                            </select>
                        </div>
                    </div>
                    <div style="overflow-x: auto;">
                        <table id="obligationsTable">
                            <thead>
                                <th>NIN</th><th>Full Name</th><th>Phone</th><th>Email</th><th>Registered By</th><th>Current Balance</th><th>Status</th><th>Actions</th>
                            </thead>
                            <tbody id="obligationsList"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tab: Tax Years -->
        <div id="tab-taxyears" class="tab-content">
            <div class="card">
                <div class="card-header">
                    📅 Manage Tax Years
                    <button class="btn btn-primary" style="float: right;" onclick="openNewTaxYearModal()">+ New Tax Year</button>
                </div>
                <div class="card-body">
                    <div style="overflow-x: auto;">
                        <table id="taxYearsTable">
                            <thead>
                                <tr><th>Year</th><th>Tax Amount (UGX)</th><th>Start Date</th><th>End Date</th><th>Penalty Rate (%)</th><th>Status</th><th>Actions</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($taxYears as $ty): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($ty['year']); ?></td>
                                    <td>
                                        <input type="number" id="amount_<?php echo $ty['id']; ?>" value="<?php echo $ty['tax_amount']; ?>" class="form-control" style="width: 120px;">
                                    </td>
                                    <td><?php echo $ty['start_date']; ?></td>
                                    <td><?php echo $ty['end_date']; ?></td>
                                    <td>
                                        <input type="number" id="penalty_<?php echo $ty['id']; ?>" value="<?php echo $ty['penalty_rate']; ?>" step="0.5" class="form-control" style="width: 80px;">
                                    </td>
                                    <td>
                                        <?php if ($ty['is_active']): ?>
                                            <span style="color: #0f9d58;">✅ Active</span>
                                        <?php else: ?>
                                            <span style="color: #666;">Inactive</span>
                                            <button class="btn btn-primary btn-sm" onclick="activateTaxYear(<?php echo $ty['id']; ?>)">Activate</button>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <button class="btn btn-secondary btn-sm" onclick="updateTaxYear(<?php echo $ty['id']; ?>)">Save</button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tab: Reports -->
        <div id="tab-reports" class="tab-content">
            <div class="card">
                <div class="card-header">📊 Revenue Reports</div>
                <div class="card-body">
                    <div class="flex-row" style="margin-bottom: 15px;">
                        <div class="flex-1">
                            <label>Start Date:</label>
                            <input type="date" id="reportStartDate">
                        </div>
                        <div class="flex-1">
                            <label>End Date:</label>
                            <input type="date" id="reportEndDate">
                        </div>
                        <div class="flex-1">
                            <label>Tax Year:</label>
                            <select id="reportTaxYear">
                                <option value="">All Years</option>
                                <?php foreach ($taxYears as $ty): ?>
                                    <option value="<?php echo $ty['id']; ?>"><?php echo $ty['year']; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="flex-1">
                            <button class="btn btn-primary" style="margin-top: 22px;" onclick="loadReport()">Generate Report</button>
                            <button class="btn btn-secondary" style="margin-top: 22px;" onclick="exportReport()">📥 Export CSV</button>
                        </div>
                    </div>
                    <div id="reportResults"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Add Taxpayer Modal -->
<!-- Add Taxpayer Modal -->
<div id="addTaxpayerModal" class="modal">
    <div class="modal-content" style="max-width: 600px;">
        <div class="modal-header">
            <h3>➕ Add New Taxpayer</h3>
            <span class="close-modal" onclick="closeAddTaxpayerModal()">&times;</span>
        </div>
        <form id="addTaxpayerForm">
            <div class="form-group">
                <label>NIN (National ID Number)</label>
                <input type="text" name="nin" required placeholder="e.g., CM84027103652K or CF84027103652K">
                <small>Format: CM (Male), CF (Female), CO (Organization)</small>
            </div>
            <div class="form-group">
                <label>Full Name / Business Name</label>
                <input type="text" name="full_name" required>
            </div>
            
            <div class="flex-row">
                <div class="flex-1">
                    <div class="form-group">
                        <label>Business Name (Optional)</label>
                        <input type="text" name="business_name" placeholder="Business trading name">
                    </div>
                </div>
                <div class="flex-1">
                    <div class="form-group">
                        <label>Business Category</label>
                        <select name="business_category_id" id="business_category_id" required>
                            <?php
                            $catStmt = $pdo->query("SELECT * FROM business_categories WHERE is_active = 1 ORDER BY sort_order");
                            $categories = $catStmt->fetchAll();
                            foreach ($categories as $cat):
                            ?>
                            <option value="<?php echo $cat['id']; ?>" data-multiplier="<?php echo $cat['tax_multiplier']; ?>">
                                <?php echo htmlspecialchars($cat['category_name']); ?> 
                                (<?php echo $cat['tax_multiplier'] * 100; ?>% of base tax)
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>
            
            <div class="flex-row">
                <div class="flex-1">
                    <div class="form-group">
                        <label>Phone Number</label>
                        <input type="tel" name="phone" required placeholder="0771234567">
                    </div>
                </div>
                <div class="flex-1">
                    <div class="form-group">
                        <label>Email (Optional)</label>
                        <input type="email" name="email" placeholder="email@example.com">
                    </div>
                </div>
            </div>
            
            <div class="flex-row">
                <div class="flex-1">
                    <div class="form-group">
                        <label>Employee Count</label>
                        <input type="number" name="employee_count" value="0" min="0">
                    </div>
                </div>
                <div class="flex-1">
                    <div class="form-group">
                        <label>Calculated Tax Amount</label>
                        <input type="text" id="calculatedTax" readonly style="background: #f5f5f5;">
                    </div>
                </div>
            </div>
            
            <div class="form-group">
                <label>Business Address (Optional)</label>
                <textarea name="business_address" rows="2" placeholder="Business location address"></textarea>
            </div>
            
            <div class="flex-row">
                <button type="submit" class="btn btn-primary">💾 Save Taxpayer</button>
                <button type="button" class="btn btn-secondary" onclick="closeAddTaxpayerModal()">Cancel</button>
            </div>
        </form>
    </div>
</div>

    <!-- New Tax Year Modal -->
    <div id="newTaxYearModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>📅 Create New Tax Year</h3>
                <span class="close-modal" onclick="closeNewTaxYearModal()">&times;</span>
            </div>
            <form id="newTaxYearForm">
                <div class="form-group">
                    <label>Tax Year (e.g., 2025/2026)</label>
                    <input type="text" name="year" required placeholder="2025/2026">
                </div>
                <div class="form-group">
                    <label>Tax Amount (UGX)</label>
                    <input type="number" name="tax_amount" required>
                </div>
                <div class="form-group">
                    <label>Start Date</label>
                    <input type="date" name="start_date" required>
                </div>
                <div class="form-group">
                    <label>End Date</label>
                    <input type="date" name="end_date" required>
                </div>
                <div class="form-group">
                    <label>Penalty Rate (%)</label>
                    <input type="number" name="penalty_rate" step="0.5" value="10">
                </div>
                <div class="flex-row">
                    <button type="submit" class="btn btn-primary">Create Tax Year</button>
                    <button type="button" class="btn btn-secondary" onclick="closeNewTaxYearModal()">Cancel</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Payment History Modal -->
    <div id="paymentHistoryModal" class="modal">
        <div class="modal-content" style="max-width: 700px;">
            <div class="modal-header">
                <h3>💰 Payment History</h3>
                <span class="close-modal" onclick="closePaymentHistoryModal()">&times;</span>
            </div>
            <div id="paymentHistoryContent" class="payment-history"></div>
        </div>
    </div>

    <script>
        // Load data on page load
        document.addEventListener('DOMContentLoaded', function() {
            loadTaxpayers();
            loadObligations();
            loadStats();
            
            // Tab switching
            document.querySelectorAll('.tab').forEach(tab => {
                tab.addEventListener('click', function() {
                    document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
                    document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));
                    this.classList.add('active');
                    document.getElementById('tab-' + this.dataset.tab).classList.add('active');
                });
            });
        });
        
        // Load taxpayers
function loadTaxpayers() {
    fetch('get_taxpayers.php')
        .then(response => response.json())
        .then(data => {
            const tbody = document.getElementById('taxpayersList');
            tbody.innerHTML = '';
            data.forEach(tp => {
                const row = tbody.insertRow();
                row.insertCell(0).innerHTML = tp.nin;
                row.insertCell(1).innerHTML = tp.full_name;
                row.insertCell(2).innerHTML = tp.business_name || '-';
                row.insertCell(3).innerHTML = `<span class="badge-category">${tp.business_category}</span>`;
                row.insertCell(4).innerHTML = tp.phone_number || '-';
                row.insertCell(5).innerHTML = 'UGX ' + formatNumber(tp.total_tax_amount);
                row.insertCell(6).innerHTML = 'UGX ' + formatNumber(tp.current_balance);
                row.insertCell(7).innerHTML = getStatusBadge(tp.obligation_status);
                row.insertCell(8).innerHTML = `
                    <button class="btn btn-secondary btn-sm" onclick="viewPaymentHistory('${tp.nin}')">History</button>
                    ${tp.has_balance > 0 ? `<button class="btn btn-warning btn-sm" onclick="carryForward('${tp.nin}', ${tp.current_year_id}, ${tp.current_balance}, ${tp.obligation_id})">Carry Forward</button>` : ''}
                `;
            });
        })
        .catch(error => {
            console.error('Error loading taxpayers:', error);
            document.getElementById('taxpayersList').innerHTML = '<tr><td colspan="9" style="text-align:center;">Error loading taxpayers. Please check server.</td></tr>';
        });
}
        
        function filterTaxpayers() {
            const search = document.getElementById('searchTaxpayer').value.toLowerCase();
            const rows = document.querySelectorAll('#taxpayersList tr');
            rows.forEach(row => {
                const text = row.innerText.toLowerCase();
                row.style.display = text.includes(search) ? '' : 'none';
            });
        }
        
        function loadObligations() {
            const yearId = document.getElementById('filterYear').value;
            const status = document.getElementById('filterStatus').value;
            fetch(`get_obligations.php?year_id=${yearId}&status=${status}`)
                .then(response => response.json())
                .then(data => {
                    const tbody = document.getElementById('obligationsList');
                    tbody.innerHTML = '';
                    data.forEach(ob => {
                        const row = tbody.insertRow();
                        row.insertCell(0).innerHTML = ob.nin;
                        row.insertCell(1).innerHTML = ob.full_name;
                        row.insertCell(2).innerHTML = ob.tax_year;
                        row.insertCell(3).innerHTML = 'UGX ' + formatNumber(ob.total_amount);
                        row.insertCell(4).innerHTML = 'UGX ' + formatNumber(ob.paid_amount);
                        row.insertCell(5).innerHTML = 'UGX ' + formatNumber(ob.balance);
                        row.insertCell(6).innerHTML = ob.due_date;
                        row.insertCell(7).innerHTML = getStatusBadge(ob.status);
                        row.insertCell(8).innerHTML = `
                            <button class="btn btn-secondary btn-sm" onclick="viewInstallments(${ob.id})">View Payments</button>
                        `;
                    });
                });
        }
        
        function loadStats() {
            fetch('get_stats.php')
                .then(response => response.json())
                .then(data => {
                    document.getElementById('totalTaxpayers').innerText = data.total_taxpayers;
                    document.getElementById('totalRevenue').innerText = 'UGX ' + formatNumber(data.total_revenue);
                });
        }
        
        function loadReport() {
            const startDate = document.getElementById('reportStartDate').value;
            const endDate = document.getElementById('reportEndDate').value;
            const taxYearId = document.getElementById('reportTaxYear').value;
            
            fetch(`get_report.php?start_date=${startDate}&end_date=${endDate}&tax_year_id=${taxYearId}`)
                .then(response => response.json())
                .then(data => {
                    let html = '<table><thead><tr><th>Date</th><th>Transaction ID</th><th>NIN</th><th>Name</th><th>Amount</th><th>Method</th><th>Tax Year</th></tr></thead><tbody>';
                    data.forEach(t => {
                        html += `<tr>
                            <td>${t.created_at}</td>
                            <td>${t.transaction_id}</td>
                            <td>${t.nin}</td>
                            <td>${t.client_name}</td>
                            <td>UGX ${formatNumber(t.amount)}</td>
                            <td>${t.payment_method}</td>
                            <td>${t.tax_year || '-'}</td>
                        </tr>`;
                    });
                    html += '</tbody></table>';
                    if (data.length === 0) html = '<p>No transactions found</p>';
                    document.getElementById('reportResults').innerHTML = html;
                });
        }
        
        function exportReport() {
            const startDate = document.getElementById('reportStartDate').value;
            const endDate = document.getElementById('reportEndDate').value;
            const taxYearId = document.getElementById('reportTaxYear').value;
            window.location.href = `export_report.php?start_date=${startDate}&end_date=${endDate}&tax_year_id=${taxYearId}`;
        }
        
        function openAddTaxpayerModal() {
            document.getElementById('addTaxpayerModal').style.display = 'flex';
        }
        
        function closeAddTaxpayerModal() {
            document.getElementById('addTaxpayerModal').style.display = 'none';
            document.getElementById('addTaxpayerForm').reset();
        }
        
        function openNewTaxYearModal() {
            document.getElementById('newTaxYearModal').style.display = 'flex';
        }
        
        function closeNewTaxYearModal() {
            document.getElementById('newTaxYearModal').style.display = 'none';
            document.getElementById('newTaxYearForm').reset();
        }
        
        function viewPaymentHistory(nin) {
            fetch(`get_payment_history.php?nin=${nin}`)
                .then(response => response.json())
                .then(data => {
                    let html = '';
                    data.forEach(p => {
                        html += `
                            <div style="border-bottom: 1px solid #eee; padding: 10px;">
                                <strong>${p.transaction_id}</strong><br>
                                Date: ${p.created_at}<br>
                                Amount: UGX ${formatNumber(p.amount)}<br>
                                Method: ${p.payment_method}<br>
                                Tax Year: ${p.tax_year || 'N/A'}<br>
                                Status: ${p.status}
                            </div>
                        `;
                    });
                    if (data.length === 0) html = '<p>No payment history found</p>';
                    document.getElementById('paymentHistoryContent').innerHTML = html;
                    document.getElementById('paymentHistoryModal').style.display = 'flex';
                });
        }
        
        function viewInstallments(obligationId) {
            fetch(`get_installments.php?obligation_id=${obligationId}`)
                .then(response => response.json())
                .then(data => {
                    let html = '';
                    data.forEach(p => {
                        html += `
                            <div style="border-bottom: 1px solid #eee; padding: 10px;">
                                <strong>${p.transaction_id}</strong><br>
                                Date: ${p.paid_date}<br>
                                Amount: UGX ${formatNumber(p.amount_paid)}<br>
                                ${p.is_penalty ? '<span style="color: #f44336;">⚠️ Penalty Payment</span>' : ''}
                            </div>
                        `;
                    });
                    if (data.length === 0) html = '<p>No payments recorded</p>';
                    document.getElementById('paymentHistoryContent').innerHTML = html;
                    document.getElementById('paymentHistoryModal').style.display = 'flex';
                });
        }
        
        function closePaymentHistoryModal() {
            document.getElementById('paymentHistoryModal').style.display = 'none';
        }
        
        function updateTaxYear(yearId) {
            const taxAmount = document.getElementById(`amount_${yearId}`).value;
            const penaltyRate = document.getElementById(`penalty_${yearId}`).value;
            
            fetch('dashboard.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `action=update_tax_year&year_id=${yearId}&tax_amount=${taxAmount}&penalty_rate=${penaltyRate}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Tax year updated successfully');
                    location.reload();
                } else {
                    alert('Update failed');
                }
            });
        }
        
        function activateTaxYear(yearId) {
            if (confirm('Activating this tax year will deactivate all others. Continue?')) {
                fetch('dashboard.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=activate_tax_year&year_id=${yearId}`
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        alert('Tax year activated successfully');
                        location.reload();
                    }
                });
            }
        }
        
        function checkPenalties() {
            fetch('dashboard.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'action=check_penalties'
            })
            .then(response => response.json())
            .then(data => {
                alert(`${data.penalties_applied} penalty(s) applied to overdue accounts`);
                loadObligations();
            });
        }
        
        function carryForward(nin, currentYearId, balance, obligationId) {
            if (confirm(`Carry forward UGX ${formatNumber(balance)} to next tax year?`)) {
                fetch('dashboard.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=carry_forward&nin=${nin}&current_year_id=${currentYearId}&balance=${balance}&obligation_id=${obligationId}`
                })
                .then(response => response.json())
                .then(data => {
                    alert(data.message);
                    loadTaxpayers();
                    loadObligations();
                });
            }
        }
        
        // Form submissions

// Form submission for adding taxpayer
document.getElementById('addTaxpayerForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    
    // Validate form
    const nin = this.querySelector('[name="nin"]').value.trim();
    const full_name = this.querySelector('[name="full_name"]').value.trim();
    const phone = this.querySelector('[name="phone"]').value.trim();
    
    if (!nin || !full_name || !phone) {
        alert('❌ Please fill in NIN, Name, and Phone fields');
        return;
    }
    
    const formData = new FormData(this);
    
    const submitBtn = this.querySelector('button[type="submit"]');
    const originalText = submitBtn.innerHTML;
    submitBtn.innerHTML = '⏳ Saving...';
    submitBtn.disabled = true;
    
    try {
        const response = await fetch('api_add_taxpayer.php', {
            method: 'POST',
            body: formData,
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        });
        
        // Check if response is OK
        if (!response.ok) {
            const text = await response.text();
            console.error('Server response:', text);
            throw new Error(`HTTP ${response.status}: ${response.statusText}`);
        }
        
        const data = await response.json();
        
        if (data.success) {
            alert('✅ ' + data.message);
            closeAddTaxpayerModal();
            loadTaxpayers();
            loadStats();
        } else {
            alert('❌ ' + (data.message || 'Failed to add taxpayer'));
        }
    } catch (error) {
        console.error('Error:', error);
        alert('❌ Network error: ' + error.message + '\nPlease check console for details.');
    } finally {
        submitBtn.innerHTML = originalText;
        submitBtn.disabled = false;
    }
});

// Calculate tax based on business category
function updateCalculatedTax() {
    const categorySelect = document.getElementById('business_category_id');
    const selectedOption = categorySelect.options[categorySelect.selectedIndex];
    const multiplier = parseFloat(selectedOption.dataset.multiplier);
    const baseTax = <?php echo $currentTaxYear['tax_amount'] ?? 25000; ?>;
    const calculatedTax = baseTax * multiplier;
    
    document.getElementById('calculatedTax').value = 'UGX ' + formatNumber(calculatedTax);
}

// Add event listener when category changes
document.addEventListener('DOMContentLoaded', function() {
    const categorySelect = document.getElementById('business_category_id');
    if (categorySelect) {
        categorySelect.addEventListener('change', updateCalculatedTax);
        updateCalculatedTax();
    }
});
        
        document.getElementById('newTaxYearForm').addEventListener('submit', function(e) {
            e.preventDefault();
            const formData = new FormData(this);
            formData.append('action', 'create_new_tax_year');
            
            fetch('dashboard.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Tax year created successfully');
                    closeNewTaxYearModal();
                    location.reload();
                } else {
                    alert(data.message || 'Failed to create tax year');
                }
            });
        });
        
        function formatNumber(num) {
            return new Intl.NumberFormat().format(num);
        }
        
        function getStatusBadge(status) {
            const badges = {
                'pending': '<span class="status-pending">⏳ Pending</span>',
                'partial': '<span class="status-partial">🔄 Partial</span>',
                'completed': '<span class="status-completed">✅ Completed</span>',
                'defaulted': '<span class="status-defaulted">⚠️ Defaulted</span>'
            };
            return badges[status] || status;
        }
        
        function logout() {
            window.location.href = '../logout.php';
        }
    </script>
</body>
</html>