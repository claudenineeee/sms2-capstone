<?php
/**
 * SMS 2 - Subject Offering History
 * Module: Curriculum & Subject Management
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../config/config.php';
require_once ROOT_PATH . '/config/database.php';
require_once __DIR__ . '/../models/SubjectModel.php';

$pageTitle    = 'Subject Offering History';
$activeModule = 'curriculum';
$activePage   = 'subject-offering-history';
$breadcrumbs  = [
    ['label' => 'Curriculum & Subject Management', 'url' => BASE_URL . '/modules/curriculum/index.php'],
    ['label' => 'Subject Offering History', 'url' => null],
];

require_once __DIR__ . '/../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../includes/layout-start.php';

$subjectModel = new SubjectModel();
$subjects     = $subjectModel->getAll(null, null, 'Active');

$selectedSubjectId = !empty($_GET['subject_id']) ? (int) $_GET['subject_id'] : null;
$selectedAY        = !empty($_GET['ay']) ? trim((string) $_GET['ay']) : null;

$pdo = getCurriculumDatabaseConnection();
$sql = "SELECT soh.*, s.code AS subject_code, s.title AS subject_title, s.default_units
        FROM subject_offering_history soh
        INNER JOIN subjects s ON soh.subject_id = s.subject_id
        WHERE 1=1";
$params = [];
if ($selectedSubjectId !== null && $selectedSubjectId > 0) {
    $sql .= " AND soh.subject_id = :sid";
    $params[':sid'] = $selectedSubjectId;
}
if ($selectedAY !== null && $selectedAY !== '') {
    $sql .= " AND soh.academic_year = :ay";
    $params[':ay'] = $selectedAY;
}
$sql .= " ORDER BY soh.academic_year DESC, soh.semester DESC, s.code ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$history = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<?php renderBreadcrumbs($breadcrumbs); ?>
<?php require_once __DIR__ . '/../includes/curriculum-header.php'; ?>

<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h1 class="h3 fw-bold mb-1 text-body-emphasis d-flex align-items-center gap-2">
                <i class="fas fa-history text-primary"></i>
                <span>Subject Offering History</span>
            </h1>
            <p class="text-body-secondary small mb-0">Audit term-by-term subject activations, section allocations, and student enrollment volume.</p>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2 shadow-sm" data-bs-toggle="modal" data-bs-target="#newOfferingModal">
                <i class="fas fa-plus"></i>
                <span>Log Subject Offering</span>
            </button>
        </div>
    </div>

    <!-- Filter Bar -->
    <div class="card border shadow-sm mb-4">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-center">
                <div class="col-md-6">
                    <label class="form-label small fw-bold text-muted mb-1">Filter by Course</label>
                    <select name="subject_id" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="">All Courses</option>
                        <?php foreach ($subjects as $s): ?>
                            <option value="<?= (int) $s['subject_id'] ?>" <?= $selectedSubjectId === (int) $s['subject_id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($s['code']) ?> - <?= htmlspecialchars($s['title']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-bold text-muted mb-1">Academic Year</label>
                    <select name="ay" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="">All Academic Years</option>
                        <option value="2026-2027" <?= $selectedAY === '2026-2027' ? 'selected' : '' ?>>2026-2027</option>
                        <option value="2025-2026" <?= $selectedAY === '2025-2026' ? 'selected' : '' ?>>2025-2026</option>
                        <option value="2024-2025" <?= $selectedAY === '2024-2025' ? 'selected' : '' ?>>2024-2025</option>
                    </select>
                </div>
                <div class="col-md-2 text-md-end pt-md-3">
                    <a href="subject-offering-history.php" class="btn btn-outline-secondary btn-sm w-100">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <!-- Offering History Table -->
    <div class="card border shadow-sm">
        <div class="card-header bg-body-tertiary py-3 d-flex justify-content-between align-items-center">
            <h6 class="mb-0 fw-bold"><i class="fas fa-list-check me-2"></i>Historical Term Offerings (<?= count($history) ?> records)</h6>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light small text-uppercase">
                    <tr>
                        <th>Academic Year</th>
                        <th>Semester</th>
                        <th>Course Code</th>
                        <th>Course Title</th>
                        <th class="text-center">Units</th>
                        <th class="text-center">Sections</th>
                        <th class="text-center">Enrolled Students</th>
                        <th>Offering Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($history)): ?>
                        <tr>
                            <td colspan="8" class="text-center py-4 text-muted">No historical offerings recorded yet.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($history as $h): ?>
                            <tr>
                                <td class="fw-bold"><?= htmlspecialchars($h['academic_year']) ?></td>
                                <td>Semester <?= (int) $h['semester'] ?></td>
                                <td class="fw-bold text-primary"><?= htmlspecialchars($h['subject_code']) ?></td>
                                <td><?= htmlspecialchars($h['subject_title']) ?></td>
                                <td class="text-center"><?= number_format((float) $h['default_units'], 1) ?></td>
                                <td class="text-center"><?= (int) $h['sections_count'] ?></td>
                                <td class="text-center fw-bold text-success"><?= (int) $h['enrolled_students'] ?></td>
                                <td>
                                    <span class="badge bg-<?= $h['status'] === 'Offered' ? 'success' : ($h['status'] === 'Projected' ? 'info' : 'danger') ?>-subtle text-<?= $h['status'] === 'Offered' ? 'success' : ($h['status'] === 'Projected' ? 'info' : 'danger') ?> border">
                                        <?= htmlspecialchars($h['status']) ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal: New Offering Record -->
<div class="modal fade" id="newOfferingModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form method="POST">
                <input type="hidden" name="action" value="record_offering">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title fs-6"><i class="fas fa-calendar-plus me-1"></i> Log Subject Offering</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Select Subject <span class="text-danger">*</span></label>
                        <select name="subject_id" class="form-select form-select-sm" required>
                            <?php foreach ($subjects as $s): ?>
                                <option value="<?= (int) $s['subject_id'] ?>"><?= htmlspecialchars($s['code']) ?> - <?= htmlspecialchars($s['title']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-bold">Academic Year <span class="text-danger">*</span></label>
                            <input type="text" name="academic_year" class="form-control form-control-sm" value="2026-2027" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold">Semester <span class="text-danger">*</span></label>
                            <select name="semester" class="form-select form-select-sm" required>
                                <option value="1">1st Semester</option>
                                <option value="2">2nd Semester</option>
                                <option value="3">Summer</option>
                            </select>
                        </div>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-bold">Sections Count</label>
                            <input type="number" name="sections_count" class="form-control form-control-sm" value="1" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold">Enrolled Students</label>
                            <input type="number" name="enrolled_students" class="form-control form-control-sm" value="45" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Offering Status</label>
                        <select name="status" class="form-select form-select-sm">
                            <option value="Offered">Offered (Active Sections)</option>
                            <option value="Projected">Projected (Planned Next Term)</option>
                            <option value="Dissolved">Dissolved (Low Enrollment)</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm">Save Offering</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../../includes/layout-end.php'; ?>
