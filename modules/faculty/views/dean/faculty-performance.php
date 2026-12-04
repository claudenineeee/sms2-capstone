<?php
/**
 * SMS 2 - Dean - Faculty Performance
 * Single-view layout aligned with Department Head Faculty Performance,
 * using FacultyModel's faculty_profiles -> faculty -> evaluations join
 * and scoped by Dean RBAC (getDeanAssignedDepartments).
 */
require_once __DIR__ . '/../../../../config/config.php';
require_once __DIR__ . '/../../../../includes/authentication.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../controllers/FacultyController.php';
require_once __DIR__ . '/../../includes/dean_rbac.php';

requireAuth();

/* ============================================================
   DEAN RBAC
   ============================================================ */
$userId              = $_SESSION['user_id'] ?? ($_SESSION['external_user_id'] ?? null);
$deanDepartments     = array_values(array_map('intval', getDeanAssignedDepartments($userId)));
$deanDepartmentNames = getDeanDepartmentNames($deanDepartments);
$hasDeanDepartments  = !empty($deanDepartments);

/* ============================================================
   DATABASE — PREFER facultyDb() LIKE FacultyModel
   ============================================================ */
$pdo = null;
try {
    if (function_exists('facultyDb') && facultyDb() instanceof PDO) {
        $pdo = facultyDb();
    } elseif (function_exists('db') && db() instanceof PDO) {
        $pdo = db();
    } else {
        $host = getenv('DB_HOST')     ?: 'localhost';
        $user = getenv('DB_USERNAME') ?: 'root';
        $pass = getenv('DB_PASSWORD') !== false ? getenv('DB_PASSWORD') : '';
        $name = getenv('DB_DATABASE') ?: (defined('DB_NAME') ? DB_NAME : 'sms2_db');
        $port = (int) (getenv('DB_PORT') ?: 3306);
        $dsn  = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";

        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
} catch (Throwable $e) {
    error_log('Dean faculty performance DB connection failed: ' . $e->getMessage());
    $pdo = null;
}

/* ============================================================
   LOAD & COMPUTE FACULTY PERFORMANCE (DEAN RBAC SCOPED)
   Matches FacultyModel's join & 50% Student / 30% Peer / 20% DeptHead weighting.
   ============================================================ */
$loadError   = null;
$facultyRows = [];

// Build lookup tokens (IDs, codes, names) for each assigned Dean department
$deptTokens  = [];
$deptCodeMap = [];
foreach ($deanDepartments as $did) {
    $deptTokens[$did] = [(string) $did];
    if (!empty($deanDepartmentNames[$did])) {
        $deptTokens[$did][] = strtolower(trim((string) $deanDepartmentNames[$did]));
        $deptCodeMap[$did]  = (string) $deanDepartmentNames[$did];
    } else {
        $deptCodeMap[$did] = 'Department #' . $did;
    }
}

$summary = [
    'top_performers'  => 0,
    'dept_avg'        => '0.0',
    'total_evaluated' => 0,
    'total_faculty'   => 0,
];
$topPerformers = [];

if ($hasDeanDepartments && $pdo instanceof PDO) {
    try {
        // Map departments table codes/names so 'BSIT' or dept_id=1 resolves cleanly
        try {
            $deptStmt = $pdo->query("SELECT department_id, code, name FROM departments");
            foreach ($deptStmt->fetchAll(PDO::FETCH_ASSOC) as $dRow) {
                $did = (int) $dRow['department_id'];
                if (isset($deptTokens[$did])) {
                    if (!empty($dRow['code'])) {
                        $deptTokens[$did][] = strtolower(trim((string) $dRow['code']));
                    }
                    if (!empty($dRow['name'])) {
                        $deptTokens[$did][] = strtolower(trim((string) $dRow['name']));
                        $deptCodeMap[$did]  = (string) $dRow['name'];
                    } elseif (!empty($dRow['code'])) {
                        $deptCodeMap[$did]  = (string) $dRow['code'];
                    }
                    $deptTokens[$did] = array_values(array_unique($deptTokens[$did]));
                }
            }
        } catch (Throwable $ignored) {
            // departments table may not exist or may use different columns; continue safely
        }

        // Also map f.department_id -> designated_department strings from existing data
        // so rows with department_id=1 and designated_department='BSIT' align both ways
        $sql = "
            SELECT
                fp.id,
                fp.faculty_id AS profile_faculty_no,
                fp.first_name,
                fp.last_name,
                fp.position,
                fp.designated_department,
                f.faculty_id AS linked_faculty_id,
                f.department_id AS f_dept_id,
                AVG(CASE WHEN e.source_type = 'Student'  THEN e.composite_score END) AS student_score,
                AVG(CASE WHEN e.source_type = 'Peer'     THEN e.composite_score END) AS peer_score,
                AVG(CASE WHEN e.source_type = 'DeptHead' THEN e.composite_score END) AS teaching_score
            FROM faculty_profiles fp
            LEFT JOIN faculty f ON f.faculty_id = (
                SELECT f2.faculty_id
                FROM faculty f2
                WHERE (fp.email IS NOT NULL AND fp.email <> '' AND f2.email = fp.email)
                   OR f2.faculty_no = fp.faculty_id
                ORDER BY (fp.email IS NOT NULL AND fp.email <> '' AND f2.email = fp.email) DESC
                LIMIT 1
            )
            LEFT JOIN evaluations e ON e.faculty_id = f.faculty_id
            GROUP BY fp.id, fp.faculty_id, fp.first_name, fp.last_name, fp.position, fp.designated_department, f.faculty_id, f.department_id
            ORDER BY fp.last_name ASC, fp.first_name ASC
        ";

        $stmt = $pdo->query($sql);
        $rawRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Learn any designated_department strings associated with f.department_id
        foreach ($rawRows as $r) {
            $fDeptId      = (int) ($r['f_dept_id'] ?? 0);
            $rawDeptLower = strtolower(trim((string) ($r['designated_department'] ?? '')));
            if ($fDeptId > 0 && $rawDeptLower !== '' && isset($deptTokens[$fDeptId])) {
                if (!in_array($rawDeptLower, $deptTokens[$fDeptId], true)) {
                    $deptTokens[$fDeptId][] = $rawDeptLower;
                }
            }
        }

        foreach ($rawRows as $r) {
            $matchedDeptId = null;
            $rawDeptLower  = strtolower(trim((string) ($r['designated_department'] ?? '')));
            $fDeptId       = (int) ($r['f_dept_id'] ?? 0);

            foreach ($deptTokens as $did => $tokens) {
                if ($fDeptId > 0 && $fDeptId === $did) {
                    $matchedDeptId = $did;
                    break;
                }
                if ($rawDeptLower !== '' && in_array($rawDeptLower, $tokens, true)) {
                    $matchedDeptId = $did;
                    break;
                }
            }

            if ($matchedDeptId === null) {
                continue;
            }

            $studentScore  = $r['student_score']  !== null ? (float) $r['student_score']  : null;
            $peerScore     = $r['peer_score']     !== null ? (float) $r['peer_score']     : null;
            $teachingScore = $r['teaching_score'] !== null ? (float) $r['teaching_score'] : null;

            $weights = [];
            if ($studentScore  !== null) $weights['student']  = 0.5;
            if ($peerScore     !== null) $weights['peer']     = 0.3;
            if ($teachingScore !== null) $weights['teaching'] = 0.2;

            $overall = null;
            if (!empty($weights)) {
                $wSum = array_sum($weights);
                $acc  = 0.0;
                if (isset($weights['student']))  $acc += $studentScore  * ($weights['student']  / $wSum);
                if (isset($weights['peer']))     $acc += $peerScore     * ($weights['peer']     / $wSum);
                if (isset($weights['teaching'])) $acc += $teachingScore * ($weights['teaching'] / $wSum);
                $overall = round($acc, 2);
            }

            $fullName  = trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? '')) ?: '—';
            $deptLabel = $deptCodeMap[$matchedDeptId] ?? ($r['designated_department'] ?: '—');

            $facultyRows[] = [
                'id'             => (int) $r['id'],
                'faculty_no'     => (string) ($r['profile_faculty_no'] ?? ''),
                'full_name'      => $fullName,
                'position'       => (string) ($r['position'] ?? 'Faculty'),
                'department_id'  => $matchedDeptId,
                'dept_name'      => $deptLabel,
                'overall'        => $overall,
                'teaching_score' => $teachingScore,
                'peer_score'     => $peerScore,
                'student_score'  => $studentScore,
            ];
        }

        // Compute summary metrics & top performers across the Dean's assigned departments
        $fullyEvaluated = array_filter($facultyRows, fn($row) =>
            $row['student_score'] !== null && $row['peer_score'] !== null && $row['teaching_score'] !== null
        );
        $evaluated = array_filter($facultyRows, fn($row) => $row['overall'] !== null);

        $deptAvg = 0.0;
        if (!empty($evaluated)) {
            $deptAvg = array_sum(array_column($evaluated, 'overall')) / count($evaluated);
        }

        $top = array_filter($evaluated, fn($row) => $row['overall'] >= 4.5);
        usort($top, fn($a, $b) => $b['overall'] <=> $a['overall']);
        $topPerformers = array_slice(array_values($top), 0, 6);

        $summary = [
            'total_evaluated' => count($fullyEvaluated),
            'total_faculty'   => count($facultyRows),
            'dept_avg'        => number_format($deptAvg, 1),
            'top_performers'  => count($top),
        ];
    } catch (Throwable $e) {
        error_log('Dean faculty performance load failed: ' . $e->getMessage());
        $loadError = 'Some data could not be loaded. Try again later.';
    }
}

