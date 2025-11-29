<?php
session_start();
header('Content-Type: application/json');

require_once '../config.php';
require_once '../services/notification_service.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit();
}

$notificationService = new NotificationService($conn);
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';
$userId = $_SESSION['user_id'];

try {
    switch ($action) {
        case 'get':
            $limit = intval($_GET['limit'] ?? 10);
            $offset = intval($_GET['offset'] ?? 0);
            $result = $notificationService->getNotifications($userId, $limit, $offset);
            echo json_encode($result);
            break;
            
        case 'unread_count':
            $result = $notificationService->getUnreadCount($userId);
            echo json_encode($result);
            break;
            
        case 'mark_read':
            if ($method === 'POST') {
                $notificationId = intval($_POST['notification_id'] ?? 0);
                $result = $notificationService->markAsRead($notificationId);
                echo json_encode($result);
            }
            break;
            
        case 'mark_all_read':
            if ($method === 'POST') {
                $query = "UPDATE notifications SET is_read = 1 WHERE user_id = ?";
                $stmt = $conn->prepare($query);
                $stmt->bind_param("i", $userId);
                
                if ($stmt->execute()) {
                    echo json_encode(['success' => true]);
                } else {
                    echo json_encode(['success' => false, 'error' => 'Failed to update notifications']);
                }
            }
            break;
            
        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid action']);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>