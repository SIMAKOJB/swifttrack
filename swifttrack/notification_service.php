<?php
require_once 'config.php';
require_once __DIR__ . '/../PHPMailer-master/src/Exception.php';
require_once __DIR__ . '/../PHPMailer-master/src/PHPMailer.php';
require_once __DIR__ . '/../PHPMailer-master/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

class NotificationService {
    private $conn;
    private $mail;

    public function __construct($dbConnection) {
        $this->conn = $dbConnection;
        $this->initializeMail();
    }

    private function initializeMail() {
        $this->mail = new PHPMailer(true);
        try {
            $this->mail->isSMTP();
            $this->mail->Host = 'smtp.gmail.com';
            $this->mail->SMTPAuth = true;
            $this->mail->Username = 'your-email@gmail.com';
            $this->mail->Password = 'your-app-password';
            $this->mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $this->mail->Port = 587;
            $this->mail->setFrom('noreply@swifttrack.com', 'SwiftTrack');
        } catch (Exception $e) {
            error_log("Mail initialization error: " . $e->getMessage());
        }
    }

    public function createNotification($userId, $type, $title, $message, $relatedId = null, $relatedType = null) {
        try {
            $query = "INSERT INTO notifications (user_id, type, title, message, related_id, related_type, created_at, is_read) 
                      VALUES (?, ?, ?, ?, ?, ?, NOW(), 0)";
            
            $stmt = $this->conn->prepare($query);
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $this->conn->error);
            }

            $stmt->bind_param("isssss", $userId, $type, $title, $message, $relatedId, $relatedType);
            
            if ($stmt->execute()) {
                $notificationId = $this->conn->insert_id;
                $this->broadcastNotification($userId, $type, $title, $message);
                return ['success' => true, 'notification_id' => $notificationId];
            } else {
                throw new Exception("Execute failed: " . $stmt->error);
            }
        } catch (Exception $e) {
            error_log("Notification creation error: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function getNotifications($userId, $limit = 10, $offset = 0) {
        try {
            $query = "SELECT id, type, title, message, is_read, created_at, related_id, related_type 
                      FROM notifications 
                      WHERE user_id = ? 
                      ORDER BY created_at DESC 
                      LIMIT ? OFFSET ?";
            
            $stmt = $this->conn->prepare($query);
            $stmt->bind_param("iii", $userId, $limit, $offset);
            $stmt->execute();
            
            $result = $stmt->get_result();
            $notifications = [];
            
            while ($row = $result->fetch_assoc()) {
                $notifications[] = $row;
            }
            
            return ['success' => true, 'data' => $notifications];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function markAsRead($notificationId) {
        try {
            $query = "UPDATE notifications SET is_read = 1 WHERE id = ?";
            $stmt = $this->conn->prepare($query);
            $stmt->bind_param("i", $notificationId);
            
            return $stmt->execute() ? ['success' => true] : ['success' => false];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function getUnreadCount($userId) {
        try {
            $query = "SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND is_read = 0";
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

    public function sendEmailNotification($email, $subject, $message, $data = []) {
        try {
            $this->mail->addAddress($email);
            $this->mail->isHTML(true);
            $this->mail->Subject = $subject;
            
            $htmlBody = $this->generateEmailTemplate($subject, $message, $data);
            $this->mail->Body = $htmlBody;
            $this->mail->AltBody = strip_tags($htmlBody);
            
            $this->mail->send();
            $this->mail->clearAddresses();
            
            return ['success' => true, 'message' => 'Email sent successfully'];
        } catch (Exception $e) {
            error_log("Email send error: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    private function generateEmailTemplate($subject, $message, $data = []) {
        $html = "<!DOCTYPE html>
        <html>
        <head>
            <style>
                body { font-family: Arial, sans-serif; color: #333; }
                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                .header { background: linear-gradient(135deg, #10b981 0%, #059669 100%); color: white; padding: 20px; border-radius: 8px 8px 0 0; }
                .content { background: #f9fafb; padding: 20px; border-radius: 0 0 8px 8px; }
                .button { display: inline-block; background: #10b981; color: white; padding: 12px 24px; text-decoration: none; border-radius: 6px; margin: 20px 0; }
                .footer { margin-top: 20px; padding-top: 20px; border-top: 1px solid #e5e7eb; font-size: 12px; color: #6b7280; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h2>" . htmlspecialchars($subject) . "</h2>
                </div>
                <div class='content'>
                    <p>" . nl2br(htmlspecialchars($message)) . "</p>";
        
        if (!empty($data)) {
            $html .= "<div style='background: white; padding: 15px; border-radius: 6px; margin: 15px 0;'>";
            foreach ($data as $label => $value) {
                $html .= "<p><strong>" . htmlspecialchars($label) . ":</strong> " . htmlspecialchars($value) . "</p>";
            }
            $html .= "</div>";
        }
        
        $html .= "
                    <div class='footer'>
                        <p>SwiftTrack Courier Services<br>
                        This is an automated message. Please do not reply.</p>
                    </div>
                </div>
            </div>
        </body>
        </html>";
        
        return $html;
    }

    public function notifyParcelStatusChange($parcelId, $oldStatus, $newStatus) {
        try {
            // Get parcel details
            $parcelQuery = "SELECT customer_id, tracking_number FROM parcels WHERE id = ?";
            $parcelStmt = $this->conn->prepare($parcelQuery);
            $parcelStmt->bind_param("i", $parcelId);
            $parcelStmt->execute();
            $parcelResult = $parcelStmt->get_result();
            $parcel = $parcelResult->fetch_assoc();
            
            if (!$parcel) {
                return ['success' => false, 'error' => 'Parcel not found'];
            }
            
            // Get customer email
            $customerQuery = "SELECT email FROM users WHERE id = ?";
            $customerStmt = $this->conn->prepare($customerQuery);
            $customerStmt->bind_param("i", $parcel['customer_id']);
            $customerStmt->execute();
            $customerResult = $customerStmt->get_result();
            $customer = $customerResult->fetch_assoc();
            
            // Create notification
            $title = "Parcel Status Updated";
            $message = "Your parcel {$parcel['tracking_number']} status has been updated to: " . ucfirst($newStatus);
            
            $this->createNotification($parcel['customer_id'], 'parcel_status', $title, $message, $parcelId, 'parcel');
            
            // Send email
            if ($customer && $customer['email']) {
                $this->sendEmailNotification(
                    $customer['email'],
                    $title,
                    $message,
                    [
                        'Tracking Number' => $parcel['tracking_number'],
                        'Previous Status' => ucfirst($oldStatus),
                        'New Status' => ucfirst($newStatus)
                    ]
                );
            }
            
            return ['success' => true];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function broadcastNotification($userId, $type, $title, $message) {
        // Store in Redis or file for real-time broadcast
        $cacheFile = __DIR__ . "/../cache/notifications_{$userId}.json";
        $notifications = [];
        
        if (file_exists($cacheFile)) {
            $notifications = json_decode(file_get_contents($cacheFile), true) ?? [];
        }
        
        array_unshift($notifications, [
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'timestamp' => date('Y-m-d H:i:s')
        ]);
        
        // Keep only last 50 notifications
        $notifications = array_slice($notifications, 0, 50);
        
        @file_put_contents($cacheFile, json_encode($notifications));
    }
}
?>