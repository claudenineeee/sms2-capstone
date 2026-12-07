<?php
/**
 * SMS 2 - Faculty Management System (FMS)
 * File: modules/faculty/api/crad-mock.php
 *
 * Dedicated MOCK REST API Endpoint for CRAD integration testing.
 * Strictly isolated from production — uses static mock faculty data.
 *
 * Endpoint:
 *   GET /api/crad-mock.php?resource=faculty&page=1&per_page=5
 *
 * Test modes:
 *   ?resource=faculty&test=empty  -> Simulates empty database response
 */

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once __DIR__ . '/../../../config/config.php';
require_once ROOT_PATH . '/includes/api-auth.php';

// 1. Method Validation — Only GET allowed
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
if ($method !== 'GET') {
    header('Allow: GET');
    smsApiError(405, 'method_not_allowed', 'Unsupported HTTP method. Only GET requests are accepted.');
}

// 2. Resource Validation — Only 'faculty' allowed
$resource = trim((string) ($_GET['resource'] ?? ''));
if ($resource !== 'faculty') {
    smsApiError(404, 'not_found', "Unsupported resource '{$resource}'. This mock endpoint only provides access to 'faculty'.");
}

// 3. Bearer Token Authentication
$rawToken = smsApiExtractBearerToken();
if ($rawToken === null || $rawToken === '') {
    smsApiError(401, 'unauthorized', 'Invalid or missing API key.');
}

// Simulated revoked key test
if ($rawToken === 'fms_crad_revoked_test_key') {
    smsApiError(401, 'unauthorized', 'API key has been revoked or deactivated.');
}

// Simulated invalid key test
if ($rawToken === 'fms_crad_invalid_test_key' || $rawToken === 'invalid_key_12345') {
    smsApiError(401, 'unauthorized', 'Invalid or missing API key.');
}

// Simulated unauthorized other-team key test
if ($rawToken === 'fms_finance_test_key') {
    smsApiError(403, 'forbidden', 'Forbidden: This API key is not authorized for CRAD integrations.');
}