$assignedDeptDisplay = !empty($deanDepartments)
    ? implode(', ', array_map(fn($did) => $deptCodeMap[$did] ?? ('Department #' . $did), $deanDepartments))
    : 'Assigned Department(s)';

/* ============================================================
   PAGE CONFIG
   ============================================================ */
$pageTitle    = 'Faculty Performance';
$activeModule = 'faculty';
$activePage   = 'faculty-performance';
$breadcrumbs  = [
    ['label' => 'Dean', 'url' => null],
    ['label' => 'Faculty Performance', 'url' => null],
];

require_once __DIR__ . '/../../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../../includes/layout-start.php';
?>

<?php renderBreadcrumbs($breadcrumbs); ?>

<style>
    #aiModalBody .ai-insight-text {
        font-size: 14px;
        line-height: 1.65;
        color: var(--bs-body-color);
        white-space: pre-wrap;
    }
    .fp-avatar-sm {
        width: 34px;
        height: 34px;
        border-radius: 50%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: rgba(13, 110, 253, 0.12);
        color: #0d6efd;
        font-weight: 700;
        font-size: 0.78rem;
        flex-shrink: 0;
    }
</style>

<div class="container-fluid px-3 px-md-4 px-lg-5 py-4" id="deanFpPage">

    <?php if (!$hasDeanDepartments): ?>
        <div class="card border shadow-sm">
            <div class="card-body text-center py-5">
                <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-3"
                     style="width:84px;height:84px;background:rgba(100,116,139,0.10);color:#64748b;font-size:2.2rem;">
                    <i class="fas fa-building-circle-xmark"></i>
                </div>
                <h4 class="fw-bold mb-2 text-body-emphasis">No departments assigned</h4>
                <p class="text-body-secondary mb-0" style="max-width:420px;margin:0 auto;">
                    Your account doesn't have any department access yet. Contact your administrator
                    to assign you one or more departments.
                </p>
            </div>
        </div>
        <?php require_once __DIR__ . '/../../../../includes/layout-end.php'; exit; ?>
    <?php endif; ?>

    <?php if ($loadError): ?>
        <div class="alert alert-warning d-flex align-items-center gap-2 mb-3" role="alert">
            <i class="fas fa-triangle-exclamation"></i>
            <div><?= htmlspecialchars($loadError, ENT_QUOTES, 'UTF-8') ?></div>
        </div>
    <?php endif; ?>

    <!-- Page Header -->
    <div class="page-header d-flex justify-content-between align-items-start flex-wrap gap-2 mb-4">
        <div>
            <h1 class="h4 h3-md fw-bold mb-1">
                <i class="fas fa-chalkboard-teacher text-sms-primary me-2"></i> Faculty Performance
            </h1>
            <p class="text-muted mb-0">
                Showing faculty assigned to <strong><?= htmlspecialchars($assignedDeptDisplay, ENT_QUOTES, 'UTF-8') ?></strong>
            </p>
            <small class="text-muted">Overall = 50% Student + 30% Peer + 20% Department Head</small>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-2"
                    id="aiDeptSummaryBtn">
                <i class="fas fa-wand-magic-sparkles"></i>
                <span>AI Department Summary</span>
            </button>
        </div>
    </div>

    <!-- Metric Summary Cards -->
    <div class="row g-3 mb-4">
        <div class="col-12 col-md-4">
            <section class="card stat-card warning border shadow-sm position-relative h-100">
                <div class="card-body d-flex align-items-center">
                    <div class="stat-icon me-3 text-warning fs-4"><i class="fas fa-trophy"></i></div>
                    <div>
                        <h6 class="text-muted mb-0 small text-uppercase fw-bold">Top Performers</h6>
                        <h4 class="mb-0 fw-bold" id="kpiTopPerformers"><?= (int) $summary['top_performers'] ?></h4>
                        <small class="text-success fw-semibold" style="font-size: 0.75rem;">
                            <i class="fas fa-star me-1"></i>Rating ≥ 4.5
                        </small>
                    </div>
                </div>
            </section>
        </div>

        <div class="col-12 col-md-4">
            <section class="card stat-card success border shadow-sm position-relative h-100">
                <div class="card-body d-flex align-items-center">
                    <div class="stat-icon me-3 text-success fs-4"><i class="fas fa-chart-line"></i></div>
                    <div>
                        <h6 class="text-muted mb-0 small text-uppercase fw-bold">Dept Average</h6>
                        <h4 class="mb-0 fw-bold" id="kpiDeptAvg"><?= htmlspecialchars($summary['dept_avg'], ENT_QUOTES, 'UTF-8') ?></h4>
                        <small class="text-success fw-semibold" style="font-size: 0.75rem;">
                            <i class="fas fa-arrow-trend-up me-1"></i>Overall Score
                        </small>
                    </div>
                </div>
            </section>
        </div>

        <div class="col-12 col-md-4">
            <section class="card stat-card info border shadow-sm position-relative h-100">
                <div class="card-body d-flex align-items-center">
                    <div class="stat-icon me-3 text-info fs-4"><i class="fas fa-user-check"></i></div>
                    <div>
                        <h6 class="text-muted mb-0 small text-uppercase fw-bold">Fully Evaluated</h6>
                        <h4 class="mb-0 fw-bold" id="kpiFullyEvaluated">
                            <?= (int) $summary['total_evaluated'] ?> <span class="text-muted fs-6 fw-normal">/ <?= (int) $summary['total_faculty'] ?></span>
                        </h4>
                        <small class="text-success fw-semibold" style="font-size: 0.75rem;">
                            <i class="fas fa-check-circle me-1"></i>All 3 sources complete
                        </small>
                    </div>
                </div>
            </section>
        </div>
    </div>

    <!-- Top Performers List -->
    <div class="card border shadow-sm p-3 bg-body mb-4">
        <h6 class="fw-bold mb-3">
            <i class="fas fa-trophy text-warning me-1"></i> Top Performers
            <span class="text-muted fw-normal small">(Rating ≥ 4.5)</span>
        </h6>
        <div class="d-flex flex-wrap gap-3" id="topPerformersContainer">
            <?php if (!empty($topPerformers)): ?>
                <?php foreach ($topPerformers as $top): ?>
                    <div class="card border p-3 text-center shadow-xs" style="min-width: 155px;">
                        <div class="mb-2"><i class="fas fa-user-circle fa-2x text-primary"></i></div>
                        <div class="fw-bold small text-truncate" style="max-width: 135px;" title="<?= htmlspecialchars($top['full_name'], ENT_QUOTES, 'UTF-8') ?>">
                            <?= htmlspecialchars($top['full_name'], ENT_QUOTES, 'UTF-8') ?>
                        </div>
                        <div class="text-muted text-truncate" style="font-size: 0.7rem; max-width: 135px;">
                            <?= htmlspecialchars($top['dept_name'], ENT_QUOTES, 'UTF-8') ?>
                        </div>
                        <div class="text-success fw-bold mt-1">
                            <?= number_format((float) $top['overall'], 1) ?> <i class="fas fa-arrow-up small"></i>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="card border p-3 text-center shadow-xs text-muted" style="min-width: 155px;">
                    <div class="mb-2"><i class="fas fa-user-circle fa-2x text-secondary"></i></div>
                    <div class="fw-bold small">Pending Data</div>
                    <div class="text-muted small mt-1">0.0 —</div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Search & Auto-Filter Bar -->
    <div class="card border shadow-sm p-3 bg-body mb-4">
        <form id="searchForm" class="row g-2 align-items-end" onsubmit="return false;">
            <?php if (count($deanDepartments) > 1): ?>
                <div class="col-12 col-md-4">
                    <label class="form-label small fw-bold text-muted text-uppercase mb-1" for="deptInput">Department</label>
                    <select id="deptInput" class="form-select form-select-sm">
                        <option value="">All Assigned Departments</option>
                        <?php foreach ($deanDepartments as $deptId): ?>
                            <option value="<?= (int) $deptId ?>">
                                <?= htmlspecialchars($deptCodeMap[$deptId] ?? ('Department #' . $deptId), ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <div class="col-12 <?= count($deanDepartments) > 1 ? 'col-md-4' : 'col-md-6' ?>">
                <label class="form-label small fw-bold text-muted text-uppercase mb-1" for="searchInput">Faculty Name</label>
                <input type="text" id="searchInput" class="form-control form-control-sm" placeholder="Search faculty..." autocomplete="off">
            </div>

            <div class="col-12 <?= count($deanDepartments) > 1 ? 'col-md-3' : 'col-md-5' ?>">
                <label class="form-label small fw-bold text-muted text-uppercase mb-1" for="ratingInput">Rating Range</label>
                <select id="ratingInput" class="form-select form-select-sm">
                    <option value="">All</option>
                    <option value="4.5-5.0">4.5 - 5.0</option>
                    <option value="3.5-4.4">3.5 - 4.4</option>
                    <option value="0.0-3.4">Below 3.5</option>
                </select>
            </div>

            <div class="col-12 col-md-1 text-end">
                <button type="button" class="btn btn-sm btn-outline-secondary w-100" onclick="resetSearchFilters()" title="Reset Filters">
                    <i class="fas fa-sync-alt"></i>
                </button>
            </div>
        </form>
    </div>

    <!-- Performance Overview Table -->
    <div class="card border shadow-sm p-3 bg-body">
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <div>
                <h5 class="fw-bold mb-0">Performance Overview</h5>
                <small class="text-muted" id="tableCountInfo">Showing 0 faculty</small>
            </div>
            <select id="pageSizeInput" class="form-select form-select-sm w-auto fw-medium border shadow-sm">
                <option value="10" selected>10 per page</option>
                <option value="25">25 per page</option>
                <option value="50">50 per page</option>
            </select>
        </div>

        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light text-uppercase small text-muted">
                    <tr>
                        <th>Faculty</th>
                        <th>Department</th>
                        <th>Overall</th>
                        <th>Department Head</th>
                        <th>Peer-to-Peer</th>
                        <th>Student</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody id="tableBody">
                    <tr>
                        <td colspan="7" class="text-center text-muted py-4">Loading faculty performance…</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-3 pt-2 border-top">
            <small class="text-muted" id="paginationSummary">Showing 0 of 0</small>
            <nav aria-label="Faculty performance pagination">
                <ul class="pagination pagination-sm mb-0" id="paginationContainer"></ul>
            </nav>
        </div>
    </div>
</div>

<!-- Faculty Details Modal -->
<div class="modal fade" id="detailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">
                    <i class="fas fa-id-card text-primary me-2"></i>
                    <span id="detailsModalTitle">Performance Breakdown</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="detailsModalBody"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- AI Insight Modal -->
<div class="modal fade" id="aiModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-wand-magic-sparkles text-primary me-2"></i>
                    <span id="aiModalTitleText">AI Insight</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="aiModalBody">
                <div class="text-center py-4">
                    <div class="spinner-border text-primary" role="status"></div>
                    <p class="text-muted mt-2 mb-0">Analyzing evaluation data…</p>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-sm btn-outline-success d-none me-auto" type="button" id="printAiBtn" onclick="printAiInsight()">
                    <i class="fas fa-print me-1"></i>Print
                </button>
                <button class="btn btn-sm btn-outline-secondary" type="button" onclick="regenAiInsight()">
                    <i class="fas fa-rotate me-1"></i>Regenerate
                </button>
                <button class="btn btn-sm btn-secondary" data-bs-dismiss="modal" type="button">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
const FACULTY_DATA = <?= json_encode($facultyRows, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

var searchDebounce = null;
var aiCurrentReq   = null;
var currentPage    = 1;
var pageSize       = 10;
var filteredRows   = [];

function escapeHtml(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
}

function initialsOf(name) {
    return (name || '').split(' ').filter(Boolean).slice(0, 2).map(function (n) {
        return n.charAt(0).toUpperCase();
    }).join('') || '—';
}

function formatOverallBadge(val) {
    if (val === null || isNaN(val)) {
        return '<span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25 px-2 py-1">N/A</span>';
    }
    return '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 px-2 py-1">' +
           Number(val).toFixed(1) + '</span>';
}

function formatSubScore(val) {
    return (val !== null && !isNaN(val)) ? Number(val).toFixed(1) : '—';
}

function filterAndRender(page) {
    currentPage = page || 1;

    var deptEl   = document.getElementById('deptInput');
    var searchEl = document.getElementById('searchInput');
    var ratingEl = document.getElementById('ratingInput');

    var deptVal   = deptEl   ? deptEl.value : '';
    var searchVal = searchEl ? searchEl.value.toLowerCase().trim() : '';
    var ratingVal = ratingEl ? ratingEl.value : '';

    var scoped = FACULTY_DATA.filter(function (r) {
        return !deptVal || String(r.department_id) === String(deptVal);
    });

    updateSummaryAndTop(scoped);

    filteredRows = scoped.filter(function (r) {
        if (searchVal) {
            var matchName = r.full_name.toLowerCase().indexOf(searchVal) !== -1;
            var matchNo   = (r.faculty_no || '').toLowerCase().indexOf(searchVal) !== -1;
            if (!matchName && !matchNo) return false;
        }
        if (ratingVal) {
            if (r.overall === null) return false;
            if (ratingVal === '4.5-5.0' && r.overall < 4.5) return false;
            if (ratingVal === '3.5-4.4' && (r.overall < 3.5 || r.overall > 4.4)) return false;
            if (ratingVal === '0.0-3.4' && r.overall >= 3.5) return false;
        }
        return true;
    });

    filteredRows.sort(function (a, b) {
        if (a.overall === null && b.overall === null) return a.full_name.localeCompare(b.full_name);
        if (a.overall === null) return 1;
        if (b.overall === null) return -1;
        return b.overall - a.overall;
    });

    renderTable();
}

function updateSummaryAndTop(scopedRows) {
    var topList        = [];
    var overallSum     = 0;
    var evaluatedCount = 0;
    var fullyEvalCount = 0;

    scopedRows.forEach(function (r) {
        if (r.student_score !== null && r.peer_score !== null && r.teaching_score !== null) {
            fullyEvalCount++;
        }
        if (r.overall !== null) {
            overallSum += r.overall;
            evaluatedCount++;
            if (r.overall >= 4.5) topList.push(r);
        }
    });

    topList.sort(function (a, b) { return b.overall - a.overall; });
    topList = topList.slice(0, 6);

    document.getElementById('kpiTopPerformers').textContent = topList.length;
    document.getElementById('kpiDeptAvg').textContent       = evaluatedCount > 0 ? (overallSum / evaluatedCount).toFixed(1) : '0.0';
    document.getElementById('kpiFullyEvaluated').innerHTML  =
        fullyEvalCount + ' <span class="text-muted fs-6 fw-normal">/ ' + scopedRows.length + '</span>';

    var topHost = document.getElementById('topPerformersContainer');
    if (topList.length === 0) {
        topHost.innerHTML =
            '<div class="card border p-3 text-center shadow-xs text-muted" style="min-width: 155px;">' +
                '<div class="mb-2"><i class="fas fa-user-circle fa-2x text-secondary"></i></div>' +
                '<div class="fw-bold small">Pending Data</div>' +
                '<div class="text-muted small mt-1">0.0 —</div>' +
            '</div>';
    } else {
        topHost.innerHTML = topList.map(function (top) {
            return '<div class="card border p-3 text-center shadow-xs" style="min-width: 155px;">' +
                '<div class="mb-2"><i class="fas fa-user-circle fa-2x text-primary"></i></div>' +
                '<div class="fw-bold small text-truncate" style="max-width: 135px;" title="' + escapeHtml(top.full_name) + '">' +
                    escapeHtml(top.full_name) +
                '</div>' +
                '<div class="text-muted text-truncate" style="font-size: 0.7rem; max-width: 135px;">' +
                    escapeHtml(top.dept_name) +
                '</div>' +
                '<div class="text-success fw-bold mt-1">' +
                    Number(top.overall).toFixed(1) + ' <i class="fas fa-arrow-up small"></i>' +
                '</div>' +
            '</div>';
        }).join('');
    }
}

function renderTable() {
    var tbody = document.getElementById('tableBody');
    var total = filteredRows.length;

    document.getElementById('tableCountInfo').textContent = 'Showing ' + total + ' faculty';

    if (total === 0) {
        tbody.innerHTML =
            '<tr><td colspan="7" class="text-center text-muted py-4">' +
                'No faculty members found matching your search in your assigned department(s).' +
            '</td></tr>';
        document.getElementById('paginationSummary').textContent = 'Showing 0 of 0';
        document.getElementById('paginationContainer').innerHTML = '';
        return;
    }

    var totalPages = Math.max(1, Math.ceil(total / pageSize));
    if (currentPage > totalPages) currentPage = totalPages;

    var start = (currentPage - 1) * pageSize;
    var end   = Math.min(start + pageSize, total);
    var slice = filteredRows.slice(start, end);

    tbody.innerHTML = slice.map(function (r) {
        return '<tr>' +
            '<td>' +
                '<div class="d-flex align-items-center gap-2">' +
                    '<span class="fp-avatar-sm">' + escapeHtml(initialsOf(r.full_name)) + '</span>' +
                    '<div>' +
                        '<div class="fw-semibold">' + escapeHtml(r.full_name) + '</div>' +
                        '<small class="text-muted">' + escapeHtml(r.position) + (r.faculty_no ? ' · ' + escapeHtml(r.faculty_no) : '') + '</small>' +
                    '</div>' +
                '</div>' +
            '</td>' +
            '<td><span class="small text-muted fw-medium">' + escapeHtml(r.dept_name) + '</span></td>' +
            '<td>' + formatOverallBadge(r.overall) + '</td>' +
            '<td>' + formatSubScore(r.teaching_score) + '</td>' +
            '<td>' + formatSubScore(r.peer_score) + '</td>' +
            '<td>' + formatSubScore(r.student_score) + '</td>' +
            '<td class="text-end text-nowrap">' +
                '<button type="button" class="btn btn-sm btn-outline-secondary me-1 js-view-details" ' +
                        'data-id="' + r.id + '" data-name="' + escapeHtml(r.full_name) + '" title="View Breakdown">' +
                    '<i class="fas fa-eye text-primary"></i>' +
                '</button>' +
                '<button type="button" class="btn btn-sm btn-outline-secondary js-ai-insight" ' +
                        'data-id="' + r.id + '" data-name="' + escapeHtml(r.full_name) + '" title="AI Insight">' +
                    '<i class="fas fa-wand-magic-sparkles text-warning"></i>' +
                '</button>' +
            '</td>' +
        '</tr>';
    }).join('');

    document.getElementById('paginationSummary').textContent =
        'Showing ' + (start + 1) + '–' + end + ' of ' + total;
    renderPagination(totalPages);
}

function renderPagination(totalPages) {
    var ul = document.getElementById('paginationContainer');
    ul.innerHTML = '';
    if (totalPages <= 1) return;

    var html = '<li class="page-item ' + (currentPage === 1 ? 'disabled' : '') + '">' +
               '<a class="page-link js-page" href="#" data-page="' + (currentPage - 1) + '">&laquo;</a></li>';

    var wStart = Math.max(1, currentPage - 2);
    var wEnd   = Math.min(totalPages, currentPage + 2);
    for (var p = wStart; p <= wEnd; p++) {
        html += '<li class="page-item ' + (p === currentPage ? 'active' : '') + '">' +
                '<a class="page-link js-page" href="#" data-page="' + p + '">' + p + '</a></li>';
    }

    html += '<li class="page-item ' + (currentPage === totalPages ? 'disabled' : '') + '">' +
            '<a class="page-link js-page" href="#" data-page="' + (currentPage + 1) + '">&raquo;</a></li>';

    ul.innerHTML = html;
}

function resetSearchFilters() {
    var deptEl   = document.getElementById('deptInput');
    var searchEl = document.getElementById('searchInput');
    var ratingEl = document.getElementById('ratingInput');
    if (deptEl)   deptEl.value   = '';
    if (searchEl) searchEl.value = '';
    if (ratingEl) ratingEl.value = '';
    filterAndRender(1);
}

function viewPerformanceDetails(name, id) {
    var row = filteredRows.find(function (r) { return String(r.id) === String(id); });
    if (!row) return;

    document.getElementById('detailsModalTitle').textContent = name;
    document.getElementById('detailsModalBody').innerHTML =
        '<div class="mb-3">' +
            '<div class="small text-muted">Department</div>' +
            '<div class="fw-semibold">' + escapeHtml(row.dept_name) + ' · ' + escapeHtml(row.position) + '</div>' +
        '</div>' +
        '<ul class="list-group">' +
            '<li class="list-group-item d-flex justify-content-between align-items-center">' +
                '<span>Student Evaluation (50%)</span>' +
                '<strong>' + (row.student_score !== null ? row.student_score.toFixed(2) : 'N/A') + '</strong>' +
            '</li>' +
            '<li class="list-group-item d-flex justify-content-between align-items-center">' +
                '<span>Peer-to-Peer Evaluation (30%)</span>' +
                '<strong>' + (row.peer_score !== null ? row.peer_score.toFixed(2) : 'N/A') + '</strong>' +
            '</li>' +
            '<li class="list-group-item d-flex justify-content-between align-items-center">' +
                '<span>Department Head Evaluation (20%)</span>' +
                '<strong>' + (row.teaching_score !== null ? row.teaching_score.toFixed(2) : 'N/A') + '</strong>' +
            '</li>' +
            '<li class="list-group-item d-flex justify-content-between align-items-center bg-light fw-bold">' +
                '<span>Weighted Overall Score</span>' +
                '<span>' + (row.overall !== null ? row.overall.toFixed(2) + ' / 5.00' : 'N/A') + '</span>' +
            '</li>' +
        '</ul>';

    bootstrap.Modal.getOrCreateInstance(document.getElementById('detailsModal')).show();
}

function openAiModal(scope, facultyId, facultyName) {
    var el = document.getElementById('aiModal');
    if (!el || typeof bootstrap === 'undefined') return;

    var modal = bootstrap.Modal.getOrCreateInstance(el);

    aiCurrentReq = { scope: scope };
    if (scope === 'faculty' && facultyId) {
        aiCurrentReq.faculty_id = parseInt(facultyId, 10);
    }

    var titleEl = document.getElementById('aiModalTitleText');
    if (titleEl) {
        titleEl.innerText = (scope === 'faculty')
            ? (facultyName ? 'AI Performance Insight — ' + facultyName : 'AI Performance Insight')
            : 'AI Department Summary';
    }

    var printBtn = document.getElementById('printAiBtn');
    if (printBtn) printBtn.classList.add('d-none');

    document.getElementById('aiModalBody').innerHTML =
        '<div class="text-center py-4">' +
            '<div class="spinner-border text-primary" role="status"></div>' +
            '<p class="text-muted mt-2 mb-0">Analyzing evaluation data…</p>' +
        '</div>';

    modal.show();
    callAiEndpoint(aiCurrentReq);
}

function regenAiInsight() {
    if (aiCurrentReq) callAiEndpoint(aiCurrentReq, true);
}

function callAiEndpoint(req, forceRefresh) {
    var body = Object.assign({}, req);
    if (forceRefresh) body.force = true;

    var printBtn = document.getElementById('printAiBtn');
    if (printBtn) printBtn.classList.add('d-none');

    fetch('<?= BASE_URL ?>/modules/faculty/controllers/ai-insight.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: JSON.stringify(body)
    })
    .then(async function (r) {
        var raw = await r.text();
        try { return JSON.parse(raw); } catch (e) { throw new Error('Invalid AI response'); }
    })
    .then(function (data) {
        var box = document.getElementById('aiModalBody');
        if (!box) return;

        if (!data.ok) {
            box.innerHTML = '<div class="alert alert-warning mb-0">' +
                '<i class="fas fa-triangle-exclamation me-2"></i>' +
                escapeHtml(data.message || 'Unknown error') + '</div>';
            return;
        }

        box.innerHTML = '<div class="ai-insight-text">' + escapeHtml(data.insight) + '</div>';
        if (printBtn) printBtn.classList.remove('d-none');
    })
    .catch(function () {
        var box = document.getElementById('aiModalBody');
        if (!box) return;
        box.innerHTML = '<div class="alert alert-warning mb-0">' +
            '<i class="fas fa-triangle-exclamation me-2"></i>' +
            'Could not reach GPT. Check your connection and retry.</div>';
    });
}

function printAiInsight() {
    var title   = document.getElementById('aiModalTitleText').innerText;
    var content = document.getElementById('aiModalBody').innerHTML;

    var printWindow = window.open('', '_blank');
    if (!printWindow) return;
    printWindow.document.write(
        '<html><head><title>' + escapeHtml(title) + '</title>' +
        '<style>' +
        'body { font-family: Arial, sans-serif; padding: 40px; line-height: 1.6; color: #333; }' +
        'h1 { font-size: 24px; border-bottom: 2px solid #0d6efd; padding-bottom: 10px; margin-bottom: 20px; }' +
        '.ai-insight-text { font-size: 14px; white-space: pre-wrap; text-align: justify; }' +
        '.text-muted { color: #6c757d; font-size: 12px; margin-top: 40px; text-align: center; }' +
        '</style></head><body>' +
        '<h1>' + escapeHtml(title) + '</h1>' +
        '<div>' + content + '</div>' +
        '<div class="text-muted">Generated by Faculty Performance System</div>' +
        '</body></html>'
    );
    printWindow.document.close();
    printWindow.focus();
    setTimeout(function () { printWindow.print(); printWindow.close(); }, 250);
}

document.addEventListener('DOMContentLoaded', function () {
    var deptEl     = document.getElementById('deptInput');
    var searchEl   = document.getElementById('searchInput');
    var ratingEl   = document.getElementById('ratingInput');
    var pageSizeEl = document.getElementById('pageSizeInput');

    if (deptEl)     deptEl.addEventListener('change', function () { filterAndRender(1); });
    if (ratingEl)   ratingEl.addEventListener('change', function () { filterAndRender(1); });
    if (pageSizeEl) pageSizeEl.addEventListener('change', function () {
        pageSize = parseInt(pageSizeEl.value, 10) || 10;
        filterAndRender(1);
    });
    if (searchEl) {
        searchEl.addEventListener('input', function () {
            clearTimeout(searchDebounce);
            searchDebounce = setTimeout(function () { filterAndRender(1); }, 250);
        });
    }

    var deptBtn = document.getElementById('aiDeptSummaryBtn');
    if (deptBtn) {
        deptBtn.addEventListener('click', function (e) {
            e.preventDefault();
            openAiModal('department');
        });
    }

    filterAndRender(1);
});

document.addEventListener('click', function (e) {
    var t = e.target;

    var viewBtn = t.closest ? t.closest('.js-view-details') : null;
    if (viewBtn) {
        e.preventDefault();
        viewPerformanceDetails(viewBtn.dataset.name, viewBtn.dataset.id);
        return;
    }

    var aiBtn = t.closest ? t.closest('.js-ai-insight') : null;
    if (aiBtn) {
        e.preventDefault();
        openAiModal('faculty', aiBtn.dataset.id, aiBtn.dataset.name);
        return;
    }

    var pageLink = t.closest ? t.closest('.js-page') : null;
    if (pageLink) {
        e.preventDefault();
        var pg = parseInt(pageLink.dataset.page, 10);
        if (!isNaN(pg) && pg > 0) filterAndRender(pg);
    }
});
</script>

<?php require_once __DIR__ . '/../../../../includes/layout-end.php'; ?>