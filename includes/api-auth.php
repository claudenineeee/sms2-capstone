<?php
/**
 * SMS 2 – API Authentication & Security Middleware
 * File: includes/api-auth.php
 *
 * Exclusively secures FMS REST endpoints for external consumers (CRAD).
 *
 * Security Features:
 *   - Bearer token authentication (HTTP Authorization: Bearer fms_crad_...)
 *   - Never accepts API keys in URL parameters
 *   - SHA-256 hash lookup in database (timing-safe comparison)
 *   - CRAD team scoping & prefix enforcement
 *   - Persistent database-backed Rate Limiting (60 requests/minute)
 *   - HTTPS enforcement in production / HostForge environments
 *   - Strict CORS configuration (no wildcard authorization)
 *   - Clean standard JSON error structures
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once ROOT_PATH . '/config/database.php';

/**
 * Detect whether the current request arrived over HTTPS.
 * Inspects standard server variables and reverse-proxy / HostForge headers.
 */
function smsApiIsHttps(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') {
        return true;
    }
    if (($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '') === 'on') {
        return true;
    }
    if (($_SERVER['SERVER_PORT'] ?? '') === '443') {
        return true;
    }
    return false;
}

/**
 * Detect localhost / development environment.
 */
function smsApiIsLocalhost(): bool
{
    $host = $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '';
    $cleanHost = strtolower(explode(':', $host)[0]);
    return in_array($cleanHost, ['localhost', '127.0.0.1', '::1'], true);
}

/**
 * Send standard CORS headers without wildcard authorization bypass.
 */
function smsApiApplyCors(): void
{
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    $allowedOrigins = [
        'https://hostforgeplatform.cloud',
        'http://localhost',
        'http://127.0.0.1',
    ];

    $extraOrigins = trim((string) sms2_env('CRAD_ALLOWED_ORIGIN', ''));
    if ($extraOrigins !== '') {
        foreach (explode(',', $extraOrigins) as $extraOrigin) {
            $extraOrigin = rtrim(trim($extraOrigin), '/');
            if ($extraOrigin !== '') {
                $allowedOrigins[] = $extraOrigin;
            }
        }
    }

    if ($origin !== '' && (in_array($origin, $allowedOrigins, true) || str_ends_with($origin, '.hostforgeplatform.cloud'))) {
        header("Access-Control-Allow-Origin: {$origin}");
        header('Access-Control-Allow-Credentials: true');
    }

    header('Access-Control-Allow-Methods: GET, OPTIONS');
    header('Access-Control-Allow-Headers: Authorization, Content-Type, Accept');

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}

/**
 * Emit a standard JSON error response and terminate.
 *
 * @param int    $status HTTP status code
 * @param string $error  Short machine-readable error identifier
 * @param string $msg    Human-readable description
 */
