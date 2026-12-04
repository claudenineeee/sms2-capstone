<?php
require_once __DIR__ . '/../../../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../controllers/FacultyPerformanceController.php';

$pdo = function_exists('facultyDb') ? facultyDb() : null;

$controller = new FacultyPerformanceController($pdo);
$data       = $controller->handleRequest();
extract($data);

$pageTitle    = 'Faculty Performance';
$activeModule = 'faculty';
$activePage   = 'faculty-performance';
$breadcrumbs  = [
    ['label' => 'Faculty Management', 'url' => BASE_URL . '/modules/faculty/index.php'],
    ['label' => 'Faculty Performance', 'url' => null],
];

require_once __DIR__ . '/../../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../../includes/layout-start.php';
?>

<style>
    #aiModalBody .ai-insight-text {
        font-size: 14px;
        line-height: 1.65;
        color: var(--bs-body-color);
        white-space: pre-wrap;
    }
</style>

<div class="page-header d-flex justify-content-between align-items-start flex-wrap gap-2">
    <div>
        <h1><i class="fas fa-chalkboard-teacher text-sms-primary me-2"></i> Faculty Performance</h1>
        <p class="text-muted mb-0">Showing faculty assigned to <strong><?= htmlspecialchars($headDepartment, ENT_QUOTES, 'UTF-8') ?></strong></p>
        <small class="text-muted">Overall = 50% Student + 30% Peer + 20% Department Head</small>
    </div>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-2"
                id="aiDeptSummaryBtn">
            <i class="fas fa-wand-magic-sparkles"></i>
            <span>AI Department Summary</span>
        </button>
    </div>
</div>

<!-- Metric Summary Cards -->
<div class="row g-3 mb-4">
    <div class="col-12 col-md-4">
        <section class="card stat-card warning border shadow-sm position-relative h-100">
            <div class="card-body d-flex align-items-center">
                <div class="stat-icon me-3 text-warning fs-4"><i class="fas fa-trophy"></i></div>
                <div>
                    <h6 class="text-muted mb-0 small text-uppercase fw-bold">Top Performers</h6>
                    <h4 class="mb-0 fw-bold"><?= htmlspecialchars((string)($summary['top_performers'] ?? 0)) ?></h4>
                    <small class="text-success fw-semibold" style="font-size: 0.75rem;">
                        <i class="fas fa-star me-1"></i>Rating ≥ 4.5
                    </small>
                </div>
            </div>
        </section>
    </div>

    <div class="col-12 col-md-4">
        <section class="card stat-card success border shadow-sm position-relative h-100">
            <div class="card-body d-flex align-items-center">
                <div class="stat-icon me-3 text-success fs-4"><i class="fas fa-chart-line"></i></div>
                <div>
                    <h6 class="text-muted mb-0 small text-uppercase fw-bold">Dept Average</h6>
                    <h4 class="mb-0 fw-bold"><?= htmlspecialchars((string)($summary['dept_avg'] ?? '0.0')) ?></h4>
                    <small class="text-success fw-semibold" style="font-size: 0.75rem;">
                        <i class="fas fa-arrow-trend-up me-1"></i>Overall Score
                    </small>
                </div>
            </div>
        </section>
    </div>

    <div class="col-12 col-md-4">
        <section class="card stat-card info border shadow-sm position-relative h-100">
            <div class="card-body d-flex align-items-center">
                <div class="stat-icon me-3 text-info fs-4"><i class="fas fa-user-check"></i></div>
                <div>
                    <h6 class="text-muted mb-0 small text-uppercase fw-bold">Fully Evaluated</h6>
                    <h4 class="mb-0 fw-bold"><?= (int)($summary['total_evaluated'] ?? 0) ?> <span class="text-muted fs-6 fw-normal">/ <?= (int)($summary['total_faculty'] ?? 0) ?></span></h4>
                    <small class="text-success fw-semibold" style="font-size: 0.75rem;">
                        <i class="fas fa-check-circle me-1"></i>All 3 sources complete
                    </small>
                </div>
            </div>
        </section>
    </div>
</div>

