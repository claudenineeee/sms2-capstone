<?php
/**
 * SMS 2 - Subject Equivalency Tool
 * Module: Curriculum & Subject Management
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../config/config.php';
require_once ROOT_PATH . '/config/database.php';
require_once __DIR__ . '/../models/SubjectModel.php';

$pageTitle    = 'Subject Equivalency Tool';
$activeModule = 'curriculum';
$activePage   = 'subject-equivalency-tool';
$breadcrumbs  = [
    ['label' => 'Curriculum & Subject Management', 'url' => BASE_URL . '/modules/curriculum/index.php'],
    ['label' => 'Subject Equivalency Tool', 'url' => null],
];

require_once __DIR__ . '/../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../includes/layout-start.php';

$subjectModel = new SubjectModel();
$subjects     = $subjectModel->getAll(null, null, 'Active');
$equivalencies = $subjectModel->getEquivalencies();
?>

<?php renderBreadcrumbs($breadcrumbs); ?>
<?php require_once __DIR__ . '/../includes/curriculum-header.php'; ?>

<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h1 class="h3 fw-bold mb-1 text-body-emphasis d-flex align-items-center gap-2">
                <i class="fas fa-arrows-split-up-and-left text-primary"></i>
                <span>Subject Equivalency & Credit Transfer Tool</span>
            </h1>
            <p class="text-body-secondary small mb-0">Define course equivalency matrices for transferee crediting and cross-curriculum version upgrades.</p>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2 shadow-sm" data-bs-toggle="modal" data-bs-target="#newEquivModal">
                <i class="fas fa-plus"></i>
                <span>Add Equivalency Mapping</span>
            </button>
        </div>
    </div>

    <!-- Equivalencies Table -->
    <div class="card border shadow-sm">
        <div class="card-header bg-body-tertiary py-3 d-flex justify-content-between align-items-center">
            <h6 class="mb-0 fw-bold"><i class="fas fa-table-list me-2"></i>Recognized Course Equivalencies (<?= count($equivalencies) ?> mappings)</h6>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light small text-uppercase">
                    <tr>
                        <th>Source Course (Transferee / Legacy)</th>
                        <th class="text-center" style="width: 50px;">Maps To</th>
                        <th>Target Institutional Course</th>
                        <th>Institution / Origin</th>
                        <th>Remarks / Policy</th>
                        <th>Status</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($equivalencies)): ?>
                        <tr>
                            <td colspan="7" class="text-center py-4 text-muted">No course equivalency mappings defined yet.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($equivalencies as $eq): ?>
                            <tr>
                                <td>
                                    <span class="fw-bold text-secondary"><?= htmlspecialchars($eq['source_code']) ?></span>
                                    <div class="small fw-semibold"><?= htmlspecialchars($eq['source_title']) ?> (<?= number_format((float)$eq['source_units'], 1) ?> units)</div>
                                </td>
                                <td class="text-center text-primary"><i class="fas fa-arrow-right"></i></td>
                                <td>
                                    <span class="fw-bold text-primary"><?= htmlspecialchars($eq['target_code']) ?></span>
                                    <div class="small"><?= htmlspecialchars($eq['target_title']) ?> (<?= number_format((float)$eq['target_units'], 1) ?> units)</div>
                                </td>
                                <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($eq['institution']) ?></span></td>
                                <td class="small text-muted"><?= htmlspecialchars($eq['remarks'] ?? '—') ?></td>
                                <td>
                                    <span class="badge bg-<?= $eq['status'] === 'Active' ? 'success' : 'secondary' ?>-subtle text-<?= $eq['status'] === 'Active' ? 'success' : 'secondary' ?> border">
                                        <?= htmlspecialchars($eq['status']) ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <form method="POST" onsubmit="return confirm('Delete this equivalency rule?');" style="display:inline;">
                                        <input type="hidden" name="action" value="delete_equivalency">
                                        <input type="hidden" name="id" value="<?= (int) $eq['id'] ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm p-1 py-0"><i class="fas fa-trash"></i></button>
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

<!-- Modal: New Equivalency -->
<div class="modal fade" id="newEquivModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form method="POST">
                <input type="hidden" name="action" value="add_equivalency">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title fs-6"><i class="fas fa-exchange-alt me-1"></i> Map Subject Equivalency</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-2 mb-3">
                        <div class="col-4">
                            <label class="form-label small fw-bold">Source Code <span class="text-danger">*</span></label>
                            <input type="text" name="source_code" class="form-control form-control-sm" placeholder="e.g. OLD-CS101" required>
                        </div>
                        <div class="col-8">
                            <label class="form-label small fw-bold">Source Course Title <span class="text-danger">*</span></label>
                            <input type="text" name="source_title" class="form-control form-control-sm" placeholder="e.g. Computer Fundamentals" required>
                        </div>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-bold">Source Units</label>
                            <input type="number" step="0.5" name="source_units" class="form-control form-control-sm" value="3.0" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold">Target Institutional Course <span class="text-danger">*</span></label>
                            <select name="target_subject_id" class="form-select form-select-sm" required>
                                <?php foreach ($subjects as $s): ?>
                                    <option value="<?= (int) $s['subject_id'] ?>"><?= htmlspecialchars($s['code']) ?> - <?= htmlspecialchars($s['title']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Originating Institution</label>
                        <input type="text" name="institution" class="form-control form-control-sm" value="Bestlink College of the Philippines (Legacy)">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Evaluation Remarks</label>
                        <input type="text" name="remarks" class="form-control form-control-sm" placeholder="e.g. Approved per Academic Council Res 2024-04">
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm">Save Mapping</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../../includes/layout-end.php'; ?>
