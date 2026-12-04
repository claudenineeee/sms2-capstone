<?php
/**
 * GptAiService (Powered by Groq)
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/ai.php';

class GptAiService {
    public const ERR_UNAVAILABLE = 'GPT is currently unavailable or busy. Please try again later.';
    public const ERR_MISSING_KEY = 'AI service is not configured yet (missing GROQ_API_KEY in .env or server environment).';

    private string $apiKey;
    private string $apiUrl = 'https://api.groq.com/openai/v1/chat/completions';
    private string $model;

    public function __construct() {
        $key = (string)(ai_config('GROQ_API_KEY', '') ?? '');
        if ($key === '' && function_exists('sms2_env')) {
            $key = (string)(sms2_env('GROQ_API_KEY', '') ?? '');
        }
        $this->apiKey = trim($key);
        $this->model  = trim((string)(ai_config('GROQ_MODEL', 'openai/gpt-oss-120b') ?? 'openai/gpt-oss-120b')) ?: 'openai/gpt-oss-120b';
    }

    public function isConfigured(): bool {
        return $this->apiKey !== '';
    }

    public function generate(string $prompt, int $maxTokens = 2048): array {
        if (!$this->isConfigured()) {
            $this->log('missing_api_key: GROQ_API_KEY is not set.');
            return ['ok' => false, 'error' => self::ERR_MISSING_KEY, 'text' => ''];
        }

        // Retry up to 2 times if Groq returns a transient error or empty response
        for ($attempt = 1; $attempt <= 2; $attempt++) {
            $result = $this->callGroq($prompt, $maxTokens);

            // If successful AND not empty, return immediately
            if ($result['ok'] && !empty(trim($result['text']))) {
                return $result;
            }

            if ($attempt < 2) {
                usleep(500000); // Wait 0.5 seconds before retrying
            }
        }

        return ['ok' => false, 'error' => self::ERR_UNAVAILABLE, 'text' => ''];
    }

    private function callGroq(string $prompt, int $maxTokens): array {
        if (!$this->isConfigured()) {
            return ['ok' => false, 'error' => self::ERR_MISSING_KEY, 'text' => ''];
        }

        $payload = [
            'model' => $this->model,
            'messages' => [
                ['role' => 'user', 'content' => $prompt]
            ],
            'temperature' => 0.4,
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
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

        $response = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($curlError) {
            $this->log('curl_error: ' . $curlError);
            return ['ok' => false, 'error' => 'cURL error', 'text' => ''];
        }

        $data = json_decode((string)$response, true);

        if ($httpCode !== 200 || !is_array($data)) {
            $this->log('http_' . $httpCode . ': ' . substr((string)$response, 0, 300));
            return ['ok' => false, 'error' => 'API error', 'text' => ''];
        }

        $text = (string)($data['choices'][0]['message']['content'] ?? '');
        if (trim($text) === '') {
            $this->log('empty_response: ' . substr((string)$response, 0, 300));
        }

        return ['ok' => true, 'text' => trim($text), 'error' => ''];
    }

    private function log(string $msg): void {
        $dir = dirname(__DIR__, 3) . '/storage/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents(
            $dir . '/ai.log',
            '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL,
            FILE_APPEND
        );
    }
}