// Verify against .env CRAD_API_KEY or real database if not using the static mock test key
if ($rawToken !== 'fms_crad_mock_test_key' && smsApiValidateEnvCradKey($rawToken, 'faculty') === null) {
    $envConfigured = trim((string) sms2_env('CRAD_API_KEY', '')) !== '';
    $pdo = db();
    if (!$pdo) {
        smsApiError(401, 'unauthorized', 'Invalid or missing API key.');
    }

    try {
        $hash = hash('sha256', $rawToken);
        $stmt = $pdo->prepare('SELECT * FROM api_keys WHERE key_hash = :hash LIMIT 1');
        $stmt->execute([':hash' => $hash]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        if ($e->getCode() === '42S02' || str_contains($e->getMessage(), '1146')) {
            if ($envConfigured) {
                smsApiError(401, 'unauthorized', 'Invalid or missing API key.');
            }
            smsApiError(500, 'server_error', 'CRAD API key is not configured. Set CRAD_API_KEY in .env or server environment.');
        }
        throw $e;
    }

    if (!$row) {
        smsApiError(401, 'unauthorized', 'Invalid or missing API key.');
    }
    if ((int) $row['is_active'] !== 1 || !empty($row['revoked_at'])) {
        smsApiError(401, 'unauthorized', 'API key has been revoked or deactivated.');
    }
    if (strtolower(trim((string) $row['team'])) !== 'crad') {
        smsApiError(403, 'forbidden', 'Forbidden: This API key is not authorized for CRAD integrations.');
    }
}

// 4. Test mode: Empty faculty records
if (($_GET['test'] ?? '') === 'empty') {
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        header('X-FMS-Environment: Mock/Testing');
    }
    echo json_encode([
        'data' => [],
        'meta' => [
            'page'     => 1,
            'per_page' => 50,
            'total'    => 0,
        ],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

// 5. Realistic Mock Faculty Dataset (12 realistic records)
$mockFaculty = [
    [
        'employee_id' => 'F-0012',
        'first_name'  => 'Juan',
        'last_name'   => 'Dela Cruz',
        'email'       => 'juan.delacruz@bcp.edu.ph',
        'department'  => 'College of Computer Studies',
        'position'    => 'Instructor',
        'status'      => 'active',
        'updated_at'  => '2026-11-28T09:30:00+08:00',
    ],
    [
        'employee_id' => 'F-0015',
        'first_name'  => 'Maria',
        'last_name'   => 'Santos',
        'email'       => 'maria.santos@bcp.edu.ph',
        'department'  => 'College of Computer Studies',
        'position'    => 'Assistant Professor',
        'status'      => 'active',
        'updated_at'  => '2026-11-27T14:15:00+08:00',
    ],
    [
        'employee_id' => 'F-0022',
        'first_name'  => 'Roberto',
        'last_name'   => 'Mendoza',
        'email'       => 'roberto.mendoza@bcp.edu.ph',
        'department'  => 'College of Business Administration',
        'position'    => 'Associate Professor',
        'status'      => 'active',
        'updated_at'  => '2026-11-26T11:45:00+08:00',
    ],
    [
        'employee_id' => 'F-0034',
        'first_name'  => 'Clara',
        'last_name'   => 'Reyes',
        'email'       => 'clara.reyes@bcp.edu.ph',
        'department'  => 'College of Education',
        'position'    => 'Professor I',
        'status'      => 'active',
        'updated_at'  => '2026-11-25T16:20:00+08:00',
    ],
    [
        'employee_id' => 'F-0041',
        'first_name'  => 'Joel',
        'last_name'   => 'Cruz',
        'email'       => 'joel.cruz@bcp.edu.ph',
        'department'  => 'College of Criminology',
        'position'    => 'Instructor',
        'status'      => 'active',
        'updated_at'  => '2026-11-24T08:10:00+08:00',
    ],
    [
        'employee_id' => 'F-0050',
        'first_name'  => 'Ana',
        'last_name'   => 'Gonzales',
        'email'       => 'ana.gonzales@bcp.edu.ph',
        'department'  => 'College of Computer Studies',
        'position'    => 'Assistant Professor',
        'status'      => 'active',
        'updated_at'  => '2026-11-23T13:00:00+08:00',
    ],
    [
        'employee_id' => 'F-0063',
        'first_name'  => 'Eduardo',
        'last_name'   => 'Ramos',
        'email'       => 'eduardo.ramos@bcp.edu.ph',
        'department'  => 'College of Hospitality & Tourism Management',
        'position'    => 'Instructor',
        'status'      => 'active',
        'updated_at'  => '2026-11-22T10:30:00+08:00',
    ],
    [
        'employee_id' => 'F-0071',
        'first_name'  => 'Patricia',
        'last_name'   => 'Villanueva',
        'email'       => 'patricia.villanueva@bcp.edu.ph',
        'department'  => 'College of Computer Studies',
        'position'    => 'Associate Professor',
        'status'      => 'active',
        'updated_at'  => '2026-11-21T15:40:00+08:00',
    ],
    [
        'employee_id' => 'F-0085',
        'first_name'  => 'Mark',
        'last_name'   => 'Aquino',
        'email'       => 'mark.aquino@bcp.edu.ph',
        'department'  => 'College of Business Administration',
        'position'    => 'Instructor',
        'status'      => 'active',
        'updated_at'  => '2026-11-20T09:15:00+08:00',
    ],
    [
        'employee_id' => 'F-0092',
        'first_name'  => 'Grace',
        'last_name'   => 'Bautista',
        'email'       => 'grace.bautista@bcp.edu.ph',
        'department'  => 'College of Education',
        'position'    => 'Assistant Professor',
        'status'      => 'active',
        'updated_at'  => '2026-11-19T17:05:00+08:00',
    ],
    [
        'employee_id' => 'F-0104',
        'first_name'  => 'Dennis',
        'last_name'   => 'Castro',
        'email'       => 'dennis.castro@bcp.edu.ph',
        'department'  => 'College of Computer Studies',
        'position'    => 'Instructor',
        'status'      => 'active',
        'updated_at'  => '2026-11-18T11:25:00+08:00',
    ],
    [
        'employee_id' => 'F-0118',
        'first_name'  => 'Lourdes',
        'last_name'   => 'Navarro',
        'email'       => 'lourdes.navarro@bcp.edu.ph',
        'department'  => 'College of Arts and Sciences',
        'position'    => 'Associate Professor',
        'status'      => 'active',
        'updated_at'  => '2026-11-17T14:50:00+08:00',
    ],
];

// 6. Pagination Implementation
$page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
if ($page === false || $page < 1) {
    $page = 1;
}

$perPage = filter_var($_GET['per_page'] ?? 50, FILTER_VALIDATE_INT);
if ($perPage === false || $perPage < 1) {
    $perPage = 50;
} elseif ($perPage > 100) {
    $perPage = 100;
}

$total = count($mockFaculty);
$offset = ($page - 1) * $perPage;
$paginatedData = array_slice($mockFaculty, $offset, $perPage);

// 7. Output Response
if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('X-Content-Type-Options: nosniff');
    header('X-FMS-Environment: Mock/Testing');
}

echo json_encode([
    'data' => $paginatedData,
    'meta' => [
        'page'     => (int) $page,
        'per_page' => (int) $perPage,
        'total'    => (int) $total,
    ],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
exit;
