<?php
// login.php - Kiosk Operator Login
session_start();
require_once 'config/db.php';

// If already logged in, redirect to kiosk
if (isset($_SESSION['user_id']) && isset($_SESSION['kiosk_id'])) {
    header('Location: index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $kiosk_id = trim($_POST['kiosk_id'] ?? '');
    
    if (empty($username) || empty($password) || empty($kiosk_id)) {
        $error = 'Please enter username, password, and select kiosk';
    } else {
        // Check if kiosk exists and is active
        $stmt = $pdo->prepare("SELECT * FROM kiosks WHERE kiosk_id = ? AND status = 'active'");
        $stmt->execute([$kiosk_id]);
        $kiosk = $stmt->fetch();
        
        if (!$kiosk) {
            $error = 'Invalid or inactive kiosk. Please contact administrator.';
        } else {
            // Check user credentials
            $stmt = $pdo->prepare("
                SELECT * FROM users 
                WHERE (username = ? OR email = ?) 
                AND is_active = 1
            ");
            $stmt->execute([$username, $username]);
            $user = $stmt->fetch();
            
            if ($user && password_verify($password, $user['password_hash'])) {
                // Verify user is assigned to this kiosk
                if ($user['assigned_kiosk_id'] !== $kiosk_id && $user['role'] !== 'admin') {
                    $error = 'You are not authorized to use this kiosk. Please use your assigned kiosk.';
                } else {
                    // Login successful
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['full_name'] = $user['full_name'];
                    $_SESSION['role'] = $user['role'];
                    $_SESSION['kiosk_id'] = $kiosk_id;
                    $_SESSION['kiosk_location'] = $kiosk['location'];
                    $_SESSION['logged_in'] = true;
                    
                    // Update last login
                    $updateStmt = $pdo->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
                    $updateStmt->execute([$user['id']]);
                    
                    // Log the login
                    $logStmt = $pdo->prepare("
                        INSERT INTO kiosk_operators_log (user_id, username, kiosk_id, action, ip_address, user_agent)
                        VALUES (?, ?, ?, 'login', ?, ?)
                    ");
                    $logStmt->execute([
                        $user['id'], 
                        $user['username'], 
                        $kiosk_id, 
                        $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                        $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
                    ]);
                    
                    header('Location: index.php');
                    exit;
                }
            } else {
                $error = 'Invalid username or password';
            }
        }
    }
}

// Get list of active kiosks
$kiosksStmt = $pdo->query("SELECT kiosk_id, location, district FROM kiosks WHERE status = 'active' ORDER BY kiosk_id");
$kiosks = $kiosksStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GovPay Kiosk - Operator Login</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #0f9d58 0%, #1a1a2e 100%);
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }
        .login-container {
            max-width: 450px;
            width: 100%;
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            overflow: hidden;
        }
        .header {
            background: #0f9d58;
            color: white;
            padding: 30px;
            text-align: center;
        }
        .header h1 {
            font-size: 28px;
            margin-bottom: 5px;
        }
        .header p {
            font-size: 14px;
            opacity: 0.9;
        }
        .content {
            padding: 30px;
        }
        .form-group {
            margin-bottom: 20px;
        }
        label {
            display: block;
            margin-bottom: 8px;
            font-weight: bold;
            color: #333;
        }
        input, select {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #ddd;
            border-radius: 10px;
            font-size: 16px;
            transition: border-color 0.2s;
        }
        input:focus, select:focus {
            outline: none;
            border-color: #0f9d58;
        }
        .btn {
            width: 100%;
            padding: 14px;
            background: #0f9d58;
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 18px;
            font-weight: bold;
            cursor: pointer;
            transition: transform 0.2s;
        }
        .btn:hover {
            transform: scale(1.02);
            background: #0b7a45;
        }
        .error {
            background: #ffebee;
            color: #c62828;
            padding: 12px;
            border-radius: 10px;
            margin-bottom: 20px;
            border-left: 4px solid #f44336;
        }
        .info {
            text-align: center;
            margin-top: 20px;
            font-size: 12px;
            color: #666;
        }
        .demo-credentials {
            background: #f5f5f5;
            padding: 15px;
            border-radius: 10px;
            margin-top: 20px;
            font-size: 12px;
        }
        .demo-credentials h4 {
            margin-bottom: 10px;
            color: #0f9d58;
        }
        .demo-credentials p {
            margin: 5px 0;
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="header">
            <h1>🏛️ GovPay Kiosk</h1>
            <p>Operator Login</p>
        </div>
        <div class="content">
            <?php if ($error): ?>
                <div class="error">❌ <?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            
            <form method="POST" action="">
                <div class="form-group">
                    <label>👤 Username or Email</label>
                    <input type="text" name="username" required autocomplete="off" placeholder="Enter your username or email">
                </div>
                
                <div class="form-group">
                    <label>🔒 Password</label>
                    <input type="password" name="password" required placeholder="Enter your password">
                </div>
                
                <div class="form-group">
                    <label>🖥️ Select Kiosk</label>
                    <select name="kiosk_id" required>
                        <option value="">-- Select Kiosk --</option>
                        <?php foreach ($kiosks as $kiosk): ?>
                            <option value="<?php echo htmlspecialchars($kiosk['kiosk_id']); ?>">
                                <?php echo htmlspecialchars($kiosk['kiosk_id']); ?> - <?php echo htmlspecialchars($kiosk['location']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <button type="submit" class="btn">🔑 Login to Kiosk</button>
            </form>
            
            <div class="demo-credentials">
                <h4>📋 Demo Credentials</h4>
                <p><strong>Username:</strong> barigye_ronald | <strong>Password:</strong> password123</p>
                <p><strong>Assigned Kiosk:</strong> K001 - Kampala City Council - Main Hall</p>
                <hr style="margin: 10px 0;">
                <p><strong>Username:</strong> tushemerirwe_sylvia | <strong>Password:</strong> password123</p>
                <p><strong>Assigned Kiosk:</strong> K002 - Nakawa Division Office</p>
                <hr style="margin: 10px 0;">
                <p><strong>Username:</strong> kihembo_immaculate | <strong>Password:</strong> password123</p>
                <p><strong>Assigned Kiosk:</strong> K003 - Makindye Division Office</p>
                <p style="margin-top: 10px; color: #ff6d00;">⚠️ The password_hash in your table appears to be from a different system. You may need to reset passwords or use: <strong>password</strong> (if that's what was used)</p>
            </div>
        </div>
    </div>
</body>
</html>