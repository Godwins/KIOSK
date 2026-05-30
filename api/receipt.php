<?php
// api/receipt.php
// Generates a printable receipt for a transaction

session_start();
header('Content-Type: text/html; charset=utf-8');

// Get transaction reference from URL
$reference = isset($_GET['ref']) ? trim($_GET['ref']) : '';

if (empty($reference)) {
    die('No transaction reference provided');
}

require_once '../config/db.php';

// Fetch transaction details
$stmt = $pdo->prepare("SELECT * FROM transactions WHERE payment_reference = ?");
$stmt->execute([$reference]);
$transaction = $stmt->fetch();

if (!$transaction) {
    die('Transaction not found');
}

// Government receipt format
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Government Payment Receipt</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: 'Courier New', monospace;
            background: #f0f0f0;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            padding: 20px;
        }
        .receipt {
            max-width: 400px;
            width: 100%;
            background: white;
            padding: 20px;
            border: 1px solid #ccc;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        .header {
            text-align: center;
            border-bottom: 2px solid #000;
            padding-bottom: 10px;
            margin-bottom: 15px;
        }
        .header h2 {
            font-size: 18px;
        }
        .header p {
            font-size: 12px;
        }
        .content {
            margin-bottom: 15px;
        }
        .row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 8px;
            font-size: 14px;
        }
        .label {
            font-weight: bold;
        }
        .total-row {
            border-top: 1px dashed #000;
            border-bottom: 1px dashed #000;
            padding: 10px 0;
            margin: 10px 0;
            font-weight: bold;
        }
        .footer {
            text-align: center;
            font-size: 10px;
            border-top: 1px solid #ccc;
            padding-top: 10px;
            margin-top: 15px;
        }
        .button-container {
            text-align: center;
            margin-top: 20px;
        }
        .print-btn {
            background: #0f9d58;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 5px;
            cursor: pointer;
            font-size: 16px;
        }
        .print-btn:hover {
            background: #0b7a45;
        }
        @media print {
            .button-container {
                display: none;
            }
            body {
                background: white;
                padding: 0;
            }
            .receipt {
                box-shadow: none;
                border: none;
            }
        }
    </style>
</head>
<body>
    <div>
        <div class="receipt" id="receipt">
            <div class="header">
                <h2>REPUBLIC OF UGANDA</h2>
                <p>Government Payment Receipt</p>
                <p>Ministry of ICT & National Guidance</p>
            </div>
            
            <div class="content">
                <div class="row">
                    <span class="label">Receipt No:</span>
                    <span><?php echo htmlspecialchars($transaction['payment_reference']); ?></span>
                </div>
                <div class="row">
                    <span class="label">Date:</span>
                    <span><?php echo date('d/m/Y H:i:s', strtotime($transaction['created_at'])); ?></span>
                </div>
                <div class="row">
                    <span class="label">NIN:</span>
                    <span><?php echo maskNIN($transaction['nin']); ?></span>
                </div>
                <div class="row">
                    <span class="label">Name:</span>
                    <span><?php echo htmlspecialchars($transaction['verified_name']); ?></span>
                </div>
                <div class="row">
                    <span class="label">Service:</span>
                    <span>Trading License / Local Service Tax</span>
                </div>
                <div class="row total-row">
                    <span class="label">Amount Paid:</span>
                    <span>UGX <?php echo number_format($transaction['amount'], 0); ?></span>
                </div>
                <div class="row">
                    <span class="label">Payment Method:</span>
                    <span>Mobile Money</span>
                </div>
                <div class="row">
                    <span class="label">Status:</span>
                    <span style="color: green;">CONFIRMED</span>
                </div>
            </div>
            
            <div class="footer">
                <p>This is a computer-generated receipt. No signature required.</p>
                <p>For inquiries: revenue@ict.go.ug</p>
                <p>Thank you for your payment</p>
            </div>
        </div>
        
        <div class="button-container">
            <button class="print-btn" onclick="window.print();">🖨️ Print Receipt</button>
            <button class="print-btn" style="background: #333;" onclick="window.close();">✖ Close</button>
        </div>
    </div>
</body>
</html>

<?php
function maskNIN($nin) {
    if (strlen($nin) <= 6) return $nin;
    return substr($nin, 0, 4) . '****' . substr($nin, -2);
}
?>