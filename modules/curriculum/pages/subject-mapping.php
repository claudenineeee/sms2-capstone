<?php
/**
 * SMS 2 - Subject Mapping & Course Catalog
 * Module: Curriculum & Subject Management
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../config/config.php';
require_once ROOT_PATH . '/config/database.php';
require_once __DIR__ . '/../models/SubjectModel.php';
require_once __DIR__ . '/../models/CurriculumModel.php';

$pageTitle    = 'Subject Mapping';
$activeModule = 'curriculum';
$activePage   = 'subject-mapping';
$breadcrumbs  = [
    ['label' => 'Curriculum & Subject Management', 'url' => BASE_URL . '/modules/curriculum/index.php'],
    ['label' => 'Subject Mapping', 'url' => null],
];

require_once __DIR__ . '/../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../includes/layout-start.php';

$subjectModel    = new SubjectModel();
$curriculumModel = new CurriculumModel();

$selectedDeptId = !empty($_GET['dept_id']) ? (int) $_GET['dept_id'] : null;
$selectedCategory = !empty($_GET['category']) ? trim((string) $_GET['category']) : null;
$searchQuery    = !empty($_GET['q']) ? trim((string) $_GET['q']) : '';

$subjects    = $subjectModel->getAll($selectedDeptId, $selectedCategory, null);
$departments = $curriculumModel->getDepartments();

if ($searchQuery !== '') {
    $sq = strtolower($searchQuery);
    $subjects = array_filter($subjects, static function ($s) use ($sq) {
        return str_contains(strtolower($s['code'] ?? ''), $sq) || str_contains(strtolower($s['title'] ?? ''), $sq);
    });
}
?>

<?php renderBreadcrumbs($breadcrumbs); ?>
<?php require_once __DIR__ . '/../includes/curriculum-header.php'; ?>

<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h1 class="h3 fw-bold mb-1 text-body-emphasis d-flex align-items-center gap-2">
                <i class="fas fa-book text-primary"></i>
                <span>Subject Mapping & Course Catalog</span>
            </h1>
            <p class="text-body-secondary small mb-0">Manage institutional course codes, titles, unit breakdowns (lecture & laboratory), and department assignments.</p>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2 shadow-sm" data-bs-toggle="modal" data-bs-target="#newSubjectModal">
                <i class="fas fa-plus"></i>
                <span>New Subject</span>
            </button>
        </div>
    </div>

    <!-- Filter & Search Bar -->
    <div class="card border shadow-sm mb-4">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-center">
                <div class="col-md-4">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-white"><i class="fas fa-search text-muted"></i></span>
                        <input type="text" name="q" class="form-control" placeholder="Search code or title..." value="<?= htmlspecialchars($searchQuery) ?>">
                    </div>
                </div>
                <div class="col-md-3">
                    <select name="dept_id" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="">All Departments</option>
                        <?php foreach ($departments as $d): ?>
                            <option value="<?= (int) $d['department_id'] ?>" <?= $selectedDeptId === (int) $d['department_id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($d['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <select name="category" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="">All Categories</option>
                        <?php foreach (['Major', 'Core', 'General Education', 'Elective', 'Mandatory', 'Bridging'] as $cat): ?>
                            <option value="<?= $cat ?>" <?= $selectedCategory === $cat ? 'selected' : '' ?>><?= $cat ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2 text-md-end">
                    <a href="subject-mapping.php" class="btn btn-outline-secondary btn-sm w-100">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <!-- Subjects Table -->
    <div class="card border shadow-sm">
        <div class="card-header bg-body-tertiary py-3 d-flex justify-content-between align-items-center">
            <h6 class="mb-0 fw-bold"><i class="fas fa-list me-2"></i>Subject Catalog (<?= count($subjects) ?> courses)</h6>
            <span class="badge bg-primary"><?= count($subjects) ?> active</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light small text-uppercase">
                    <tr>
                        <th>Code</th>
                        <th>Course Title</th>
                        <th>Department</th>
                        <th class="text-center">Lec Units</th>
                        <th class="text-center">Lab Units</th>
                        <th class="text-center">Total Units</th>
                        <th>Category</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($subjects)): ?>
                        <tr>
                            <td colspan="9" class="text-center py-4 text-muted">No subjects found matching your criteria.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($subjects as $s): ?>
                            <tr>
                                <td class="fw-bold text-primary"><?= htmlspecialchars($s['code']) ?></td>
                                <td>
                                    <div class="fw-semibold"><?= htmlspecialchars($s['title']) ?></div>
                                    <?php if (!empty($s['description'])): ?>
                                        <small class="text-muted text-truncate d-block" style="max-width: 320px;"><?= htmlspecialchars($s['description']) ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($s['department_code'] ?? 'General') ?></span></td>
                                <td class="text-center"><?= number_format((float) $s['lecture_units'], 1) ?></td>
                                <td class="text-center"><?= number_format((float) $s['lab_units'], 1) ?></td>
                                <td class="text-center fw-bold text-primary"><?= number_format((float) $s['default_units'], 1) ?></td>
                                <td>
                                    <span class="badge bg-info-subtle text-info border"><?= htmlspecialchars($s['category']) ?></span>
                                </td>
                                <td>
                                    <span class="badge bg-<?= $s['status'] === 'Active' ? 'success' : 'secondary' ?>-subtle text-<?= $s['status'] === 'Active' ? 'success' : 'secondary' ?> border">
                                        <?= htmlspecialchars($s['status']) ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <button type="button" class="btn btn-outline-secondary btn-sm p-1 py-0 me-1" data-bs-toggle="modal" data-bs-target="#editSubjectModal<?= (int) $s['subject_id'] ?>" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <form method="POST" onsubmit="return confirm('Delete subject <?= htmlspecialchars($s['code']) ?>?');" style="display:inline;">
                                        <input type="hidden" name="action" value="delete_subject">
                                        <input type="hidden" name="subject_id" value="<?= (int) $s['subject_id'] ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm p-1 py-0" title="Delete"><i class="fas fa-trash"></i></button>
                                    </form>
                                </td>
                            </tr>

                            <!-- Edit Modal for this subject -->
                            <div class="modal fade" id="editSubjectModal<?= (int) $s['subject_id'] ?>" tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog modal-dialog-centered">
                                    <div class="modal-content border-0 shadow">
                                        <form method="POST">
                                            <input type="hidden" name="action" value="update_subject">
                                            <input type="hidden" name="subject_id" value="<?= (int) $s['subject_id'] ?>">
                                            <div class="modal-header bg-primary text-white">
                                                <h5 class="modal-title fs-6"><i class="fas fa-edit me-1"></i> Edit Subject <?= htmlspecialchars($s['code']) ?></h5>
                                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                            </div>
                                            <div class="modal-body">
                                                <div class="row g-2 mb-3">
                                                    <div class="col-4">
                                                        <label class="form-label small fw-bold">Code <span class="text-danger">*</span></label>
                                                        <input type="text" name="code" class="form-control form-control-sm" value="<?= htmlspecialchars($s['code']) ?>" required>
                                                    </div>
                                                    <div class="col-8">
                                                        <label class="form-label small fw-bold">Title <span class="text-danger">*</span></label>
                                                        <input type="text" name="title" class="form-control form-control-sm" value="<?= htmlspecialchars($s['title']) ?>" required>
                                                    </div>
                                                </div>
                                                <div class="row g-2 mb-3">
                                                    <div class="col-4">
                                                        <label class="form-label small fw-bold">Lec Units</label>
                                                        <input type="number" step="0.5" name="lecture_units" class="form-control form-control-sm" value="<?= (float) $s['lecture_units'] ?>" required>
                                                    </div>
                                                    <div class="col-4">
                                                        <label class="form-label small fw-bold">Lab Units</label>
                                                        <input type="number" step="0.5" name="lab_units" class="form-control form-control-sm" value="<?= (float) $s['lab_units'] ?>" required>
                                                    </div>
                                                    <div class="col-4">
                                                        <label class="form-label small fw-bold">Category</label>
                                                        <select name="category" class="form-select form-select-sm">
                                                            <?php foreach (['Major', 'Core', 'General Education', 'Elective', 'Mandatory', 'Bridging'] as $cat): ?>
                                                                <option value="<?= $cat ?>" <?= $s['category'] === $cat ? 'selected' : '' ?>><?= $cat ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </div>
                                                </div>
                                                <div class="row g-2 mb-3">
                                                    <div class="col-8">
                                                        <label class="form-label small fw-bold">Department</label>
                                                        <select name="department_id" class="form-select form-select-sm">
                                                            <option value="">General</option>
                                                            <?php foreach ($departments as $d): ?>
                                                                <option value="<?= (int) $d['department_id'] ?>" <?= (int)$s['department_id'] === (int)$d['department_id'] ? 'selected' : '' ?>>
                                                                    <?= htmlspecialchars($d['name']) ?>
                                                                </option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </div>
                                                    <div class="col-4">
                                                        <label class="form-label small fw-bold">Status</label>
                                                        <select name="status" class="form-select form-select-sm">
                                                            <option value="Active" <?= $s['status'] === 'Active' ? 'selected' : '' ?>>Active</option>
                                                            <option value="Inactive" <?= $s['status'] === 'Inactive' ? 'selected' : '' ?>>Inactive</option>
                                                        </select>
                                                    </div>
                                                </div>
                                                <div class="mb-3">
                                                    <label class="form-label small fw-bold">Description</label>
                                                    <textarea name="description" class="form-control form-control-sm" rows="2"><?= htmlspecialchars($s['description'] ?? '') ?></textarea>
                                                </div>
                                            </div>
                                            <div class="modal-footer py-2">
                                                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                                                <button type="submit" class="btn btn-primary btn-sm">Save Changes</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- New Subject Modal -->
<div class="modal fade" id="newSubjectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form method="POST">
                <input type="hidden" name="action" value="create_subject">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title fs-6"><i class="fas fa-plus-circle me-1"></i> Add New Subject</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-2 mb-3">
                        <div class="col-4">
                            <label class="form-label small fw-bold">Code <span class="text-danger">*</span></label>
                            <input type="text" name="code" class="form-control form-control-sm" placeholder="e.g. IT101" required>
                        </div>
                        <div class="col-8">
                            <label class="form-label small fw-bold">Title <span class="text-danger">*</span></label>
                            <input type="text" name="title" class="form-control form-control-sm" placeholder="e.g. Introduction to Computing" required>
                        </div>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-4">
                            <label class="form-label small fw-bold">Lec Units</label>
                            <input type="number" step="0.5" name="lecture_units" class="form-control form-control-sm" value="3.0" required>
                        </div>
                        <div class="col-4">
                            <label class="form-label small fw-bold">Lab Units</label>
                            <input type="number" step="0.5" name="lab_units" class="form-control form-control-sm" value="0.0" required>
                        </div>
                        <div class="col-4">
                            <label class="form-label small fw-bold">Category</label>
                            <select name="category" class="form-select form-select-sm">
                                <option value="Major">Major</option>
                                <option value="Core">Core</option>
                                <option value="General Education">General Education</option>
                                <option value="Elective">Elective</option>
                                <option value="Mandatory">Mandatory</option>
                                <option value="Bridging">Bridging</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Department</label>
                        <select name="department_id" class="form-select form-select-sm">
                            <option value="">General</option>
                            <?php foreach ($departments as $d): ?>
                                <option value="<?= (int) $d['department_id'] ?>"><?= htmlspecialchars($d['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Description</label>
                        <textarea name="description" class="form-control form-control-sm" rows="2" placeholder="Course syllabus summary..."></textarea>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm">Create Course</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../../includes/layout-end.php'; ?>
