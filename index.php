<?php
// index.php - Kiosk Interface with User Authentication & Offline Support
session_start();
require_once 'config/db.php';

// Check if user is logged in
if (!isset($_SESSION['user_id']) || !isset($_SESSION['kiosk_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$username = $_SESSION['username'];
$full_name = $_SESSION['full_name'];
$role = $_SESSION['role'];
$kiosk_id = $_SESSION['kiosk_id'];
$kiosk_location = $_SESSION['kiosk_location'];

// Get today's transaction count for this kiosk
$stmt = $pdo->prepare("
    SELECT COUNT(*) as count, COALESCE(SUM(amount), 0) as total 
    FROM transactions 
    WHERE kiosk_id = ? AND DATE(created_at) = CURDATE() AND status = 'paid'
");
$stmt->execute([$kiosk_id]);
$todayStats = $stmt->fetch();

// If no results, set defaults
if (!$todayStats) {
    $todayStats = ['count' => 0, 'total' => 0];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no">
    <title>GovPay Kiosk - ID Verification & Payment</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #1a1a2e 0%, #16213e 100%);
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }
        .kiosk-container {
            max-width: 650px;
            width: 100%;
            background: white;
            border-radius: 30px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            overflow: hidden;
            position: relative;
        }
        .header {
            background: #0f9d58;
            color: white;
            padding: 20px;
            text-align: center;
            position: relative;
        }
        .header h1 {
            font-size: 24px;
        }
        .header p {
            font-size: 12px;
            opacity: 0.9;
        }
        .kiosk-badge {
            position: absolute;
            top: 10px;
            right: 15px;
            background: rgba(255,255,255,0.2);
            padding: 4px 8px;
            border-radius: 20px;
            font-size: 10px;
        }
        .user-info {
            position: absolute;
            top: 10px;
            left: 15px;
            background: rgba(255,255,255,0.2);
            padding: 4px 8px;
            border-radius: 20px;
            font-size: 10px;
            cursor: pointer;
        }
        .logout-btn {
            background: rgba(255,255,255,0.3);
            border: none;
            color: white;
            padding: 2px 8px;
            border-radius: 15px;
            margin-left: 5px;
            cursor: pointer;
            font-size: 10px;
        }
        .logout-btn:hover {
            background: rgba(255,255,255,0.5);
        }
        .operator-stats {
            background: #e8f5e9;
            padding: 10px;
            margin: 0 20px 20px 20px;
            border-radius: 10px;
            display: flex;
            justify-content: space-between;
            font-size: 12px;
        }
        .content {
            padding: 30px;
        }
        .step {
            margin-bottom: 25px;
        }
        .step-label {
            font-size: 12px;
            text-transform: uppercase;
            color: #0f9d58;
            font-weight: bold;
            margin-bottom: 8px;
        }
        .step-content {
            background: #f5f5f5;
            padding: 20px;
            border-radius: 15px;
        }
        .nin-input, .phone-input, .card-input {
            width: 100%;
            padding: 15px;
            font-size: 16px;
            text-align: center;
            border: 2px solid #ddd;
            border-radius: 10px;
            font-family: monospace;
        }
        .nin-input:focus, .phone-input:focus, .card-input:focus {
            outline: none;
            border-color: #0f9d58;
        }
        .btn {
            width: 100%;
            padding: 15px;
            font-size: 18px;
            font-weight: bold;
            border: none;
            border-radius: 10px;
            cursor: pointer;
            transition: transform 0.2s;
        }
        .btn:hover {
            transform: scale(1.02);
        }
        .btn-primary {
            background: #0f9d58;
            color: white;
        }
        .btn-primary:disabled {
            background: #ccc;
            cursor: not-allowed;
        }
        .btn-pay {
            background: #ff6d00;
            color: white;
        }
        .btn-secondary {
            background: #607d8b;
            color: white;
        }
        .btn-danger {
            background: #f44336;
            color: white;
        }
        .btn-camera {
            background: #2196f3;
            color: white;
            width: auto;
            padding: 15px 20px;
        }
        .result-box {
            background: #e8f5e9;
            border-left: 4px solid #0f9d58;
            padding: 15px;
            border-radius: 10px;
            margin-top: 10px;
        }
        .error-box {
            background: #ffebee;
            border-left: 4px solid #f44336;
            color: #c62828;
        }
        .success-box {
            background: #e8f5e9;
            border-left: 4px solid #0f9d58;
        }
        .info-box {
            background: #e3f2fd;
            border-left: 4px solid #2196f3;
        }
        .hidden {
            display: none;
        }
        .status-text {
            margin-top: 10px;
            font-size: 12px;
            color: #666;
        }
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        .loader {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 3px solid #f3f3f3;
            border-top: 3px solid #0f9d58;
            border-radius: 50%;
            animation: spin 1s linear infinite;
            margin-right: 10px;
            vertical-align: middle;
        }
        .button-group {
            display: flex;
            gap: 10px;
            margin-top: 15px;
        }
        .button-group .btn {
            flex: 1;
            margin-top: 0;
        }
        .payment-methods {
            display: flex;
            gap: 15px;
            margin: 15px 0;
            justify-content: center;
        }
        .payment-method {
            flex: 1;
            padding: 15px;
            border: 2px solid #ddd;
            border-radius: 10px;
            text-align: center;
            cursor: pointer;
            transition: all 0.2s;
        }
        .payment-method.selected {
            border-color: #0f9d58;
            background: #e8f5e9;
        }
        .payment-method:hover {
            border-color: #0f9d58;
        }
        .payment-method-icon {
            font-size: 32px;
            display: block;
            margin-bottom: 5px;
        }
        .returning-banner {
            background: #e8f5e9;
            padding: 12px;
            border-radius: 10px;
            margin-bottom: 15px;
            text-align: center;
        }
        .flex-row {
            display: flex;
            gap: 10px;
        }
        .flex-row .flex-1 {
            flex: 1;
        }
        .checkbox-label {
            display: flex;
            align-items: center;
            gap: 8px;
            margin: 10px 0;
            cursor: pointer;
        }
        hr {
            margin: 15px 0;
            border: none;
            border-top: 1px solid #ddd;
        }
        .logout-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            justify-content: center;
            align-items: center;
            z-index: 1000;
        }
        .logout-modal-content {
            background: white;
            padding: 30px;
            border-radius: 20px;
            text-align: center;
            max-width: 300px;
        }
        .online-status {
            position: fixed;
            bottom: 10px;
            right: 10px;
            background: #0f9d58;
            color: white;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 11px;
            z-index: 1000;
        }
        .offline-banner {
            background: #f44336;
            color: white;
            text-align: center;
            padding: 5px;
            font-size: 11px;
            display: none;
        }
        .offline-banner.show {
            display: block;
        }
        .test-nins {
            margin-top: 15px;
            padding: 10px;
            background: #f0f0f0;
            border-radius: 10px;
            font-size: 12px;
            text-align: center;
        }
        .test-nins strong {
            color: #0f9d58;
        }
        .test-nins span {
            font-family: monospace;
            background: #fff;
            padding: 2px 6px;
            border-radius: 5px;
            margin: 0 2px;
            cursor: pointer;
        }
        .test-nins span:hover {
            background: #0f9d58;
            color: white;
        }
        .input-group {
            display: flex;
            gap: 10px;
            margin-bottom: 15px;
        }
        .input-group .nin-input {
            flex: 1;
            margin-bottom: 0;
        }
        .input-group .btn-camera {
            width: auto;
            margin: 0;
        }
        .camera-modal {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.95);
            z-index: 2000;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
        }
        .camera-modal.hidden {
            display: none;
        }
        .camera-preview {
            width: 100%;
            max-width: 500px;
            background: #000;
            border-radius: 10px;
            overflow: hidden;
            position: relative;
        }
        #cameraFeed {
            width: 100%;
            height: auto;
            background: #000;
        }
        .camera-controls {
            margin-top: 20px;
            display: flex;
            gap: 15px;
            justify-content: center;
            flex-wrap: wrap;
        }
        .camera-controls .btn {
            width: auto;
            padding: 12px 25px;
        }
        .camera-status {
            margin-top: 15px;
            color: white;
            text-align: center;
            font-size: 12px;
            max-width: 90%;
        }
        .ocr-progress {
            width: 200px;
            height: 4px;
            background: #333;
            border-radius: 2px;
            margin-top: 10px;
            overflow: hidden;
        }
        .ocr-progress-bar {
            width: 0%;
            height: 100%;
            background: #0f9d58;
            transition: width 0.3s;
        }
    </style>
</head>
<body>

<div class="kiosk-container">
    <div class="offline-banner" id="offlineBanner">
        ⚠️ OFFLINE MODE - Payments will be queued and synced when internet returns
    </div>
    <div class="header">
        <div class="user-info" onclick="showLogoutModal()">
            👤 <?php echo htmlspecialchars($full_name); ?>
            <button class="logout-btn">🚪</button>
        </div>
        <div class="kiosk-badge">
            🖥️ <?php echo htmlspecialchars($kiosk_id); ?>
        </div>
        <h1>🏛️ GovPay Kiosk</h1>
        <p>National ID Verification & Payment System</p>
    </div>
    
<div class="operator-stats">
    <span>👤 Operator: <?php echo htmlspecialchars($username); ?></span>
    <span>📍 <?php echo htmlspecialchars($kiosk_location); ?></span>
    <span>📊 Today: <?php echo number_format($todayStats['count'] ?? 0); ?> txns | UGX <?php echo number_format($todayStats['total'] ?? 0); ?></span>
</div>
    
    <div class="content">
        <!-- Step 1: ID Input -->
        <div class="step" id="step1">
            <div class="step-label">STEP 1: ENTER NATIONAL ID</div>
            <div class="step-content">
                <p style="margin-bottom: 10px;">Enter your National Identification Number (NIN):</p>
                <div class="input-group">
                    <input type="text" id="nin" class="nin-input" placeholder="Enter NIN (e.g., CM84027103652K)" maxlength="20" autocomplete="off">
                    <button type="button" class="btn btn-camera" id="cameraBtn">
                        📷 Scan
                    </button>
                </div>
                <button class="btn btn-primary" id="verifyBtn">🔍 Verify Identity</button>
                
                <div class="test-nins">
                    <strong>📋 Test NINs (click to auto-fill):</strong><br>
                    <span onclick="setTestNIN('CM84027103652K')">CM84027103652K</span>
                    <span onclick="setTestNIN('CM00000000001XX')">CM00000000001XX</span>
                    <span onclick="setTestNIN('CM00000000002XX')">CM00000000002XX</span>
                    <span onclick="setTestNIN('CM00000000003XX')">CM00000000003XX</span>
                    <span onclick="setTestNIN('CM00000000004XX')">CM00000000004XX</span>
                </div>
            </div>
        </div>

        <!-- Step 2: Verification Result -->
        <div class="step hidden" id="step2">
            <div class="step-label">STEP 2: VERIFICATION RESULT</div>
            <div class="step-content">
                <div id="verificationResult"></div>
                <div id="returningClientInfo" class="hidden"></div>
                <button class="btn btn-secondary" id="continueToPaymentBtn" style="margin-top: 15px;">💳 Continue to Payment</button>
                <button class="btn btn-danger" id="cancelVerifyBtn" style="margin-top: 10px;">❌ Cancel</button>
            </div>
        </div>

        <!-- Step 3: Payment -->
        <div class="step hidden" id="step3">
            <div class="step-label">STEP 3: PAYMENT</div>
            <div class="step-content">
                <div id="paymentSection"></div>
            </div>
        </div>

        <!-- Step 4: Receipt -->
        <div class="step hidden" id="step4">
            <div class="step-label">STEP 4: RECEIPT</div>
            <div class="step-content">
                <div id="receiptSection"></div>
            </div>
        </div>
    </div>
</div>

<!-- Camera Modal -->
<div id="cameraModal" class="camera-modal hidden">
    <div class="camera-preview">
        <video id="cameraFeed" autoplay playsinline></video>
    </div>
    <div class="camera-controls">
        <button class="btn btn-primary" id="captureBtn">📸 Take Photo & Scan</button>
        <button class="btn btn-danger" id="closeCameraBtn">✕ Close</button>
    </div>
    <div class="camera-status" id="cameraStatus">
        Position the MRZ text (bottom of ID) clearly, then tap "Take Photo & Scan"
    </div>
    <div class="ocr-progress" id="ocrProgress" style="display: none;">
        <div class="ocr-progress-bar" id="ocrProgressBar"></div>
    </div>
</div>

<!-- Logout Modal -->
<div id="logoutModal" class="logout-modal">
    <div class="logout-modal-content">
        <h3>Confirm Logout</h3>
        <p>Are you sure you want to logout?</p>
        <div class="button-group" style="margin-top: 20px;">
            <button class="btn btn-secondary" onclick="hideLogoutModal()">Cancel</button>
            <button class="btn btn-danger" onclick="logout()">Logout</button>
        </div>
    </div>
</div>

<div id="onlineStatus" class="online-status">🟢 Online</div>

<!-- Tesseract.js for OCR - USING CDN WITH DEFAULT PATHS -->
<script src="https://cdn.jsdelivr.net/npm/tesseract.js@5/dist/tesseract.min.js"></script>

<!-- Load OfflineDB -->
<script src="js/offline-db.js"></script>

<script>
    const KIOSK_ID = '<?php echo $kiosk_id; ?>';
    const USER_ID = '<?php echo $user_id; ?>';
    const USERNAME = '<?php echo $username; ?>';
    
    let currentTransaction = {
        nin: '',
        name: '',
        amount: 25000,
        verified: false,
        paymentRef: '',
        transactionId: '',
        phone: '',
        isReturning: false,
        clientData: null,
        paymentMethod: 'mobile_money'
    };
    
    let mediaStream = null;

    // Test NIN helper
    function setTestNIN(nin) {
        document.getElementById('nin').value = nin;
        setTimeout(() => {
            document.getElementById('verifyBtn').click();
        }, 100);
    }

    // Wait for OfflineDB to be ready
    let offlineDBReady = false;
    
    async function initOfflineDB() {
        if (typeof OfflineDB !== 'undefined') {
            await OfflineDB.openDB();
            offlineDBReady = true;
            console.log('OfflineDB initialized');
            if (navigator.onLine) {
                OfflineDB.syncWithServer();
            }
        } else {
            console.warn('OfflineDB not loaded yet, retrying...');
            setTimeout(initOfflineDB, 500);
        }
    }
    
    initOfflineDB();

    function showLogoutModal() {
        document.getElementById('logoutModal').style.display = 'flex';
    }
    
    function hideLogoutModal() {
        document.getElementById('logoutModal').style.display = 'none';
    }
    
    function logout() {
        window.location.href = 'logout.php';
    }

    // ============================================
    // CAMERA SCANNER WITH MRZ OCR
    // ============================================
    
    function openCameraScanner() {
        const modal = document.getElementById('cameraModal');
        const video = document.getElementById('cameraFeed');
        const status = document.getElementById('cameraStatus');
        
        modal.classList.remove('hidden');
        status.innerHTML = 'Requesting camera access...';
        
        navigator.mediaDevices.getUserMedia({ 
            video: { facingMode: { exact: "environment" } } 
        })
        .then(stream => {
            mediaStream = stream;
            video.srcObject = stream;
            video.play();
            status.innerHTML = '📷 Camera ready. Position the MRZ text (bottom of ID) clearly, then tap "Take Photo & Scan"';
        })
        .catch(err => {
            console.warn('Back camera failed:', err);
            navigator.mediaDevices.getUserMedia({ video: true })
                .then(stream => {
                    mediaStream = stream;
                    video.srcObject = stream;
                    video.play();
                    status.innerHTML = '📷 Camera ready. Position MRZ text clearly, then tap "Take Photo & Scan"';
                })
                .catch(fallbackErr => {
                    status.innerHTML = '❌ Cannot access camera. Please enter NIN manually.';
                    console.error('Camera error:', fallbackErr);
                });
        });
    }
    
    async function captureAndScanMRZ() {
        const video = document.getElementById('cameraFeed');
        const status = document.getElementById('cameraStatus');
        const progressDiv = document.getElementById('ocrProgress');
        const progressBar = document.getElementById('ocrProgressBar');
        
        if (!video.videoWidth || !video.videoHeight) {
            status.innerHTML = '❌ Camera not ready. Please wait.';
            return;
        }
        
        status.innerHTML = '📸 Capturing image...';
        progressDiv.style.display = 'block';
        progressBar.style.width = '10%';
        
        // Capture high-res frame
        const canvas = document.createElement('canvas');
        canvas.width = video.videoWidth;
        canvas.height = video.videoHeight;
        const ctx = canvas.getContext('2d');
        ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
        
        progressBar.style.width = '30%';
        status.innerHTML = '🖼️ Processing image...';
        
        // Apply image preprocessing for better OCR
        const processedCanvas = preprocessImage(canvas);
        
        progressBar.style.width = '50%';
        status.innerHTML = '🔍 Reading MRZ text with OCR...';
        
        try {
            // FIXED: Use default worker configuration (no custom paths)
            const worker = await Tesseract.createWorker({
                logger: (m) => {
                    if (m.status === 'recognizing text') {
                        const percent = 50 + Math.round(m.progress * 50);
                        progressBar.style.width = percent + '%';
                        status.innerHTML = `📖 Reading MRZ... ${Math.round(m.progress * 100)}%`;
                    }
                }
            });
            
            await worker.loadLanguage('eng');
            await worker.initialize('eng');
            
            // CRITICAL: OPTIMIZED SETTINGS FOR MRZ
            await worker.setParameters({
                tessedit_pageseg_mode: 7,
                tessedit_char_whitelist: 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789<',
                tessedit_enable_dict_correction: 0,
                preserve_interword_spaces: 1
            });
            
            const result = await worker.recognize(processedCanvas);
            await worker.terminate();
            
            progressBar.style.width = '100%';
            
            const recognizedText = result.data.text.toUpperCase();
            console.log('MRZ Text Detected:', recognizedText);
            
            status.innerHTML = '📝 Analyzing detected text...';
            
            const nin = extractNINFromMRZText(recognizedText);
            
            if (nin) {
                status.innerHTML = '✅ NIN detected: ' + nin;
                document.getElementById('nin').value = nin;
                closeCameraScanner();
                setTimeout(() => {
                    document.getElementById('verifyBtn').click();
                }, 500);
            } else {
                status.innerHTML = '❌ Could not find NIN. Position MRZ clearly and try again.';
                if (recognizedText.length > 0) {
                    console.log('Detected preview:', recognizedText.substring(0, 100));
                    status.innerHTML += `<br><small>Detected: "${recognizedText.substring(0, 40)}..."</small>`;
                }
                progressDiv.style.display = 'none';
            }
        } catch (error) {
            console.error('OCR error:', error);
            status.innerHTML = '⚠️ Scan failed. Please enter NIN manually.';
            progressDiv.style.display = 'none';
        }
    }
    
    function preprocessImage(canvas) {
        const processedCanvas = document.createElement('canvas');
        processedCanvas.width = canvas.width;
        processedCanvas.height = canvas.height;
        const ctx = processedCanvas.getContext('2d');
        
        // Draw original image
        ctx.drawImage(canvas, 0, 0);
        
        // Get image data for processing
        const imageData = ctx.getImageData(0, 0, processedCanvas.width, processedCanvas.height);
        const data = imageData.data;
        
        // Convert to grayscale and increase contrast
        for (let i = 0; i < data.length; i += 4) {
            const r = data[i];
            const g = data[i + 1];
            const b = data[i + 2];
            
            // Grayscale
            let gray = 0.299 * r + 0.587 * g + 0.114 * b;
            
            // High contrast threshold
            gray = gray < 128 ? 0 : 255;
            
            data[i] = gray;
            data[i + 1] = gray;
            data[i + 2] = gray;
        }
        
        ctx.putImageData(imageData, 0, 0);
        return processedCanvas;
    }
    
    function extractNINFromMRZText(text) {
        console.log('Analyzing text for NIN:', text);
        
        // Remove spaces and newlines
        const cleanText = text.replace(/[\s\n\r]/g, '');
        console.log('Clean text:', cleanText);
        
        // Pattern 1: CM followed by 10-15 digits ending with K
        let match = cleanText.match(/CM[0-9]{10,15}K/i);
        if (match) {
            console.log('Pattern 1 match:', match[0]);
            return match[0].toUpperCase();
        }
        
        // Pattern 2: Your specific NIN
        match = cleanText.match(/CM84027103652K/i);
        if (match) {
            console.log('Pattern 2 match:', match[0]);
            return match[0].toUpperCase();
        }
        
        // Pattern 3: After IDUGA
        match = cleanText.match(/IDUGA\d+(CM[A-Z0-9]+)/i);
        if (match && match[1]) {
            console.log('Pattern 3 match:', match[1]);
            return match[1].toUpperCase();
        }
        
        // Pattern 4: Any CM pattern
        const allMatches = cleanText.match(/CM[A-Z0-9]{10,20}/gi);
        if (allMatches && allMatches.length > 0) {
            console.log('Pattern 4 match:', allMatches[0]);
            return allMatches[0].toUpperCase();
        }
        
        return null;
    }
    
    function closeCameraScanner() {
        if (mediaStream) {
            mediaStream.getTracks().forEach(track => track.stop());
            mediaStream = null;
        }
        const video = document.getElementById('cameraFeed');
        if (video) video.srcObject = null;
        const modal = document.getElementById('cameraModal');
        modal.classList.add('hidden');
        
        // Reset progress
        const progressDiv = document.getElementById('ocrProgress');
        if (progressDiv) progressDiv.style.display = 'none';
    }

    // Camera button event listeners
    document.getElementById('cameraBtn').addEventListener('click', openCameraScanner);
    document.getElementById('captureBtn').addEventListener('click', captureAndScanMRZ);
    document.getElementById('closeCameraBtn').addEventListener('click', closeCameraScanner);

    async function verifyIdentityOfflineFirst(nin) {
        if (navigator.onLine && offlineDBReady) {
            try {
                const response = await fetch('api/verify.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ nin: nin, kiosk_id: KIOSK_ID, operator_id: USER_ID })
                });
                
                const data = await response.json();
                
                if (data.success && offlineDBReady) {
                    await OfflineDB.cacheVerification(nin, {
                        name: data.name,
                        status: data.status,
                        is_returning: data.is_returning,
                        client_data: data.client_data
                    });
                    
                    if (data.client_data) {
                        await OfflineDB.saveOfflineClient(nin, data.client_data);
                    }
                }
                return data;
            } catch (error) {
                console.log('Online verification failed:', error);
            }
        }
        
        if (offlineDBReady) {
            const cached = await OfflineDB.getCachedVerification(nin);
            if (cached) {
                return {
                    success: true,
                    name: cached.name,
                    nin: nin,
                    status: cached.status,
                    is_returning: true,
                    client_data: cached.client_data,
                    from_cache: true
                };
            }
            
            const offlineClient = await OfflineDB.getOfflineClient(nin);
            if (offlineClient) {
                return {
                    success: true,
                    name: offlineClient.full_name,
                    nin: nin,
                    status: 'active',
                    is_returning: true,
                    client_data: offlineClient,
                    from_cache: true
                };
            }
        }
        
        return {
            success: false,
            message: 'Cannot verify NIN offline. Please connect to internet or use previously verified ID.'
        };
    }

