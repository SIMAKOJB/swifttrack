<?php
require_once 'config.php';

class MessagingService {
    private $conn;

    public function __construct($dbConnection) {
        $this->conn = $dbConnection;
        $this->createMessagesTable();
    }

    private function createMessagesTable() {
        $query = "CREATE TABLE IF NOT EXISTS messages (
            id INT PRIMARY KEY AUTO_INCREMENT,
            sender_id INT NOT NULL,
            receiver_id INT NOT NULL,
            parcel_id INT,
            subject VARCHAR(255),
            message TEXT NOT NULL,
            message_type ENUM('text', 'system', 'alert') DEFAULT 'text',
            is_read BOOLEAN DEFAULT FALSE,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (receiver_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (parcel_id) REFERENCES parcels(id) ON DELETE SET NULL,
            INDEX idx_receiver (receiver_id),
            INDEX idx_sender (sender_id),
            INDEX idx_created (created_at)
        )";
        
        $this->conn->query($query);
    }

    public function sendMessage($senderId, $receiverId, $message, $subject = null, $parcelId = null, $messageType = 'text') {
        try {
            $query = "INSERT INTO messages (sender_id, receiver_id, parcel_id, subject, message, message_type, created_at) 
                      VALUES (?, ?, ?, ?, ?, ?, NOW())";
            
            $stmt = $this->conn->prepare($query);
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $this->conn->error);
            }

            $stmt->bind_param("iissss", $senderId, $receiverId, $parcelId, $subject, $message, $messageType);
            
            if ($stmt->execute()) {
                return ['success' => true, 'message_id' => $this->conn->insert_id];
            } else {
                throw new Exception("Execute failed: " . $stmt->error);
            }
        } catch (Exception $e) {
            error_log("Message send error: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function getConversation($userId, $otherUserId, $limit = 50, $offset = 0) {
        try {
            $query = "SELECT m.*, u_sender.full_name as sender_name, u_receiver.full_name as receiver_name
                      FROM messages m
                      LEFT JOIN users u_sender ON m.sender_id = u_sender.id
                      LEFT JOIN users u_receiver ON m.receiver_id = u_receiver.id
                      WHERE (m.sender_id = ? AND m.receiver_id = ?) 
                         OR (m.sender_id = ? AND m.receiver_id = ?)
                      ORDER BY m.created_at DESC
                      LIMIT ? OFFSET ?";
            
            $stmt = $this->conn->prepare($query);
            $stmt->bind_param("iiiii", $userId, $otherUserId, $otherUserId, $userId, $limit, $offset);
            $stmt->execute();
            
            $result = $stmt->get_result();
            $messages = [];
            
            while ($row = $result->fetch_assoc()) {
                $messages[] = $row;
            }
            
            return ['success' => true, 'data' => array_reverse($messages)];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function getUserConversations($userId) {
        try {
            $query = "SELECT DISTINCT 
                        CASE 
                            WHEN sender_id = ? THEN receiver_id 
                            ELSE sender_id 
                        END as other_user_id,
                        u.full_name, u.username, u.role,
                        (SELECT message FROM messages 
                         WHERE (sender_id = ? AND receiver_id = u.id) 
                            OR (sender_id = u.id AND receiver_id = ?)
                         ORDER BY created_at DESC LIMIT 1) as last_message,
                        (SELECT created_at FROM messages 
                         WHERE (sender_id = ? AND receiver_id = u.id) 
                            OR (sender_id = u.id AND receiver_id = ?)
                         ORDER BY created_at DESC LIMIT 1) as last_message_time,
                        (SELECT COUNT(*) FROM messages 
                         WHERE receiver_id = ? AND sender_id = u.id AND is_read = 0) as unread_count
                      FROM messages m
                      LEFT JOIN users u ON (CASE 
                            WHEN sender_id = ? THEN receiver_id 
                            ELSE sender_id 
                        END = u.id)
                      WHERE sender_id = ? OR receiver_id = ?
                      ORDER BY last_message_time DESC";
            
            $stmt = $this->conn->prepare($query);
            $stmt->bind_param("iiiiiiiii", $userId, $userId, $userId, $userId, $userId, $userId, $userId, $userId, $userId);
            $stmt->execute();
            
            $result = $stmt->get_result();
            $conversations = [];
            
            while ($row = $result->fetch_assoc()) {
                if ($row['other_user_id']) {
                    $conversations[] = $row;
                }
            }
            
            return ['success' => true, 'data' => $conversations];
        } catch (Exception $e) {
            error_log("Get conversations error: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function markMessageAsRead($messageId) {
        try {
            $query = "UPDATE messages SET is_read = TRUE WHERE id = ?";
            $stmt = $this->conn->prepare($query);
            $stmt->bind_param("i", $messageId);
            
            return $stmt->execute() ? ['success' => true] : ['success' => false];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function getUnreadMessageCount($userId) {
        try {
            $query = "SELECT COUNT(*) as count FROM messages WHERE receiver_id = ? AND is_read = FALSE";
            $stmt = $this->conn->prepare($query);
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            
            $result = $stmt->get_result();
            $row = $result->fetch_assoc();
            
            return ['success' => true, 'count' => $row['count']];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function searchMessages($userId, $searchTerm) {
        try {
            $searchTerm = "%{$searchTerm}%";
            $query = "SELECT m.*, u_sender.full_name as sender_name
                      FROM messages m
                      LEFT JOIN users u_sender ON m.sender_id = u_sender.id
                      WHERE (m.receiver_id = ? OR m.sender_id = ?)
                      AND (m.message LIKE ? OR m.subject LIKE ? OR u_sender.full_name LIKE ?)
                      ORDER BY m.created_at DESC
                      LIMIT 50";
            
            $stmt = $this->conn->prepare($query);
            $stmt->bind_param("iisss", $userId, $userId, $searchTerm, $searchTerm, $searchTerm);
            $stmt->execute();
            
            $result = $stmt->get_result();
            $messages = [];
            
            while ($row = $result->fetch_assoc()) {
                $messages[] = $row;
            }
            
            return ['success' => true, 'data' => $messages];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
}
?>