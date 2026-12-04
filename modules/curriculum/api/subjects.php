<?php
/**
 * SMS 2 - Curriculum Module: Subjects REST API
 * Provides subjects list filtered by department_id, curriculum_id, or search term.
 * Supports cross-module integration for Dean Subject Assignments, Scheduling, and Enrollment.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../config/config.php';
require_once ROOT_PATH . '/config/database.php';
require_once __DIR__ . '/../models/SubjectModel.php';

header('Content-Type: application/json; charset=utf-8');

try {
    $subjectModel = new SubjectModel();

    $deptParam = $_GET['department_id'] ?? null;
    $deptId = null;
    if ($deptParam !== null && $deptParam !== '' && $deptParam !== 'all') {
        // Can be comma-separated IDs (e.g. "1,2") or a single ID
        $parts = explode(',', (string) $deptParam);
        $deptId = (int) $parts[0];
    }

    $category = !empty($_GET['category']) ? trim((string) $_GET['category']) : null;
    $status   = !empty($_GET['status']) && $_GET['status'] !== 'all' ? trim((string) $_GET['status']) : 'Active';
    $q        = !empty($_GET['q']) ? strtolower(trim((string) $_GET['q'])) : null;

    $subjects = $subjectModel->getAll($deptId, $category, $status);

    if ($q !== null) {
        $subjects = array_filter($subjects, static function ($s) use ($q) {
            return str_contains(strtolower($s['code'] ?? ''), $q) || str_contains(strtolower($s['title'] ?? ''), $q);
        });
        $subjects = array_values($subjects);
    }

    // Format for maximum compatibility across callers
    $data = array_map(static function ($s) {
        return [
            'subject_id'      => (int) $s['subject_id'],
            'id'              => (int) $s['subject_id'],
            'subject_code'    => $s['code'],
            'code'            => $s['code'],
            'subject_title'   => $s['title'],
            'title'           => $s['title'],
            'units'           => (float) $s['default_units'],
            'default_units'   => (float) $s['default_units'],
            'lecture_units'   => (float) $s['lecture_units'],
            'lab_units'       => (float) $s['lab_units'],
            'lecture_hours'   => (float) $s['lecture_hours'],
            'lab_hours'       => (float) $s['lab_hours'],
            'category'        => $s['category'],
            'department_id'   => $s['department_id'] ? (int) $s['department_id'] : null,
            'department_name' => $s['department_name'] ?? '—',
            'department_code' => $s['department_code'] ?? '—',
            'faculty_id'      => null, // Unassigned by default, ready for faculty module binding
            'faculty_name'    => null,
            'status'          => $s['status'] ?? 'Active',
        ];
    }, $subjects);

    echo json_encode([
        'ok'    => true,
        'count' => count($data),
        'data'  => $data,
    ]);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'ok'    => false,
        'error' => $e->getMessage(),
    ]);
}