<!-- Top Performers List -->
<div class="card border shadow-sm p-3 bg-white mb-4">
    <h6 class="fw-bold mb-3"><i class="fas fa-trophy text-warning me-1"></i> Top Performers <span class="text-muted fw-normal small">(Rating ≥ 4.5)</span></h6>
    <div class="d-flex flex-wrap gap-3">
        <?php if (!empty($topPerformers)): ?>
            <?php foreach ($topPerformers as $top): ?>
                <div class="card border p-3 text-center shadow-xs" style="min-width: 150px;">
                    <div class="mb-2"><i class="fas fa-user-circle fa-2x text-primary"></i></div>
                    <div class="fw-bold small text-truncate" style="max-width: 130px;"><?= htmlspecialchars($top['full_name']) ?></div>
                    <div class="text-success fw-bold mt-1"><?= number_format((float)$top['overall'], 1) ?> <i class="fas fa-arrow-up small"></i></div>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="card border p-3 text-center shadow-xs text-muted" style="min-width: 150px;">
                <div class="mb-2"><i class="fas fa-user-circle fa-2x text-secondary"></i></div>
                <div class="fw-bold small">Pending Data</div>
                <div class="text-muted small mt-1">0.0 —</div>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Search & Auto-Filter Bar -->
<div class="card border shadow-sm p-3 bg-white mb-4">
    <form id="searchForm" class="row g-2 align-items-end">
        <div class="col-12 col-md-5">
            <label class="form-label small fw-bold text-muted text-uppercase mb-1">Faculty Name</label>
            <input type="text" id="searchInput" name="search_name" class="form-control form-control-sm" placeholder="Search faculty..." value="<?= htmlspecialchars($searchName) ?>">
        </div>
        <div class="col-12 col-md-3">
            <label class="form-label small fw-bold text-muted text-uppercase mb-1">Evaluation Period</label>
            <select id="periodInput" name="evaluation_period" class="form-select form-select-sm">
                <option value="">All Periods</option>
                <option value="2nd Semester 2025" <?= $searchPeriod === '2nd Semester 2025' ? 'selected' : '' ?>>2nd Semester 2025</option>
                <option value="1st Semester 2025" <?= $searchPeriod === '1st Semester 2025' ? 'selected' : '' ?>>1st Semester 2025</option>
            </select>
        </div>
        <div class="col-12 col-md-3">
            <label class="form-label small fw-bold text-muted text-uppercase mb-1">Rating Range</label>
            <select id="ratingInput" name="rating_range" class="form-select form-select-sm">
                <option value="">All</option>
                <option value="4.5-5.0" <?= $ratingRange === '4.5-5.0' ? 'selected' : '' ?>>4.5 - 5.0</option>
                <option value="3.5-4.4" <?= $ratingRange === '3.5-4.4' ? 'selected' : '' ?>>3.5 - 4.4</option>
                <option value="0.0-3.4" <?= $ratingRange === '0.0-3.4' ? 'selected' : '' ?>>Below 3.5</option>
            </select>
        </div>
        <div class="col-12 col-md-1 text-end">
            <button type="button" class="btn btn-sm btn-outline-secondary w-100" onclick="resetSearchFilters()" title="Reset Filters"><i class="fas fa-sync-alt"></i></button>
        </div>
    </form>
</div>

<!-- Performance Overview Table -->
<div class="card border shadow-sm p-3 bg-white">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="fw-bold mb-0">Performance Overview</h5>
        <select class="form-select form-select-sm w-auto bg-white text-dark fw-medium border shadow-sm">
            <option selected>10 per page</option>
        </select>
    </div>

    <div class="table-responsive">
        <table class="table align-middle text-dark mb-0">
            <thead class="table-light text-uppercase small text-muted">
                <tr>
                    <th>Faculty</th>
                    <th>Overall</th>
                    <th>Department Head</th>
                    <th>Peer-to-Peer</th>
                    <th>Student</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody id="tableBody">
                <?php if (!empty($facultyList)): ?>
                    <?php foreach ($facultyList as $row): ?>
                        <?= $controller->renderRowPublic($row) ?>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6" class="text-center text-muted py-4">No faculty members found matching your search in this department.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div id="paginationContainer"></div>
</div>

<!-- AI Insight Modal -->
<div class="modal fade" id="aiModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">
          <i class="fas fa-wand-magic-sparkles text-primary me-2"></i>
          <span id="aiModalTitleText">AI Insight</span>
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body" id="aiModalBody">
        <div class="text-center py-4">
          <div class="spinner-border text-primary" role="status"></div>
          <p class="text-muted mt-2 mb-0">Analyzing evaluation data…</p>
        </div>
      </div>
      <div class="modal-footer">
        <!-- ADDED: Print Button (Hidden by default) -->
        <button class="btn btn-sm btn-outline-success d-none me-auto" type="button" id="printAiBtn" onclick="printAiInsight()">
            <i class="fas fa-print me-1"></i>Print
        </button>
        <button class="btn btn-sm btn-outline-secondary" type="button" onclick="regenAiInsight()">
          <i class="fas fa-rotate me-1"></i>Regenerate
        </button>
        <button class="btn btn-sm btn-secondary" data-bs-dismiss="modal" type="button">Close</button>
      </div>
    </div>
  </div>
