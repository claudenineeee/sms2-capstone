<?php
namespace Modules\Faculty\Services;

class SchedulingApiService {
    private $apiUrl;
    private $apiKey;

    public function __construct() {
        // Fetch from HostForge Environment Variables
        $this->apiUrl = getenv('SCHEDULING_API_URL') ?: 'http://localhost/sms2-capstone/modules/scheduling/api';
        $this->apiKey = getenv('SCHEDULING_API_KEY') ?: 'local-dev-key';
    }

    /**
     * Fetch available subjects from the Scheduling module
     */
    public function getAvailableSubjects(): array {
        $endpoint = $this->apiUrl . '/subjects';

        // Initialize cURL
        $ch = curl_init($endpoint);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $this->apiKey,
            'Accept: application/json'
        ]);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10); // 10 second timeout

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        // Handle errors gracefully
        if ($httpCode !== 200 || !$response) {
            error_log("Failed to fetch subjects from Scheduling API. HTTP Code: $httpCode");
            return [];
        }

        $data = json_decode($response, true);
        return $data['subjects'] ?? [];
    }

    /**
     * Example: Notify Scheduling module of an approved load
     */
    public function notifyLoadApproved(int $requestId, int $facultyId): bool {
        $endpoint = $this->apiUrl . '/teaching-load/approved';
        $payload = json_encode([
            'load_request_id' => $requestId,
            'faculty_id' => $facultyId
        ]);

        $ch = curl_init($endpoint);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $this->apiKey,
            'Content-Type: application/json'
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return $httpCode === 200;
    }
}