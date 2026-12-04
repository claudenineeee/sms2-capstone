<?php
/**
 * SMS 2 - Curriculum Builder
 * Module: Curriculum & Subject Management
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../config/config.php';
require_once ROOT_PATH . '/config/database.php';
require_once __DIR__ . '/../models/CurriculumModel.php';
require_once __DIR__ . '/../models/SubjectModel.php';

$pageTitle    = 'Curriculum Builder';
$activeModule = 'curriculum';
$activePage   = 'curriculum-builder';
$breadcrumbs  = [
    ['label' => 'Curriculum & Subject Management', 'url' => BASE_URL . '/modules/curriculum/index.php'],
    ['label' => 'Curriculum Builder', 'url' => null],
];

require_once __DIR__ . '/../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../includes/layout-start.php';

$curriculumModel = new CurriculumModel();
$subjectModel    = new SubjectModel();

$selectedDeptId = !empty($_GET['dept_id']) ? (int) $_GET['dept_id'] : null;
$curriculums    = $curriculumModel->getAll($selectedDeptId);
$departments    = $curriculumModel->getDepartments();
$allSubjects    = $subjectModel->getAll(null, null, 'Active');

// Selected curriculum for prospectus viewing/editing
$selectedId = !empty($_GET['id']) ? (int) $_GET['id'] : (!empty($curriculums[0]['curriculum_id']) ? (int) $curriculums[0]['curriculum_id'] : 0);
$activeCurriculum = $selectedId > 0 ? $curriculumModel->getById($selectedId) : null;
$curriculumSubjects = $selectedId > 0 ? $curriculumModel->getSubjects($selectedId) : [];

// Organize prospectus by year and semester
$prospectus = [
    1 => [1 => [], 2 => [], 3 => []],
    2 => [1 => [], 2 => [], 3 => []],
    3 => [1 => [], 2 => [], 3 => []],
    4 => [1 => [], 2 => [], 3 => []],
];

$totalCurriculumUnits = 0.0;
foreach ($curriculumSubjects as $cs) {
    $yr  = (int) $cs['year_level'];
    $sem = (int) $cs['semester'];
    if (isset($prospectus[$yr][$sem])) {
        $prospectus[$yr][$sem][] = $cs;
        $totalCurriculumUnits += (float) $cs['default_units'];
    }
}
?>

<?php renderBreadcrumbs($breadcrumbs); ?>
<?php require_once __DIR__ . '/../includes/curriculum-header.php'; ?>

<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h1 class="h3 fw-bold mb-1 text-body-emphasis d-flex align-items-center gap-2">
                <i class="fas fa-sitemap text-primary"></i>
                <span>Curriculum Builder</span>
            </h1>
            <p class="text-body-secondary small mb-0">Design degree programs, configure semester offerings, and build academic prospectuses.</p>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2 shadow-sm" data-bs-toggle="modal" data-bs-target="#newCurriculumModal">
                <i class="fas fa-plus"></i>
                <span>New Curriculum</span>
            </button>
        </div>
    </div>

    <!-- Filter & Selector Bar -->
    <div class="card border shadow-sm mb-4">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-center">
                <div class="col-md-5">
                    <label class="form-label small fw-bold text-muted mb-1">Select Program / Curriculum</label>
                    <select name="id" class="form-select form-select-sm" onchange="this.form.submit()">
                        <?php if (empty($curriculums)): ?>
                            <option value="">No curriculums found</option>
                        <?php else: ?>
                            <?php foreach ($curriculums as $c): ?>
                                <option value="<?= (int) $c['curriculum_id'] ?>" <?= $selectedId === (int) $c['curriculum_id'] ? 'selected' : '' ?>>
                                    [<?= htmlspecialchars($c['program_code']) ?>] <?= htmlspecialchars($c['curriculum_name']) ?> (v<?= htmlspecialchars($c['version']) ?>)
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-bold text-muted mb-1">Filter by Department</label>
                    <select name="dept_id" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="">All Departments</option>
                        <?php foreach ($departments as $d): ?>
                            <option value="<?= (int) $d['department_id'] ?>" <?= $selectedDeptId === (int) $d['department_id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($d['name']) ?> (<?= htmlspecialchars($d['code']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3 text-md-end pt-md-3">
                    <?php if ($activeCurriculum): ?>
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-2 fs-6">
                            <i class="fas fa-calculator me-1"></i> Total Units: <strong><?= number_format($totalCurriculumUnits, 1) ?></strong>
                        </span>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <?php if (!$activeCurriculum): ?>
        <div class="card border shadow-sm text-center py-5">
            <div class="card-body">
                <i class="fas fa-book-open text-muted fs-1 mb-3"></i>
                <h5 class="fw-bold">No Curriculum Selected</h5>
                <p class="text-muted small">Please create a new curriculum or select an existing one to begin structuring courses.</p>
                <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#newCurriculumModal">Create Curriculum</button>
            </div>
        </div>
    <?php else: ?>
        <!-- Prospectus Overview Header -->
        <div class="card border shadow-sm mb-4 bg-light">
            <div class="card-body py-3">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <h5 class="fw-bold mb-1">[<?= htmlspecialchars($activeCurriculum['program_code']) ?>] <?= htmlspecialchars($activeCurriculum['curriculum_name']) ?></h5>
                        <div class="small text-muted d-flex flex-wrap gap-3">
                            <span><i class="fas fa-calendar-alt me-1"></i>Version: <strong><?= htmlspecialchars($activeCurriculum['version']) ?></strong></span>
                            <span><i class="fas fa-hourglass-start me-1"></i>Effective: <strong><?= (int) $activeCurriculum['effective_year_start'] ?> - <?= $activeCurriculum['effective_year_end'] ? (int) $activeCurriculum['effective_year_end'] : 'Present' ?></strong></span>
                            <span><i class="fas fa-building me-1"></i>Dept: <strong><?= htmlspecialchars($activeCurriculum['department_name'] ?? 'General') ?></strong></span>
                        </div>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#editCurriculumModal">
                            <i class="fas fa-pen me-1"></i>Edit Header
                        </button>
                        <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#addSubjectModal">
                            <i class="fas fa-plus-circle me-1"></i>Assign Subject
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- 4-Year Prospectus Grid -->
        <?php for ($year = 1; $year <= 4; $year++): ?>
            <div class="card border shadow-sm mb-4">
                <div class="card-header bg-body-tertiary d-flex justify-content-between align-items-center py-2">
                    <h6 class="mb-0 fw-bold text-uppercase text-primary">
                        <i class="fas fa-graduation-cap me-2"></i>Year Level <?= $year ?>
                    </h6>
                    <span class="badge bg-secondary">
                        Year <?= $year ?> Total: 
                        <?= number_format(array_sum(array_map(fn($s) => (float)$s['default_units'], array_merge($prospectus[$year][1], $prospectus[$year][2], $prospectus[$year][3]))), 1) ?> Units
                    </span>
                </div>
                <div class="card-body p-3">
                    <div class="row g-3">
                        <!-- 1st Semester -->
                        <div class="col-lg-6">
                            <div class="border rounded p-3 h-100 bg-body">
                                <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">
                                    <span class="fw-bold small text-secondary">FIRST SEMESTER</span>
                                    <span class="badge bg-light text-dark border">
                                        <?= count($prospectus[$year][1]) ?> Subjects · <?= number_format(array_sum(array_map(fn($s) => (float)$s['default_units'], $prospectus[$year][1])), 1) ?> Units
                                    </span>
                                </div>
                                <?php if (empty($prospectus[$year][1])): ?>
                                    <p class="text-muted small text-center my-3">No subjects assigned yet.</p>
                                <?php else: ?>
                                    <div class="table-responsive">
                                        <table class="table table-sm table-hover align-middle mb-0" style="font-size: 0.85rem;">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Code</th>
                                                    <th>Title</th>
                                                    <th class="text-center">Units</th>
                                                    <th>Prerequisites</th>
                                                    <th class="text-end">Action</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($prospectus[$year][1] as $subj): ?>
                                                    <tr>
                                                        <td class="fw-bold text-primary"><?= htmlspecialchars($subj['code']) ?></td>
                                                        <td>
                                                            <?= htmlspecialchars($subj['title']) ?>
                                                            <?php if (!empty($subj['is_elective'])): ?>
                                                                <span class="badge bg-warning-subtle text-warning border ms-1">Elective</span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td class="text-center"><?= number_format((float) $subj['default_units'], 1) ?></td>
                                                        <td class="small text-muted">
                                                            <?php if (!empty($subj['prerequisites'])): ?>
                                                                <?= htmlspecialchars(implode(', ', array_map(fn($p) => $p['prereq_code'], $subj['prerequisites']))) ?>
                                                            <?php else: ?>
                                                                <span class="text-muted">None</span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td class="text-end">
                                                            <form method="POST" onsubmit="return confirm('Remove subject from this curriculum?');" style="display:inline;">
                                                                <input type="hidden" name="action" value="remove_subject">
                                                                <input type="hidden" name="curriculum_id" value="<?= (int) $activeCurriculum['curriculum_id'] ?>">
                                                                <input type="hidden" name="subject_id" value="<?= (int) $subj['subject_id'] ?>">
                                                                <button type="submit" class="btn btn-outline-danger btn-sm p-1 py-0" title="Remove"><i class="fas fa-times"></i></button>
                                                            </form>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- 2nd Semester -->
                        <div class="col-lg-6">
                            <div class="border rounded p-3 h-100 bg-body">
                                <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">
                                    <span class="fw-bold small text-secondary">SECOND SEMESTER</span>
                                    <span class="badge bg-light text-dark border">
                                        <?= count($prospectus[$year][2]) ?> Subjects · <?= number_format(array_sum(array_map(fn($s) => (float)$s['default_units'], $prospectus[$year][2])), 1) ?> Units
                                    </span>
                                </div>
                                <?php if (empty($prospectus[$year][2])): ?>
                                    <p class="text-muted small text-center my-3">No subjects assigned yet.</p>
                                <?php else: ?>
                                    <div class="table-responsive">
                                        <table class="table table-sm table-hover align-middle mb-0" style="font-size: 0.85rem;">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Code</th>
                                                    <th>Title</th>
                                                    <th class="text-center">Units</th>
                                                    <th>Prerequisites</th>
                                                    <th class="text-end">Action</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($prospectus[$year][2] as $subj): ?>
                                                    <tr>
                                                        <td class="fw-bold text-primary"><?= htmlspecialchars($subj['code']) ?></td>
                                                        <td>
                                                            <?= htmlspecialchars($subj['title']) ?>
                                                            <?php if (!empty($subj['is_elective'])): ?>
                                                                <span class="badge bg-warning-subtle text-warning border ms-1">Elective</span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td class="text-center"><?= number_format((float) $subj['default_units'], 1) ?></td>
                                                        <td class="small text-muted">
                                                            <?php if (!empty($subj['prerequisites'])): ?>
                                                                <?= htmlspecialchars(implode(', ', array_map(fn($p) => $p['prereq_code'], $subj['prerequisites']))) ?>
                                                            <?php else: ?>
                                                                <span class="text-muted">None</span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td class="text-end">
                                                            <form method="POST" onsubmit="return confirm('Remove subject from this curriculum?');" style="display:inline;">
                                                                <input type="hidden" name="action" value="remove_subject">
                                                                <input type="hidden" name="curriculum_id" value="<?= (int) $activeCurriculum['curriculum_id'] ?>">
                                                                <input type="hidden" name="subject_id" value="<?= (int) $subj['subject_id'] ?>">
                                                                <button type="submit" class="btn btn-outline-danger btn-sm p-1 py-0" title="Remove"><i class="fas fa-times"></i></button>
                                                            </form>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endfor; ?>
    <?php endif; ?>
</div>

<!-- ================= MODALS ================= -->

<!-- New Curriculum Modal -->
<div class="modal fade" id="newCurriculumModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form method="POST">
                <input type="hidden" name="action" value="create_curriculum">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title fs-6"><i class="fas fa-plus-circle me-1"></i> Create Degree Curriculum</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Program Code <span class="text-danger">*</span></label>
                        <input type="text" name="program_code" class="form-control form-control-sm" placeholder="e.g. BSIT, BSCS, BSHM" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Curriculum Name <span class="text-danger">*</span></label>
                        <input type="text" name="curriculum_name" class="form-control form-control-sm" placeholder="e.g. Bachelor of Science in Information Technology" required>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-bold">Version <span class="text-danger">*</span></label>
                            <input type="text" name="version" class="form-control form-control-sm" placeholder="e.g. 2024-2025" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold">Effective Year</label>
                            <input type="number" name="effective_year_start" class="form-control form-control-sm" value="<?= date('Y') ?>" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Department</label>
                        <select name="department_id" class="form-select form-select-sm">
                            <option value="">General / None</option>
                            <?php foreach ($departments as $d): ?>
                                <option value="<?= (int) $d['department_id'] ?>"><?= htmlspecialchars($d['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Description / CMO Reference</label>
                        <textarea name="description" class="form-control form-control-sm" rows="2" placeholder="e.g. CHED CMO No. 25 Series of 2015"></textarea>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm">Create Curriculum</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Assign Subject Modal -->
<?php if ($activeCurriculum): ?>
<div class="modal fade" id="addSubjectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form method="POST">
                <input type="hidden" name="action" value="assign_subject">
                <input type="hidden" name="curriculum_id" value="<?= (int) $activeCurriculum['curriculum_id'] ?>">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title fs-6"><i class="fas fa-book me-1"></i> Assign Subject to Curriculum</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Select Subject <span class="text-danger">*</span></label>
                        <select name="subject_id" class="form-select form-select-sm" required>
                            <option value="">-- Choose Course --</option>
                            <?php foreach ($allSubjects as $subj): ?>
                                <option value="<?= (int) $subj['subject_id'] ?>">
                                    <?= htmlspecialchars($subj['code']) ?> - <?= htmlspecialchars($subj['title']) ?> (<?= number_format((float) $subj['default_units'], 1) ?> units)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-bold">Year Level <span class="text-danger">*</span></label>
                            <select name="year_level" class="form-select form-select-sm" required>
                                <option value="1">1st Year</option>
                                <option value="2">2nd Year</option>
                                <option value="3">3rd Year</option>
                                <option value="4">4th Year</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold">Semester <span class="text-danger">*</span></label>
                            <select name="semester" class="form-select form-select-sm" required>
                                <option value="1">1st Semester</option>
                                <option value="2">2nd Semester</option>
                                <option value="3">Summer Term</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" name="is_elective" value="1" id="electiveCheck">
                        <label class="form-check-label small" for="electiveCheck">Is Elective / Track Course?</label>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Elective Track (Optional)</label>
                        <input type="text" name="elective_group" class="form-control form-control-sm" placeholder="e.g. Track A: Web & Mobile">
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success btn-sm">Assign Course</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../../../includes/layout-end.php'; ?>