</div>

<script>
/* =====================================================================
   Faculty Performance — flat script, no IIFE
   All functions are global so inline onclick can call them.
   ===================================================================== */

console.log('[faculty-performance] script block reached');

var searchDebounce = null;
var aiCurrentReq = null;

/* ---------------------------------------------------------------------
   AI Modal
   --------------------------------------------------------------------- */
function openAiModal(scope, facultyId, facultyName) {
    console.log('[AI] openAiModal called', scope, facultyId, facultyName);

    var el = document.getElementById('aiModal');
    if (!el) { console.error('[AI] modal not found'); return; }
    if (typeof bootstrap === 'undefined') { console.error('[AI] bootstrap not loaded'); return; }

    var modal = bootstrap.Modal.getOrCreateInstance(el);

    aiCurrentReq = { scope: scope };
    if (scope === 'faculty' && facultyId) {
        aiCurrentReq.faculty_id = parseInt(facultyId, 10);
    }

    var titleEl = document.getElementById('aiModalTitleText');
    if (titleEl) {
        titleEl.innerText = (scope === 'faculty')
            ? (facultyName ? 'AI Performance Insight — ' + facultyName : 'AI Performance Insight')
            : 'AI Department Summary';
    }

    // Hide print button while loading
    var printBtn = document.getElementById('printAiBtn');
    if (printBtn) printBtn.classList.add('d-none');

    document.getElementById('aiModalBody').innerHTML =
        '<div class="text-center py-4">' +
            '<div class="spinner-border text-primary" role="status"></div>' +
            '<p class="text-muted mt-2 mb-0">Analyzing evaluation data…</p>' +
        '</div>';

    modal.show();
    callAiEndpoint(aiCurrentReq);
}

function regenAiInsight() {
    console.log('[AI] regenAiInsight called');
    if (aiCurrentReq) callAiEndpoint(aiCurrentReq, true);
}

function callAiEndpoint(req, forceRefresh) {
    var body = Object.assign({}, req);
    if (forceRefresh) body.force = true;

    console.log('[AI] Calling endpoint', body);

    // Hide print button during load
    var printBtn = document.getElementById('printAiBtn');
    if (printBtn) printBtn.classList.add('d-none');

    fetch('<?= BASE_URL ?>/modules/faculty/controllers/ai-insight.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: JSON.stringify(body)
    })
    .then(async function (r) {
        var raw = await r.text();
        try { return JSON.parse(raw); } catch (e) { throw new Error('Invalid AI response'); }
    })
    .then(function (data) {
        console.log('[AI] Response', data);
        var box = document.getElementById('aiModalBody');
        if (!box) return;
        
        if (!data.ok) {
            box.innerHTML = '<div class="alert alert-warning mb-0">' +
                '<i class="fas fa-triangle-exclamation me-2"></i>' +
                escapeHtml(data.message || 'Unknown error') + '</div>';
            return;
        }

        box.innerHTML = '<div class="ai-insight-text">' + escapeHtml(data.insight) + '</div>';
        
        // Show print button on success
        if (printBtn) printBtn.classList.remove('d-none');
    })
    .catch(function (err) {
        console.error('[AI] error', err);
        var box = document.getElementById('aiModalBody');
        if (!box) return;
        box.innerHTML = '<div class="alert alert-warning mb-0">' +
            '<i class="fas fa-triangle-exclamation me-2"></i>' +
            'Could not reach GPT. Check your connection and retry.</div>';
    });
}

function escapeHtml(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
        return { '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;' }[c];
    });
}

/* ---------------------------------------------------------------------
   Print Function for AI Insight
   --------------------------------------------------------------------- */
