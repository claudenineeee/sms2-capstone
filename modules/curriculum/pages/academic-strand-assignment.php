<?php
/**
 * SMS 2 - Academic Strand Assignment
 * Module: Curriculum & Subject Management
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../config/config.php';
require_once ROOT_PATH . '/config/database.php';
require_once __DIR__ . '/../models/SubjectModel.php';
require_once __DIR__ . '/../models/CurriculumModel.php';

$pageTitle    = 'Academic Strand Assignment';
$activeModule = 'curriculum';
$activePage   = 'academic-strand-assignment';
$breadcrumbs  = [
    ['label' => 'Curriculum & Subject Management', 'url' => BASE_URL . '/modules/curriculum/index.php'],
    ['label' => 'Academic Strand Assignment', 'url' => null],
];

require_once __DIR__ . '/../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../includes/layout-start.php';

$subjectModel    = new SubjectModel();
$curriculumModel = new CurriculumModel();

$selectedStrandId = !empty($_GET['strand_id']) ? (int) $_GET['strand_id'] : null;

$strands     = $subjectModel->getAcademicStrands();
$mappings    = $subjectModel->getStrandMappings($selectedStrandId);
$subjects    = $subjectModel->getAll(null, null, 'Active');
$curriculums = $curriculumModel->getAll();
?>

<?php renderBreadcrumbs($breadcrumbs); ?>
<?php require_once __DIR__ . '/../includes/curriculum-header.php'; ?>

<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h1 class="h3 fw-bold mb-1 text-body-emphasis d-flex align-items-center gap-2">
                <i class="fas fa-graduation-cap text-primary"></i>
                <span>Academic Strand Alignment & Bridging Program</span>
            </h1>
            <p class="text-body-secondary small mb-0">Map Senior High School strands (STEM, ABM, HUMSS, TVL) to collegiate curriculum requirements and bridging subjects.</p>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2 shadow-sm" data-bs-toggle="modal" data-bs-target="#newMappingModal">
                <i class="fas fa-plus"></i>
                <span>Add Strand Mapping</span>
            </button>
        </div>
    </div>

    <!-- Strands Cards -->
    <div class="row g-3 mb-4">
        <?php foreach ($strands as $st): ?>
            <div class="col-md-4 col-lg">
                <div class="card border shadow-sm h-100 <?= $selectedStrandId === (int) $st['strand_id'] ? 'border-primary bg-primary-subtle' : '' ?>">
                    <div class="card-body p-3">
                        <div class="d-flex justify-content-between align-items-start mb-2">
                            <span class="badge bg-primary"><?= htmlspecialchars($st['code']) ?></span>
                            <small class="text-muted"><?= htmlspecialchars($st['track']) ?></small>
                        </div>
                        <h6 class="fw-bold mb-1" style="font-size: 0.95rem;"><?= htmlspecialchars($st['name']) ?></h6>
                        <small class="text-muted d-block mb-3"><?= htmlspecialchars($st['description'] ?? '') ?></small>
                        <a href="academic-strand-assignment.php?strand_id=<?= (int) $st['strand_id'] ?>" class="btn btn-outline-primary btn-sm w-100">
                            <?= $selectedStrandId === (int) $st['strand_id'] ? 'Selected' : 'View Mappings' ?>
                        </a>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Mappings Table -->
    <div class="card border shadow-sm">
        <div class="card-header bg-body-tertiary py-3 d-flex justify-content-between align-items-center">
            <h6 class="mb-0 fw-bold"><i class="fas fa-table me-2"></i>Strand Alignment Rules (<?= count($mappings) ?> rules)</h6>
            <?php if ($selectedStrandId): ?>
                <a href="academic-strand-assignment.php" class="btn btn-sm btn-outline-secondary">Show All Strands</a>
            <?php endif; ?>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light small text-uppercase">
                    <tr>
                        <th>SHS Strand</th>
                        <th>Target Curriculum</th>
                        <th>Subject Code</th>
                        <th>Subject Title</th>
                        <th>Rule Type</th>
                        <th>Remarks</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($mappings)): ?>
                        <tr>
                            <td colspan="7" class="text-center py-4 text-muted">No strand mapping rules found.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($mappings as $m): ?>
                            <tr>
                                <td><span class="badge bg-primary"><?= htmlspecialchars($m['strand_code']) ?></span></td>
                                <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($m['program_code'] . ' ' . $m['curriculum_version']) ?></span></td>
                                <td class="fw-bold text-primary"><?= htmlspecialchars($m['subject_code']) ?></td>
                                <td><?= htmlspecialchars($m['subject_title']) ?></td>
                                <td>
                                    <span class="badge bg-<?= $m['mapping_type'] === 'Bridging' ? 'danger' : ($m['mapping_type'] === 'Credited' ? 'success' : 'info') ?>-subtle text-<?= $m['mapping_type'] === 'Bridging' ? 'danger' : ($m['mapping_type'] === 'Credited' ? 'success' : 'info') ?> border">
                                        <?= htmlspecialchars($m['mapping_type']) ?>
                                    </span>
                                </td>
                                <td class="small text-muted"><?= htmlspecialchars($m['remarks'] ?? '—') ?></td>
                                <td class="text-end">
                                    <form method="POST" onsubmit="return confirm('Delete this strand mapping rule?');" style="display:inline;">
                                        <input type="hidden" name="action" value="delete_strand_mapping">
                                        <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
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

<!-- Modal: New Strand Mapping -->
<div class="modal fade" id="newMappingModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form method="POST">
                <input type="hidden" name="action" value="save_strand_mapping">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title fs-6"><i class="fas fa-link me-1"></i> Add Strand Alignment Rule</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Senior High Strand <span class="text-danger">*</span></label>
                        <select name="strand_id" class="form-select form-select-sm" required>
                            <?php foreach ($strands as $st): ?>
                                <option value="<?= (int) $st['strand_id'] ?>"><?= htmlspecialchars($st['code']) ?> - <?= htmlspecialchars($st['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Target Curriculum <span class="text-danger">*</span></label>
                        <select name="curriculum_id" class="form-select form-select-sm" required>
                            <?php foreach ($curriculums as $c): ?>
                                <option value="<?= (int) $c['curriculum_id'] ?>"><?= htmlspecialchars($c['program_code']) ?> <?= htmlspecialchars($c['version']) ?> - <?= htmlspecialchars($c['curriculum_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Subject <span class="text-danger">*</span></label>
                        <select name="subject_id" class="form-select form-select-sm" required>
                            <?php foreach ($subjects as $s): ?>
                                <option value="<?= (int) $s['subject_id'] ?>"><?= htmlspecialchars($s['code']) ?> - <?= htmlspecialchars($s['title']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Mapping Rule Type</label>
                        <select name="mapping_type" class="form-select form-select-sm">
                            <option value="Required">Required (Must be taken)</option>
                            <option value="Credited">Credited (Automatic course credit from SHS)</option>
                            <option value="Bridging">Bridging (Non-credit remedial requirement for non-STEM/TVL)</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Remarks / Admission Policy Note</label>
                        <input type="text" name="remarks" class="form-control form-control-sm" placeholder="e.g. Waived for STEM graduates">
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm">Save Rule</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../../includes/layout-end.php'; ?>
