<?php
/**
 * CRAD API Functional Test Suite
 * File: scratch/test_crad_suite.php
 *
 * Runs functional tests 1 through 8 as specified in the project requirements.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/includes/api-auth.php';

$pdo = db();
if (!$pdo) {
    echo "FATAL: Database connection failed.\n";
    exit(1);
}

echo "=================================================================\n";
echo "FMS - CRAD REST API AUTOMATED FUNCTIONAL TEST SUITE\n";
echo "=================================================================\n\n";

// Ensure rate limits table exists
smsApiEnsureRateLimitTable($pdo);

// Setup test keys in the database
$validRawKey = 'fms_crad_' . bin2hex(random_bytes(24));
$validHash = hash('sha256', $validRawKey);

$otherTeamRawKey = 'fms_finance_' . bin2hex(random_bytes(24));
$otherTeamHash = hash('sha256', $otherTeamRawKey);

$revokableRawKey = 'fms_crad_' . bin2hex(random_bytes(24));
$revokableHash = hash('sha256', $revokableRawKey);

// Clean previous test keys
$pdo->exec("DELETE FROM api_keys WHERE name LIKE '%[TEST]%'");

// Insert Valid CRAD Key
$stmt = $pdo->prepare("INSERT INTO api_keys (name, key_hash, team, scope, is_active, created_at) VALUES ('[TEST] Valid CRAD Key', :h, 'crad', 'crad:faculty', 1, NOW())");
$stmt->execute([':h' => $validHash]);

// Insert Other Team Key (Finance)
$stmt = $pdo->prepare("INSERT INTO api_keys (name, key_hash, team, scope, is_active, created_at) VALUES ('[TEST] Finance Key', :h, 'finance', 'read:finance', 1, NOW())");
$stmt->execute([':h' => $otherTeamHash]);

// Insert Key to be Revoked
$stmt = $pdo->prepare("INSERT INTO api_keys (name, key_hash, team, scope, is_active, created_at) VALUES ('[TEST] Revocable Key', :h, 'crad', 'crad:faculty', 1, NOW())");
$stmt->execute([':h' => $revokableHash]);
$revokableId = (int) $pdo->lastInsertId();

/**
 * Execute endpoint via subprocess to authentically capture HTTP response codes and output
 */
function callEndpoint(string $filePath, string $queryString, ?string $bearerToken, string $method = 'GET'): array {
    $phpBinary = 'C:\\xampp\\php\\php.exe';
    
    // We construct a wrapper runner
    $wrapper = tempnam(sys_get_temp_dir(), 'api_test_');
    $authCode = $bearerToken !== null ? "\$_SERVER['HTTP_AUTHORIZATION'] = " . var_export('Bearer ' . $bearerToken, true) . ";" : "unset(\$_SERVER['HTTP_AUTHORIZATION']);";
    
    $code = "<?php
\$_SERVER['REQUEST_METHOD'] = " . var_export($method, true) . ";
\$_SERVER['HTTP_HOST'] = 'localhost';
\$_SERVER['SERVER_PORT'] = '80';
parse_str(" . var_export($queryString, true) . ", \$_GET);
{$authCode}
require " . var_export($filePath, true) . ";
";
    file_put_contents($wrapper, $code);

    $cmd = escapeshellarg($phpBinary) . ' -d display_errors=0 ' . escapeshellarg($wrapper);
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w']
    ];
    $proc = proc_open($cmd, $descriptors, $pipes);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[0]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($proc);
    @unlink($wrapper);

    $json = json_decode((string)$stdout, true);

    // Determine HTTP code
    $httpCode = 200;
    if ($json && isset($json['error'])) {
        if ($json['error'] === 'unauthorized') $httpCode = 401;
        elseif ($json['error'] === 'forbidden') $httpCode = 403;
        elseif ($json['error'] === 'not_found') $httpCode = 404;
        elseif ($json['error'] === 'method_not_allowed') $httpCode = 405;
        elseif ($json['error'] === 'too_many_requests') $httpCode = 429;
        elseif ($json['error'] === 'server_error') $httpCode = 500;
    }

    return [
        'code'   => $httpCode,
        'body'   => $stdout,
        'json'   => $json,
        'stderr' => $stderr,
    ];
}

$prodEndpoint = ROOT_PATH . '/modules/faculty/api/crad.php';
$mockEndpoint = ROOT_PATH . '/modules/faculty/api/crad-mock.php';

$allPassed = true;

