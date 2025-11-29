<?php
session_start();
header('Content-Type: application/json');

require_once '../config.php';
require_once '../services/parcel_tracking_service.php';
require_once '../services/notification_service.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit();
}

$parcelService = new ParcelTrackingService($conn, new NotificationService($conn));
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';
$userId = $_SESSION['user_id'];
$userRole = $_SESSION['user_role'] ?? '';

try {
    switch ($action) {
        case 'create':
            if ($method === 'POST' && $userRole === 'customer') {
                $data = json_decode(file_get_contents('php://input'), true);
                
                if (!isset($data['sender_name']) || !isset($data['receiver_address'])) {
                    echo json_encode(['success' => false, 'error' => 'Missing required fields']);
                    break;
                }
                
                $result = $parcelService->createParcel($userId, $data);
                echo json_encode($result);
            }
            break;
            
        case 'track':
            $trackingNumber = $_GET['tracking_number'] ?? '';
            
            if (!$trackingNumber) {
                echo json_encode(['success' => false, 'error' => 'Tracking number required']);
                break;
            }
            
            $result = $parcelService->getParcelByTrackingNumber($trackingNumber);
            echo json_encode($result);
            break;
            
        case 'get_my_parcels':
            if ($userRole === 'customer') {
                $result = $parcelService->getCustomerParcels($userId);
                echo json_encode($result);
            }
            break;
            
        case 'update_status':
            if ($method === 'POST' && in_array($userRole, ['courier', 'admin', 'management'])) {
                $data = json_decode(file_get_contents('php://input'), true);
                
                $parcelId = intval($data['parcel_id'] ?? 0);
                $status = $data['status'] ?? '';
                $latitude = floatval($data['latitude'] ?? 0) ?: null;
                $longitude = floatval($data['longitude'] ?? 0) ?: null;
                $notes = $data['notes'] ?? null;
                
                if (!$parcelId || !$status) {
                    echo json_encode(['success' => false, 'error' => 'Missing required fields']);
                    break;
                }
                
                $result = $parcelService->updateParcelStatus($parcelId, $status, null, $latitude, $longitude, $notes, $userId);
                echo json_encode($result);
            }
            break;
            
        case 'get_tracking_history':
            $parcelId = intval($_GET['parcel_id'] ?? 0);
            
            if (!$parcelId) {
                echo json_encode(['success' => false, 'error' => 'Parcel ID required']);
                break;
            }
            
            $result = $parcelService->getParcelTracking($parcelId);
            echo json_encode($result);
            break;
            
        case 'update_location':
            if ($method === 'POST' && $userRole === 'courier') {
                $data = json_decode(file_get_contents('php://input'), true);
                
                $latitude = floatval($data['latitude'] ?? 0);
                $longitude = floatval($data['longitude'] ?? 0);
                $accuracy = floatval($data['accuracy'] ?? null);
                $speed = floatval($data['speed'] ?? null);
                $heading = floatval($data['heading'] ?? null);
                $altitude = floatval($data['altitude'] ?? null);
                
                if ($latitude && $longitude) {
                    $result = $parcelService->updateCourierLocation($userId, $latitude, $longitude, $accuracy, $speed, $heading, $altitude);
                    echo json_encode($result);
                } else {
                    echo json_encode(['success' => false, 'error' => 'Invalid coordinates']);
                }
            }
            break;
            
        case 'get_courier_location':
            $courierId = intval($_GET['courier_id'] ?? 0);
            
            if (!$courierId) {
                echo json_encode(['success' => false, 'error' => 'Courier ID required']);
                break;
            }
            
            $result = $parcelService->getCourierLocation($courierId);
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