document.getElementById('verifyBtn').addEventListener('click', async function() {
    const nin = document.getElementById('nin').value.trim().toUpperCase();
    if (!nin) {
        alert('Please enter NIN');
        return;
    }

    const btn = this;
    const originalText = btn.innerHTML;
    btn.innerHTML = '<span class="loader"></span> Verifying...';
    btn.disabled = true;

    const data = await verifyIdentityOfflineFirst(nin);
    
    btn.innerHTML = originalText;
    btn.disabled = false;

    if (data.success) {
        // SUCCESS - Store transaction data and proceed to step 2
        currentTransaction.nin = nin;
        currentTransaction.name = data.name;
        currentTransaction.verified = true;
        currentTransaction.transactionId = data.transaction_id || ('TEMP-' + Date.now());
        currentTransaction.isReturning = data.is_returning || false;
        currentTransaction.clientData = data.client_data;

        let cacheNote = data.from_cache ? '<br><small>📱 (Verified from offline cache)</small>' : '';
        let verificationHTML = `
            <div class="result-box success-box">
                ✅ <strong>Identity Verified</strong>${cacheNote}<br>
                Name: ${data.name}<br>
                NIN: ${maskNIN(nin)}<br>
                Status: Active
            </div>
        `;

            let returningHTML = '';
            if (data.is_returning && data.client_data) {
                const totalSpent = data.client_data.total_spent || 0;
                const totalTransactions = data.client_data.total_transactions || 0;
                returningHTML = `
                    <div class="returning-banner">
                        🏆 <strong>Welcome back, ${data.name}!</strong><br>
                        📞 Phone: ${data.client_data.phone || 'Not set'}<br>
                        🏢 Business: ${data.client_data.business_name || 'Not set'}<br>
                        📊 Total visits: ${totalTransactions} | Total paid: UGX ${totalSpent.toLocaleString()}
                    </div>
                `;
            }

        document.getElementById('verificationResult').innerHTML = verificationHTML;
        document.getElementById('returningClientInfo').innerHTML = returningHTML;
        document.getElementById('returningClientInfo').classList.toggle('hidden', !data.is_returning);
        
        // Show step 2, hide step 1
        document.getElementById('step1').classList.add('hidden');
        document.getElementById('step2').classList.remove('hidden');
        document.getElementById('step3').classList.add('hidden');
        document.getElementById('step4').classList.add('hidden');
    } else {
        // FAILURE - Show error and KEEP user on step 1 (do NOT allow continuation)
        document.getElementById('verificationResult').innerHTML = `
            <div class="result-box error-box">
                ❌ Verification Failed<br>
                ${data.message}
            </div>
        `;
        
        // Show the error in step 2 but keep continue button disabled
        document.getElementById('step2').classList.remove('hidden');
        
        // Disable the continue button so user cannot proceed
        const continueBtn = document.getElementById('continueToPaymentBtn');
        if (continueBtn) {
            continueBtn.disabled = true;
            continueBtn.style.opacity = '0.5';
            continueBtn.style.cursor = 'not-allowed';
        }
        
        // Add a retry button to go back to step 1
        const errorBox = document.querySelector('#verificationResult .error-box');
        if (errorBox && !document.getElementById('retryBtn')) {
            const retryBtn = document.createElement('button');
            retryBtn.id = 'retryBtn';
            retryBtn.className = 'btn btn-primary';
            retryBtn.style.marginTop = '15px';
            retryBtn.innerHTML = '🔄 Try Again';
            retryBtn.onclick = function() {
                resetToStep1();
            };
            errorBox.parentNode.appendChild(retryBtn);
        }
    }
});

