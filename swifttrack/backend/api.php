<?php
require_once 'config.php';
require_once 'auth.php';

$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents('php://input'), true) ?? [];
$action = $_GET['action'] ?? '';

// Route handling
switch("$method:$action") {
    case 'POST:login':
        handleLogin($input);
        break;
    case 'POST:logout':
        handleLogout();
        break;
    case 'GET:user':
        handleGetUser();
        break;
    case 'GET:parcels':
        handleGetParcels();
        break;
    case 'POST:parcels':
        handleCreateParcel($input);
        break;
    case 'PUT:parcels':
        handleUpdateParcelStatus($input);
        break;
    case 'GET:parcel-history':
        handleGetParcelHistory();
        break;
    case 'GET:notifications':
        handleGetNotifications();
        break;
    case 'PUT:notifications':
        handleMarkNotificationRead($input);
        break;
    case 'POST:location':
        handleUpdateLocation($input);
        break;
    case 'GET:courier-location':
        handleGetCourierLocation($_GET);
        break;
    case 'GET:analytics':
        handleGetAnalytics();
        break;
    case 'GET:users':
        handleGetUsers();
        break;
    case 'POST:users':
        handleCreateUser($input);
        break;
    case 'PUT:users':
        handleUpdateUser($input);
        break;
    case 'DELETE:users':
        handleDeleteUser($input);
        break;
    case 'GET:security-logs':
        handleGetSecurityLogs();
        break;
    case 'GET:track':
        handleTrackParcel($_GET);
        break;
    default:
        jsonResponse(['error' => 'Endpoint not found'], 404);
}

// Authentication handlers
function handleLogin($data) {
    global $auth;
    
    if (!isset($data['username']) || !isset($data['password'])) {
        jsonResponse(['error' => 'Username and password required'], 400);
    }
    
    $user = $auth->login($data['username'], $data['password']);
    
    if ($user) {
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['full_name'] = $user['full_name'];
        
        $dashboardPath = getDashboardPath($user['role']);
        
        jsonResponse([
            'success' => true, 
            'user' => $user,
            'redirect' => $dashboardPath
        ]);
    } else {
        jsonResponse(['error' => 'Invalid credentials'], 401);
    }
}

function handleLogout() {
    global $auth;
    $auth->logout();
    jsonResponse(['success' => true]);
}

function handleGetUser() {
    global $auth;
    $user = $auth->requireAuth();
    jsonResponse(['user' => $user]);
}

function getDashboardPath($role) {
    $paths = [
        'admin' => 'admin/dashboard.html',
        'it' => 'it/dashboard.html',
        'courier' => 'courier/dashboard.html',
        'customer' => 'customer/dashboard.html',
        'management' => 'management/dashboard.html'
    ];
    return $paths[$role] ?? 'customer/dashboard.html';
}

// Parcel handlers
function handleGetParcels() {
    global $auth, $pdo;
    $user = $auth->requireAuth();
    
    $query = "SELECT p.*, u.full_name as courier_name, c.username as creator_username 
              FROM parcels p 
              LEFT JOIN users u ON p.assigned_courier = u.id 
              LEFT JOIN users c ON p.created_by = c.id";
    $params = [];
    
    if ($user['role'] === 'customer') {
        $query .= " WHERE p.created_by = ?";
        $params[] = $user['id'];
    } elseif ($user['role'] === 'courier') {
        $query .= " WHERE p.assigned_courier = ?";
        $params[] = $user['id'];
    }
    
    $query .= " ORDER BY p.created_at DESC";
    
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $parcels = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    jsonResponse(['parcels' => $parcels]);
}

