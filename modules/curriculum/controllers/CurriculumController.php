<?php
/**
 * SMS 2 - CurriculumController
 * Handles curriculum and subject management workflow actions and audit logging.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../config/config.php';
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/includes/audit.php';
require_once __DIR__ . '/../models/CurriculumModel.php';
require_once __DIR__ . '/../models/SubjectModel.php';

class CurriculumController
{
    private CurriculumModel $curriculumModel;
    private SubjectModel $subjectModel;

    public function __construct()
    {
        $this->curriculumModel = new CurriculumModel();
        $this->subjectModel = new SubjectModel();
    }

    /**
     * Dispatch routing for incoming POST actions.
     */
    public function handleRequest(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }

        $action = trim((string) ($_POST['action'] ?? ''));
        if ($action === '') {
            return;
        }

        $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
               || (isset($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'));

        try {
            $result = match ($action) {
                'create_curriculum'       => $this->createCurriculum($_POST),
                'update_curriculum'       => $this->updateCurriculum($_POST),
                'delete_curriculum'       => $this->deleteCurriculum($_POST),
                'assign_subject'          => $this->assignSubject($_POST),
                'remove_subject'          => $this->removeSubject($_POST),
                'create_subject'          => $this->createSubject($_POST),
                'update_subject'          => $this->updateSubject($_POST),
                'delete_subject'          => $this->deleteSubject($_POST),
                'add_prerequisite'        => $this->addPrerequisite($_POST),
                'delete_prerequisite'     => $this->deletePrerequisite($_POST),
                'add_equivalency'         => $this->addEquivalency($_POST),
                'delete_equivalency'      => $this->deleteEquivalency($_POST),
                'save_grade_weighting'    => $this->saveGradeWeighting($_POST),
                'record_offering'         => $this->recordOffering($_POST),
                'save_strand_mapping'     => $this->saveStrandMapping($_POST),
                'delete_strand_mapping'   => $this->deleteStrandMapping($_POST),
                default                   => throw new InvalidArgumentException("Unknown action: " . htmlspecialchars($action)),
            };

            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => true, 'message' => $result['message'] ?? 'Action completed.', 'data' => $result]);
                exit;
            }

            // Normal form submit: set session toast and redirect
            if (session_status() === PHP_SESSION_NONE) {
                session_start();
            }
            $_SESSION['curriculum_toast'] = [
                'type'    => 'success',
                'message' => $result['message'] ?? 'Action completed successfully.',
            ];

            $redirect = $_POST['redirect_url'] ?? $_SERVER['HTTP_REFERER'] ?? '../index.php';
            header("Location: " . $redirect);
            exit;

        } catch (Throwable $e) {
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(400);
                echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
                exit;
            }

            if (session_status() === PHP_SESSION_NONE) {
                session_start();
            }
            $_SESSION['curriculum_toast'] = [
                'type'    => 'danger',
                'message' => $e->getMessage(),
            ];

            $redirect = $_POST['redirect_url'] ?? $_SERVER['HTTP_REFERER'] ?? '../index.php';
            header("Location: " . $redirect);
            exit;
        }
    }

    private function createCurriculum(array $post): array
    {
        $id = $this->curriculumModel->create($post);
        if (function_exists('auditLog')) {
            auditLog('CREATE_CURRICULUM', "Created curriculum #{$id} ({$post['program_code']} {$post['version']})", $id, 'curriculums');
        }
        return ['curriculum_id' => $id, 'message' => "Curriculum {$post['program_code']} {$post['version']} created successfully."];
    }

    private function updateCurriculum(array $post): array
    {
        $id = (int) ($post['curriculum_id'] ?? 0);
        if ($id <= 0) {
            throw new InvalidArgumentException("Invalid curriculum ID.");
        }
        $this->curriculumModel->update($id, $post);
        if (function_exists('auditLog')) {
            auditLog('UPDATE_CURRICULUM', "Updated curriculum #{$id}", $id, 'curriculums');
        }
        return ['curriculum_id' => $id, 'message' => "Curriculum updated successfully."];
    }

    private function deleteCurriculum(array $post): array
    {
        $id = (int) ($post['curriculum_id'] ?? 0);
        if ($id <= 0) {
            throw new InvalidArgumentException("Invalid curriculum ID.");
        }
        $this->curriculumModel->delete($id);
        if (function_exists('auditLog')) {
            auditLog('DELETE_CURRICULUM', "Deleted curriculum #{$id}", $id, 'curriculums');
        }
        return ['message' => "Curriculum deleted successfully."];
    }

    private function assignSubject(array $post): array
    {
        $cid = (int) ($post['curriculum_id'] ?? 0);
        $sid = (int) ($post['subject_id'] ?? 0);
        $yr  = (int) ($post['year_level'] ?? 1);
        $sem = (int) ($post['semester'] ?? 1);
        $isElective = !empty($post['is_elective']);
        $group = !empty($post['elective_group']) ? trim((string) $post['elective_group']) : null;

        if ($cid <= 0 || $sid <= 0) {
            throw new InvalidArgumentException("Curriculum ID and Subject ID are required.");
        }

        $this->curriculumModel->addSubject($cid, $sid, $yr, $sem, $isElective, $group);
        return ['message' => "Subject assigned to Year {$yr}, Semester {$sem}."];
    }

    private function removeSubject(array $post): array
    {
        $cid = (int) ($post['curriculum_id'] ?? 0);
        $sid = (int) ($post['subject_id'] ?? 0);
        if ($cid <= 0 || $sid <= 0) {
            throw new InvalidArgumentException("Curriculum ID and Subject ID are required.");
        }

        $this->curriculumModel->removeSubject($cid, $sid);
        return ['message' => "Subject removed from curriculum."];
    }

    private function createSubject(array $post): array
    {
        $id = $this->subjectModel->create($post);
        if (function_exists('auditLog')) {
            auditLog('CREATE_SUBJECT', "Created subject {$post['code']} - {$post['title']}", $id, 'subjects');
        }
        return ['subject_id' => $id, 'message' => "Subject {$post['code']} added successfully."];
    }

    private function updateSubject(array $post): array
    {
        $id = (int) ($post['subject_id'] ?? 0);
        if ($id <= 0) {
            throw new InvalidArgumentException("Invalid subject ID.");
        }
        $this->subjectModel->update($id, $post);
        if (function_exists('auditLog')) {
            auditLog('UPDATE_SUBJECT', "Updated subject #{$id} ({$post['code']})", $id, 'subjects');
        }
        return ['subject_id' => $id, 'message' => "Subject {$post['code']} updated successfully."];
    }

    private function deleteSubject(array $post): array
    {
        $id = (int) ($post['subject_id'] ?? 0);
        if ($id <= 0) {
            throw new InvalidArgumentException("Invalid subject ID.");
        }
        $this->subjectModel->delete($id);
        if (function_exists('auditLog')) {
            auditLog('DELETE_SUBJECT', "Deleted subject #{$id}", $id, 'subjects');
        }
        return ['message' => "Subject deleted successfully."];
    }

    private function addPrerequisite(array $post): array
    {
        $sid   = (int) ($post['subject_id'] ?? 0);
        $pid   = (int) ($post['prerequisite_subject_id'] ?? 0);
        $cid   = !empty($post['curriculum_id']) ? (int) $post['curriculum_id'] : null;
        $type  = $post['type'] ?? 'Prerequisite';
        $grade = !empty($post['min_grade']) ? (float) $post['min_grade'] : 75.00;
        $year  = !empty($post['year_standing_required']) ? (int) $post['year_standing_required'] : null;

        if ($sid <= 0 || $pid <= 0) {
            throw new InvalidArgumentException("Target subject and prerequisite subject are required.");
        }

        $this->subjectModel->addPrerequisite($sid, $pid, $cid, $type, $grade, $year);
        return ['message' => "Prerequisite rule established."];
    }

    private function deletePrerequisite(array $post): array
    {
        $id = (int) ($post['id'] ?? 0);
        if ($id <= 0) {
            throw new InvalidArgumentException("Invalid prerequisite ID.");
        }
        $this->subjectModel->deletePrerequisite($id);
        return ['message' => "Prerequisite rule removed."];
    }

    private function addEquivalency(array $post): array
    {
        $id = $this->subjectModel->addEquivalency($post);
        return ['id' => $id, 'message' => "Subject equivalency mapped successfully."];
    }

    private function deleteEquivalency(array $post): array
    {
        $id = (int) ($post['id'] ?? 0);
        if ($id <= 0) {
            throw new InvalidArgumentException("Invalid equivalency ID.");
        }
        $this->subjectModel->deleteEquivalency($id);
        return ['message' => "Equivalency mapping deleted."];
    }

    private function saveGradeWeighting(array $post): array
    {
        $sid = (int) ($post['subject_id'] ?? 0);
        if ($sid <= 0) {
            throw new InvalidArgumentException("Invalid subject ID.");
        }

        $this->subjectModel->saveGradeWeighting($sid, $post);
        return ['message' => "Grade weighting saved successfully."];
    }

    private function recordOffering(array $post): array
    {
        $this->subjectModel->recordOffering($post);
        return ['message' => "Offering history recorded."];
    }

    private function saveStrandMapping(array $post): array
    {
        $this->subjectModel->saveStrandMapping($post);
        return ['message' => "Strand subject mapping saved."];
    }

    private function deleteStrandMapping(array $post): array
    {
        $id = (int) ($post['id'] ?? 0);
        if ($id <= 0) {
            throw new InvalidArgumentException("Invalid mapping ID.");
        }
        $this->subjectModel->deleteStrandMapping($id);
        return ['message' => "Strand subject mapping removed."];
    }
}