document.getElementById('continueToPaymentBtn').addEventListener('click', function() {
    // Double-check that verification was successful
    if (!currentTransaction.verified || !currentTransaction.nin) {
        alert('Please verify your identity first before proceeding to payment.');
        resetToStep1();
        return;
    }
    
    document.getElementById('step2').classList.add('hidden');
    document.getElementById('step3').classList.remove('hidden');
    document.getElementById('step4').classList.add('hidden');
    showPaymentOptions();
});

    document.getElementById('cancelVerifyBtn').addEventListener('click', function() {
        resetToStep1();
    });

function resetToStep1() {
    // Clear input
    document.getElementById('nin').value = '';
    
    // Clear all result displays
    document.getElementById('verificationResult').innerHTML = '';
    document.getElementById('returningClientInfo').innerHTML = '';
    document.getElementById('paymentSection').innerHTML = '';
    document.getElementById('receiptSection').innerHTML = '';
    
    // Reset current transaction
    currentTransaction = {
        nin: '',
        name: '',
        amount: 25000,
        verified: false,
        paymentRef: '',
        transactionId: '',
        phone: '',
        isReturning: false,
        clientData: null,
        paymentMethod: 'mobile_money'
    };
    
    // Reset all steps - show only step 1
    document.getElementById('step1').classList.remove('hidden');
    document.getElementById('step2').classList.add('hidden');
    document.getElementById('step3').classList.add('hidden');
    document.getElementById('step4').classList.add('hidden');
    
    // Re-enable continue button if it was disabled
    const continueBtn = document.getElementById('continueToPaymentBtn');
    if (continueBtn) {
        continueBtn.disabled = false;
        continueBtn.style.opacity = '1';
        continueBtn.style.cursor = 'pointer';
    }
    
    // Remove retry button if exists
    const retryBtn = document.getElementById('retryBtn');
    if (retryBtn) {
        retryBtn.remove();
    }
}

    function showPaymentOptions() {
        const isReturning = currentTransaction.isReturning;
        const clientData = currentTransaction.clientData;
        
        let paymentHTML = `
            <div style="text-align: center;">
                <p style="font-size: 24px; font-weight: bold;">Amount Due: UGX ${currentTransaction.amount.toLocaleString()}</p>
                <p style="margin: 10px 0;">Service: Trading License / Local Service Tax</p>
                
                <div class="payment-methods">
                    <div class="payment-method" data-method="mobile_money">
                        <span class="payment-method-icon">📱</span>
                        <span>Mobile Money</span>
                        <small style="display: block;">MTN / Airtel</small>
                    </div>
                    <div class="payment-method" data-method="visa_card">
                        <span class="payment-method-icon">💳</span>
                        <span>Visa Card</span>
                        <small style="display: block;">International</small>
                    </div>
                </div>
                
                <div id="paymentDetails"></div>
                
                <div style="margin-top: 20px;">
                    <label class="checkbox-label">
                        <input type="checkbox" id="saveClientCheckbox" ${isReturning ? 'checked' : ''}>
                        <span>Save my information for faster payment next time</span>
                    </label>
                </div>
                
                <div class="button-group">
                    <button class="btn btn-secondary" id="backToVerifyBtn">← Back</button>
                    <button class="btn btn-pay" id="processPayBtn">💳 Pay Now</button>
                </div>
            </div>
        `;
        
        document.getElementById('paymentSection').innerHTML = paymentHTML;
        
        document.querySelectorAll('.payment-method').forEach(method => {
            method.addEventListener('click', function() {
                document.querySelectorAll('.payment-method').forEach(m => m.classList.remove('selected'));
                this.classList.add('selected');
                currentTransaction.paymentMethod = this.dataset.method;
                showPaymentForm(currentTransaction.paymentMethod, clientData);
            });
        });
        
        const defaultMethod = document.querySelector('.payment-method[data-method="mobile_money"]');
        if (defaultMethod) defaultMethod.classList.add('selected');
        showPaymentForm('mobile_money', clientData);
        
        document.getElementById('backToVerifyBtn').addEventListener('click', function() {
            document.getElementById('step3').classList.add('hidden');
            document.getElementById('step2').classList.remove('hidden');
        });
        
        document.getElementById('processPayBtn').addEventListener('click', processPaymentOffline);
    }

