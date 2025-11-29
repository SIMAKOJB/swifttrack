<?php
require_once 'config.php';
require_once 'services/notification_service.php';

class ParcelTrackingService {
    private $conn;
    private $notificationService;

    public function __construct($dbConnection, $notificationService = null) {
        $this->conn = $dbConnection;
        $this->notificationService = $notificationService;
        $this->createTrackingTables();
    }

    private function createTrackingTables() {
        // Parcels table
        $parcelQuery = "CREATE TABLE IF NOT EXISTS parcels (
            id INT PRIMARY KEY AUTO_INCREMENT,
            tracking_number VARCHAR(50) UNIQUE NOT NULL,
            customer_id INT NOT NULL,
            sender_name VARCHAR(100),
            receiver_name VARCHAR(100),
            sender_address TEXT,
            receiver_address TEXT,
            status ENUM('pending', 'picked', 'in_transit', 'out_for_delivery', 'delivered', 'cancelled') DEFAULT 'pending',
            weight DECIMAL(10, 2),
            dimensions VARCHAR(100),
            value DECIMAL(10, 2),
            notes TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (customer_id) REFERENCES users(id) ON DELETE CASCADE,
            INDEX idx_tracking (tracking_number),
            INDEX idx_customer (customer_id),
            INDEX idx_status (status)
        )";
        $this->conn->query($parcelQuery);

