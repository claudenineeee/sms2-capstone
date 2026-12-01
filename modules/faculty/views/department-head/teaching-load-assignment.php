<?php
/**
 * Teaching Load Assignment / Review
 */
declare(strict_types=1);

require_once __DIR__ . '/../../../../config/config.php';

// Tell the shared controller which page/roles this is BEFORE including it
$teachingLoadPageUrl = BASE_URL . '/modules/faculty/views/department-head/teaching-load-assignment.php';
$teachingLoadPageRoles = ['program_chair', 'department_head', 'dept_head'];
require_once __DIR__ . '/../../includes/teaching-load-controller.php';

// Updated Headings for the new workflow
$teachingLoadHeading = 'Teaching Load Review & Approval';
$teachingLoadSubtitle = 'Review and approve teaching load requests submitted by your faculty.';
$pageTitle = 'Teaching Load Approvals';
$activeModule = 'faculty';
$activePage = 'teaching-load-workflow';
$breadcrumbs = [
    ['label' => 'Faculty Management', 'url' => BASE_URL . '/modules/faculty/index.php'],
    ['label' => 'Teaching Load Approvals', 'url' => null],
];

require_once __DIR__ . '/../../../../includes/breadcrumbs.php';
require_once __DIR__ . '/../../../../includes/layout-start.php';

// These partials do the heavy lifting:
require __DIR__ . '/../_shared/teaching-load/styles.php';
renderBreadcrumbs($breadcrumbs);
require __DIR__ . '/../_shared/teaching-load/header.php';

// 1. This form now just shows a message explaining the new workflow
require __DIR__ . '/../_shared/teaching-load/assignment-form.php'; 

// 2. THIS is where the Faculty requests appear, complete with the Green "Approve" buttons
require __DIR__ . '/../_shared/teaching-load/request-queue.php'; 

require_once __DIR__ . '/../../../../includes/layout-end.php';