<?php
session_start();

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('X-Content-Type-Options: nosniff');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit(0);
}

require_once '../backend/config.php';
require_once '../backend/auth.php';

try {
    // Check authentication for all requests
    if (!isset($_SESSION['user_id'])) {
        echo json_encode([
            'success' => false, 
            'message' => 'Authentication required'
        ]);
        http_response_code(401);
        exit;
    }

    // Get current user info
    $stmt = $pdo->prepare("SELECT role FROM users WHERE id = ? AND is_active = 1");
    $stmt->execute([$_SESSION['user_id']]);
    $currentUser = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$currentUser) {
        echo json_encode([
            'success' => false, 
            'message' => 'User not found or inactive'
        ]);
        http_response_code(401);
        exit;
    }

    // Check if user has permission (admin or it role)
    if (!in_array($currentUser['role'], ['admin', 'it'])) {
        echo json_encode([
            'success' => false, 
            'message' => 'Insufficient permissions'
        ]);
        http_response_code(403);
        exit;
    }

    // Handle GET request - List all users
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        // Check if requesting single user
        $userId = $_GET['id'] ?? null;
        
        if ($userId) {
            $stmt = $pdo->prepare("
                SELECT 
                    id, 
                    username, 
                    email, 
                    role, 
                    full_name, 
                    phone, 
                    created_at,
                    last_login,
                    is_active 
                FROM users 
                WHERE id = ?
            ");
            $stmt->execute([$userId]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$user) {
                echo json_encode([
                    'success' => false, 
                    'message' => 'User not found'
                ]);
                http_response_code(404);
                exit;
            }
            
            $user['is_active'] = (bool)$user['is_active'];
            $user['phone'] = $user['phone'] ?? '';
            
            // Get user statistics
            $statsStmt = $pdo->prepare("SELECT COUNT(*) as parcel_count FROM parcels WHERE created_by = ?");
            $statsStmt->execute([$userId]);
            $user['stats'] = $statsStmt->fetch(PDO::FETCH_ASSOC);
            
            echo json_encode([
                'success' => true, 
                'data' => $user
            ]);
        } else {
            // List all users with pagination
            $page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
            $limit = isset($_GET['limit']) ? min(100, max(1, (int)$_GET['limit'])) : 20;
            $offset = ($page - 1) * $limit;
            
            // Filters
            $filters = [];
            $params = [];
            
            if (!empty($_GET['role'])) {
                $filters[] = "role = ?";
                $params[] = $_GET['role'];
            }
            
            if (isset($_GET['status'])) {
                $filters[] = "is_active = ?";
                $params[] = $_GET['status'] === 'active' ? 1 : 0;
            }
            
            if (!empty($_GET['search'])) {
                $filters[] = "(username LIKE ? OR email LIKE ? OR full_name LIKE ?)";
                $searchTerm = '%' . $_GET['search'] . '%';
                $params[] = $searchTerm;
                $params[] = $searchTerm;
                $params[] = $searchTerm;
            }
            
            $whereClause = !empty($filters) ? 'WHERE ' . implode(' AND ', $filters) : '';
            
            // Get total count
            $countSql = "SELECT COUNT(*) as total FROM users $whereClause";
            $countStmt = $pdo->prepare($countSql);
            $countStmt->execute($params);
            $totalCount = $countStmt->fetch(PDO::FETCH_ASSOC)['total'];
            
            // Get users
            $sql = "
                SELECT 
                    id, 
                    username, 
                    email, 
                    role, 
                    full_name, 
                    phone, 
                    created_at,
                    last_login,
                    is_active 
                FROM users 
                $whereClause
                ORDER BY created_at DESC
                LIMIT ? OFFSET ?
            ";
            
            $params[] = $limit;
            $params[] = $offset;
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            foreach ($users as &$user) {
                $user['is_active'] = (bool)$user['is_active'];
                $user['phone'] = $user['phone'] ?? '';
            }
            
            echo json_encode([
                'success' => true, 
                'data' => $users,
                'pagination' => [
                    'total' => (int)$totalCount,
                    'page' => $page,
                    'limit' => $limit,
                    'pages' => ceil($totalCount / $limit)
                ]
            ]);
        }
        
    } 
    // Handle POST request - Create new user
    elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (!$input) {
            $input = $_POST;
        }
        
        // Validate required fields
        $required = ['username', 'email', 'password', 'full_name', 'role'];
        foreach ($required as $field) {
            if (empty($input[$field])) {
                echo json_encode([
                    'success' => false, 
                    'message' => "Missing required field: $field"
                ]);
                http_response_code(400);
                exit;
            }
        }
        
        // Validate email format
        if (!filter_var($input['email'], FILTER_VALIDATE_EMAIL)) {
            echo json_encode([
                'success' => false, 
                'message' => 'Invalid email format'
            ]);
            http_response_code(400);
            exit;
        }
        
        // Validate password strength
        if (strlen($input['password']) < 8) {
            echo json_encode([
                'success' => false, 
                'message' => 'Password must be at least 8 characters'
            ]);
            http_response_code(400);
            exit;
        }
        
        // Check password complexity
        if (!preg_match('/[A-Z]/', $input['password']) || 
            !preg_match('/[a-z]/', $input['password']) || 
            !preg_match('/[0-9]/', $input['password'])) {
            echo json_encode([
                'success' => false, 
                'message' => 'Password must contain uppercase, lowercase, and numbers'
            ]);
            http_response_code(400);
            exit;
        }
        
        // Validate role
        $validRoles = ['admin', 'it', 'courier', 'customer', 'management'];
        if (!in_array($input['role'], $validRoles)) {
            echo json_encode([
                'success' => false, 
                'message' => 'Invalid role specified'
            ]);
            http_response_code(400);
            exit;
        }
        
        // Validate phone if provided
        if (!empty($input['phone']) && !preg_match('/^[\d\s\+\-\(\)]{10,20}$/', $input['phone'])) {
            echo json_encode([
                'success' => false, 
                'message' => 'Invalid phone number format'
            ]);
            http_response_code(400);
            exit;
        }
        
        // Check for existing username or email
        $stmt = $pdo->prepare("SELECT id, username, email FROM users WHERE username = ? OR email = ?");
        $stmt->execute([$input['username'], $input['email']]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($existing) {
            $conflict = $existing['username'] === $input['username'] ? 'Username' : 'Email';
            echo json_encode([
                'success' => false, 
                'message' => "$conflict already exists"
            ]);
            http_response_code(409);
            exit;
        }
        
        // Begin transaction
        $pdo->beginTransaction();
        
        try {
            // Insert new user
            $stmt = $pdo->prepare("
                INSERT INTO users 
                (username, email, password, role, full_name, phone, is_active) 
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            
            $passwordHash = password_hash($input['password'], PASSWORD_DEFAULT);
            $isActive = isset($input['status']) && $input['status'] === 'inactive' ? 0 : 1;
            $phone = isset($input['phone']) ? $input['phone'] : '';
            
            $success = $stmt->execute([
                $input['username'],
                $input['email'],
                $passwordHash,
                $input['role'],
                $input['full_name'],
                $phone,
                $isActive
            ]);
            
            $userId = $pdo->lastInsertId();
            
            // Log the action
            $logStmt = $pdo->prepare("
                INSERT INTO security_logs 
                (user_id, action, ip_address, user_agent) 
                VALUES (?, ?, ?, ?)
            ");
            $logStmt->execute([
                $_SESSION['user_id'],
                "Created user: {$input['username']} (ID: $userId)",
                $_SERVER['REMOTE_ADDR'],
                $_SERVER['HTTP_USER_AGENT'] ?? ''
            ]);
            
            // Send notification to new user
            sendNotification(
                $userId,
                'Account Created',
                "Welcome to SwiftTrack! Your account has been created successfully."
            );
            
            $pdo->commit();
            
            echo json_encode([
                'success' => true, 
                'message' => 'User created successfully',
                'data' => [
                    'user_id' => $userId,
                    'username' => $input['username']
                ]
            ]);
            http_response_code(201);
            
        } catch (Exception $e) {
            $pdo->rollBack();
            error_log("Error creating user: " . $e->getMessage());
            echo json_encode([
                'success' => false, 
                'message' => 'Failed to create user'
            ]);
            http_response_code(500);
        }
        
    } 
    // Handle PUT request - Update existing user
    elseif ($_SERVER['REQUEST_METHOD'] === 'PUT') {
        $id = $_GET['id'] ?? null;
        
        if (!$id) {
            echo json_encode([
                'success' => false, 
                'message' => 'User ID is required'
            ]);
            http_response_code(400);
            exit;
        }
        
        $input = json_decode(file_get_contents('php://input'), true);
        
        // Check if user exists
        $stmt = $pdo->prepare("SELECT id, username FROM users WHERE id = ?");
        $stmt->execute([$id]);
        $existingUser = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$existingUser) {
            echo json_encode([
                'success' => false, 
                'message' => 'User not found'
            ]);
            http_response_code(404);
            exit;
        }
        
        // Prevent admin from deactivating themselves
        if ($id == $_SESSION['user_id'] && isset($input['status']) && $input['status'] === 'inactive') {
            echo json_encode([
                'success' => false, 
                'message' => 'Cannot deactivate your own account'
            ]);
            http_response_code(400);
            exit;
        }
        
        $updates = [];
        $params = [];
        $changes = [];
        
        if (!empty($input['full_name'])) {
            $updates[] = "full_name = ?";
            $params[] = $input['full_name'];
            $changes[] = "full_name";
        }
        
        if (!empty($input['email'])) {
            if (!filter_var($input['email'], FILTER_VALIDATE_EMAIL)) {
                echo json_encode([
                    'success' => false, 
                    'message' => 'Invalid email format'
                ]);
                http_response_code(400);
                exit;
            }
            
            // Check email uniqueness
            $checkStmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
            $checkStmt->execute([$input['email'], $id]);
            if ($checkStmt->fetch()) {
                echo json_encode([
                    'success' => false, 
                    'message' => 'Email already in use'
                ]);
                http_response_code(409);
                exit;
            }
            
            $updates[] = "email = ?";
            $params[] = $input['email'];
            $changes[] = "email";
        }
        
        if (isset($input['phone'])) {
            if (!empty($input['phone']) && !preg_match('/^[\d\s\+\-\(\)]{10,20}$/', $input['phone'])) {
                echo json_encode([
                    'success' => false, 
                    'message' => 'Invalid phone number format'
                ]);
                http_response_code(400);
                exit;
            }
            $updates[] = "phone = ?";
            $params[] = $input['phone'];
            $changes[] = "phone";
        }
        
        if (!empty($input['role'])) {
            $validRoles = ['admin', 'it', 'courier', 'customer', 'management'];
            if (!in_array($input['role'], $validRoles)) {
                echo json_encode([
                    'success' => false, 
                    'message' => 'Invalid role specified'
                ]);
                http_response_code(400);
                exit;
            }
            $updates[] = "role = ?";
            $params[] = $input['role'];
            $changes[] = "role";
        }
        
        if (isset($input['status'])) {
            $updates[] = "is_active = ?";
            $params[] = $input['status'] === 'active' ? 1 : 0;
            $changes[] = "status";
        }
        
        if (!empty($input['password'])) {
            if (strlen($input['password']) < 8) {
                echo json_encode([
                    'success' => false, 
                    'message' => 'Password must be at least 8 characters'
                ]);
                http_response_code(400);
                exit;
            }
            
            if (!preg_match('/[A-Z]/', $input['password']) || 
                !preg_match('/[a-z]/', $input['password']) || 
                !preg_match('/[0-9]/', $input['password'])) {
                echo json_encode([
                    'success' => false, 
                    'message' => 'Password must contain uppercase, lowercase, and numbers'
                ]);
                http_response_code(400);
                exit;
            }
            
            $updates[] = "password = ?";
            $params[] = password_hash($input['password'], PASSWORD_DEFAULT);
            $changes[] = "password";
        }
        
        if (empty($updates)) {
            echo json_encode([
                'success' => false, 
                'message' => 'No valid fields to update'
            ]);
            http_response_code(400);
            exit;
        }
        
        // Begin transaction
        $pdo->beginTransaction();
        
        try {
            $params[] = $id;
            $sql = "UPDATE users SET " . implode(', ', $updates) . " WHERE id = ?";
            $stmt = $pdo->prepare($sql);
            $success = $stmt->execute($params);
            
            // Log the action
            $changesStr = implode(', ', $changes);
            $logStmt = $pdo->prepare("
                INSERT INTO security_logs 
                (user_id, action, ip_address, user_agent) 
                VALUES (?, ?, ?, ?)
            ");
            $logStmt->execute([
                $_SESSION['user_id'],
                "Updated user: {$existingUser['username']} (ID: $id) - Changed: $changesStr",
                $_SERVER['REMOTE_ADDR'],
                $_SERVER['HTTP_USER_AGENT'] ?? ''
            ]);
            
            // Send notification to updated user
            sendNotification(
                $id,
                'Account Updated',
                "Your account information has been updated by an administrator."
            );
            
            $pdo->commit();
            
            echo json_encode([
                'success' => true, 
                'message' => 'User updated successfully'
            ]);
            
        } catch (Exception $e) {
            $pdo->rollBack();
            error_log("Error updating user: " . $e->getMessage());
            echo json_encode([
                'success' => false, 
                'message' => 'Failed to update user'
            ]);
            http_response_code(500);
        }
        
    } 
    // Handle DELETE request - Delete user
    elseif ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
        $id = $_GET['id'] ?? null;
        
        if (!$id) {
            echo json_encode([
                'success' => false, 
                'message' => 'User ID is required'
            ]);
            http_response_code(400);
            exit;
        }
        
        // Prevent deleting main admin
        if ($id == 1) {
            echo json_encode([
                'success' => false, 
                'message' => 'Cannot delete the main administrator'
            ]);
            http_response_code(403);
            exit;
        }
        
        // Prevent self-deletion
        if ($id == $_SESSION['user_id']) {
            echo json_encode([
                'success' => false, 
                'message' => 'Cannot delete your own account'
            ]);
            http_response_code(403);
            exit;
        }
        
        // Get user info before deletion
        $stmt = $pdo->prepare("SELECT username FROM users WHERE id = ?");
        $stmt->execute([$id]);
        $userToDelete = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$userToDelete) {
            echo json_encode([
                'success' => false, 
                'message' => 'User not found'
            ]);
            http_response_code(404);
            exit;
        }
        
        // Begin transaction
        $pdo->beginTransaction();
        
        try {
            // Soft delete - deactivate instead of hard delete
            $stmt = $pdo->prepare("UPDATE users SET is_active = 0 WHERE id = ?");
            $success = $stmt->execute([$id]);
            
            // Log the action
            $logStmt = $pdo->prepare("
                INSERT INTO security_logs 
                (user_id, action, ip_address, user_agent) 
                VALUES (?, ?, ?, ?)
            ");
            $logStmt->execute([
                $_SESSION['user_id'],
                "Deactivated user: {$userToDelete['username']} (ID: $id)",
                $_SERVER['REMOTE_ADDR'],
                $_SERVER['HTTP_USER_AGENT'] ?? ''
            ]);
            
            $pdo->commit();
            
            echo json_encode([
                'success' => true, 
                'message' => 'User deactivated successfully'
            ]);
            
        } catch (Exception $e) {
            $pdo->rollBack();
            error_log("Error deleting user: " . $e->getMessage());
            echo json_encode([
                'success' => false, 
                'message' => 'Failed to delete user'
            ]);
            http_response_code(500);
        }
        
    } else {
        echo json_encode([
            'success' => false, 
            'message' => 'Method not allowed'
        ]);
        http_response_code(405);
    }
    
} catch (PDOException $e) {
    error_log("Database error in users.php: " . $e->getMessage());
    echo json_encode([
        'success' => false, 
        'message' => 'Database error occurred'
    ]);
    http_response_code(500);
} catch (Exception $e) {
    error_log("General error in users.php: " . $e->getMessage());
    echo json_encode([
        'success' => false, 
        'message' => 'An error occurred'
    ]);
    http_response_code(500);
}
?>