function handleCreateParcel($data) {
    global $auth, $pdo;
    $user = $auth->requireAuth(['customer', 'admin', 'management']);
    
    $required = ['sender_name', 'sender_address', 'receiver_name', 'receiver_address', 'receiver_phone', 'weight', 'dimensions'];
    foreach ($required as $field) {
        if (empty($data[$field])) {
            jsonResponse(['error' => "Missing required field: $field"], 400);
        }
    }
    
    // Validate phone number format
    if (!preg_match('/^[\d\s\+\-\(\)]+$/', $data['receiver_phone'])) {
        jsonResponse(['error' => 'Invalid phone number format'], 400);
    }
    
    try {
        $pdo->beginTransaction();
        
        $trackingNumber = 'ST' . date('YmdHis') . rand(1000, 9999);
        
        $stmt = $pdo->prepare("INSERT INTO parcels (tracking_number, sender_name, sender_address, receiver_name, receiver_address, receiver_phone, weight, dimensions, created_by, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')");
        $stmt->execute([
            $trackingNumber,
            $data['sender_name'],
            $data['sender_address'],
            $data['receiver_name'],
            $data['receiver_address'],
            $data['receiver_phone'],
            $data['weight'],
            $data['dimensions'],
            $user['id']
        ]);
        
        $parcelId = $pdo->lastInsertId();
        
        // Log parcel creation
        $logStmt = $pdo->prepare("INSERT INTO parcel_logs (parcel_id, status, description, created_by) VALUES (?, 'pending', 'Parcel created', ?)");
        $logStmt->execute([$parcelId, $user['id']]);
        
        // Send notification
        sendNotification($user['id'], 'Parcel Created', "Your parcel with tracking number $trackingNumber has been created successfully.");
        
        $pdo->commit();
        
        jsonResponse([
            'success' => true, 
            'tracking_number' => $trackingNumber,
            'parcel_id' => $parcelId
        ]);
    } catch (Exception $e) {
        $pdo->rollBack();
        jsonResponse(['error' => 'Failed to create parcel'], 500);
    }
}

function handleUpdateParcelStatus($data) {
    global $auth, $pdo;
    $user = $auth->requireAuth(['courier', 'admin', 'management', 'it']);
    
    if (empty($data['parcel_id']) || empty($data['status'])) {
        jsonResponse(['error' => 'Parcel ID and status are required'], 400);
    }
    
    $validStatuses = ['pending', 'picked_up', 'in_transit', 'out_for_delivery', 'delivered', 'cancelled'];
    if (!in_array($data['status'], $validStatuses)) {
        jsonResponse(['error' => 'Invalid status'], 400);
    }
    
    try {
        $pdo->beginTransaction();
        
        // Get parcel details
        $stmt = $pdo->prepare("SELECT * FROM parcels WHERE id = ?");
        $stmt->execute([$data['parcel_id']]);
        $parcel = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$parcel) {
            jsonResponse(['error' => 'Parcel not found'], 404);
        }
        
        // Update parcel status
        $stmt = $pdo->prepare("UPDATE parcels SET status = ?, current_location = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
        $stmt->execute([$data['status'], $data['location'] ?? '', $data['parcel_id']]);
        
        // Log status change
        $logStmt = $pdo->prepare("INSERT INTO parcel_logs (parcel_id, status, location, description, created_by) VALUES (?, ?, ?, ?, ?)");
        $logStmt->execute([
            $data['parcel_id'],
            $data['status'],
            $data['location'] ?? '',
            $data['description'] ?? "Status updated to {$data['status']}",
            $user['id']
        ]);
        
        // Send notification to parcel owner
        sendNotification(
            $parcel['created_by'], 
            'Parcel Status Update', 
            "Your parcel {$parcel['tracking_number']} status has been updated to: {$data['status']}"
        );
        
        $pdo->commit();
        
        jsonResponse(['success' => true]);
    } catch (Exception $e) {
        $pdo->rollBack();
        jsonResponse(['error' => 'Failed to update parcel status'], 500);
    }
}

function handleGetParcelHistory() {
    global $auth, $pdo;
    $auth->requireAuth();
    
    $parcelId = $_GET['parcel_id'] ?? null;
    if (!$parcelId) {
        jsonResponse(['error' => 'Parcel ID required'], 400);
    }
    
    $stmt = $pdo->prepare("SELECT pl.*, u.full_name as updated_by_name FROM parcel_logs pl LEFT JOIN users u ON pl.created_by = u.id WHERE pl.parcel_id = ? ORDER BY pl.created_at ASC");
    $stmt->execute([$parcelId]);
    $history = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    jsonResponse(['history' => $history]);
}

function handleTrackParcel($params) {
    global $pdo;
    
    $trackingNumber = $params['tracking_number'] ?? null;
    if (!$trackingNumber) {
        jsonResponse(['error' => 'Tracking number required'], 400);
    }
    
    $stmt = $pdo->prepare("SELECT p.*, u.full_name as courier_name FROM parcels p LEFT JOIN users u ON p.assigned_courier = u.id WHERE p.tracking_number = ?");
    $stmt->execute([$trackingNumber]);
    $parcel = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$parcel) {
        jsonResponse(['error' => 'Parcel not found'], 404);
    }
    
    // Get parcel history
    $stmt = $pdo->prepare("SELECT * FROM parcel_logs WHERE parcel_id = ? ORDER BY created_at ASC");
    $stmt->execute([$parcel['id']]);
    $history = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    jsonResponse([
        'parcel' => $parcel,
        'history' => $history
    ]);
}

