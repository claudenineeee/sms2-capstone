<?php
/**
 * SMS 2 - Curriculum Module Shared Header & Toast Notifier
 */

declare(strict_types=1);

require_once __DIR__ . '/../controllers/CurriculumController.php';

// Automatically handle any incoming POST requests on this page
$curriculumController = new CurriculumController();
$curriculumController->handleRequest();

// Toast alert notification from session
$curriculumToast = $_SESSION['curriculum_toast'] ?? null;
if ($curriculumToast) {
    unset($_SESSION['curriculum_toast']);
}

// Active page key from caller
$currentPage = $activePage ?? '';

$navGroups = [
    'Curriculum Setup' => [
        ['slug' => 'curriculum-builder', 'title' => 'Curriculum Builder', 'icon' => 'fa-sitemap'],
        ['slug' => 'subject-mapping', 'title' => 'Subject Mapping', 'icon' => 'fa-book'],
        ['slug' => 'pre-requisite-configuration', 'title' => 'Prerequisites', 'icon' => 'fa-code-branch'],
        ['slug' => 'electives-manager', 'title' => 'Electives', 'icon' => 'fa-tags'],
        ['slug' => 'academic-strand-assignment', 'title' => 'Strand Assignment', 'icon' => 'fa-graduation-cap'],
    ],
    'Subject Management' => [
        ['slug' => 'subject-offering-history', 'title' => 'Offering History', 'icon' => 'fa-history'],
        ['slug' => 'subject-equivalency-tool', 'title' => 'Equivalency Tool', 'icon' => 'fa-arrows-split-up-and-left'],
        ['slug' => 'grade-weighting-setup', 'title' => 'Grade Weighting', 'icon' => 'fa-percent'],
    ],
    'Validation & Export' => [
        ['slug' => 'ched-deped-validator', 'title' => 'CHED Validator', 'icon' => 'fa-clipboard-check'],
        ['slug' => 'curriculum-export-tool', 'title' => 'Export Tool', 'icon' => 'fa-file-export'],
    ],
];
?>

<!-- ================= Toast Notification Container ================= -->
<div class="toast-container position-fixed bottom-0 end-0 p-3" style="z-index: 9999;">
    <?php if ($curriculumToast): ?>
        <div class="toast align-items-center text-white bg-<?= htmlspecialchars($curriculumToast['type'] === 'danger' ? 'danger' : 'success') ?> border-0 show shadow-lg" role="alert" aria-live="assertive" aria-atomic="true">
            <div class="d-flex">
                <div class="toast-body d-flex align-items-center gap-2">
                    <i class="fas <?= $curriculumToast['type'] === 'danger' ? 'fa-triangle-exclamation' : 'fa-circle-check' ?> fs-5"></i>
                    <span><?= htmlspecialchars($curriculumToast['message']) ?></span>
                </div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
            </div>
        </div>
    <?php endif; ?>
    <div id="dynamicCurriculumToast" class="toast align-items-center text-white border-0 shadow-lg d-none" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="d-flex">
            <div class="toast-body d-flex align-items-center gap-2">
                <i class="fas fa-info-circle fs-5" id="dynamicToastIcon"></i>
                <span id="dynamicToastMsg"></span>
            </div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
        </div>
    </div>
</div>

<script>
function showToast(message, type = 'success') {
    const toastEl = document.getElementById('dynamicCurriculumToast');
    const msgEl = document.getElementById('dynamicToastMsg');
    const iconEl = document.getElementById('dynamicToastIcon');
    if (!toastEl) return;
    
    toastEl.className = 'toast align-items-center text-white border-0 shadow-lg bg-' + (type === 'danger' ? 'danger' : (type === 'warning' ? 'warning text-dark' : 'success'));
    iconEl.className = 'fas ' + (type === 'danger' ? 'fa-triangle-exclamation' : (type === 'warning' ? 'fa-circle-exclamation' : 'fa-circle-check')) + ' fs-5';
    msgEl.textContent = message;
    
    toastEl.classList.remove('d-none');
    const bsToast = new bootstrap.Toast(toastEl, { delay: 4000 });
    bsToast.show();
}
</script>

<!-- ================= Quick Navigation Bar ================= -->
<div class="card border shadow-sm mb-4">
    <div class="card-body py-2 px-3">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="d-flex flex-wrap align-items-center gap-1">
                <span class="text-body-secondary small fw-bold text-uppercase me-2"><i class="fas fa-compass me-1"></i>Curriculum:</span>
                <?php foreach ($navGroups as $groupLabel => $items): ?>
                    <div class="btn-group btn-group-sm me-1 mb-1">
                        <button type="button" class="btn btn-outline-secondary dropdown-toggle py-1 px-2 text-truncate" data-bs-toggle="dropdown" aria-expanded="false" style="max-width: 160px;">
                            <?= htmlspecialchars($groupLabel) ?>
                        </button>
                        <ul class="dropdown-menu shadow-sm">
                            <?php foreach ($items as $navItem): ?>
                                <li>
                                    <a class="dropdown-item d-flex align-items-center gap-2 <?= $currentPage === $navItem['slug'] ? 'active fw-bold' : '' ?>"
                                       href="<?= BASE_URL ?>/modules/curriculum/pages/<?= $navItem['slug'] ?>.php">
                                        <i class="fas <?= $navItem['icon'] ?> text-muted"></i>
                                        <?= htmlspecialchars($navItem['title']) ?>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endforeach; ?>
            </div>
            <div>
                <a href="<?= BASE_URL ?>/modules/curriculum/index.php" class="btn btn-sm btn-light border text-body-secondary py-1 px-2">
                    <i class="fas fa-th-large me-1"></i>All Modules
                </a>
            </div>
        </div>
    </div>
</div>