function printAiInsight() {
    var title = document.getElementById('aiModalTitleText').innerText;
    var content = document.getElementById('aiModalBody').innerHTML;
    
    var printWindow = window.open('', '_blank');
    if (!printWindow) return;
    printWindow.document.write(
        '<html><head><title>' + escapeHtml(title) + '</title>' +
        '<style>' +
        'body { font-family: Arial, sans-serif; padding: 40px; line-height: 1.6; color: #333; }' +
        'h1 { font-size: 24px; border-bottom: 2px solid #0d6efd; padding-bottom: 10px; margin-bottom: 20px; }' +
        '.ai-insight-text { font-size: 14px; white-space: pre-wrap; text-align: justify; }' +
        '.text-muted { color: #6c757d; font-size: 12px; margin-top: 40px; text-align: center; }' +
        '</style></head><body>' +
        '<h1>' + escapeHtml(title) + '</h1>' +
        '<div>' + content + '</div>' +
        '<div class="text-muted">Generated by Faculty Performance System</div>' +
        '</body></html>'
    );
    printWindow.document.close();
    printWindow.focus();
    setTimeout(function() { printWindow.print(); printWindow.close(); }, 250);
}

/* ---------------------------------------------------------------------
   View Details
   --------------------------------------------------------------------- */
function viewPerformanceDetails(name, id) {
    alert('Viewing performance details for: ' + name);
}

/* ---------------------------------------------------------------------
   Search / Filter / Pagination
   --------------------------------------------------------------------- */
function performAjaxSearch(page) {
    page = page || 1;

    var s = document.getElementById('searchInput');
    var p = document.getElementById('periodInput');
    var r = document.getElementById('ratingInput');

    var params = new URLSearchParams({
        search_name: s ? s.value : '',
        evaluation_period: p ? p.value : '',
        rating_range: r ? r.value : '',
        page: page
    });

    fetch('?' + params.toString(), {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(function (res) { return res.json(); })
    .then(function (data) {
        var tb = document.getElementById('tableBody');
        if (tb && data.tbody) tb.outerHTML = data.tbody;
        var pc = document.getElementById('paginationContainer');
        if (pc && data.pagination !== undefined) pc.innerHTML = data.pagination;
    })
    .catch(function (err) { console.error('[Search] error', err); });
}

function triggerAutoSearch() {
    clearTimeout(searchDebounce);
    searchDebounce = setTimeout(function () { performAjaxSearch(1); }, 300);
}

function resetSearchFilters() {
    var s = document.getElementById('searchInput');
    var p = document.getElementById('periodInput');
    var r = document.getElementById('ratingInput');
    if (s) s.value = '';
    if (p) p.value = '';
    if (r) r.value = '';
    performAjaxSearch(1);
}

/* ---------------------------------------------------------------------
   Delegated handlers — run after DOM is ready
   --------------------------------------------------------------------- */
document.addEventListener('DOMContentLoaded', function () {
    console.log('[faculty-performance] DOMContentLoaded');

    // Search input
    var s = document.getElementById('searchInput');
    if (s) s.addEventListener('input', triggerAutoSearch);

    // Evaluation period
    var p = document.getElementById('periodInput');
    if (p) p.addEventListener('change', function () { performAjaxSearch(1); });

    // Rating range
    var r = document.getElementById('ratingInput');
    if (r) r.addEventListener('change', function () { performAjaxSearch(1); });

    // AI Department Summary button
    var deptBtn = document.getElementById('aiDeptSummaryBtn');
    if (deptBtn) {
        deptBtn.addEventListener('click', function (e) {
            e.preventDefault();
            openAiModal('department');
        });
        console.log('[faculty-performance] dept button wired');
    } else {
        console.warn('[faculty-performance] dept button NOT found');
    }
});

/* ---------------------------------------------------------------------
   Delegated clicks — works for rows added by AJAX too
   --------------------------------------------------------------------- */
document.addEventListener('click', function (e) {
    var t = e.target;

    // View Details (uses .js-view-details class from controller)
    var viewBtn = t.closest ? t.closest('.js-view-details') : null;
    if (viewBtn) {
        e.preventDefault();
        viewPerformanceDetails(viewBtn.dataset.name, viewBtn.dataset.id);
        return;
    }

    // AI Insight (uses .js-ai-insight class from controller)
    var aiBtn = t.closest ? t.closest('.js-ai-insight') : null;
    if (aiBtn) {
        e.preventDefault();
        openAiModal('faculty', aiBtn.dataset.id, aiBtn.dataset.name);
        return;
    }

    // Pagination
    var pageLink = t.closest ? t.closest('.js-page') : null;
    if (pageLink) {
        e.preventDefault();
        var pg = parseInt(pageLink.dataset.page, 10);
        if (!isNaN(pg) && pg > 0) performAjaxSearch(pg);
        return;
    }
});

console.log('[faculty-performance] script block finished');
</script>

<?php
require_once __DIR__ . '/../../../../includes/layout-end.php';
?>