function smsApiError(int $status, string $error, string $msg): never
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('X-Content-Type-Options: nosniff');
    }
    echo json_encode([
        'error'   => $error,
        'message' => $msg,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

/**
 * Extract Bearer token from the HTTP Authorization header.
 * Disallows query parameter tokens to prevent leakages in logs.
 */
function smsApiExtractBearerToken(): ?string
{
    $header = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');

    if ($header === '' && function_exists('getallheaders')) {
        $headers = getallheaders();
        if (is_array($headers)) {
            $header = (string) ($headers['Authorization'] ?? $headers['authorization'] ?? '');
        }
    }

    if ($header === '' && function_exists('apache_request_headers')) {
        $headers = apache_request_headers();
        if (is_array($headers)) {
            $header = (string) ($headers['Authorization'] ?? $headers['authorization'] ?? '');
        }
    }

    if ($header !== '' && preg_match('/^\s*Bearer\s+(\S+)\s*$/i', $header, $matches)) {
        return trim($matches[1]);
    }

    return null;
}

/**
 * Validate a Bearer token against the configured CRAD_API_KEY in .env / server env.
 */
function smsApiValidateEnvCradKey(string $rawToken, string $requiredResource = 'faculty'): ?array
{
    $envCradKey = trim((string) sms2_env('CRAD_API_KEY', ''));
    if ($envCradKey === '' || !hash_equals($envCradKey, $rawToken)) {
        return null;
    }

    return [
        'id'        => 0,
        'name'      => 'Environment CRAD Key (.env)',
        'team'      => 'crad',
        'scope'     => "crad:{$requiredResource}",
        'is_active' => 1,
        'source'    => 'env',
    ];
}

/**
 * Ensure the rate limits table exists in the database.
 */
function smsApiEnsureRateLimitTable(PDO $pdo): void
{
    static $ensured = false;
    if ($ensured) {
        return;
    }
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `api_rate_limits` (
                `key_hash`     VARCHAR(64)     NOT NULL,
                `request_count` INT UNSIGNED   NOT NULL DEFAULT 1,
                `window_start` INT UNSIGNED    NOT NULL,
                PRIMARY KEY (`key_hash`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");
        $ensured = true;
    } catch (Throwable) {
        // silent fail fallback
    }
}

/**
 * Check and enforce rate limiting per API key (e.g. 60 requests / minute).
 */
function smsApiCheckRateLimit(PDO $pdo, string $keyHash, int $limit = 60, int $windowSeconds = 60): bool
{
    smsApiEnsureRateLimitTable($pdo);
    $now = time();

    try {
        $stmt = $pdo->prepare('SELECT request_count, window_start FROM api_rate_limits WHERE key_hash = :hash FOR UPDATE');
        $pdo->beginTransaction();
        $stmt->execute([':hash' => $keyHash]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row) {
            $windowStart = (int) $row['window_start'];
            $count       = (int) $row['request_count'];

            if (($now - $windowStart) < $windowSeconds) {
                if ($count >= $limit) {
                    $pdo->rollBack();
                    return false; // Rate limit exceeded
                }
                $update = $pdo->prepare('UPDATE api_rate_limits SET request_count = request_count + 1 WHERE key_hash = :hash');
                $update->execute([':hash' => $keyHash]);
            } else {
                // Reset window
                $update = $pdo->prepare('UPDATE api_rate_limits SET request_count = 1, window_start = :now WHERE key_hash = :hash');
                $update->execute([':now' => $now, ':hash' => $keyHash]);
            }
        } else {
            $insert = $pdo->prepare('INSERT INTO api_rate_limits (key_hash, request_count, window_start) VALUES (:hash, 1, :now)');
            $insert->execute([':hash' => $keyHash, ':now' => $now]);
        }

        $pdo->commit();
        return true;
    } catch (Throwable) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return true; // Fail open to avoid blocking legitimate calls if rate-limiting table locks
    }
}

/**
 * Authenticate CRAD-exclusive requests.
 *
 * Enforces:
 *   1. HTTPS on production domains
 *   2. Valid Bearer token
 *   3. Active status in database
 *   4. Team 'crad' restriction (CRAD-exclusive)
 *   5. Required resource scope ('crad:faculty')
 *   6. Rate limiting
 *
 * @param string $requiredResource The resource being requested (e.g. 'faculty')
 * @return array The authenticated API key record
 */
function smsApiRequireCradKey(string $requiredResource = 'faculty'): array
{
    smsApiApplyCors();

    // 1. Production HTTPS check
    if (!smsApiIsLocalhost() && !smsApiIsHttps()) {
        smsApiError(403, 'forbidden', 'HTTPS is required for production API access.');
    }

    // 2. Extract Bearer Token
    $rawToken = smsApiExtractBearerToken();
    if ($rawToken === null || $rawToken === '') {
        smsApiError(401, 'unauthorized', 'Invalid or missing API key.');
    }

    $pdo = db();
    $hash = hash('sha256', $rawToken);

    // 3a. Environment (.env / HostForge env var) authentication — no api_keys table required
    $envKeyRecord = smsApiValidateEnvCradKey($rawToken, $requiredResource);
    if ($envKeyRecord !== null) {
        if ($pdo && !smsApiCheckRateLimit($pdo, $hash, 60, 60)) {
            smsApiError(429, 'too_many_requests', 'Rate limit exceeded (maximum 60 requests per minute).');
        }
        return $envKeyRecord;
    }

    if (!$pdo) {
        $envConfigured = trim((string) sms2_env('CRAD_API_KEY', '')) !== '';
        if ($envConfigured) {
            smsApiError(401, 'unauthorized', 'Invalid or missing API key.');
        }
        smsApiError(500, 'server_error', 'Database connection unavailable and CRAD_API_KEY is not configured.');
    }

    // 3b. Fallback: Lookup by SHA-256 hash in api_keys table (if table exists)
    try {
        $stmt = $pdo->prepare(
            'SELECT * FROM api_keys
              WHERE key_hash = :hash
              LIMIT 1'
        );
        $stmt->execute([':hash' => $hash]);
        $keyRow = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        if ($e->getCode() === '42S02' || str_contains($e->getMessage(), '1146')) {
            $envConfigured = trim((string) sms2_env('CRAD_API_KEY', '')) !== '';
            if ($envConfigured) {
                smsApiError(401, 'unauthorized', 'Invalid or missing API key.');
            }
            smsApiError(500, 'server_error', 'CRAD API key is not configured. Set CRAD_API_KEY in .env or server environment.');
        }
        throw $e;
    }

    if (!$keyRow) {
        smsApiError(401, 'unauthorized', 'Invalid or missing API key.');
    }

    // 4. Check active and non-expired status
    $isActive = (int) ($keyRow['is_active'] ?? 0) === 1;
    if (!$isActive || !empty($keyRow['revoked_at'])) {
        smsApiError(401, 'unauthorized', 'API key has been revoked or deactivated.');
    }

    if (!empty($keyRow['expires_at']) && strtotime($keyRow['expires_at']) < time()) {
        smsApiError(401, 'unauthorized', 'API key has expired.');
    }

    // 5. CRAD-Exclusive Team Verification
    $team = strtolower(trim((string) ($keyRow['team'] ?? '')));
    if ($team !== 'crad') {
        smsApiError(403, 'forbidden', 'Forbidden: This API key is not authorized for CRAD integrations.');
    }

    // 6. Scope check (must permit requested resource)
    $scopeString = (string) ($keyRow['scope'] ?? '');
    $scopes = array_filter(array_map('trim', explode(',', strtolower($scopeString))));

    $allowedScopes = ["crad:{$requiredResource}", "read:{$requiredResource}", $requiredResource, '*'];
    $hasScope = false;
    foreach ($allowedScopes as $req) {
        if (in_array($req, $scopes, true)) {
            $hasScope = true;
            break;
        }
    }

    if (!$hasScope) {
        smsApiError(403, 'forbidden', "Forbidden: Key does not have permission for resource '{$requiredResource}'.");
    }

    // 7. Rate Limiting Check (60 req/min)
    if (!smsApiCheckRateLimit($pdo, $hash, 60, 60)) {
        smsApiError(429, 'too_many_requests', 'Rate limit exceeded (maximum 60 requests per minute).');
    }

    // 8. Update last_used_at timestamp non-blockingly
    try {
        $pdo->prepare('UPDATE api_keys SET last_used_at = NOW() WHERE id = :id')
            ->execute([':id' => $keyRow['id']]);
    } catch (Throwable) {
        // silent
    }

    return $keyRow;
}
