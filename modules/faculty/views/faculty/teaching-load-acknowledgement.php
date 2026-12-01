<?php
/**
 * Teaching Load Acknowledgement & Request
 */
declare(strict_types=1);

require_once __DIR__ . '/../../../../config/config.php';
require_once __DIR__ . '/../../../../includes/authentication.php';

requireAuth();

$pageTitle    = 'Teaching Load';
$activeModule = 'faculty';
$activePage   = 'teaching-load-workflow';
$breadcrumbs  = [
    ['label' => 'Faculty Management', 'url' => BASE_URL . '/modules/faculty/index.php'],
    ['label' => 'Faculty', 'url' => BASE_URL . '/modules/faculty/users/faculty/index.php'],
    ['label' => 'Teaching Load', 'url' => null],
];

// ==========================================
// HostForge-safe database connection
// ==========================================
$host = getenv('DB_HOST') ?: 'localhost';
$user = getenv('DB_USERNAME') ?: 'root';
$pass = getenv('DB_PASSWORD') ?: '';
$name = getenv('DB_DATABASE') ?: 'faculty_db';
$port = (int)(getenv('DB_PORT') ?: 3306);

try {
    $pdo = new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

// ==========================================
// Toast message
// ==========================================
$message     = '';
$messageType = 'success';
if ($_SERVER['REQUEST_METHOD'] === 'GET' && !empty($_SESSION['flash_message'])) {
    $message     = (string)$_SESSION['flash_message'];
    $messageType = (string)($_SESSION['flash_type'] ?? 'success');
    unset($_SESSION['flash_message'], $_SESSION['flash_type']);
}

// ==========================================
// 1. PROFILE SETUP
// ==========================================
$currentFacultyProfileId = $_SESSION['user']['faculty_profile_id'] ?? null;
$systemUserId            = $_SESSION['user_id'] ?? $_SESSION['user']['id'] ?? null;
$sessionEmail            = $_SESSION['user_email'] ?? $_SESSION['email'] ?? '';

$query  = "SELECT id, faculty_id, first_name, last_name, employment_status, email FROM faculty_profiles WHERE ";
$params = [];
if ($currentFacultyProfileId) {
    $query .= "id = :pid"; $params['pid'] = $currentFacultyProfileId;
} elseif ($systemUserId) {
    $query .= "user_id = :uid"; $params['uid'] = $systemUserId;
} elseif ($sessionEmail) {
    $query .= "LOWER(TRIM(email)) = LOWER(TRIM(:email))"; $params['email'] = $sessionEmail;
} else {
    die("Could not identify faculty profile.");
}
$query .= " LIMIT 1";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$profile = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$profile) {
    die("Faculty profile not found.");
}

// ==========================================
// NEW: RESOLVE THE CORRECT INTEGER FACULTY ID
// (Fixes the Foreign Key Constraint Error)
// ==========================================
$facultyIdToInsert = (int)$profile['faculty_id'];
$checkFac = $pdo->prepare("SELECT faculty_id FROM faculty WHERE faculty_id = ?");
$checkFac->execute([$facultyIdToInsert]);

if ($checkFac->fetchColumn() === false) {
    // If the profile's faculty_id doesn't exist in the faculty table, try matching by employee number (faculty_no)
    $checkFacNo = $pdo->prepare("SELECT faculty_id FROM faculty WHERE faculty_no = ? LIMIT 1");
    $checkFacNo->execute([$profile['faculty_id']]);
    $validId = $checkFacNo->fetchColumn();
    
    if ($validId !== false) {
        $facultyIdToInsert = (int)$validId;
    } else {
        // If that fails, try matching by email
        $profileEmail = $profile['email'] ?? $sessionEmail;
        $checkEmail = $pdo->prepare("SELECT faculty_id FROM faculty WHERE LOWER(email) = LOWER(?) LIMIT 1");
        $checkEmail->execute([$profileEmail]);
        $validId = $checkEmail->fetchColumn();
        
        if ($validId !== false) {
            $facultyIdToInsert = (int)$validId;
        } else {
            die("Your faculty profile is not properly linked to the master faculty record. Please contact the administrator to link your account.");
        }
    }
}

$profileId    = (int)$profile['id'];
$empStatusRaw = strtolower(trim((string)($profile['employment_status'] ?? 'regular')));

$maxAllowedUnits = 24;
if (strpos($empStatusRaw, 'part') !== false) {
    $maxAllowedUnits = 15;
}