function showPaymentForm(method, clientData) {
    const container = document.getElementById('paymentDetails');
    
    if (method === 'mobile_money') {
        const savedPhone = (clientData && clientData.phone) ? clientData.phone : '';
        container.innerHTML = `
            <div style="margin-top: 15px;">
                <input type="tel" id="phoneNumber" class="phone-input" placeholder="Mobile Money Number (e.g., 0771234567)" 
                       value="${savedPhone}" style="text-align: left;">
                <p class="status-text">📱 You will receive a prompt on your phone to complete payment</p>
            </div>
        `;
    } else {
        container.innerHTML = `
            <div style="margin-top: 15px;">
                <div class="flex-row">
                    <div class="flex-1">
                        <input type="text" id="cardNumber" class="card-input" placeholder="Card Number" maxlength="19" style="text-align: left;">
                    </div>
                </div>
                <div class="flex-row" style="margin-top: 10px;">
                    <div class="flex-1">
                        <input type="text" id="cardExpiry" class="card-input" placeholder="MM/YY" maxlength="5" style="text-align: left;">
                    </div>
                    <div class="flex-1">
                        <input type="password" id="cardCvv" class="card-input" placeholder="CVV" maxlength="4" style="text-align: left;">
                    </div>
                </div>
                <p class="status-text">💳 Test Card: 4111111111111111 | Expiry: 12/28 | CVV: 123</p>
            </div>
        `;
        
        document.getElementById('cardNumber')?.addEventListener('input', function(e) {
            let value = e.target.value.replace(/\D/g, '');
            if (value.length > 16) value = value.slice(0, 16);
            value = value.replace(/(\d{4})/g, '$1 ').trim();
            e.target.value = value;
        });
        
        document.getElementById('cardExpiry')?.addEventListener('input', function(e) {
            let value = e.target.value.replace(/\D/g, '');
            if (value.length >= 2) {
                let month = parseInt(value.slice(0, 2));
                if (month > 12) month = 12;
                let formattedMonth = month.toString().padStart(2, '0');
                value = formattedMonth + '/' + value.slice(2, 4);
            }
            e.target.value = value;
        });
    }
    
    // Get saved client data
    const savedBusinessName = (clientData && clientData.business_name) ? clientData.business_name : '';
    const savedPhone = (clientData && clientData.phone) ? clientData.phone : '';
    const savedEmail = (clientData && clientData.email) ? clientData.email : '';
    const savedCategoryId = (clientData && clientData.business_category_id) ? clientData.business_category_id : 2;
    
    // Fetch business categories for dropdown
    fetch('api/get_categories.php')
        .then(response => response.json())
        .then(categories => {
            let categoryOptions = '';
            categories.forEach(cat => {
                const selected = (savedCategoryId == cat.id) ? 'selected' : '';
                categoryOptions += `<option value="${cat.id}" data-multiplier="${cat.tax_multiplier}" ${selected}>
                    ${cat.category_name} - ${cat.tax_multiplier * 100}% of base tax
                </option>`;
            });
            
            // Add registration section with business category dropdown
            const registerSection = document.getElementById('registerSection');
            if (registerSection) {
                registerSection.innerHTML = `
                    <div style="background: #f0f8ff; padding: 15px; border-radius: 10px; margin-top: 15px;">
                        <p><strong>📝 Register as a returning customer:</strong></p>
                        <p style="font-size: 12px; color: #666; margin-bottom: 10px;">Save your details for faster payment next time</p>
                        <div class="form-group" style="margin-bottom: 10px;">
                            <label>🏢 Business Name</label>
                            <input type="text" id="registerBusinessName" class="phone-input" placeholder="Your business trading name" 
                                   value="${savedBusinessName}" style="text-align: left;">
                        </div>
                        <div class="form-group" style="margin-bottom: 10px;">
                            <label>📊 Business Category <span style="color: red;">*</span></label>
                            <select id="registerBusinessCategory" class="phone-input" style="text-align: left;" onchange="updateTaxAmount()">
                                ${categoryOptions}
                            </select>
                            <p class="status-text" style="font-size: 11px; margin-top: 5px;">💡 Your tax amount is based on your business category</p>
                        </div>
                        <div class="form-group" style="margin-bottom: 10px;">
                            <label>📞 Phone Number <span style="color: red;">*</span></label>
                            <input type="tel" id="registerPhone" class="phone-input" placeholder="Phone Number for future visits" 
                                   value="${savedPhone}" style="text-align: left;">
                        </div>
                        <div class="form-group" style="margin-bottom: 10px;">
                            <label>📧 Email</label>
                            <input type="email" id="registerEmail" class="phone-input" placeholder="Email address" 
                                   value="${savedEmail}" style="text-align: left;">
                        </div>
                        <p class="status-text" style="font-size: 11px;">💡 Your information will be saved securely for future transactions</p>
                    </div>
                `;
            } else {
                // Create the section if it doesn't exist
                container.innerHTML += `
                    <div id="registerSection">
                        <div style="background: #f0f8ff; padding: 15px; border-radius: 10px; margin-top: 15px;">
                            <p><strong>📝 Register as a returning customer:</strong></p>
                            <p style="font-size: 12px; color: #666; margin-bottom: 10px;">Save your details for faster payment next time</p>
                            <div class="form-group" style="margin-bottom: 10px;">
                                <label>🏢 Business Name</label>
                                <input type="text" id="registerBusinessName" class="phone-input" placeholder="Your business trading name" 
                                       value="${savedBusinessName}" style="text-align: left;">
                            </div>
                            <div class="form-group" style="margin-bottom: 10px;">
                                <label>📊 Business Category <span style="color: red;">*</span></label>
                                <select id="registerBusinessCategory" class="phone-input" style="text-align: left;" onchange="updateTaxAmount()">
                                    ${categoryOptions}
                                </select>
                            </div>
                            <div class="form-group" style="margin-bottom: 10px;">
                                <label>📞 Phone Number <span style="color: red;">*</span></label>
                                <input type="tel" id="registerPhone" class="phone-input" placeholder="Phone Number for future visits" 
                                       value="${savedPhone}" style="text-align: left;">
                            </div>
                            <div class="form-group" style="margin-bottom: 10px;">
                                <label>📧 Email</label>
                                <input type="email" id="registerEmail" class="phone-input" placeholder="Email address" 
                                       value="${savedEmail}" style="text-align: left;">
                            </div>
                        </div>
                    </div>
                `;
            }
        });
}