// Notification handlers
function handleGetNotifications() {
    global $auth, $pdo;
    $user = $auth->requireAuth();
    
    $stmt = $pdo->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 50");
    $stmt->execute([$user['id']]);
    $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    jsonResponse(['notifications' => $notifications]);
}

function handleMarkNotificationRead($data) {
    global $auth, $pdo;
    $user = $auth->requireAuth();
    
    if (empty($data['notification_id'])) {
        jsonResponse(['error' => 'Notification ID required'], 400);
    }
    
    $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?");
    $stmt->execute([$data['notification_id'], $user['id']]);
    
    jsonResponse(['success' => true]);
}

// Location handlers
function handleUpdateLocation($data) {
    global $auth, $pdo;
    $user = $auth->requireAuth(['courier']);
    
    if (empty($data['parcel_id']) || empty($data['latitude']) || empty($data['longitude'])) {
        jsonResponse(['error' => 'Parcel ID, latitude, and longitude required'], 400);
    }
    
    $stmt = $pdo->prepare("INSERT INTO courier_locations (courier_id, parcel_id, latitude, longitude) VALUES (?, ?, ?, ?)");
    $stmt->execute([$user['id'], $data['parcel_id'], $data['latitude'], $data['longitude']]);
    
    jsonResponse(['success' => true]);
}

function handleGetCourierLocation($params) {
    global $auth, $pdo;
    $auth->requireAuth();
    
    $parcelId = $params['parcel_id'] ?? null;
    if (!$parcelId) {
        jsonResponse(['error' => 'Parcel ID required'], 400);
    }
    
    $stmt = $pdo->prepare("SELECT cl.*, u.full_name as courier_name FROM courier_locations cl LEFT JOIN users u ON cl.courier_id = u.id WHERE cl.parcel_id = ? ORDER BY cl.timestamp DESC LIMIT 1");
    $stmt->execute([$parcelId]);
    $location = $stmt->fetch(PDO::FETCH_ASSOC);
    
    jsonResponse(['location' => $location]);
}

// Analytics handlers
function handleGetAnalytics() {
    global $auth, $pdo;
    $user = $auth->requireAuth(['management', 'admin', 'it']);
    
    $stats = [];
    
    // Total parcels
    $stmt = $pdo->query("SELECT COUNT(*) as total_parcels FROM parcels");
    $stats['total_parcels'] = $stmt->fetch()['total_parcels'];
    
    // Status distribution
    $stmt = $pdo->query("SELECT status, COUNT(*) as count FROM parcels GROUP BY status");
    $stats['status_distribution'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Total users by role
    $stmt = $pdo->query("SELECT role, COUNT(*) as count FROM users WHERE is_active = 1 GROUP BY role");
    $stats['users_by_role'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Total active users
    $stmt = $pdo->query("SELECT COUNT(*) as total_users FROM users WHERE is_active = 1");
    $stats['total_users'] = $stmt->fetch()['total_users'];
    
    // Delivery success rate
    $stmt = $pdo->query("SELECT COUNT(*) as delivered FROM parcels WHERE status = 'delivered'");
    $delivered = $stmt->fetch()['delivered'];
    $stats['delivery_success_rate'] = $stats['total_parcels'] > 0 ? round(($delivered / $stats['total_parcels']) * 100, 2) : 0;
    
    // Recent activity (last 7 days)
    $stmt = $pdo->query("SELECT DATE(created_at) as date, COUNT(*) as count FROM parcels WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) GROUP BY DATE(created_at) ORDER BY date ASC");
    $stats['recent_activity'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Active couriers
    $stmt = $pdo->query("SELECT COUNT(*) as active_couriers FROM users WHERE role = 'courier' AND is_active = 1");
    $stats['active_couriers'] = $stmt->fetch()['active_couriers'];
    
    jsonResponse($stats);
}

// User management handlers
function handleGetUsers() {
    global $auth, $pdo;
    $user = $auth->requireAuth(['admin', 'it']);
    
    $stmt = $pdo->query("SELECT id, username, email, role, full_name, phone, created_at, is_active FROM users ORDER BY created_at DESC");
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    jsonResponse(['users' => $users]);
}

function handleCreateUser($data) {
    global $pdo;
    
    $required = ['username', 'email', 'password', 'full_name'];
    foreach ($required as $field) {
        if (empty($data[$field])) {
            jsonResponse(['error' => "Missing required field: $field"], 400);
        }
    }
    
    // Validate email format
    if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
        jsonResponse(['error' => 'Invalid email format'], 400);
    }
    
    // Validate password strength
    if (strlen($data['password']) < 8) {
        jsonResponse(['error' => 'Password must be at least 8 characters long'], 400);
    }
    
    try {
        $pdo->beginTransaction();
        
        // Check username uniqueness
        $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ?");
        $stmt->execute([$data['username']]);
        if ($stmt->fetch()) {
            jsonResponse(['error' => 'Username already exists'], 400);
        }
        
        // Check email uniqueness
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$data['email']]);
        if ($stmt->fetch()) {
            jsonResponse(['error' => 'Email already exists'], 400);
        }
        
        $hashedPassword = password_hash($data['password'], PASSWORD_DEFAULT);
        $role = $data['role'] ?? 'customer';
        
        $stmt = $pdo->prepare("INSERT INTO users (username, email, password, role, full_name, phone, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)");
        $stmt->execute([
            $data['username'],
            $data['email'],
            $hashedPassword,
            $role,
            $data['full_name'],
            $data['phone'] ?? ''
        ]);
        
        $userId = $pdo->lastInsertId();
        
        // Log registration
        $logStmt = $pdo->prepare("INSERT INTO security_logs (user_id, action, ip_address, user_agent) VALUES (?, ?, ?, ?)");
        $logStmt->execute([
            $userId,
            'registration_success',
            $_SERVER['REMOTE_ADDR'],
            $_SERVER['HTTP_USER_AGENT'] ?? ''
        ]);
        
        $pdo->commit();
        
        jsonResponse(['success' => true, 'message' => 'Account created successfully', 'user_id' => $userId]);
    } catch (Exception $e) {
        $pdo->rollBack();
        jsonResponse(['error' => 'Failed to create user'], 500);
    }
}

