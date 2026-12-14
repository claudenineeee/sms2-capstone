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
    $cradRoleCriteria = "
        (
            LOWER(TRIM(COALESCE(fp.specialization_assignment, ''))) IN ('crad officer', 'research coordinator', 'crad personnel', 'crad staff')
            OR LOWER(TRIM(COALESCE(fp.specialization_assignment, ''))) LIKE '%crad%'
            OR LOWER(TRIM(COALESCE(fp.position, ''))) IN ('crad officer', 'research coordinator', 'crad personnel', 'crad staff')
            OR LOWER(TRIM(COALESCE(fp.position, ''))) LIKE '%crad%'
            OR LOWER(TRIM(COALESCE(fp.designated_department, ''))) LIKE '%crad%'
            OR LOWER(TRIM(COALESCE(fp.coordinator_type, ''))) = 'crad'
            OR LOWER(TRIM(COALESCE(CAST(u.role_key AS CHAR), ''))) COLLATE utf8mb4_unicode_ci IN ('crad', 'crad_officer', 'research_coordinator')
            OR LOWER(TRIM(COALESCE(CAST(u.role_key AS CHAR), ''))) COLLATE utf8mb4_unicode_ci LIKE '%crad%'
        )
    ";

    $resolvedEmailExpr = "COALESCE(NULLIF(TRIM(fp.email) COLLATE utf8mb4_unicode_ci, ''), NULLIF(TRIM(CAST(u.email AS CHAR)) COLLATE utf8mb4_unicode_ci, ''), '')";

    $cradJoinAndWhere = "
        FROM faculty_profiles fp
        LEFT JOIN users u
          ON (
              (fp.user_id > 0 AND u.id = fp.user_id)
              OR (
                  (fp.user_id IS NULL OR fp.user_id = 0)
                  AND fp.email IS NOT NULL
                  AND TRIM(fp.email) <> ''
                  AND LOWER(TRIM(CAST(u.email AS CHAR))) COLLATE utf8mb4_unicode_ci = LOWER(TRIM(fp.email)) COLLATE utf8mb4_unicode_ci
              )
          )
        WHERE {$cradRoleCriteria}
          AND LOWER(TRIM(COALESCE(fp.profile_status, ''))) <> 'rejected'
          AND LOWER(TRIM(COALESCE(fp.request_status, ''))) <> 'rejected'
          AND (u.id IS NULL OR LOWER(TRIM(COALESCE(CAST(u.status AS CHAR), ''))) <> 'rejected')
          AND {$resolvedEmailExpr} <> ''
          AND {$resolvedEmailExpr} LIKE '%_@_%._%'
          AND {$resolvedEmailExpr} NOT LIKE '% %'
          AND NOT EXISTS (
              SELECT 1
              FROM faculty_profiles fp2
              LEFT JOIN users u2
                ON (
                    (fp2.user_id > 0 AND u2.id = fp2.user_id)
                    OR (
                        (fp2.user_id IS NULL OR fp2.user_id = 0)
                        AND fp2.email IS NOT NULL
                        AND TRIM(fp2.email) <> ''
                        AND LOWER(TRIM(CAST(u2.email AS CHAR))) COLLATE utf8mb4_unicode_ci = LOWER(TRIM(fp2.email)) COLLATE utf8mb4_unicode_ci
                    )
                )
              WHERE fp2.id < fp.id
                AND LOWER(TRIM(COALESCE(NULLIF(TRIM(fp2.email) COLLATE utf8mb4_unicode_ci, ''), NULLIF(TRIM(CAST(u2.email AS CHAR)) COLLATE utf8mb4_unicode_ci, ''), '')))
                    = LOWER(TRIM({$resolvedEmailExpr}))
                AND (
                    LOWER(TRIM(COALESCE(fp2.specialization_assignment, ''))) IN ('crad officer', 'research coordinator', 'crad personnel', 'crad staff')
                    OR LOWER(TRIM(COALESCE(fp2.specialization_assignment, ''))) LIKE '%crad%'
                    OR LOWER(TRIM(COALESCE(fp2.position, ''))) IN ('crad officer', 'research coordinator', 'crad personnel', 'crad staff')
                    OR LOWER(TRIM(COALESCE(fp2.position, ''))) LIKE '%crad%'
                    OR LOWER(TRIM(COALESCE(fp2.designated_department, ''))) LIKE '%crad%'
                    OR LOWER(TRIM(COALESCE(fp2.coordinator_type, ''))) = 'crad'
                    OR LOWER(TRIM(COALESCE(CAST(u2.role_key AS CHAR), ''))) COLLATE utf8mb4_unicode_ci IN ('crad', 'crad_officer', 'research_coordinator')
                    OR LOWER(TRIM(COALESCE(CAST(u2.role_key AS CHAR), ''))) COLLATE utf8mb4_unicode_ci LIKE '%crad%'
                )
                AND LOWER(TRIM(COALESCE(fp2.profile_status, ''))) <> 'rejected'
                AND LOWER(TRIM(COALESCE(fp2.request_status, ''))) <> 'rejected'
                AND (u2.id IS NULL OR LOWER(TRIM(COALESCE(CAST(u2.status AS CHAR), ''))) <> 'rejected')
          )
    ";

    // Total count for metadata (server-side CRAD-filtered count before pagination)
    $countStmt = $pdo->query("SELECT COUNT(DISTINCT fp.id) {$cradJoinAndWhere}");
    $total = (int) $countStmt->fetchColumn();

    // Retrieve CRAD-only personnel records (CRAD Officer & Research Coordinator)
    $sql = "
        SELECT
            COALESCE(NULLIF(TRIM(fp.faculty_id), ''), CONCAT('F-', LPAD(fp.id, 4, '0'))) AS employee_id,
            COALESCE(fp.first_name, '') AS first_name,
            COALESCE(fp.last_name, '') AS last_name,
            LOWER({$resolvedEmailExpr}) AS email,
            COALESCE(NULLIF(TRIM(fp.designated_department), ''), 'CRAD') AS department,
            CASE
                WHEN LOWER(TRIM(COALESCE(fp.specialization_assignment, ''))) IN ('crad officer', 'research coordinator', 'crad personnel', 'crad staff')
                     OR LOWER(TRIM(COALESCE(fp.specialization_assignment, ''))) LIKE '%crad%' THEN TRIM(fp.specialization_assignment)
                WHEN NULLIF(TRIM(fp.position), '') IS NOT NULL THEN TRIM(fp.position)
                WHEN LOWER(TRIM(COALESCE(CAST(u.role_key AS CHAR), ''))) COLLATE utf8mb4_unicode_ci = 'research_coordinator' THEN 'Research Coordinator'
                WHEN LOWER(TRIM(COALESCE(CAST(u.role_key AS CHAR), ''))) COLLATE utf8mb4_unicode_ci LIKE '%crad%' THEN 'CRAD Officer'
                ELSE 'CRAD Personnel'
            END AS position,
            CASE
                WHEN LOWER(TRIM(COALESCE(fp.profile_status, ''))) IN ('inactive', 'on leave') THEN LOWER(TRIM(fp.profile_status))
                WHEN LOWER(TRIM(COALESCE(CAST(u.status AS CHAR), ''))) = 'active' THEN 'active'
                ELSE LOWER(COALESCE(NULLIF(TRIM(fp.profile_status), ''), NULLIF(TRIM(CAST(u.status AS CHAR)), ''), NULLIF(TRIM(fp.employment_status), ''), 'active'))
            END AS raw_status,
            COALESCE(fp.updated_at, fp.created_at, NOW()) AS updated_at_raw
        {$cradJoinAndWhere}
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
        $resolvedEmail = strtolower(trim((string) ($r['email'] ?? '')));
        if ($resolvedEmail === '' || !filter_var($resolvedEmail, FILTER_VALIDATE_EMAIL)) {
            continue;
        }

        $st = strtolower(trim((string) $r['raw_status']));
        $statusFormatted = in_array($st, ['active', 'regular', 'approved', 'cleared'], true) ? 'active' : ($st ?: 'active');

        // Format updated_at as ISO 8601 with Asia/Manila offset (+08:00)
        $dt = new DateTime((string) $r['updated_at_raw'], new DateTimeZone('Asia/Manila'));
        $isoDate = $dt->format('Y-m-d\TH:i:sP');

        $data[] = [
            'employee_id' => (string) $r['employee_id'],
            'first_name' => (string) $r['first_name'],
            'last_name' => (string) $r['last_name'],
            'email' => $resolvedEmail,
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
