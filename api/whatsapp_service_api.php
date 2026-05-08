<?php
/**
 * WhatsApp Service API Wrapper
 * Communicates with the standalone Node.js WhatsApp Microservice.
 */

class WhatsAppServiceAPI {
    private $baseUrl = 'http://localhost:3001/api/';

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
        
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            if ($data) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
                curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            }
        }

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