        // Tracking history table
        $historyQuery = "CREATE TABLE IF NOT EXISTS parcel_tracking_history (
            id INT PRIMARY KEY AUTO_INCREMENT,
            parcel_id INT NOT NULL,
            status VARCHAR(50),
            latitude DECIMAL(10, 8),
            longitude DECIMAL(11, 8),
            location VARCHAR(255),
            notes TEXT,
            updated_by INT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (parcel_id) REFERENCES parcels(id) ON DELETE CASCADE,
            FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL,
            INDEX idx_parcel (parcel_id),
            INDEX idx_created (created_at)
        )";
        $this->conn->query($historyQuery);

        // Courier location tracking
        $courierLocationQuery = "CREATE TABLE IF NOT EXISTS courier_locations (
            id INT PRIMARY KEY AUTO_INCREMENT,
            courier_id INT NOT NULL,
            latitude DECIMAL(10, 8),
            longitude DECIMAL(11, 8),
            accuracy FLOAT,
            speed FLOAT,
            heading FLOAT,
            altitude FLOAT,
            is_online BOOLEAN DEFAULT TRUE,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (courier_id) REFERENCES users(id) ON DELETE CASCADE,
            INDEX idx_courier (courier_id),
            UNIQUE KEY uk_courier_location (courier_id)
        )";
        $this->conn->query($courierLocationQuery);
    }

    public function createParcel($customerId, $data) {
        try {
            $trackingNumber = $this->generateTrackingNumber();
            
            $query = "INSERT INTO parcels (
                tracking_number, customer_id, sender_name, receiver_name, 
                sender_address, receiver_address, weight, dimensions, 
                value, status, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', NOW())";
            
            $stmt = $this->conn->prepare($query);
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $this->conn->error);
            }

            $stmt->bind_param(
                "siss ssdsds",
                $trackingNumber,
                $customerId,
                $data['sender_name'],
                $data['receiver_name'],
                $data['sender_address'],
                $data['receiver_address'],
                $data['weight'],
                $data['dimensions'],
                $data['value']
            );
            
            if ($stmt->execute()) {
                $parcelId = $this->conn->insert_id;
                $this->addTrackingHistory($parcelId, 'pending', null, null, 'Parcel created', $customerId);
                
                return ['success' => true, 'parcel_id' => $parcelId, 'tracking_number' => $trackingNumber];
            } else {
                throw new Exception("Execute failed: " . $stmt->error);
            }
        } catch (Exception $e) {
            error_log("Parcel creation error: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function updateParcelStatus($parcelId, $newStatus, $location = null, $latitude = null, $longitude = null, $notes = null, $updatedBy = null) {
        try {
            // Get old status
            $oldStatusQuery = "SELECT status FROM parcels WHERE id = ?";
            $oldStatusStmt = $this->conn->prepare($oldStatusQuery);
            $oldStatusStmt->bind_param("i", $parcelId);
            $oldStatusStmt->execute();
            $oldStatusResult = $oldStatusStmt->get_result();
            $parcelData = $oldStatusResult->fetch_assoc();
            
            if (!$parcelData) {
                throw new Exception("Parcel not found");
            }
            
            $oldStatus = $parcelData['status'];
            
            // Update parcel status
            $updateQuery = "UPDATE parcels SET status = ?, updated_at = NOW() WHERE id = ?";
            $updateStmt = $this->conn->prepare($updateQuery);
            $updateStmt->bind_param("si", $newStatus, $parcelId);
            
            if (!$updateStmt->execute()) {
                throw new Exception("Failed to update parcel: " . $updateStmt->error);
            }
            
            // Add tracking history
            $this->addTrackingHistory($parcelId, $newStatus, $latitude, $longitude, $notes, $updatedBy);
            
            // Send notifications
            if ($this->notificationService) {
                $this->notificationService->notifyParcelStatusChange($parcelId, $oldStatus, $newStatus);
            }
            
            return ['success' => true];
        } catch (Exception $e) {
            error_log("Status update error: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function addTrackingHistory($parcelId, $status, $latitude = null, $longitude = null, $notes = null, $updatedBy = null) {
        try {
            $query = "INSERT INTO parcel_tracking_history (parcel_id, status, latitude, longitude, notes, updated_by, created_at) 
                      VALUES (?, ?, ?, ?, ?, ?, NOW())";
            
            $stmt = $this->conn->prepare($query);
            $stmt->bind_param("isddsi", $parcelId, $status, $latitude, $longitude, $notes, $updatedBy);
            
            return $stmt->execute() ? true : false;
        } catch (Exception $e) {
            error_log("Tracking history error: " . $e->getMessage());
            return false;
        }
    }

    public function getParcelTracking($parcelId) {
        try {
            $query = "SELECT h.* FROM parcel_tracking_history h 
                      WHERE h.parcel_id = ? 
                      ORDER BY h.created_at ASC";
            
            $stmt = $this->conn->prepare($query);
            $stmt->bind_param("i", $parcelId);
            $stmt->execute();
            
            $result = $stmt->get_result();
            $tracking = [];
            
            while ($row = $result->fetch_assoc()) {
                $tracking[] = $row;
            }
            
            return ['success' => true, 'data' => $tracking];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function getParcelByTrackingNumber($trackingNumber) {
        try {
            $query = "SELECT * FROM parcels WHERE tracking_number = ?";
            $stmt = $this->conn->prepare($query);
            $stmt->bind_param("s", $trackingNumber);
            $stmt->execute();
            
            $result = $stmt->get_result();
            $parcel = $result->fetch_assoc();
            
            if ($parcel) {
                // Get tracking history
                $trackingResult = $this->getParcelTracking($parcel['id']);
                $parcel['tracking_history'] = $trackingResult['data'] ?? [];
                
                return ['success' => true, 'data' => $parcel];
            } else {
                return ['success' => false, 'error' => 'Parcel not found'];
            }
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function getCustomerParcels($customerId) {
        try {
            $query = "SELECT * FROM parcels WHERE customer_id = ? ORDER BY created_at DESC";
            $stmt = $this->conn->prepare($query);
            $stmt->bind_param("i", $customerId);
            $stmt->execute();
            
            $result = $stmt->get_result();
            $parcels = [];
            
            while ($row = $result->fetch_assoc()) {
                $parcels[] = $row;
            }
            
            return ['success' => true, 'data' => $parcels];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function updateCourierLocation($courierId, $latitude, $longitude, $accuracy = null, $speed = null, $heading = null, $altitude = null) {
        try {
            // Check if record exists
            $checkQuery = "SELECT id FROM courier_locations WHERE courier_id = ?";
            $checkStmt = $this->conn->prepare($checkQuery);
            $checkStmt->bind_param("i", $courierId);
            $checkStmt->execute();
            $checkResult = $checkStmt->get_result();
            
            if ($checkResult->num_rows > 0) {
                // Update existing
                $updateQuery = "UPDATE courier_locations 
                               SET latitude = ?, longitude = ?, accuracy = ?, speed = ?, heading = ?, altitude = ?, updated_at = NOW() 
                               WHERE courier_id = ?";
                $updateStmt = $this->conn->prepare($updateQuery);
                $updateStmt->bind_param("ddddddi", $latitude, $longitude, $accuracy, $speed, $heading, $altitude, $courierId);
                
                return $updateStmt->execute() ? ['success' => true] : ['success' => false, 'error' => 'Update failed'];
            } else {
                // Insert new
                $insertQuery = "INSERT INTO courier_locations (courier_id, latitude, longitude, accuracy, speed, heading, altitude, updated_at) 
                               VALUES (?, ?, ?, ?, ?, ?, ?, NOW())";
                $insertStmt = $this->conn->prepare($insertQuery);
                $insertStmt->bind_param("idddddds", $courierId, $latitude, $longitude, $accuracy, $speed, $heading, $altitude);
                
                return $insertStmt->execute() ? ['success' => true] : ['success' => false, 'error' => 'Insert failed'];
            }
        } catch (Exception $e) {
            error_log("Location update error: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function getCourierLocation($courierId) {
        try {
            $query = "SELECT * FROM courier_locations WHERE courier_id = ?";
            $stmt = $this->conn->prepare($query);
            $stmt->bind_param("i", $courierId);
            $stmt->execute();
            
            $result = $stmt->get_result();
            $location = $result->fetch_assoc();
            
            return $location ? ['success' => true, 'data' => $location] : ['success' => false, 'error' => 'Location not found'];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    private function generateTrackingNumber() {
        return 'ST' . date('Ymd') . strtoupper(substr(uniqid(rand(), true), -6));
    }
}
?>