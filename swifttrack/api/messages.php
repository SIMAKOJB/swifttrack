<?php
session_start();
header('Content-Type: application/json');

require_once '../config.php';
require_once '../services/messaging_service.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit();
}

$messagingService = new MessagingService($conn);
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';
$userId = $_SESSION['user_id'];

try {
    switch ($action) {
        case 'send':
            if ($method === 'POST') {
                $data = json_decode(file_get_contents('php://input'), true);
                
                $receiverId = intval($data['receiver_id'] ?? 0);
                $message = $data['message'] ?? '';
                $subject = $data['subject'] ?? null;
                $parcelId = intval($data['parcel_id'] ?? 0) ?: null;
                $messageType = $data['message_type'] ?? 'text';
                
                if (!$receiverId || !$message) {
                    echo json_encode(['success' => false, 'error' => 'Missing required fields']);
                    break;
                }
                
                $result = $messagingService->sendMessage($userId, $receiverId, $message, $subject, $parcelId, $messageType);
                echo json_encode($result);
            }
            break;
            
        case 'get_conversation':
            $otherUserId = intval($_GET['other_user_id'] ?? 0);
            $limit = intval($_GET['limit'] ?? 50);
            $offset = intval($_GET['offset'] ?? 0);
            
            if (!$otherUserId) {
                echo json_encode(['success' => false, 'error' => 'Missing other_user_id']);
                break;
            }
            
            $result = $messagingService->getConversation($userId, $otherUserId, $limit, $offset);
            echo json_encode($result);
            break;
            
        case 'get_conversations':
            $result = $messagingService->getUserConversations($userId);
            echo json_encode($result);
            break;
            
        case 'unread_count':
            $result = $messagingService->getUnreadMessageCount($userId);
            echo json_encode($result);
            break;
            
        case 'mark_read':
            if ($method === 'POST') {
                $messageId = intval($_POST['message_id'] ?? 0);
                $result = $messagingService->markMessageAsRead($messageId);
                echo json_encode($result);
            }
            break;
            
        case 'search':
            $searchTerm = $_GET['q'] ?? '';
            if (strlen($searchTerm) < 2) {
                echo json_encode(['success' => false, 'error' => 'Search term too short']);
                break;
            }
            
            $result = $messagingService->searchMessages($userId, $searchTerm);
            echo json_encode($result);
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