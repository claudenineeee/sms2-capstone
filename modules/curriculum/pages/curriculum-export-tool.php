<?php
/**
 * SMS 2 - Curriculum Export Tool
 * Module: Curriculum & Subject Management
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../config/config.php';
require_once ROOT_PATH . '/config/database.php';
require_once __DIR__ . '/../models/CurriculumModel.php';

$pageTitle    = 'Curriculum Export Tool';
$activeModule = 'curriculum';
$activePage   = 'curriculum-export-tool';
$breadcrumbs  = [
    ['label' => 'Curriculum & Subject Management', 'url' => BASE_URL . '/modules/curriculum/index.php'],
    ['label' => 'Curriculum Export Tool', 'url' => null],
];

$curriculumModel = new CurriculumModel();
$curriculums     = $curriculumModel->getAll();

$selectedId = !empty($_GET['id']) ? (int) $_GET['id'] : (!empty($curriculums[0]['curriculum_id']) ? (int) $curriculums[0]['curriculum_id'] : 0);
$activeCurriculum = $selectedId > 0 ? $curriculumModel->getById($selectedId) : null;
$subjects = $selectedId > 0 ? $curriculumModel->getSubjects($selectedId) : [];

// Handle CSV Export
if (isset($_GET['format']) && $_GET['format'] === 'csv' && $activeCurriculum) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Curriculum_' . $activeCurriculum['program_code'] . '_' . $activeCurriculum['version'] . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Year Level', 'Semester', 'Course Code', 'Course Title', 'Lecture Units', 'Lab Units', 'Total Units', 'Category', 'Prerequisites']);
    foreach ($subjects as $s) {
        $prereqList = !empty($s['prerequisites']) ? implode('; ', array_map(fn($p) => $p['prereq_code'], $s['prerequisites'])) : 'None';
        fputcsv($out, [
            $s['year_level'],
            $s['semester'],
            $s['code'],
            $s['title'],
            $s['lecture_units'],
            $s['lab_units'],
            $s['default_units'],
            $s['category'],
            $prereqList,
        ]);
    }
    fclose($out);
    exit;
}

// Organize prospectus by year and semester for preview
$prospectus = [
    1 => [1 => [], 2 => []],
    2 => [1 => [], 2 => []],
    3 => [1 => [], 2 => []],
    4 => [1 => [], 2 => []],
];
foreach ($subjects as $s) {
    $yr = (int) $s['year_level'];
    $sem = (int) $s['semester'];
    $prospectus[$yr][$sem][] = $s;
}

require_once __DIR__ . '/../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../includes/layout-start.php';
?>

<?php renderBreadcrumbs($breadcrumbs); ?>
<?php require_once __DIR__ . '/../includes/curriculum-header.php'; ?>

<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2 no-print">
        <div>
            <h1 class="h3 fw-bold mb-1 text-body-emphasis d-flex align-items-center gap-2">
                <i class="fas fa-file-export text-primary"></i>
                <span>Curriculum Export & Prospectus Publisher</span>
            </h1>
            <p class="text-body-secondary small mb-0">Generate print-ready curriculum prospectuses, CSV exports for student records, and JSON datasets for external modules.</p>
        </div>
        <div class="d-flex gap-2">
            <?php if ($activeCurriculum): ?>
                <a href="curriculum-export-tool.php?id=<?= $selectedId ?>&format=csv" class="btn btn-outline-success d-inline-flex align-items-center gap-2">
                    <i class="fas fa-file-csv"></i>
                    <span>Export CSV</span>
                </a>
                <a href="<?= BASE_URL ?>/modules/curriculum/api/curriculum-data.php?curriculum_id=<?= $selectedId ?>" target="_blank" class="btn btn-outline-info d-inline-flex align-items-center gap-2">
                    <i class="fas fa-code"></i>
                    <span>JSON API</span>
                </a>
                <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2" onclick="window.print()">
                    <i class="fas fa-print"></i>
                    <span>Print Prospectus</span>
                </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Curriculum Selector -->
    <div class="card border shadow-sm mb-4 no-print">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-center">
                <div class="col-md-6">
                    <label class="form-label small fw-bold text-muted mb-1">Select Curriculum Prospectus</label>
                    <select name="id" class="form-select form-select-sm" onchange="this.form.submit()">
                        <?php foreach ($curriculums as $c): ?>
                            <option value="<?= (int) $c['curriculum_id'] ?>" <?= $selectedId === (int) $c['curriculum_id'] ? 'selected' : '' ?>>
                                [<?= htmlspecialchars($c['program_code']) ?>] <?= htmlspecialchars($c['curriculum_name']) ?> (v<?= htmlspecialchars($c['version']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </form>
        </div>
    </div>

    <?php if ($activeCurriculum): ?>
        <!-- Printable Document Container -->
        <div class="card border shadow-sm p-4 bg-white" id="printableProspectus">
            <!-- Institutional Header -->
            <div class="text-center mb-4 pb-3 border-bottom">
                <h4 class="fw-bold mb-0 text-uppercase"><?= defined('INSTITUTION') ? INSTITUTION : 'Bestlink College of the Philippines' ?></h4>
                <div class="text-muted small">Office of Academic Affairs & Registrar</div>
                <h5 class="fw-bold text-primary mt-3 text-uppercase">OFFICIAL CURRICULUM PROSPECTUS</h5>
                <h6 class="fw-bold mb-1">[<?= htmlspecialchars($activeCurriculum['program_code']) ?>] <?= htmlspecialchars($activeCurriculum['curriculum_name']) ?></h6>
                <div class="small text-muted">
                    Effective Academic Year: <?= (int)$activeCurriculum['effective_year_start'] ?> - <?= $activeCurriculum['effective_year_end'] ? (int)$activeCurriculum['effective_year_end'] : 'Present' ?> · Version <?= htmlspecialchars($activeCurriculum['version']) ?>
                </div>
            </div>

            <!-- Prospectus Tables by Year -->
            <?php for ($y = 1; $y <= 4; $y++): ?>
                <div class="mb-4">
                    <h6 class="fw-bold text-uppercase border-bottom pb-1 text-primary">YEAR LEVEL <?= $y ?></h6>
                    <div class="row g-3">
                        <?php for ($s = 1; $s <= 2; $s++): ?>
                            <div class="col-md-6">
                                <div class="border rounded p-2 h-100">
                                    <div class="d-flex justify-content-between align-items-center mb-2 pb-1 border-bottom small fw-bold text-muted">
                                        <span><?= $s === 1 ? 'FIRST SEMESTER' : 'SECOND SEMESTER' ?></span>
                                        <span><?= number_format(array_sum(array_map(fn($item) => (float)$item['default_units'], $prospectus[$y][$s])), 1) ?> Units</span>
                                    </div>
                                    <table class="table table-sm table-bordered align-middle mb-0" style="font-size: 0.8rem;">
                                        <thead class="table-light">
                                            <tr>
                                                <th>Code</th>
                                                <th>Course Title</th>
                                                <th class="text-center">Units</th>
                                                <th>Prerequisites</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (empty($prospectus[$y][$s])): ?>
                                                <tr><td colspan="4" class="text-center text-muted">No courses scheduled.</td></tr>
                                            <?php else: ?>
                                                <?php foreach ($prospectus[$y][$s] as $subj): ?>
                                                    <tr>
                                                        <td class="fw-bold"><?= htmlspecialchars($subj['code']) ?></td>
                                                        <td><?= htmlspecialchars($subj['title']) ?></td>
                                                        <td class="text-center"><?= number_format((float)$subj['default_units'], 1) ?></td>
                                                        <td class="small text-muted">
                                                            <?= !empty($subj['prerequisites']) ? htmlspecialchars(implode(', ', array_map(fn($p) => $p['prereq_code'], $subj['prerequisites']))) : 'None' ?>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        <?php endfor; ?>
                    </div>
                </div>
            <?php endfor; ?>

            <!-- Signatures Footer -->
            <div class="row text-center mt-5 pt-4 border-top" style="font-size: 0.85rem;">
                <div class="col-4">
                    <div class="fw-bold border-bottom pb-4 mb-1">Prepared by:</div>
                    <div>Curriculum Committee Chair</div>
                </div>
                <div class="col-4">
                    <div class="fw-bold border-bottom pb-4 mb-1">Recommended by:</div>
                    <div>Dean, Academic Affairs</div>
                </div>
                <div class="col-4">
                    <div class="fw-bold border-bottom pb-4 mb-1">Approved by:</div>
                    <div>College President / Registrar</div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<style>
@media print {
    .no-print, .sidebar, .navbar, .page-header, .breadcrumb, footer, .toast-container {
        display: none !important;
    }
    body, .main-content, #printableProspectus {
        background: #fff !important;
        padding: 0 !important;
        margin: 0 !important;
        border: none !important;
        box-shadow: none !important;
    }
}
</style>

<?php require_once __DIR__ . '/../../../includes/layout-end.php'; ?>
