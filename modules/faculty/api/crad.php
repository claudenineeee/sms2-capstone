<?php
/**
 * SMS 2 - Faculty Management System (FMS)
 * File: modules/faculty/api/crad.php
 *
 * REST API Endpoint exclusively for CRAD to retrieve faculty information.
 *
 * Endpoint:
 *   GET /api/crad.php?resource=faculty&page=1&per_page=50
 *
 * Security:
 *   - HTTP GET method only (405 for others)
 *   - Resource check (404 for non-faculty)
 *   - Bearer token authentication via HTTP Authorization header (401)
 *   - CRAD-exclusive team & scope authorization (403)
 *   - HTTPS enforcement in production (403)
 *   - Rate limiting (429)
 *   - Strict data privacy: ONLY 8 approved fields returned
 */

declare(strict_types=1);

// Prevent HTML error output from polluting the JSON response
error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once __DIR__ . '/../../../config/config.php';
require_once ROOT_PATH . '/includes/api-auth.php';
require_once ROOT_PATH . '/config/database.php';

// 1. Method Validation — Accept GET requests only
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
if ($method !== 'GET') {
    header('Allow: GET');
    smsApiError(405, 'method_not_allowed', 'Unsupported HTTP method. Only GET requests are accepted.');
}

// 2. Resource Validation — Accept 'faculty' only
$resource = trim((string) ($_GET['resource'] ?? ''));
if ($resource !== 'faculty') {
    smsApiError(404, 'not_found', "Unsupported resource '{$resource}'. This endpoint only provides access to 'faculty'.");
}

// 3. Authenticate CRAD Key (Bearer token, active status, team=crad, scope=crad:faculty)
$keyData = smsApiRequireCradKey('faculty');

// 4. Validate and sanitize pagination parameters
$page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
if ($page === false || $page < 1) {
    $page = 1;
}

$perPage = filter_var($_GET['per_page'] ?? 50, FILTER_VALIDATE_INT);
if ($perPage === false || $perPage < 1) {
    $perPage = 50;
} elseif ($perPage > 100) {
    $perPage = 100; // Hard ceiling to prevent database abuse
}

$offset = ($page - 1) * $perPage;

// 5. Connect to database
$pdo = db();
if (!$pdo) {
    smsApiError(500, 'server_error', 'FMS database connection could not be established.');
}

try {
    // Total count for metadata
    $countStmt = $pdo->query('SELECT COUNT(*) FROM faculty_profiles');
    $total = (int) $countStmt->fetchColumn();

    // Retrieve approved faculty records
    $sql = "
        SELECT
            COALESCE(NULLIF(TRIM(fp.faculty_id), ''), CONCAT('F-', LPAD(fp.id, 4, '0'))) AS employee_id,
            COALESCE(fp.first_name, '') AS first_name,
            COALESCE(fp.last_name, '') AS last_name,
            COALESCE(NULLIF(TRIM(fp.email), ''), NULLIF(TRIM(u.email), ''), '') AS email,
            COALESCE(NULLIF(TRIM(fp.designated_department), ''), 'College of Computer Studies') AS department,
            COALESCE(NULLIF(TRIM(fp.position), ''), 'Faculty') AS position,
            LOWER(COALESCE(NULLIF(TRIM(fp.profile_status), ''), NULLIF(TRIM(fp.employment_status), ''), 'active')) AS raw_status,
            COALESCE(fp.updated_at, fp.created_at, NOW()) AS updated_at_raw
        FROM faculty_profiles fp
        LEFT JOIN users u ON u.id = fp.user_id
        ORDER BY fp.id ASC
        LIMIT :limit OFFSET :offset
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Format records strictly adhering to the 8 approved fields
    $data = [];
    foreach ($rows as $r) {
        $st = strtolower(trim((string) $r['raw_status']));
        $statusFormatted = in_array($st, ['active', 'regular', 'approved', 'cleared'], true) ? 'active' : ($st ?: 'active');

        // Format updated_at as ISO 8601 with Asia/Manila offset (+08:00)
        $dt = new DateTime((string) $r['updated_at_raw'], new DateTimeZone('Asia/Manila'));
        $isoDate = $dt->format('Y-m-d\TH:i:sP');

        $data[] = [
            'employee_id' => (string) $r['employee_id'],
            'first_name' => (string) $r['first_name'],
            'last_name' => (string) $r['last_name'],
            'email' => (string) $r['email'],
            'department' => (string) $r['department'],
            'position' => (string) $r['position'],
            'status' => $statusFormatted,
            'updated_at' => $isoDate,
        ];
    }

    // Set JSON headers
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('X-Content-Type-Options: nosniff');
        header('X-Robots-Tag: noindex');
    }

    echo json_encode([
        'data' => $data,
        'meta' => [
            'page' => (int) $page,
            'per_page' => (int) $perPage,
            'total' => (int) $total,
        ],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;

} catch (Throwable $e) {
    error_log('CRAD API Exception: ' . $e->getMessage());
    smsApiError(500, 'server_error', 'An unexpected error occurred while processing the faculty resource.');
}
