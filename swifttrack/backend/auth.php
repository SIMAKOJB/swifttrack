<?php
require_once 'config.php';

class Auth {
    private $pdo;
    
    public function __construct($pdo) {
        $this->pdo = $pdo;
    }
    
    public function login($username, $password) {
        $stmt = $this->pdo->prepare("SELECT * FROM users WHERE username = ? AND is_active = TRUE");
        $stmt->execute([$username]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($user && password_verify($password, $user['password'])) {
            $this->logSecurityEvent($user['id'], 'login_success', $_SERVER['REMOTE_ADDR']);
            unset($user['password']);
            return $user;
        }
        
        $this->logSecurityEvent(null, 'login_failed', $_SERVER['REMOTE_ADDR'], $username);
        return false;
    }
    
    public function logout() {
        if (isset($_SESSION['user_id'])) {
            $this->logSecurityEvent($_SESSION['user_id'], 'logout', $_SERVER['REMOTE_ADDR']);
        }
        session_destroy();
    }
    
    public function checkAuth() {
        if (isset($_SESSION['user_id'])) {
            $stmt = $this->pdo->prepare("SELECT id, username, email, role, full_name, phone, created_at FROM users WHERE id = ? AND is_active = TRUE");
            $stmt->execute([$_SESSION['user_id']]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        }
        return false;
    }
    
    public function requireAuth($allowedRoles = []) {
        $user = $this->checkAuth();
        
        if (!$user) {
            http_response_code(401);
            echo json_encode(['error' => 'Authentication required']);
            exit;
        }
        
        if (!empty($allowedRoles) && !in_array($user['role'], $allowedRoles)) {
            http_response_code(403);
            echo json_encode(['error' => 'Insufficient permissions']);
            exit;
        }
        
        return $user;
    }
    
    private function logSecurityEvent($userId, $action, $ipAddress, $username = null) {
        $stmt = $this->pdo->prepare("INSERT INTO security_logs (user_id, action, ip_address, user_agent) VALUES (?, ?, ?, ?)");
        $stmt->execute([
            $userId,
            $action . ($username ? " (username: $username)" : ""),
            $ipAddress,
            $_SERVER['HTTP_USER_AGENT'] ?? ''
        ]);
    }
}

$auth = new Auth($pdo);
?>