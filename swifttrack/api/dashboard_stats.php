<?php
header('Content-Type: application/json');
require_once '../config/database.php';

try {
    $pdo = Database::getConnection();
    
    $stats = [
        'total_users' => 0,
        'total_parcels' => 0,
        'active_couriers' => 0,
        'today_issues' => 0
    ];
    
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM users");
    $stats['total_users'] = $stmt->fetch()['count'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM parcels");
    $stats['total_parcels'] = $stmt->fetch()['count'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM users WHERE role = 'courier' AND is_active = 1");
    $stats['active_couriers'] = $stmt->fetch()['count'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM security_logs WHERE DATE(created_at) = CURDATE() AND action LIKE '%failed%'");
    $stats['today_issues'] = $stmt->fetch()['count'];
    
    echo json_encode(['success' => true, 'data' => $stats]);
    
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
}
?>