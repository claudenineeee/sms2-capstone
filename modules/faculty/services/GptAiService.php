<?php
/**
 * GptAiService (Powered by Groq)
 */
declare(strict_types=1);

class GptAiService {
    public const ERR_UNAVAILABLE = 'GPT is currently unavailable or busy. Please try again later.';

    private $apiKey;
    private $apiUrl = 'https://api.groq.com/openai/v1/chat/completions';
    private $model = 'openai/gpt-oss-120b'; 

    public function __construct() {
        $this->apiKey = getenv('GROQ_API_KEY') ?: ($_ENV['GROQ_API_KEY'] ?? '');
    }

    public function generate(string $prompt, int $maxTokens = 2048): array {
        // Retry up to 2 times if Groq returns an empty response
        for ($attempt = 1; $attempt <= 2; $attempt++) {
            $result = $this->callGroq($prompt, $maxTokens);
            
            // If successful AND not empty, return immediately
            if ($result['ok'] && !empty(trim($result['text']))) {
                return $result;
            }
            
            // If it failed, we loop again (unless it's the last attempt)
            if ($attempt < 2) {
                usleep(500000); // Wait 0.5 seconds before retrying
            }
        }

        return ['ok' => false, 'error' => self::ERR_UNAVAILABLE, 'text' => ''];
    }

    private function callGroq(string $prompt, int $maxTokens): array {
        if (empty($this->apiKey)) {
            return ['ok' => false, 'error' => 'API key missing', 'text' => ''];
        }

        $payload = [
            'model' => $this->model,
            'messages' => [
                ['role' => 'user', 'content' => $prompt]
            ],
            'temperature' => 0.4, // Slightly increased to prevent looping/empty responses
            'max_tokens' => $maxTokens,
        ];

        $ch = curl_init($this->apiUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $this->apiKey,
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false); 

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($curlError) {
            return ['ok' => false, 'error' => 'cURL error', 'text' => ''];
        }

        $data = json_decode($response, true);

        if ($httpCode !== 200 || !$data) {
            return ['ok' => false, 'error' => 'API error', 'text' => ''];
        }

        $text = $data['choices'][0]['message']['content'] ?? '';
        
        return ['ok' => true, 'text' => trim($text), 'error' => ''];
    }
}