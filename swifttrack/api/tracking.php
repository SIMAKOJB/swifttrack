<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

require_once '../config/database.php';

try {
    $pdo = Database::getConnection();
    
    $stmt = $pdo->query("
        SELECT 
            p.*,
            cl.latitude,
            cl.longitude,
            cl.timestamp as location_timestamp,
            u.full_name as courier_name,
            u.phone as courier_phone
        FROM parcels p
        LEFT JOIN (
            SELECT 
                parcel_id,
                latitude,
                longitude,
                timestamp,
                ROW_NUMBER() OVER (PARTITION BY parcel_id ORDER BY timestamp DESC) as rn
            FROM courier_locations
        ) cl ON p.id = cl.parcel_id AND cl.rn = 1
        LEFT JOIN users u ON p.assigned_courier = u.id
        WHERE p.status IN ('picked', 'in_transit', 'out_for_delivery')
        ORDER BY p.updated_at DESC
    ");
    
    $parcels = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($parcels as &$parcel) {
        if (empty($parcel['latitude']) || empty($parcel['longitude'])) {
            $parcel['latitude'] = -1.2921 + (rand(-100, 100) / 1000);
            $parcel['longitude'] = 36.8219 + (rand(-100, 100) / 1000);
        } else {
            $parcel['latitude'] = (float)$parcel['latitude'];
            $parcel['longitude'] = (float)$parcel['longitude'];
        }
        
        $parcel['estimated_delivery'] = $parcel['estimated_delivery'] ?? null;
        $parcel['current_location'] = $parcel['current_location'] ?? 'In Transit';
    }
    
    echo json_encode([
        'success' => true,
        'data' => $parcels,
        'count' => count($parcels),
        'timestamp' => date('Y-m-d H:i:s')
    ]);
    
} catch (PDOException $e) {
    error_log("Database error in tracking.php: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Database error occurred',
        'data' => []
    ]);
    http_response_code(500);
}
?>