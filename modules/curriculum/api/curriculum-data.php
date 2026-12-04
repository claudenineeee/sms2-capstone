<?php
/**
 * SMS 2 - Curriculum Data REST API
 * Provides curriculum lists and full prospectus data for Student Portal and Registrar.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../config/config.php';
require_once ROOT_PATH . '/config/database.php';
require_once __DIR__ . '/../models/CurriculumModel.php';

header('Content-Type: application/json; charset=utf-8');

try {
    $curriculumModel = new CurriculumModel();

    $curriculumId = !empty($_GET['curriculum_id']) ? (int) $_GET['curriculum_id'] : null;

    if ($curriculumId !== null && $curriculumId > 0) {
        $curriculum = $curriculumModel->getById($curriculumId);
        if (!$curriculum) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Curriculum not found']);
            exit;
        }

        $subjects = $curriculumModel->getSubjects($curriculumId);

        // Group subjects by Year Level and Semester
        $grouped = [];
        foreach ($subjects as $s) {
            $yr = (int) $s['year_level'];
            $sem = (int) $s['semester'];
            $grouped[$yr][$sem][] = $s;
        }

        echo json_encode([
            'ok'         => true,
            'curriculum' => $curriculum,
            'subjects'   => $subjects,
            'prospectus' => $grouped,
        ]);
        exit;
    }

    $deptId = !empty($_GET['department_id']) ? (int) $_GET['department_id'] : null;
    $curriculums = $curriculumModel->getAll($deptId, 'Active');

    echo json_encode([
        'ok'    => true,
        'count' => count($curriculums),
        'data'  => $curriculums,
    ]);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'ok'    => false,
        'error' => $e->getMessage(),
    ]);
}
