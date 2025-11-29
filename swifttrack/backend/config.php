<?php
// Start session with secure settings
ini_set('session.cookie_httponly', 1);
ini_set('session.use_only_cookies', 1);
ini_set('session.cookie_secure', 0); // Set to 1 if using HTTPS
ini_set('session.cookie_samesite', 'Strict');

session_start();

// Security headers
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *'); // In production, specify exact origin
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('X-XSS-Protection: 1; mode=block');

// Error handling
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/logs/error.log');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

// Database configuration
define('DB_HOST', 'localhost');
define('DB_NAME', 'swifttrack');
define('DB_USER', 'root');
define('DB_PASS', '');

// Application settings
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOCKOUT_DURATION', 900); // 15 minutes
define('SESSION_TIMEOUT', 1800); // 30 minutes
define('PASSWORD_MIN_LENGTH', 8);

// Notification settings
define('SMS_ENABLED', false);
define('EMAIL_ENABLED', false);
define('PUSH_ENABLED', true);

// Database connection
try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4"
        ]
    );
} catch(PDOException $e) {
    error_log("Database connection failed: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Database connection failed']);
    exit;
}

// Utility Functions
function sendNotification($userId, $title, $message, $type = 'push') {
    global $pdo;
    
    if (!PUSH_ENABLED) {
        return false;
    }
    
    try {
        $stmt = $pdo->prepare("INSERT INTO notifications (user_id, title, message, type, is_read) VALUES (?, ?, ?, ?, 0)");
        return $stmt->execute([$userId, $title, $message, $type]);
    } catch (Exception $e) {
        error_log("Failed to send notification: " . $e->getMessage());
        return false;
    }
}

function sendSMS($phone, $message) {
    if (!SMS_ENABLED) {
        return false;
    }
    
    // TODO: Integrate with SMS provider (e.g., Twilio, Africa's Talking)
    // Example:
    // $apiKey = 'your_api_key';
    // $url = 'https://sms-provider.com/api/send';
    // $data = ['phone' => $phone, 'message' => $message];
    
    error_log("SMS would be sent to $phone: $message");
    return true;
}

function sendEmail($email, $subject, $message) {
    if (!EMAIL_ENABLED) {
        return false;
    }
    
    // TODO: Integrate with email provider (e.g., PHPMailer, SendGrid)
    // Example:
    // $mail = new PHPMailer();
    // $mail->setFrom('noreply@swifttrack.com');
    // $mail->addAddress($email);
    // $mail->Subject = $subject;
    // $mail->Body = $message;
    // return $mail->send();
    
    error_log("Email would be sent to $email with subject: $subject");
    return true;
}

function jsonResponse($data, $statusCode = 200) {
    http_response_code($statusCode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function sanitizeInput($input) {
    if (is_array($input)) {
        return array_map('sanitizeInput', $input);
    }
    return htmlspecialchars(strip_tags(trim($input)), ENT_QUOTES, 'UTF-8');
}

function validateEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function validatePhone($phone) {
    // Basic phone validation - adjust regex for your region
    return preg_match('/^[\d\s\+\-\(\)]{10,20}$/', $phone);
}

function logError($message, $context = []) {
    $logMessage = date('Y-m-d H:i:s') . " - " . $message;
    if (!empty($context)) {
        $logMessage .= " - Context: " . json_encode($context);
    }
    error_log($logMessage);
}

function generateTrackingNumber() {
    return 'ST' . date('YmdHis') . rand(1000, 9999);
}

function calculateDistance($lat1, $lon1, $lat2, $lon2) {
    // Haversine formula to calculate distance between two coordinates
    $earthRadius = 6371; // kilometers
    
    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);
    
    $a = sin($dLat/2) * sin($dLat/2) +
         cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
         sin($dLon/2) * sin($dLon/2);
    
    $c = 2 * atan2(sqrt($a), sqrt(1-$a));
    $distance = $earthRadius * $c;
    
    return round($distance, 2);
}

function getStatusColor($status) {
    $colors = [
        'pending' => '#FFA500',
        'picked_up' => '#4169E1',
        'in_transit' => '#1E90FF',
        'out_for_delivery' => '#32CD32',
        'delivered' => '#228B22',
        'cancelled' => '#DC143C'
    ];
    
    return $colors[$status] ?? '#808080';
}

function getStatusLabel($status) {
    $labels = [
        'pending' => 'Pending',
        'picked_up' => 'Picked Up',
        'in_transit' => 'In Transit',
        'out_for_delivery' => 'Out for Delivery',
        'delivered' => 'Delivered',
        'cancelled' => 'Cancelled'
    ];
    
    return $labels[$status] ?? 'Unknown';
}

// Rate limiting function
function checkRateLimit($identifier, $maxRequests = 60, $timeWindow = 60) {
    global $pdo;
    
    try {
        // Clean old entries
        $stmt = $pdo->prepare("DELETE FROM rate_limits WHERE created_at < DATE_SUB(NOW(), INTERVAL ? SECOND)");
        $stmt->execute([$timeWindow]);
        
        // Check current count
        $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM rate_limits WHERE identifier = ? AND created_at > DATE_SUB(NOW(), INTERVAL ? SECOND)");
        $stmt->execute([$identifier, $timeWindow]);
        $result = $stmt->fetch();
        
        if ($result['count'] >= $maxRequests) {
            http_response_code(429);
            echo json_encode(['error' => 'Too many requests. Please try again later.']);
            exit;
        }
        
        // Log request
        $stmt = $pdo->prepare("INSERT INTO rate_limits (identifier) VALUES (?)");
        $stmt->execute([$identifier]);
        
        return true;
    } catch (Exception $e) {
        // If rate limiting fails, allow the request but log the error
        error_log("Rate limiting error: " . $e->getMessage());
        return true;
    }
}

// CSRF token functions
function generateCSRFToken() {
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function validateCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

// Input validation helpers
function validateParcelData($data) {
    $errors = [];
    
    $required = ['sender_name', 'sender_address', 'receiver_name', 'receiver_address', 'receiver_phone', 'weight', 'dimensions'];
    
    foreach ($required as $field) {
        if (empty($data[$field])) {
            $errors[] = "Missing required field: $field";
        }
    }
    
    if (!empty($data['receiver_phone']) && !validatePhone($data['receiver_phone'])) {
        $errors[] = "Invalid phone number format";
    }
    
    if (!empty($data['weight']) && (!is_numeric($data['weight']) || $data['weight'] <= 0)) {
        $errors[] = "Invalid weight value";
    }
    
    return empty($errors) ? true : $errors;
}

// Database backup function (for admin use)
function backupDatabase() {
    $backupFile = __DIR__ . '/backups/db_backup_' . date('Y-m-d_H-i-s') . '.sql';
    $command = sprintf(
        'mysqldump --user=%s --password=%s --host=%s %s > %s',
        DB_USER,
        DB_PASS,
        DB_HOST,
        DB_NAME,
        $backupFile
    );
    
    exec($command, $output, $returnVar);
    
    return $returnVar === 0 ? $backupFile : false;
}
?>