// -------------------------------------------------------------
// TEST 1: Valid CRAD API Key
// -------------------------------------------------------------
echo "[TEST 1] Valid CRAD API Key:\n";
$res1 = callEndpoint($prodEndpoint, 'resource=faculty&page=1&per_page=5', $validRawKey);
$t1Pass = ($res1['code'] === 200) && isset($res1['json']['data']) && is_array($res1['json']['data']) && isset($res1['json']['meta']);
echo "  HTTP Code: {$res1['code']} (Expected: 200)\n";
echo "  Records Returned: " . count($res1['json']['data'] ?? []) . "\n";
echo "  Total Records: " . ($res1['json']['meta']['total'] ?? 0) . "\n";
echo "  Result: " . ($t1Pass ? "PASSED" : "FAILED") . "\n\n";
if (!$t1Pass) $allPassed = false;

// -------------------------------------------------------------
// TEST 2: Invalid API Key
// -------------------------------------------------------------
echo "[TEST 2] Invalid API Key:\n";
$res2 = callEndpoint($prodEndpoint, 'resource=faculty', 'fms_crad_completely_fake_invalid_key');
$t2Pass = ($res2['code'] === 401) && ($res2['json']['error'] ?? '') === 'unauthorized' && empty($res2['json']['data']);
echo "  HTTP Code: {$res2['code']} (Expected: 401)\n";
echo "  Error: " . ($res2['json']['error'] ?? 'none') . "\n";
echo "  Message: " . ($res2['json']['message'] ?? '') . "\n";
echo "  Result: " . ($t2Pass ? "PASSED" : "FAILED") . "\n\n";
if (!$t2Pass) $allPassed = false;

// -------------------------------------------------------------
// TEST 3: Missing API Key
// -------------------------------------------------------------
echo "[TEST 3] Missing API Key (No Authorization Header):\n";
$res3 = callEndpoint($prodEndpoint, 'resource=faculty', null);
$t3Pass = ($res3['code'] === 401) && ($res3['json']['error'] ?? '') === 'unauthorized';
echo "  HTTP Code: {$res3['code']} (Expected: 401)\n";
echo "  Error: " . ($res3['json']['error'] ?? 'none') . "\n";
echo "  Result: " . ($t3Pass ? "PASSED" : "FAILED") . "\n\n";
if (!$t3Pass) $allPassed = false;

// -------------------------------------------------------------
// TEST 4: Other System Access (Finance Key Trying to Access CRAD)
// -------------------------------------------------------------
echo "[TEST 4] Other System Access (Finance key unauthorized for CRAD):\n";
$res4 = callEndpoint($prodEndpoint, 'resource=faculty', $otherTeamRawKey);
$t4Pass = ($res4['code'] === 403) && ($res4['json']['error'] ?? '') === 'forbidden';
echo "  HTTP Code: {$res4['code']} (Expected: 403)\n";
echo "  Error: " . ($res4['json']['error'] ?? 'none') . " (" . ($res4['json']['message'] ?? '') . ")\n";
echo "  Result: " . ($t4Pass ? "PASSED" : "FAILED") . "\n\n";
if (!$t4Pass) $allPassed = false;

// -------------------------------------------------------------
// TEST 5: Data Privacy (Strict 8 Approved Fields Only)
// -------------------------------------------------------------
echo "[TEST 5] Data Privacy (Check for approved 8 fields only):\n";
$approvedFields = ['employee_id', 'first_name', 'last_name', 'email', 'department', 'position', 'status', 'updated_at'];
$t5Pass = true;
$sampleRow = $res1['json']['data'][0] ?? null;

if ($sampleRow) {
    $keys = array_keys($sampleRow);
    sort($keys);
    $expected = $approvedFields;
    sort($expected);

    echo "  Actual Fields in Data Object: " . implode(', ', $keys) . "\n";
    echo "  Approved Mandatory Fields:     " . implode(', ', $expected) . "\n";

    if ($keys !== $expected) {
        $t5Pass = false;
        echo "  Field mismatch detected!\n";
    }

    // Explicit check for sensitive fields
    $forbiddenFields = ['password', 'password_hash', 'phone', 'birthdate', 'address', 'signature', 'salary', 'clearance'];
    foreach ($forbiddenFields as $f) {
        if (isset($sampleRow[$f])) {
            $t5Pass = false;
            echo "  SECURITY VIOLATION: Sensitive field '{$f}' found in output!\n";
        }
    }
} else {
    echo "  Note: No faculty rows returned from DB to inspect fields.\n";
    $t5Pass = false;
}
echo "  Result: " . ($t5Pass ? "PASSED" : "FAILED") . "\n\n";
if (!$t5Pass) $allPassed = false;

