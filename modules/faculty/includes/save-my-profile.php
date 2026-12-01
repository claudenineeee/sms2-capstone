<?php
// Using 3 levels up is correct for this folder structure
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../includes/authentication.php';
require_once __DIR__ . '/../controllers/FacultyController.php';

requireAuth();
header('Content-Type: application/json');

// 1. CSRF Check
if (!isset($_POST['csrf_token']) || !csrfVerify($_POST['csrf_token'])) {
    echo json_encode(['ok' => false, 'error' => 'Security token missing or invalid.']);
    exit;
}

$facultyController = new FacultyController();
$profile = $facultyController->getMyProfile();

if (!$profile) {
    echo json_encode(['ok' => false, 'error' => 'Profile not found.']);
    exit;
}

// 2. Get inputs (Existing)
$email     = filter_var(trim($_POST['email'] ?? ''), FILTER_VALIDATE_EMAIL);
$phone     = trim($_POST['phone'] ?? '');
$address   = trim($_POST['address'] ?? '');
$emName    = trim($_POST['emergency_contact_name'] ?? '');
$emPhone   = trim($_POST['emergency_contact_phone'] ?? '');
$emRel     = trim($_POST['emergency_relationship'] ?? '');

// 3. Get inputs (NEW FIELDS ADDED)
$category     = trim($_POST['specialization_assignment'] ?? '');
$specificRole = trim($_POST['specific_role'] ?? '');
$academicRank = trim($_POST['academic_rank'] ?? '');
$academicTier = trim($_POST['academic_tier'] ?? '');

if (!$email) {
    echo json_encode(['ok' => false, 'error' => 'Please enter a valid email address.']);
    exit;
}

// ==========================================
// HostForge-safe database connection
// ==========================================
$host = getenv('DB_HOST') ?: 'localhost';
$user = getenv('DB_USERNAME') ?: 'root';
$pass = getenv('DB_PASSWORD') ?: '';
$name = getenv('DB_DATABASE') ?: 'faculty_db';
$port = (int)(getenv('DB_PORT') ?: 3306);

try {
    $db = new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    echo json_encode(['ok' => false, 'error' => 'Database connection failed: ' . $e->getMessage()]);
    exit;
}

try {
    $db->beginTransaction();

    // 4. Update faculty_profiles (Includes new fields)
    $stmt = $db->prepare("
        UPDATE faculty_profiles 
        SET email = ?, phone = ?, address = ?, 
            emergency_contact_name = ?, emergency_contact_phone = ?, emergency_relationship = ?,
            specialization_assignment = ?, specific_role = ?, academic_rank = ?, academic_tier = ?
        WHERE id = ?
    ");
    
    $stmt->execute([
        $email, $phone, $address, 
        $emName, $emPhone, $emRel, 
        $category, $specificRole, $academicRank, $academicTier,
        $profile['id'] // The profile ID
    ]);

    // 5. If email changed, update the CORE user table (users table)
    $emailChanged = ($email !== $profile['email']);
    if ($emailChanged) {
        if (function_exists('db')) {
            $coreDb = db(); // Using the main DB helper if it exists
            if ($coreDb && !empty($profile['user_id'])) {
                $stmtUser = $coreDb->prepare("UPDATE users SET username = ?, email = ? WHERE id = ?");
                $stmtUser->execute([$email, $email, $profile['user_id']]);
            }
        }
    }

    $db->commit();
    echo json_encode(['ok' => true, 'email_changed' => $emailChanged]);

} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    error_log('Save profile failed: ' . $e->getMessage());
    echo json_encode(['ok' => false, 'error' => 'Database error: ' . $e->getMessage()]);
}