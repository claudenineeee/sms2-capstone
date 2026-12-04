<?php
/**
 * AI config — loads .env and environment values for the AI service.
 * Never expose keys to the frontend.
 */
if (!function_exists('ai_load_env')) {
    function ai_load_env(): array {
        static $env = null;
        if ($env !== null) return $env;

        $env = [];
        // ai.php lives at: modules/faculty/config/ai.php
        // dirname(__DIR__, 3) climbs: config -> faculty -> modules -> sms2-capstone
        $rootDir = dirname(__DIR__, 3);
        $candidates = [
            $rootDir . '/.env',
            $rootDir . '/config/.env',
            $rootDir . '/modules/faculty/hostforge_db/primary-db (2).env',
        ];

        foreach ($candidates as $envPath) {
            if (!is_file($envPath) || !is_readable($envPath)) continue;
            $lines = @file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if ($lines === false) continue;
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === '#') continue;
                if (!str_contains($line, '=')) continue;
                [$k, $v] = explode('=', $line, 2);
                $k = trim($k);
                if (!array_key_exists($k, $env)) {
                    $env[$k] = trim($v, " \t\n\r\0\x0B\"'");
                }
            }
        }

        return $env;
    }
}

if (!function_exists('ai_config')) {
    function ai_config(string $key, ?string $default = null): ?string {
        $val = getenv($key);
        if ($val !== false && $val !== '') {
            return (string) $val;
        }
        if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
            return (string) $_ENV[$key];
        }
        if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') {
            return (string) $_SERVER[$key];
        }
        $env = ai_load_env();
        return isset($env[$key]) && $env[$key] !== '' ? $env[$key] : $default;
    }
}