<?php
/**
 * WhatsApp Service API Wrapper
 * Communicates with the standalone Node.js WhatsApp Microservice.
 */

class WhatsAppServiceAPI {
    private $baseUrl;
    private $apiKey;

    public function __construct($apiKey = null) {
        // Full URL override (e.g., https://wa.qualifiedflow.com/api/)
        if ($fullUrl = getenv('WA_SERVICE_URL')) {
            $this->baseUrl = rtrim($fullUrl, '/') . '/';
        } else {
            // Docker/Local fallback
            $host = getenv('WA_SERVICE_HOST') ?: 'localhost';
            $this->baseUrl = "http://{$host}:3001/api/";
        }
        $this->apiKey = $apiKey;
    }

    /**
     * Set the incoming message webhook URL
     */
    public function setWebhook($tenantId, $url) {
        return $this->request("{$tenantId}/webhook", 'POST', [
            'url' => $url
        ]);
    }

    /**
     * Check connection status and get QR if needed
     */
    public function getStatus($tenantId) {
        return $this->request("{$tenantId}/status");
    }

    /**
     * Send a WhatsApp message
     */
    public function sendMessage($tenantId, $number, $message) {
        return $this->request("{$tenantId}/send", 'POST', [
            'number' => $number,
            'message' => $message
        ]);
    }

    /**
     * Broadcast a message to multiple numbers
     */
    public function broadcast($tenantId, $contacts, $message) {
        return $this->request("{$tenantId}/broadcast", 'POST', [
            'contacts' => $contacts,
            'message' => $message
        ]);
    }

    /**
     * Logout / Reset session
     */
    public function logout($tenantId) {
        return $this->request("{$tenantId}/logout", 'POST');
    }

    private function request($endpoint, $method = 'GET', $data = null) {
        $url = $this->baseUrl . $endpoint;
        $ch = curl_init($url);
        
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        
        $headers = [
            "x-api-key: {$this->apiKey}"
        ];
        
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            if ($data) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
                $headers[] = 'Content-Type: application/json';
            }
        }

        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false) {
            return [
                'success' => false,
                'error' => 'Communication failure with WhatsApp service'
            ];
        }

        $decoded = json_decode($response, true);
        if ($httpCode >= 400) {
            return [
                'success' => false,
                'error' => $decoded['error'] ?? 'Service error',
                'details' => $decoded
            ];
        }

        return [
            'success' => true,
            'data' => $decoded
        ];
    }
}