function handleUpdateUser($data) {
    global $auth, $pdo;
    $user = $auth->requireAuth(['admin', 'it']);
    
    if (empty($data['user_id'])) {
        jsonResponse(['error' => 'User ID required'], 400);
    }
    
    try {
        $updates = [];
        $params = [];
        
        if (isset($data['is_active'])) {
            $updates[] = "is_active = ?";
            $params[] = $data['is_active'];
        }
        
        if (isset($data['role'])) {
            $updates[] = "role = ?";
            $params[] = $data['role'];
        }
        
        if (isset($data['full_name'])) {
            $updates[] = "full_name = ?";
            $params[] = $data['full_name'];
        }
        
        if (isset($data['phone'])) {
            $updates[] = "phone = ?";
            $params[] = $data['phone'];
        }
        
        if (empty($updates)) {
            jsonResponse(['error' => 'No fields to update'], 400);
        }
        
        $params[] = $data['user_id'];
        
        $sql = "UPDATE users SET " . implode(", ", $updates) . " WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        
        jsonResponse(['success' => true]);
    } catch (Exception $e) {
        jsonResponse(['error' => 'Failed to update user'], 500);
    }
}

function handleDeleteUser($data) {
    global $auth, $pdo;
    $user = $auth->requireAuth(['admin', 'it']);
    
    if (empty($data['user_id'])) {
        jsonResponse(['error' => 'User ID required'], 400);
    }
    
    // Prevent self-deletion
    if ($data['user_id'] == $user['id']) {
        jsonResponse(['error' => 'Cannot delete your own account'], 400);
    }
    
    $stmt = $pdo->prepare("UPDATE users SET is_active = 0 WHERE id = ?");
    $stmt->execute([$data['user_id']]);
    
    jsonResponse(['success' => true]);
}

// Security log handlers
function handleGetSecurityLogs() {
    global $auth, $pdo;
    $user = $auth->requireAuth(['admin', 'it']);
    
    $limit = $_GET['limit'] ?? 100;
    $offset = $_GET['offset'] ?? 0;
    
    $stmt = $pdo->prepare("SELECT sl.*, u.username FROM security_logs sl LEFT JOIN users u ON sl.user_id = u.id ORDER BY sl.created_at DESC LIMIT ? OFFSET ?");
    $stmt->execute([$limit, $offset]);
    $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get total count
    $countStmt = $pdo->query("SELECT COUNT(*) as total FROM security_logs");
    $total = $countStmt->fetch()['total'];
    
    jsonResponse([
        'logs' => $logs,
        'total' => $total,
        'limit' => $limit,
        'offset' => $offset
    ]);
}
?>