// Current active term
$termStmt    = $pdo->query("SELECT term_id, academic_year, semester FROM academic_terms WHERE is_current = 1 LIMIT 1");
$currentTerm = $termStmt->fetch(PDO::FETCH_ASSOC);
$termId      = $currentTerm ? (int)$currentTerm['term_id'] : 1;
$semText     = $currentTerm ? (string)$currentTerm['semester'] : '';
$termLabel   = $currentTerm
    ? $currentTerm['academic_year'] . ' · ' . $semText . (stripos($semText, 'semester') === false ? ' Semester' : '')
    : 'Current Term';

// ==========================================
// 2. HANDLE POST (SUBMIT / ACKNOWLEDGE)
// ==========================================
$selectedUnits = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['action'] ?? '') === 'request_load') {
        try {
            requireCsrf($_POST['csrf_token'] ?? '');
            $selectedUnits = (int)($_POST['requested_units'] ?? 0);

            if ($selectedUnits <= 0) {
                throw new Exception("Please select a valid unit amount.");
            }
            if ($selectedUnits > $maxAllowedUnits) {
                throw new Exception("Your request ({$selectedUnits} units) exceeds your maximum allowed limit of {$maxAllowedUnits} units.");
            }

            // Check if a non-rejected request already exists
            $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM teaching_load_requests WHERE faculty_id = ? AND term_id = ? AND status <> 'Rejected'");
            $checkStmt->execute([$facultyIdToInsert, $termId]);
            if ($checkStmt->fetchColumn() > 0) {
                throw new Exception("You already have a pending or active request for this term.");
            }

            $pdo->beginTransaction();
            
            // 1. Insert into teaching_load_requests
            $insert = $pdo->prepare("INSERT INTO teaching_load_requests (faculty_id, term_id, total_units, status, submitted_at, workflow_stage, faculty_user_id, submitted_by_external_id) VALUES (?, ?, ?, 'Pending', NOW(), 'chair_review', ?, ?)");
            $insert->execute([$facultyIdToInsert, $termId, $selectedUnits, $systemUserId, (string)$systemUserId]);
            $requestId = (int)$pdo->lastInsertId();
            
            // 2. Insert placeholder class schedule
            $scheduleInsert = $pdo->prepare("INSERT INTO class_schedules (term_id, subject_id, faculty_id, section, units, day_pattern, time_start, time_end, status, has_conflict) VALUES (?, 1, ?, 'TBA', ?, NULL, NULL, NULL, 'Proposed', 0)");
            $scheduleInsert->execute([$termId, $facultyIdToInsert, $selectedUnits]);
            $scheduleId = (int)$pdo->lastInsertId();

            // 3. Link schedule to request
            $itemInsert = $pdo->prepare('INSERT INTO teaching_load_request_items (load_request_id, class_schedule_id, created_for_request) VALUES (?, ?, 1)');
            $itemInsert->execute([$requestId, $scheduleId]);

            // 4. Log to workflow history
            $historyInsert = $pdo->prepare('INSERT INTO teaching_load_workflow_history (load_request_id, stage, action, performed_by_external_id, performed_by_role, performed_by_name, remarks) VALUES (?, ?, ?, ?, ?, ?, ?)');
            $historyInsert->execute([$requestId, 'faculty_submission', 'submitted', (string)$systemUserId, 'faculty', $_SESSION['user']['first_name'] ?? 'Faculty', 'Submitted ' . $selectedUnits . ' units for Department Head review.']);

            $pdo->commit();

            $_SESSION['flash_message'] = "Teaching load request of {$selectedUnits} units submitted successfully! Pending Department Head approval.";
            $_SESSION['flash_type']    = 'success';
            header('Location: ' . $_SERVER['REQUEST_URI']);
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $message     = $e->getMessage();
            $messageType = 'danger';
        }
    } elseif (($_POST['action'] ?? '') === 'acknowledge_load') {
        try {
            requireCsrf($_POST['csrf_token'] ?? '');
            $loadId  = (int)$_POST['load_id'];
            
            $pdo->beginTransaction();
            // Advance the workflow stage to completed
            $updStmt = $pdo->prepare("UPDATE teaching_load_requests SET workflow_stage = 'completed', status = 'Approved' WHERE load_request_id = ? AND faculty_id = ? AND workflow_stage = 'faculty_acknowledgement'");
            $updStmt->execute([$loadId, $facultyIdToInsert]);
            
            if ($updStmt->rowCount() > 0) {
                $historyInsert = $pdo->prepare('INSERT INTO teaching_load_workflow_history (load_request_id, stage, action, performed_by_external_id, performed_by_role, performed_by_name, remarks) VALUES (?, ?, ?, ?, ?, ?, ?)');
                $historyInsert->execute([$loadId, 'faculty_acknowledgement', 'faculty_acknowledged', (string)$systemUserId, 'faculty', $_SESSION['user']['first_name'] ?? 'Faculty', 'Acknowledged by faculty.']);
                
                $pdo->commit();
                $_SESSION['flash_message'] = "Teaching load acknowledged successfully!";
                $_SESSION['flash_type']    = 'success';
            } else {
                $pdo->rollBack();
                throw new Exception("This load is not awaiting your acknowledgement or has already been finalized.");
            }
            
            header('Location: ' . $_SERVER['REQUEST_URI']);
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $message     = "Failed to acknowledge: " . $e->getMessage();
            $messageType = 'danger';
        }
    }
}