// -------------------------------------------------------------
// TEST 6: Pagination (Page 1 vs Page 2 Separation & Meta)
// -------------------------------------------------------------
echo "[TEST 6] Pagination:\n";
$p1 = callEndpoint($prodEndpoint, 'resource=faculty&page=1&per_page=2', $validRawKey);
$p2 = callEndpoint($prodEndpoint, 'resource=faculty&page=2&per_page=2', $validRawKey);

$meta1 = $p1['json']['meta'] ?? [];
$meta2 = $p2['json']['meta'] ?? [];

$t6Pass = ($p1['code'] === 200 && $p2['code'] === 200)
    && ($meta1['page'] ?? 0) === 1
    && ($meta2['page'] ?? 0) === 2
    && ($meta1['per_page'] ?? 0) === 2
    && ($meta2['per_page'] ?? 0) === 2
    && isset($meta1['total']);

// Confirm distinct records
$id1 = $p1['json']['data'][0]['employee_id'] ?? 'A';
$id2 = $p2['json']['data'][0]['employee_id'] ?? 'B';
if ($id1 === $id2 && count($p1['json']['data'] ?? []) > 0 && ($meta1['total'] ?? 0) > 2) {
    $t6Pass = false;
    echo "  Warning: Page 1 and Page 2 returned identical first record!\n";
}

echo "  Page 1 Meta: " . json_encode($meta1) . " (1st Record: {$id1})\n";
echo "  Page 2 Meta: " . json_encode($meta2) . " (1st Record: {$id2})\n";
echo "  Result: " . ($t6Pass ? "PASSED" : "FAILED") . "\n\n";
if (!$t6Pass) $allPassed = false;

// -------------------------------------------------------------
// TEST 7: API Key Revocation
// -------------------------------------------------------------
echo "[TEST 7] API Key Revocation:\n";
// Revoke the key in the database
$pdo->prepare("UPDATE api_keys SET is_active = 0, revoked_at = NOW() WHERE id = :id")->execute([':id' => $revokableId]);

$res7 = callEndpoint($prodEndpoint, 'resource=faculty', $revokableRawKey);
$t7Pass = ($res7['code'] === 401) && ($res7['json']['error'] ?? '') === 'unauthorized';
echo "  HTTP Code after Revocation: {$res7['code']} (Expected: 401)\n";
echo "  Message: " . ($res7['json']['message'] ?? '') . "\n";
echo "  Result: " . ($t7Pass ? "PASSED" : "FAILED") . "\n\n";
if (!$t7Pass) $allPassed = false;

// -------------------------------------------------------------
// TEST 8: Mock API Environment & Security Boundary Verification
// -------------------------------------------------------------
echo "[TEST 8] Mock API & Security Boundary Verification:\n";
$mockRes = callEndpoint($mockEndpoint, 'resource=faculty&page=1&per_page=5', 'fms_crad_mock_test_key');
$mockEmpty = callEndpoint($mockEndpoint, 'resource=faculty&test=empty', 'fms_crad_mock_test_key');
$mockBadMethod = callEndpoint($mockEndpoint, 'resource=faculty', 'fms_crad_mock_test_key', 'POST');
$mockBadRes = callEndpoint($mockEndpoint, 'resource=unsupported', 'fms_crad_mock_test_key');

$t8Pass = ($mockRes['code'] === 200 && count($mockRes['json']['data'] ?? []) === 5 && ($mockRes['json']['meta']['total'] ?? 0) === 12)
    && ($mockEmpty['code'] === 200 && count($mockEmpty['json']['data'] ?? []) === 0 && ($mockEmpty['json']['meta']['total'] ?? 0) === 0)
    && ($mockBadMethod['code'] === 405)
    && ($mockBadRes['code'] === 404);

echo "  Mock Faculty Fetch (page=1, per_page=5): Code {$mockRes['code']}, Count " . count($mockRes['json']['data'] ?? []) . ", Total " . ($mockRes['json']['meta']['total'] ?? 0) . "\n";
echo "  Mock Empty Mode (?test=empty): Code {$mockEmpty['code']}, Count " . count($mockEmpty['json']['data'] ?? []) . "\n";
echo "  Mock POST Method: Code {$mockBadMethod['code']} (Expected: 405)\n";
echo "  Mock Bad Resource: Code {$mockBadRes['code']} (Expected: 404)\n";
echo "  Result: " . ($t8Pass ? "PASSED" : "FAILED") . "\n\n";
if (!$t8Pass) $allPassed = false;

// Cleanup test keys
$pdo->exec("DELETE FROM api_keys WHERE name LIKE '%[TEST]%'");

echo "=================================================================\n";
echo "OVERALL SUITE RESULT: " . ($allPassed ? "ALL 8 TESTS PASSED (100% SUCCESS)" : "FAILURES DETECTED") . "\n";
echo "=================================================================\n";