function updateTaxAmount() {
    const categorySelect = document.getElementById('registerBusinessCategory');
    if (!categorySelect) return;
    
    const selectedOption = categorySelect.options[categorySelect.selectedIndex];
    const multiplier = parseFloat(selectedOption.dataset.multiplier);
    const baseTax = <?php echo $currentTaxYear['tax_amount'] ?? 25000; ?>;
    const calculatedTax = baseTax * multiplier;
    
    // Update the amount display if it exists
    const amountDisplay = document.querySelector('#paymentDetails p[style*="font-size: 24px"]');
    if (amountDisplay) {
        amountDisplay.innerHTML = `Amount Due: UGX ${formatNumber(calculatedTax)}`;
    }
    
    // Update current transaction amount
    currentTransaction.amount = calculatedTax;
    
    // Show a temporary notification
    const statusDiv = document.getElementById('scanStatus');
    if (statusDiv) {
        const originalText = statusDiv.innerHTML;
        statusDiv.innerHTML = `📊 Tax updated to UGX ${formatNumber(calculatedTax)} based on your business category`;
        setTimeout(() => {
            if (statusDiv.innerHTML.includes('Tax updated')) {
                statusDiv.innerHTML = originalText;
            }
        }, 3000);
    }
}

async function processPaymentOffline() {
    const saveClient = document.getElementById('saveClientCheckbox')?.checked || false;
    const paymentMethod = currentTransaction.paymentMethod;
    
    let paymentData = {
        nin: currentTransaction.nin,
        name: currentTransaction.name,
        amount: currentTransaction.amount,
        payment_method: paymentMethod,
        kiosk_id: KIOSK_ID,
        operator_id: USER_ID,
        operator_name: USERNAME,
        transaction_id: currentTransaction.transactionId,
        save_client: saveClient,
        created_at: new Date().toISOString()
    };
    
    if (paymentMethod === 'mobile_money') {
        const phone = document.getElementById('phoneNumber')?.value.trim();
        if (!phone) {
            alert('Please enter mobile money number');
            return;
        }
        if (!phone.match(/^[0-9]{10}$/)) {
            alert('Please enter a valid 10-digit phone number (e.g., 0771234567)');
            return;
        }
        paymentData.phone = phone;
        
        if (!currentTransaction.isReturning) {
            paymentData.client_phone = document.getElementById('registerPhone')?.value.trim() || phone;
            paymentData.client_email = document.getElementById('registerEmail')?.value.trim() || null;
            paymentData.business_name = document.getElementById('registerBusinessName')?.value.trim() || null;
            paymentData.business_category_id = document.getElementById('registerBusinessCategory')?.value || 2;
        }
    } else {
        const cardNumber = document.getElementById('cardNumber')?.value.trim();
        const cardExpiry = document.getElementById('cardExpiry')?.value.trim();
        const cardCvv = document.getElementById('cardCvv')?.value.trim();
        
        if (!cardNumber || !cardExpiry || !cardCvv) {
            alert('Please enter all card details');
            return;
        }
        
        paymentData.card_number = cardNumber;
        paymentData.card_expiry = cardExpiry;
        paymentData.card_cvv = cardCvv;
        
        if (!currentTransaction.isReturning) {
            paymentData.client_phone = document.getElementById('registerPhone')?.value.trim() || null;
            paymentData.client_email = document.getElementById('registerEmail')?.value.trim() || null;
            paymentData.business_name = document.getElementById('registerBusinessName')?.value.trim() || null;
            paymentData.business_category_id = document.getElementById('registerBusinessCategory')?.value || 2;
        }
    }
    
    const payBtn = document.getElementById('processPayBtn');
    const originalText = payBtn.innerHTML;
    payBtn.innerHTML = '<span class="loader"></span> Processing...';
    payBtn.disabled = true;
    
    const offlineTransactionId = 'OFFLINE-' + Date.now() + '-' + Math.random().toString(36).substr(2, 6);
    
    // Only go offline if actually offline (not just server error)
    if (!navigator.onLine && offlineDBReady) {
        await OfflineDB.savePendingTransaction({
            ...paymentData,
            offline_transaction_id: offlineTransactionId,
            status: 'pending_sync'
        });
        
        payBtn.innerHTML = originalText;
        payBtn.disabled = false;
        
        alert('✅ Payment recorded offline! Will sync when internet returns.\nReference: ' + offlineTransactionId);
        displayOfflineReceipt(offlineTransactionId, paymentData);
        return;
    }
    
    try {
        const response = await fetch('api/payment.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(paymentData)
        });
        
        const data = await response.json();
        payBtn.innerHTML = originalText;
        payBtn.disabled = false;
        
        if (data.success) {
            // Payment successful
            currentTransaction.paymentRef = data.reference;
            currentTransaction.phone = paymentData.phone || '';
            
            document.getElementById('step3').classList.add('hidden');
            document.getElementById('step4').classList.remove('hidden');
            displayReceipt(data);
            
            // Show success message based on payment completion
            if (data.payment_complete) {
                alert('✅ ' + data.message);
            } else {
                alert('✅ ' + data.message);
            }
        } else {
            // Payment failed - show clear message based on error code
            let errorMessage = data.message;
            
            switch(data.code) {
                case 'ALREADY_PAID':
                    errorMessage = data.message + '\n\nYou have no outstanding balance for this tax year.';
                    break;
                case 'AMOUNT_EXCEEDS':
                    errorMessage = data.message + '\n\nPlease enter an amount up to UGX ' + formatNumber(data.max_payment);
                    break;
                default:
                    errorMessage = '❌ Payment failed: ' + data.message;
            }
            
            alert(errorMessage);
            
            // If amount exceeds balance, update the amount field to max
            if (data.code === 'AMOUNT_EXCEEDS' && data.max_payment) {
                currentTransaction.amount = data.max_payment;
                // Refresh the payment options to show updated amount
                showPaymentOptions();
            }
        }
    } catch (error) {
        console.error('Payment error:', error);
        payBtn.innerHTML = originalText;
        payBtn.disabled = false;
        
        // Only queue offline if it's a network error, not a business logic error
        if (offlineDBReady && error.message.includes('fetch')) {
            await OfflineDB.savePendingTransaction(paymentData);
            alert('⚠️ Network error. Payment saved offline and will sync when connection returns.');
            displayOfflineReceipt(offlineTransactionId, paymentData);
        } else {
            alert('❌ Payment error: ' + error.message);
        }
    }
}

