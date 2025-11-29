<?php
require_once 'config.php';

// WebSocket server for real-time functionality
class RealtimeServer {
    private $server;
    private $clients;
    
    public function __construct($host = 'localhost', $port = 8080) {
        $this->clients = new \SplObjectStorage;
        $this->server = new \React\Socket\SocketServer("$host:$port");
        
        echo "Realtime server running on $host:$port\n";
        
        $http = new \React\Http\HttpServer(function (\Psr\Http\Message\ServerRequestInterface $request) {
            return new \React\Http\Message\Response(
                200,
                ['Content-Type' => 'text/plain'],
                "SwiftTrack Realtime Server\n"
            );
        });
        
        $http->listen($this->server);
        
        $this->setupWebSocket();
    }
    
    private function setupWebSocket() {
        $webSocket = new \Ratchet\WebSocket\WsServer(
            new class($this) implements \Ratchet\MessageComponentInterface {
                private $realtimeServer;
                
                public function __construct($realtimeServer) {
                    $this->realtimeServer = $realtimeServer;
                }
                
                public function onOpen(\Ratchet\ConnectionInterface $conn) {
                    $this->realtimeServer->clients->attach($conn);
                    echo "New connection: {$conn->resourceId}\n";
                }
                
                public function onMessage(\Ratchet\ConnectionInterface $from, $msg) {
                    $data = json_decode($msg, true);
                    
                    switch ($data['type']) {
                        case 'join_customer':
                            $from->customer_id = $data['user_id'];
                            break;
                        case 'courier_location_update':
                            $this->broadcastToCustomers($data);
                            break;
                        case 'package_status_update':
                            $this->broadcastToInterestedUsers($data);
                            break;
                    }
                }
                
                public function onClose(\Ratchet\ConnectionInterface $conn) {
                    $this->realtimeServer->clients->detach($conn);
                    echo "Connection closed: {$conn->resourceId}\n";
                }
                
                public function onError(\Ratchet\ConnectionInterface $conn, \Exception $e) {
                    echo "Error: {$e->getMessage()}\n";
                    $conn->close();
                }
                
                private function broadcastToCustomers($data) {
                    foreach ($this->realtimeServer->clients as $client) {
                        if (isset($client->customer_id)) {
                            $client->send(json_encode($data));
                        }
                    }
                }
                
                private function broadcastToInterestedUsers($data) {
                    foreach ($this->realtimeServer->clients as $client) {
                        $client->send(json_encode($data));
                    }
                }
            }
        );
        
        new \Ratchet\Server\IoServer($webSocket, $this->server);
    }
}

// Start server if run directly
if (php_sapi_name() === 'cli') {
    $server = new RealtimeServer();
}
?>