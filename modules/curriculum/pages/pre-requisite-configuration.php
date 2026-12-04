<?php
/**
 * SMS 2 - Pre-requisite Configuration
 * Module: Curriculum & Subject Management
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../config/config.php';
require_once ROOT_PATH . '/config/database.php';
require_once __DIR__ . '/../models/SubjectModel.php';
require_once __DIR__ . '/../models/CurriculumModel.php';

$pageTitle    = 'Pre-requisite Configuration';
$activeModule = 'curriculum';
$activePage   = 'pre-requisite-configuration';
$breadcrumbs  = [
    ['label' => 'Curriculum & Subject Management', 'url' => BASE_URL . '/modules/curriculum/index.php'],
    ['label' => 'Pre-requisite Configuration', 'url' => null],
];

require_once __DIR__ . '/../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../includes/layout-start.php';

$subjectModel    = new SubjectModel();
$curriculumModel = new CurriculumModel();

$selectedSubjectId = !empty($_GET['subject_id']) ? (int) $_GET['subject_id'] : null;
$subjects = $subjectModel->getAll(null, null, 'Active');

// Fetch all existing prerequisites
$pdo = getCurriculumDatabaseConnection();
$sql = "SELECT sp.*, s.code AS subject_code, s.title AS subject_title,
               ps.code AS prereq_code, ps.title AS prereq_title,
               c.program_code, c.version AS curriculum_version
        FROM subject_prerequisites sp
        INNER JOIN subjects s ON sp.subject_id = s.subject_id
        INNER JOIN subjects ps ON sp.prerequisite_subject_id = ps.subject_id
        LEFT JOIN curriculums c ON sp.curriculum_id = c.curriculum_id
        WHERE 1=1";
$params = [];
if ($selectedSubjectId !== null && $selectedSubjectId > 0) {
    $sql .= " AND sp.subject_id = :sid";
    $params[':sid'] = $selectedSubjectId;
}
$sql .= " ORDER BY s.code ASC, ps.code ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$prerequisites = $stmt->fetchAll(PDO::FETCH_ASSOC);
$curriculums = $curriculumModel->getAll();
?>

<?php renderBreadcrumbs($breadcrumbs); ?>
<?php require_once __DIR__ . '/../includes/curriculum-header.php'; ?>

<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h1 class="h3 fw-bold mb-1 text-body-emphasis d-flex align-items-center gap-2">
                <i class="fas fa-code-branch text-primary"></i>
                <span>Pre-requisite & Co-requisite Configuration</span>
            </h1>
            <p class="text-body-secondary small mb-0">Establish course dependencies, corequisites, passing thresholds, and year-standing rules.</p>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2 shadow-sm" data-bs-toggle="modal" data-bs-target="#newPrereqModal">
                <i class="fas fa-plus"></i>
                <span>Add Prerequisite Rule</span>
            </button>
        </div>
    </div>

    <!-- Filter Bar -->
    <div class="card border shadow-sm mb-4">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-center">
                <div class="col-md-8">
                    <label class="form-label small fw-bold text-muted mb-1">Filter by Course</label>
                    <select name="subject_id" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="">All Courses with Prerequisite Rules</option>
                        <?php foreach ($subjects as $s): ?>
                            <option value="<?= (int) $s['subject_id'] ?>" <?= $selectedSubjectId === (int) $s['subject_id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($s['code']) ?> - <?= htmlspecialchars($s['title']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4 text-md-end pt-md-3">
                    <a href="pre-requisite-configuration.php" class="btn btn-outline-secondary btn-sm">Reset Filter</a>
                </div>
            </form>
        </div>
    </div>

    <!-- Rules Table -->
    <div class="card border shadow-sm">
        <div class="card-header bg-body-tertiary py-3 d-flex justify-content-between align-items-center">
            <h6 class="mb-0 fw-bold"><i class="fas fa-network-wired me-2"></i>Active Prerequisite Dependencies (<?= count($prerequisites) ?> rules)</h6>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light small text-uppercase">
                    <tr>
                        <th>Target Course</th>
                        <th class="text-center" style="width: 50px;">Req</th>
                        <th>Required Course</th>
                        <th>Dependency Type</th>
                        <th>Passing Grade</th>
                        <th>Year Standing</th>
                        <th>Scope</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($prerequisites)): ?>
                        <tr>
                            <td colspan="8" class="text-center py-4 text-muted">No prerequisite rules found.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($prerequisites as $p): ?>
                            <tr>
                                <td>
                                    <span class="fw-bold text-primary"><?= htmlspecialchars($p['subject_code']) ?></span>
                                    <div class="small text-muted"><?= htmlspecialchars($p['subject_title']) ?></div>
                                </td>
                                <td class="text-center text-muted"><i class="fas fa-arrow-left"></i></td>
                                <td>
                                    <span class="fw-bold text-danger"><?= htmlspecialchars($p['prereq_code']) ?></span>
                                    <div class="small text-muted"><?= htmlspecialchars($p['prereq_title']) ?></div>
                                </td>
                                <td>
                                    <span class="badge bg-<?= $p['type'] === 'Corequisite' ? 'info' : 'warning' ?>-subtle text-<?= $p['type'] === 'Corequisite' ? 'info' : 'warning' ?> border">
                                        <?= htmlspecialchars($p['type']) ?>
                                    </span>
                                </td>
                                <td><?= $p['min_grade'] ? number_format((float)$p['min_grade'], 1) . '%' : '75.0%' ?></td>
                                <td>
                                    <?= $p['year_standing_required'] ? (int)$p['year_standing_required'] . 'th Year Standing' : '<span class="text-muted">—</span>' ?>
                                </td>
                                <td>
                                    <?= $p['program_code'] ? htmlspecialchars($p['program_code'] . ' ' . $p['curriculum_version']) : '<span class="badge bg-light text-dark border">All Curriculums</span>' ?>
                                </td>
                                <td class="text-end">
                                    <form method="POST" onsubmit="return confirm('Delete this prerequisite rule?');" style="display:inline;">
                                        <input type="hidden" name="action" value="delete_prerequisite">
                                        <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm p-1 py-0" title="Delete"><i class="fas fa-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- New Prerequisite Rule Modal -->
<div class="modal fade" id="newPrereqModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form method="POST">
                <input type="hidden" name="action" value="add_prerequisite">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title fs-6"><i class="fas fa-link me-1"></i> Add Prerequisite Link</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Target Subject (The course that requires a prerequisite) <span class="text-danger">*</span></label>
                        <select name="subject_id" class="form-select form-select-sm" required>
                            <option value="">-- Choose Subject --</option>
                            <?php foreach ($subjects as $s): ?>
                                <option value="<?= (int) $s['subject_id'] ?>"><?= htmlspecialchars($s['code']) ?> - <?= htmlspecialchars($s['title']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Required Subject (Must be taken prior) <span class="text-danger">*</span></label>
                        <select name="prerequisite_subject_id" class="form-select form-select-sm" required>
                            <option value="">-- Choose Prerequisite Course --</option>
                            <?php foreach ($subjects as $s): ?>
                                <option value="<?= (int) $s['subject_id'] ?>"><?= htmlspecialchars($s['code']) ?> - <?= htmlspecialchars($s['title']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-bold">Dependency Type</label>
                            <select name="type" class="form-select form-select-sm">
                                <option value="Prerequisite">Prerequisite (Prior pass)</option>
                                <option value="Corequisite">Corequisite (Simultaneous)</option>
                                <option value="Year Standing">Year Standing Required</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold">Minimum Passing Grade</label>
                            <input type="number" step="0.5" name="min_grade" class="form-control form-control-sm" value="75.0">
                        </div>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-bold">Year Standing</label>
                            <select name="year_standing_required" class="form-select form-select-sm">
                                <option value="">None</option>
                                <option value="2">2nd Year Standing</option>
                                <option value="3">3rd Year Standing</option>
                                <option value="4">4th Year Standing</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold">Curriculum Scope</label>
                            <select name="curriculum_id" class="form-select form-select-sm">
                                <option value="">Global (All Curriculums)</option>
                                <?php foreach ($curriculums as $c): ?>
                                    <option value="<?= (int) $c['curriculum_id'] ?>"><?= htmlspecialchars($c['program_code']) ?> <?= htmlspecialchars($c['version']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm">Save Prerequisite Rule</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../../includes/layout-end.php'; ?>