// ==========================================
// 3. FETCH DATA FOR UI
// ==========================================
$approvedRequests = [];
$pendingRequests  = [];
$approvedUnits    = 0;
$pendingUnits     = 0;
$requestHistory   = [];

try {
    $stmtLoad = $pdo->prepare("
        SELECT load_request_id, total_units, status, workflow_stage, submitted_at
        FROM teaching_load_requests 
        WHERE faculty_id = ? AND term_id = ?
    ");
    $stmtLoad->execute([$facultyIdToInsert, $termId]);
    $myLoad = $stmtLoad->fetchAll(PDO::FETCH_ASSOC);

    foreach ($myLoad as $l) {
        $st = strtolower($l['status']);
        
        if ($st === 'approved' || $st === 'active') {
            $approvedRequests[] = $l;
            $approvedUnits     += (float)$l['total_units'];
        } elseif ($st === 'pending') {
            $pendingRequests[] = $l;
            $pendingUnits     += (float)$l['total_units'];
        }
    }
} catch (Throwable $e) { error_log($e->getMessage()); }

// Full request history
try {
    $historyStmt = $pdo->prepare("
        SELECT r.load_request_id, r.total_units, r.status, r.workflow_stage, r.submitted_at, t.academic_year, t.semester
        FROM teaching_load_requests r
        JOIN academic_terms t ON t.term_id = r.term_id
        WHERE r.faculty_id = ?
        ORDER BY r.submitted_at DESC
        LIMIT 50
    ");
    $historyStmt->execute([$facultyIdToInsert]);
    $requestHistory = $historyStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { error_log($e->getMessage()); }

// Build radio options
$unitOptions = [6, 9, 12, 15, 18, 21, 24];
$unitOptions = array_filter($unitOptions, fn($u) => $u <= $maxAllowedUnits);

require_once __DIR__ . '/../../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../../includes/layout-start.php';
?>

<style>
    .unit-radio-label { display: flex; justify-content: space-between; align-items: center; cursor: pointer; transition: all 0.2s ease; font-weight: 700; color: var(--bs-body-color); }
    .unit-radio-input { display: none; }
    .radio-circle { width: 20px; height: 20px; border-radius: 50%; border: 2px solid var(--bs-secondary-color); display: inline-flex; align-items: center; justify-content: center; margin-right: 0.85rem; background-color: transparent; }
    .unit-radio-input:checked + .unit-radio-label { color: #ffffff !important; }
    .unit-radio-input:checked + .unit-radio-label .radio-circle { border-color: #ffffff; }
    .unit-radio-input:checked + .unit-radio-label .radio-circle::after { content: ''; width: 10px; height: 10px; border-radius: 50%; background-color: #ffffff; display: block; }
    .unit-radio-input:checked + .unit-radio-label .badge { background-color: rgba(255, 255, 255, 0.2) !important; color: #ffffff !important; border-color: rgba(255, 255, 255, 0.4) !important; }
    .unit-option-container { border: 1px solid var(--bs-border-color); border-radius: 0.5rem; background-color: var(--bs-body-bg); transition: all 0.2s ease; margin-bottom: 0.65rem; padding: 0.85rem 1.25rem; }
    .unit-option-container:hover { border-color: var(--bs-primary); }
    .unit-option-container:has(.unit-radio-input:checked) { background-color: var(--bs-primary); border-color: var(--bs-primary); }
</style>

<!-- TOAST NOTIFICATION -->
<div class="toast-container position-fixed bottom-0 end-0 p-3" style="z-index: 1100;">
    <div id="statusToast" class="toast align-items-center text-white border-0 shadow-lg" role="alert" aria-live="assertive" aria-atomic="true" data-bs-delay="5000">
        <div class="d-flex">
            <div class="toast-body d-flex align-items-center gap-2">
                <i id="statusToastIcon" class="fas fa-check-circle fs-5"></i>
                <span id="statusToastMessage"></span>
            </div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
        </div>
    </div>
</div>

<?php renderBreadcrumbs($breadcrumbs); ?>

<div class="container-fluid py-3 px-2 px-md-4">
    <!-- Metric Summary Cards -->
    <div class="row g-3 mb-4">
        <div class="col-12 col-md-4">
            <section class="card stat-card info border shadow-sm position-relative overflow-hidden h-100">
                <div class="position-absolute top-0 start-0 h-100" style="width: 4px; background-color: #0d6efd; z-index: 1;"></div>
                <div class="card-body d-flex align-items-center ps-4">
                    <div class="stat-icon me-3 fs-4"><i class="fas fa-user-tie"></i></div>
                    <div style="min-width: 0;">
                        <h6 class="text-muted mb-0 small text-uppercase fw-bold">Faculty Member</h6>
                        <h4 class="mb-0 fw-bold text-break fs-5"><?= htmlspecialchars($profile['first_name'] . ' ' . $profile['last_name']) ?></h4>
                    </div>
                </div>
            </section>
        </div>
        <div class="col-12 col-md-4">
            <section class="card stat-card warning border shadow-sm position-relative overflow-hidden h-100">
                <div class="position-absolute top-0 start-0 h-100" style="width: 4px; background-color: #f59e0b; z-index: 1;"></div>
                <div class="card-body d-flex align-items-center ps-4">
                    <div class="stat-icon me-3 fs-4"><i class="fas fa-briefcase"></i></div>
                    <div style="min-width: 0;">
                        <h6 class="text-muted mb-0 small text-uppercase fw-bold">Employment Type</h6>
                        <h4 class="mb-0 fw-bold text-break fs-5"><?= htmlspecialchars(ucfirst($empStatusRaw)) ?></h4>
                    </div>
                </div>
            </section>
        </div>
        <div class="col-12 col-md-4">
            <section class="card stat-card success border shadow-sm position-relative overflow-hidden h-100">
                <div class="position-absolute top-0 start-0 h-100" style="width: 4px; background-color: #10b981; z-index: 1;"></div>
                <div class="card-body d-flex align-items-center ps-4">
                    <div class="stat-icon me-3 fs-4"><i class="fas fa-calendar-alt"></i></div>
                    <div style="min-width: 0;">
                        <h6 class="text-muted mb-0 small text-uppercase fw-bold">Semester</h6>
                        <h4 class="mb-0 fw-bold text-break fs-5"><?= htmlspecialchars($termLabel) ?></h4>
                    </div>
                </div>
            </section>
        </div>
    </div>

    <!-- Requested Units Summary Strip -->
    <div class="card border-secondary-subtle shadow-sm rounded-4 mb-4">
        <div class="card-body py-3">
            <div class="row g-3 text-center align-items-center">
                <div class="col-6 col-md-3 border-end border-secondary-subtle">
                    <small class="text-muted text-uppercase fw-bold d-block">Approved Units</small>
                    <span class="fs-3 fw-bold text-success"><?= htmlspecialchars((string)$approvedUnits) ?></span>
                </div>
                <div class="col-6 col-md-3 border-end border-secondary-subtle">
                    <small class="text-muted text-uppercase fw-bold d-block">Pending Units</small>
                    <span class="fs-3 fw-bold text-warning"><?= htmlspecialchars((string)$pendingUnits) ?></span>
                </div>
                <div class="col-6 col-md-3 border-end border-secondary-subtle">
                    <small class="text-muted text-uppercase fw-bold d-block">Total Requested</small>
                    <span class="fs-3 fw-bold text-primary"><?= htmlspecialchars((string)($approvedUnits + $pendingUnits)) ?></span>
                </div>
                <div class="col-6 col-md-3">
                    <small class="text-muted text-uppercase fw-bold d-block">Max Allowed</small>
                    <span class="fs-3 fw-bold"><?= htmlspecialchars((string)$maxAllowedUnits) ?></span>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <!-- Left Column -->
        <div class="col-12 col-lg-7">
            <div class="card bg-body border-secondary-subtle shadow-sm rounded-4 h-100">
                <div class="card-header bg-body-tertiary border-bottom border-secondary-subtle py-3 d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold text-body"><i class="fas fa-check-circle text-success me-2"></i>My Approved Load</h6>
                    <span class="badge bg-success rounded-pill"><?= count($approvedRequests) ?> Requests</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 text-nowrap">
                            <thead class="table-light border-bottom border-secondary-subtle">
                                <tr>
                                    <th class="ps-3">Request Date</th>
                                    <th class="text-center">Units</th>
                                    <th class="text-end pe-3">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($approvedRequests)): ?>
                                    <tr><td colspan="3" class="text-center py-4 text-muted">You have no approved units yet.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($approvedRequests as $req): ?>
                                        <tr>
                                            <td class="ps-3 fw-bold"><?= date('M j, Y', strtotime($req['submitted_at'])) ?></td>
                                            <td class="text-center fw-bold text-primary fs-5"><?= htmlspecialchars((string)$req['total_units']) ?></td>
                                            <td class="text-end pe-3">
                                                <?php if ($req['workflow_stage'] === 'completed'): ?>
                                                    <span class="badge bg-success-subtle text-success border border-success-subtle"><i class="fas fa-check me-1"></i>Acknowledged</span>
                                                <?php elseif ($req['workflow_stage'] === 'faculty_acknowledgement'): ?>
                                                    <form method="POST" class="d-inline">
                                                        <?= csrfField() ?>
                                                        <input type="hidden" name="action" value="acknowledge_load">
                                                        <input type="hidden" name="load_id" value="<?= $req['load_request_id'] ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-success py-1 px-2 fw-semibold">
                                                            <i class="fas fa-signature me-1"></i>Acknowledge
                                                        </button>
                                                    </form>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle"><i class="fas fa-clock me-1"></i>In Progress</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <?php if (!empty($pendingRequests)): ?>
            <div class="card bg-body border-secondary-subtle shadow-sm rounded-4 mt-4">
                <div class="card-header bg-warning-subtle border-bottom border-secondary-subtle py-3">
                    <h6 class="mb-0 fw-bold text-warning-emphasis"><i class="fas fa-clock text-warning me-2"></i>Pending Requests (Awaiting Approval)</h6>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 text-nowrap">
                            <tbody>
                                <?php foreach ($pendingRequests as $req): ?>
                                    <tr>
                                        <td class="ps-3 fw-bold"><?= date('M j, Y', strtotime($req['submitted_at'])) ?></td>
                                        <td class="text-center fw-bold text-primary fs-5"><?= htmlspecialchars((string)$req['total_units']) ?></td>
                                        <td class="text-end pe-3"><span class="badge bg-warning text-dark">Pending</span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- Right Column: Request Form -->
        <div class="col-12 col-lg-5">
            <form method="POST" id="requestForm" class="card bg-body border-secondary-subtle shadow-sm h-100 d-flex flex-column">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="request_load">

                <div class="card-header bg-body-tertiary border-bottom border-secondary-subtle py-3">
                    <h6 class="mb-0 fw-bold text-body"><i class="fas fa-layer-group me-2"></i> Requested Teaching Units</h6>
                </div>

                <div class="card-body p-3 p-md-4 flex-grow-1">
                    <?php foreach ($unitOptions as $units): ?>
                        <?php
                            $badgeHtml = '';
                            if ($units == 18) {
                                $badgeHtml = '<span class="badge text-bg-success">Standard Full-Time</span>';
                            } elseif ($units > 18) {
                                $badgeHtml = '<span class="badge text-bg-danger">Overload</span>';
                            }
                        ?>
                        <div class="unit-option-container">
                            <input type="radio" name="requested_units" id="units_<?= $units ?>" value="<?= $units ?>" class="unit-radio-input" <?= ($selectedUnits === $units) ? 'checked' : '' ?> onchange="enableSubmit()">
                            <label class="unit-radio-label w-100 mb-0" for="units_<?= $units ?>">
                                <div class="d-flex align-items-center">
                                    <span class="radio-circle"></span>
                                    <span><?= $units ?> units</span>
                                </div>
                                <?= $badgeHtml ?>
                            </label>
                        </div>
                    <?php endforeach; ?>

                    <div class="alert bg-body-tertiary border-secondary-subtle text-body mb-0 mt-3 py-2 px-3 fs-7">
                        <i class="fas fa-info-circle me-1"></i> <strong>Note:</strong> Standard full-time teaching load is typically 18 units. Requesting 21 or 24 units is considered an <strong>Overload</strong>.
                    </div>
                </div>

                <div class="card-footer bg-body-tertiary border-top border-secondary-subtle p-3 d-flex justify-content-end">
                    <button type="submit" class="btn btn-primary fw-bold px-4 py-2" id="submitReqBtn" disabled>
                        <i class="fas fa-paper-plane me-2"></i> Submit
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Request History -->
    <div class="card border-secondary-subtle shadow-sm rounded-4 mt-4">
        <div class="card-header bg-body-tertiary border-bottom border-secondary-subtle py-3 d-flex justify-content-between align-items-center">
            <h6 class="mb-0 fw-bold text-body"><i class="fas fa-history me-2"></i>My Request History</h6>
            <span class="badge bg-secondary rounded-pill"><?= count($requestHistory) ?> Entries</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 text-nowrap">
                    <thead class="table-light border-bottom border-secondary-subtle">
                        <tr>
                            <th class="ps-3">Term</th>
                            <th class="text-center">Units</th>
                            <th class="text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($requestHistory)): ?>
                            <tr><td colspan="3" class="text-center py-4 text-muted">You haven't submitted any load requests yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($requestHistory as $r): ?>
                                <?php
                                    $rStatus = strtolower((string)($r['status'] ?? ''));
                                    $badge   = match ($rStatus) {
                                        'approved', 'active' => 'bg-success',
                                        'pending'            => 'bg-warning text-dark',
                                        'rejected'           => 'bg-danger',
                                        default              => 'bg-secondary',
                                    };
                                    $termText  = trim(($r['academic_year'] ?? '') . ' ' . ($r['semester'] ?? ''));
                                    $stageText = ucwords(str_replace('_', ' ', $r['workflow_stage'] ?? ''));
                                ?>
                                <tr>
                                    <td class="ps-3"><?= htmlspecialchars($termText !== '' ? $termText : '—') ?></td>
                                    <td class="text-center fw-bold text-primary fs-5"><?= htmlspecialchars((string)$r['total_units']) ?></td>
                                    <td class="text-center">
                                        <span class="badge <?= $badge ?> text-uppercase"><?= htmlspecialchars($rStatus) ?></span>
                                        <div class="small text-muted mt-1" style="font-size: 0.7rem;"><?= htmlspecialchars($stageText) ?></div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
    const phpMessage  = <?= json_encode($message) ?>;
    const messageType = <?= json_encode($messageType) ?>;

    function showStatusToast() {
        if (!phpMessage || phpMessage.trim() === '') return;
        const toastEl   = document.getElementById('statusToast');
        const toastIcon = document.getElementById('statusToastIcon');
        const toastMsg  = document.getElementById('statusToastMessage');

        toastEl.classList.remove('bg-success', 'bg-danger');
        if (messageType === 'success') {
            toastEl.classList.add('bg-success');
            toastIcon.className = 'fas fa-check-circle fs-5';
        } else {
            toastEl.classList.add('bg-danger');
            toastIcon.className = 'fas fa-exclamation-triangle fs-5';
        }
        toastMsg.textContent = phpMessage;

        if (window.bootstrap && bootstrap.Toast) {
            bootstrap.Toast.getOrCreateInstance(toastEl).show();
        } else {
            toastEl.classList.add('show');
            setTimeout(function () { toastEl.classList.remove('show'); }, 5000);
        }
    }
    window.addEventListener('load', showStatusToast);

    function enableSubmit() {
        const selected = document.querySelector('input[name="requested_units"]:checked');
        document.getElementById('submitReqBtn').disabled = !selected;
    }
    document.addEventListener('DOMContentLoaded', enableSubmit);

    document.getElementById('requestForm').addEventListener('submit', function () {
        setTimeout(function () {
            document.getElementById('submitReqBtn').disabled = true;
        }, 0);
    });
</script>

<?php require_once __DIR__ . '/../../../../includes/layout-end.php'; ?>