function displayReceipt(paymentData) {
    const isFullyPaid = paymentData.payment_complete || paymentData.balance_remaining === 0;
    const fullyPaidBadge = isFullyPaid ? '<div style="background: #0f9d58; color: white; padding: 5px; border-radius: 5px; margin-bottom: 10px;">✅ FULLY PAID - No further payments needed for this tax year</div>' : '';
    
    const receiptHTML = `
        <div class="result-box success-box">
            <div style="text-align: center;">
                <div style="font-size: 48px;">🧾</div>
                <h3>PAYMENT CONFIRMED</h3>
                ${fullyPaidBadge}
                <hr>
                <p><strong>Transaction ID:</strong> ${paymentData.reference}</p>
                <p><strong>Operator:</strong> <?php echo htmlspecialchars($username); ?></p>
                <p><strong>Kiosk:</strong> <?php echo htmlspecialchars($kiosk_id); ?></p>
                <p><strong>Name:</strong> ${currentTransaction.name}</p>
                <p><strong>NIN:</strong> ${maskNIN(currentTransaction.nin)}</p>
                <p><strong>Amount Paid:</strong> UGX ${currentTransaction.amount.toLocaleString()}</p>
                <p><strong>Remaining Balance:</strong> UGX ${(paymentData.balance_remaining || 0).toLocaleString()}</p>
                <p><strong>Payment Method:</strong> ${currentTransaction.paymentMethod === 'mobile_money' ? 'Mobile Money' : 'Visa Card'}</p>
                <p><strong>Date:</strong> ${new Date().toLocaleString()}</p>
                <hr>
                <div class="button-group">
                    <button class="btn btn-primary" id="printReceiptBtn">🖨️ Print</button>
                    <button class="btn btn-secondary" id="newTransactionBtn">🔄 New Transaction</button>
                </div>
            </div>
        </div>
    `;
    
    document.getElementById('receiptSection').innerHTML = receiptHTML;
    document.getElementById('printReceiptBtn').addEventListener('click', () => printReceipt(paymentData));
    document.getElementById('newTransactionBtn').addEventListener('click', function() {
        resetToStep1();
    });
}

    function displayOfflineReceipt(offlineId, paymentData) {
        const receiptHTML = `
            <div class="result-box info-box">
                <div style="text-align: center;">
                    <div style="font-size: 48px;">⏳</div>
                    <h3>PAYMENT RECORDED (OFFLINE)</h3>
                    <hr>
                    <p><strong>Offline Ref:</strong> ${offlineId}</p>
                    <p><strong>Name:</strong> ${currentTransaction.name}</p>
                    <p><strong>Amount:</strong> UGX ${currentTransaction.amount.toLocaleString()}</p>
                    <p><strong>Date:</strong> ${new Date().toLocaleString()}</p>
                    <hr>
                    <p style="color: #ff6d00;">⚠️ Will sync when internet returns</p>
                    <div class="button-group">
                        <button class="btn btn-primary" id="printReceiptBtn">🖨️ Print</button>
                        <button class="btn btn-secondary" id="newTransactionBtn">🔄 New Transaction</button>
                    </div>
                </div>
            </div>
        `;
        
        document.getElementById('receiptSection').innerHTML = receiptHTML;
        document.getElementById('printReceiptBtn').addEventListener('click', () => printOfflineReceipt(offlineId, paymentData));
        document.getElementById('newTransactionBtn').addEventListener('click', function() {
            resetToStep1();
        });
    }

    function displayQueuedReceipt(paymentData) {
        const receiptHTML = `
            <div class="result-box info-box">
                <div style="text-align: center;">
                    <div style="font-size: 48px;">⏳</div>
                    <h3>PAYMENT QUEUED</h3>
                    <hr>
                    <p><strong>Name:</strong> ${currentTransaction.name}</p>
                    <p><strong>Amount:</strong> UGX ${currentTransaction.amount.toLocaleString()}</p>
                    <hr>
                    <p style="color: #ff6d00;">⚠️ Payment will be processed when connection is stable</p>
                    <button class="btn btn-secondary" id="newTransactionBtn">🔄 New Transaction</button>
                </div>
            </div>
        `;
        
        document.getElementById('receiptSection').innerHTML = receiptHTML;
        document.getElementById('newTransactionBtn').addEventListener('click', function() {
            resetToStep1();
        });
    }

    function printReceipt(paymentData) {
        const printWindow = window.open('', '_blank', 'width=600,height=800');
        printWindow.document.write(`
            <!DOCTYPE html>
            <html>
            <head><title>GovPay Receipt</title>
            <style>
                body { font-family: monospace; padding: 20px; }
                .receipt { max-width: 350px; margin: 0 auto; border: 1px solid #ccc; padding: 20px; }
                .header { text-align: center; border-bottom: 2px solid #000; padding-bottom: 10px; }
                .row { display: flex; justify-content: space-between; margin-bottom: 8px; }
                .label { font-weight: bold; }
                .total-row { border-top: 1px dashed #000; border-bottom: 1px dashed #000; padding: 10px 0; margin: 10px 0; }
            </style>
            </head>
            <body>
                <div class="receipt">
                    <div class="header">
                        <h2>REPUBLIC OF UGANDA</h2>
                        <p>Government Payment Receipt</p>
                    </div>
                    <div class="row"><span class="label">Receipt No:</span><span>${paymentData.reference}</span></div>
                    <div class="row"><span class="label">Date:</span><span>${new Date().toLocaleString()}</span></div>
                    <div class="row"><span class="label">NIN:</span><span>${maskNIN(currentTransaction.nin)}</span></div>
                    <div class="row"><span class="label">Name:</span><span>${currentTransaction.name}</span></div>
                    <div class="row total-row"><span class="label">Amount:</span><span>UGX ${currentTransaction.amount.toLocaleString()}</span></div>
                    <div class="footer"><p>Thank you for your payment</p></div>
                </div>
                <script>window.print(); setTimeout(() => window.close(), 500);<\/script>
            </body>
            </html>
        `);
        printWindow.document.close();
    }

    function printOfflineReceipt(offlineId, paymentData) {
        const printWindow = window.open('', '_blank', 'width=600,height=800');
        printWindow.document.write(`
            <!DOCTYPE html>
            <html>
            <head><title>GovPay Receipt (Offline)</title>
            <style>
                body { font-family: monospace; padding: 20px; }
                .receipt { max-width: 350px; margin: 0 auto; border: 1px solid #ccc; padding: 20px; }
                .header { text-align: center; border-bottom: 2px solid #000; }
                .row { display: flex; justify-content: space-between; margin-bottom: 8px; }
                .label { font-weight: bold; }
                .offline-note { background: #fff3e0; padding: 10px; margin: 10px 0; text-align: center; }
            </style>
            </head>
            <body>
                <div class="receipt">
                    <div class="header"><h2>REPUBLIC OF UGANDA</h2><p>Offline Payment Receipt</p></div>
                    <div class="row"><span class="label">Offline Ref:</span><span>${offlineId}</span></div>
                    <div class="row"><span class="label">Date:</span><span>${new Date().toLocaleString()}</span></div>
                    <div class="row"><span class="label">NIN:</span><span>${maskNIN(currentTransaction.nin)}</span></div>
                    <div class="row"><span class="label">Name:</span><span>${currentTransaction.name}</span></div>
                    <div class="row total-row"><span class="label">Amount:</span><span>UGX ${currentTransaction.amount.toLocaleString()}</span></div>
                    <div class="offline-note">⚠️ Offline receipt - Will sync when internet returns</div>
                </div>
                <script>window.print(); setTimeout(() => window.close(), 500);<\/script>
            </body>
            </html>
        `);
        printWindow.document.close();
    }

    function maskNIN(nin) {
        if (!nin) return '****';
        if (nin.length <= 6) return nin;
        return nin.substring(0, 4) + '****' + nin.substring(nin.length - 2);
    }

    function updateOnlineStatus() {
        const statusDiv = document.getElementById('onlineStatus');
        const offlineBanner = document.getElementById('offlineBanner');
        if (statusDiv) {
            if (navigator.onLine) {
                statusDiv.innerHTML = '🟢 Online';
                statusDiv.style.background = '#0f9d58';
                offlineBanner.classList.remove('show');
                if (offlineDBReady && window.OfflineDB) {
                    OfflineDB.syncWithServer();
                }
            } else {
                statusDiv.innerHTML = '🔴 Offline Mode';
                statusDiv.style.background = '#f44336';
                offlineBanner.classList.add('show');
            }
        }
    }
    
    window.addEventListener('online', updateOnlineStatus);
    window.addEventListener('offline', updateOnlineStatus);
    updateOnlineStatus();
</script>

</body>
</html>