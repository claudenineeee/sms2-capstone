<?php
/**
 * SMS 2 - Grade Weighting Setup
 * Module: Curriculum & Subject Management
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../config/config.php';
require_once ROOT_PATH . '/config/database.php';
require_once __DIR__ . '/../models/SubjectModel.php';

$pageTitle    = 'Grade Weighting Setup';
$activeModule = 'curriculum';
$activePage   = 'grade-weighting-setup';
$breadcrumbs  = [
    ['label' => 'Curriculum & Subject Management', 'url' => BASE_URL . '/modules/curriculum/index.php'],
    ['label' => 'Grade Weighting Setup', 'url' => null],
];

require_once __DIR__ . '/../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../includes/layout-start.php';

$subjectModel = new SubjectModel();
$subjects     = $subjectModel->getAll(null, null, 'Active');
?>

<?php renderBreadcrumbs($breadcrumbs); ?>
<?php require_once __DIR__ . '/../includes/curriculum-header.php'; ?>

<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h1 class="h3 fw-bold mb-1 text-body-emphasis d-flex align-items-center gap-2">
                <i class="fas fa-percent text-primary"></i>
                <span>Grade Weighting & Evaluation Criteria Setup</span>
            </h1>
            <p class="text-body-secondary small mb-0">Configure lecture vs. laboratory distribution and periodic grading weights (prelim, midterm, finals) per course.</p>
        </div>
    </div>

    <!-- Weighting Table -->
    <div class="card border shadow-sm">
        <div class="card-header bg-body-tertiary py-3 d-flex justify-content-between align-items-center">
            <h6 class="mb-0 fw-bold"><i class="fas fa-sliders me-2"></i>Course Grading Distributions (<?= count($subjects) ?> courses)</h6>
            <span class="badge bg-light text-dark border">Passing Grade Standard: 75.0%</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light small text-uppercase">
                    <tr>
                        <th>Code</th>
                        <th>Course Title</th>
                        <th class="text-center">Units</th>
                        <th class="text-center">Lecture %</th>
                        <th class="text-center">Lab %</th>
                        <th class="text-center">Prelim</th>
                        <th class="text-center">Midterm</th>
                        <th class="text-center">Finals</th>
                        <th class="text-center">Pass %</th>
                        <th class="text-end">Configure</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($subjects as $s): ?>
                        <?php $gw = $subjectModel->getGradeWeighting((int) $s['subject_id']); ?>
                        <tr>
                            <td class="fw-bold text-primary"><?= htmlspecialchars($s['code']) ?></td>
                            <td><?= htmlspecialchars($s['title']) ?></td>
                            <td class="text-center"><?= number_format((float) $s['default_units'], 1) ?></td>
                            <td class="text-center fw-semibold text-primary">
                                <?= $gw ? number_format((float)$gw['lecture_percentage'], 0) : '60' ?>%
                            </td>
                            <td class="text-center fw-semibold text-info">
                                <?= $gw ? number_format((float)$gw['lab_percentage'], 0) : '40' ?>%
                            </td>
                            <td class="text-center small"><?= $gw ? number_format((float)$gw['prelim_weight'], 0) : '30' ?>%</td>
                            <td class="text-center small"><?= $gw ? number_format((float)$gw['midterm_weight'], 0) : '30' ?>%</td>
                            <td class="text-center small"><?= $gw ? number_format((float)$gw['finals_weight'], 0) : '40' ?>%</td>
                            <td class="text-center">
                                <span class="badge bg-success-subtle text-success border">
                                    <?= $gw ? number_format((float)$gw['passing_grade'], 1) : '75.0' ?>%
                                </span>
                            </td>
                            <td class="text-end">
                                <button type="button" class="btn btn-outline-secondary btn-sm p-1 py-0" data-bs-toggle="modal" data-bs-target="#weightModal<?= (int) $s['subject_id'] ?>">
                                    <i class="fas fa-cog"></i> Adjust
                                </button>
                            </td>
                        </tr>

                        <!-- Modal to Edit Weighting -->
                        <div class="modal fade" id="weightModal<?= (int) $s['subject_id'] ?>" tabindex="-1" aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered">
                                <div class="modal-content border-0 shadow">
                                    <form method="POST">
                                        <input type="hidden" name="action" value="save_grade_weighting">
                                        <input type="hidden" name="subject_id" value="<?= (int) $s['subject_id'] ?>">
                                        <div class="modal-header bg-primary text-white">
                                            <h5 class="modal-title fs-6"><i class="fas fa-sliders me-1"></i> Grade Weighting: <?= htmlspecialchars($s['code']) ?></h5>
                                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                        </div>
                                        <div class="modal-body">
                                            <h6 class="fw-bold mb-3"><?= htmlspecialchars($s['title']) ?></h6>
                                            <div class="row g-2 mb-3">
                                                <div class="col-6">
                                                    <label class="form-label small fw-bold">Lecture Percentage (%)</label>
                                                    <input type="number" step="1" name="lecture_percentage" class="form-control form-control-sm" value="<?= $gw ? (float)$gw['lecture_percentage'] : 60 ?>" required>
                                                </div>
                                                <div class="col-6">
                                                    <label class="form-label small fw-bold">Laboratory Percentage (%)</label>
                                                    <input type="number" step="1" name="lab_percentage" class="form-control form-control-sm" value="<?= $gw ? (float)$gw['lab_percentage'] : 40 ?>" required>
                                                </div>
                                                <small class="text-muted">Lecture % + Lab % must total 100%.</small>
                                            </div>
                                            <hr class="my-2">
                                            <div class="row g-2 mb-3">
                                                <div class="col-4">
                                                    <label class="form-label small fw-bold">Prelim Weight (%)</label>
                                                    <input type="number" step="1" name="prelim_weight" class="form-control form-control-sm" value="<?= $gw ? (float)$gw['prelim_weight'] : 30 ?>" required>
                                                </div>
                                                <div class="col-4">
                                                    <label class="form-label small fw-bold">Midterm Weight (%)</label>
                                                    <input type="number" step="1" name="midterm_weight" class="form-control form-control-sm" value="<?= $gw ? (float)$gw['midterm_weight'] : 30 ?>" required>
                                                </div>
                                                <div class="col-4">
                                                    <label class="form-label small fw-bold">Finals Weight (%)</label>
                                                    <input type="number" step="1" name="finals_weight" class="form-control form-control-sm" value="<?= $gw ? (float)$gw['finals_weight'] : 40 ?>" required>
                                                </div>
                                                <small class="text-muted">Prelim + Midterm + Finals must total 100%.</small>
                                            </div>
                                            <div class="mb-2">
                                                <label class="form-label small fw-bold">Minimum Passing Grade (%)</label>
                                                <input type="number" step="0.5" name="passing_grade" class="form-control form-control-sm" value="<?= $gw ? (float)$gw['passing_grade'] : 75.0 ?>" required>
                                            </div>
                                        </div>
                                        <div class="modal-footer py-2">
                                            <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                                            <button type="submit" class="btn btn-primary btn-sm">Save Grade Weights</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../../includes/layout-end.php'; ?>
