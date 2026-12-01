<?php
/**
 * Teaching Load partial: Program Chair intake card
 */
$hasSelection = (int) ($selectedFacultyId ?? 0) > 0 && (int) ($selectedTermId ?? 0) > 0;
$isPartTime = false;
$selectedFaculty = null;

if ($hasSelection) {
    foreach ($facultyOptions as $option) {
        if ((int) $option['faculty_id'] === (int) $selectedFacultyId) {
            $selectedFaculty = $option;
            $status = strtolower(trim((string)($selectedFaculty['employment_status'] ?? 'Regular')));
            if (strpos($status, 'part') !== false) { 
                $isPartTime = true; 
            }
            break;
        }
    }
}
?>

<?php if ($pdo instanceof PDO && in_array($roleKey, $chairRoles, true)): ?>
<section class="card load-intake-card mb-4" id="loadIntakeSection" aria-labelledby="loadIntakeTitle" style="background: var(--sms-surface); border: 1px solid var(--sms-border); border-radius: .75rem; box-shadow: 0 4px 15px rgba(0,0,0,0.05);">
    <div class="p-3 p-md-4 text-center">
        
        <div class="d-flex justify-content-center align-items-center mb-3">
            <div style="width: 50px; height: 50px; background: rgba(16, 185, 129, 0.15); color: #10b981; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 1.5rem;">
                <i class="fas fa-check-double"></i>
            </div>
        </div>

        <h2 class="h5 mb-2 fw-bold" id="loadIntakeTitle" style="color: var(--sms-heading);">Faculty Request Workflow Enabled</h2>
        <p class="text-muted mb-4" style="font-size: 0.9rem; max-width: 500px; margin: 0 auto;">
            The teaching load assignment process has been updated. Faculty members now submit their own requested units. As Department Head, you will review, <strong>Approve</strong>, or <strong>Reject</strong> their requests directly from the queue below.
        </p>

        <?php if ($chairDepartment === ''): ?>
            <div class="alert alert-warning mb-0" style="font-size: 0.85rem;">
                <i class="fas fa-exclamation-triangle me-1"></i> This account has no linked faculty profile department. Please contact the administrator.
            </div>
        <?php endif; ?>

    </div>
</section>
<?php endif; ?>