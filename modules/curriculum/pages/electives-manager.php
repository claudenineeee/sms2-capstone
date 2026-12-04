<?php
/**
 * SMS 2 - Electives Manager
 * Module: Curriculum & Subject Management
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../config/config.php';
require_once ROOT_PATH . '/config/database.php';
require_once __DIR__ . '/../models/SubjectModel.php';
require_once __DIR__ . '/../models/CurriculumModel.php';

$pageTitle    = 'Electives Manager';
$activeModule = 'curriculum';
$activePage   = 'electives-manager';
$breadcrumbs  = [
    ['label' => 'Curriculum & Subject Management', 'url' => BASE_URL . '/modules/curriculum/index.php'],
    ['label' => 'Electives Manager', 'url' => null],
];

require_once __DIR__ . '/../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../includes/layout-start.php';

$subjectModel    = new SubjectModel();
$curriculumModel = new CurriculumModel();

// Fetch all elective courses
$electiveSubjects = $subjectModel->getAll(null, 'Elective', null);
$curriculums = $curriculumModel->getAll();

// Fetch all elective mappings from curriculum_subjects
$pdo = getCurriculumDatabaseConnection();
$sql = "SELECT cs.*, c.program_code, c.version AS curriculum_version,
               s.code AS subject_code, s.title AS subject_title, s.default_units
        FROM curriculum_subjects cs
        INNER JOIN curriculums c ON cs.curriculum_id = c.curriculum_id
        INNER JOIN subjects s ON cs.subject_id = s.subject_id
        WHERE cs.is_elective = 1
        ORDER BY cs.elective_group ASC, s.code ASC";
$electiveMappings = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

// Group by track
$tracks = [];
foreach ($electiveMappings as $em) {
    $grp = !empty($em['elective_group']) ? $em['elective_group'] : 'General Elective Track';
    $tracks[$grp][] = $em;
}
?>

<?php renderBreadcrumbs($breadcrumbs); ?>
<?php require_once __DIR__ . '/../includes/curriculum-header.php'; ?>

<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h1 class="h3 fw-bold mb-1 text-body-emphasis d-flex align-items-center gap-2">
                <i class="fas fa-tags text-primary"></i>
                <span>Electives & Specialization Tracks Manager</span>
            </h1>
            <p class="text-body-secondary small mb-0">Group elective course clusters, manage track specializations, and assign available tracks to degree programs.</p>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2 shadow-sm" data-bs-toggle="modal" data-bs-target="#newElectiveModal">
                <i class="fas fa-plus"></i>
                <span>New Elective Course</span>
            </button>
        </div>
    </div>

    <!-- Overview Cards -->
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="card border shadow-sm h-100">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="rounded-circle bg-primary-subtle p-3 text-primary">
                        <i class="fas fa-layer-group fs-4"></i>
                    </div>
                    <div>
                        <small class="text-muted text-uppercase fw-bold">Active Tracks</small>
                        <h4 class="mb-0 fw-bold"><?= count($tracks) ?></h4>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border shadow-sm h-100">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="rounded-circle bg-success-subtle p-3 text-success">
                        <i class="fas fa-book-open fs-4"></i>
                    </div>
                    <div>
                        <small class="text-muted text-uppercase fw-bold">Elective Offerings</small>
                        <h4 class="mb-0 fw-bold"><?= count($electiveSubjects) ?></h4>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border shadow-sm h-100">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="rounded-circle bg-info-subtle p-3 text-info">
                        <i class="fas fa-graduation-cap fs-4"></i>
                    </div>
                    <div>
                        <small class="text-muted text-uppercase fw-bold">Assigned Program Slots</small>
                        <h4 class="mb-0 fw-bold"><?= count($electiveMappings) ?></h4>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Elective Clusters by Track -->
    <?php if (empty($tracks)): ?>
        <div class="card border shadow-sm text-center py-5">
            <div class="card-body">
                <i class="fas fa-folder-open text-muted fs-1 mb-3"></i>
                <h5 class="fw-bold">No Elective Tracks Configured</h5>
                <p class="text-muted small">Assign elective courses to curriculums in Curriculum Builder or create new elective courses below.</p>
            </div>
        </div>
    <?php else: ?>
        <?php foreach ($tracks as $trackName => $items): ?>
            <div class="card border shadow-sm mb-4">
                <div class="card-header bg-body-tertiary d-flex justify-content-between align-items-center py-2">
                    <h6 class="mb-0 fw-bold text-primary">
                        <i class="fas fa-cubes me-2"></i><?= htmlspecialchars($trackName) ?>
                    </h6>
                    <span class="badge bg-secondary"><?= count($items) ?> Courses</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" style="font-size: 0.9rem;">
                        <thead class="table-light small text-uppercase">
                            <tr>
                                <th>Course Code</th>
                                <th>Course Title</th>
                                <th>Program Curriculum</th>
                                <th>Year Level</th>
                                <th>Semester</th>
                                <th class="text-center">Units</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($items as $em): ?>
                                <tr>
                                    <td class="fw-bold text-primary"><?= htmlspecialchars($em['subject_code']) ?></td>
                                    <td><?= htmlspecialchars($em['subject_title']) ?></td>
                                    <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($em['program_code'] . ' ' . $em['curriculum_version']) ?></span></td>
                                    <td>Year <?= (int) $em['year_level'] ?></td>
                                    <td>Semester <?= (int) $em['semester'] ?></td>
                                    <td class="text-center"><?= number_format((float) $em['default_units'], 1) ?></td>
                                    <td class="text-end">
                                        <form method="POST" onsubmit="return confirm('Remove elective from this curriculum slot?');" style="display:inline;">
                                            <input type="hidden" name="action" value="remove_subject">
                                            <input type="hidden" name="curriculum_id" value="<?= (int) $em['curriculum_id'] ?>">
                                            <input type="hidden" name="subject_id" value="<?= (int) $em['subject_id'] ?>">
                                            <button type="submit" class="btn btn-outline-danger btn-sm p-1 py-0"><i class="fas fa-trash"></i></button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<!-- Modal: New Elective Course -->
<div class="modal fade" id="newElectiveModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form method="POST">
                <input type="hidden" name="action" value="create_subject">
                <input type="hidden" name="category" value="Elective">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title fs-6"><i class="fas fa-plus-circle me-1"></i> Add New Elective Course</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-2 mb-3">
                        <div class="col-4">
                            <label class="form-label small fw-bold">Code <span class="text-danger">*</span></label>
                            <input type="text" name="code" class="form-control form-control-sm" placeholder="e.g. ELEC-01" required>
                        </div>
                        <div class="col-8">
                            <label class="form-label small fw-bold">Title <span class="text-danger">*</span></label>
                            <input type="text" name="title" class="form-control form-control-sm" placeholder="e.g. Artificial Intelligence" required>
                        </div>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-bold">Lec Units</label>
                            <input type="number" step="0.5" name="lecture_units" class="form-control form-control-sm" value="2.0" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold">Lab Units</label>
                            <input type="number" step="0.5" name="lab_units" class="form-control form-control-sm" value="1.0" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Description / Track Specialization Focus</label>
                        <textarea name="description" class="form-control form-control-sm" rows="2" placeholder="Syllabus overview..."></textarea>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm">Create Elective</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../../includes/layout-end.php'; ?>
