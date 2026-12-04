<?php
/**
 * SMS 2 - SubjectModel
 * Handles subject catalog, prerequisites, equivalencies, weightings, and history.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

class SubjectModel
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? getCurriculumDatabaseConnection();
    }

    /**
     * Retrieve all subjects with optional filtering.
     */
    public function getAll(?int $departmentId = null, ?string $category = null, ?string $status = 'Active'): array
    {
        $sql = "SELECT s.*, d.code AS department_code, d.name AS department_name,
                       gw.lecture_percentage, gw.lab_percentage, gw.passing_grade
                FROM subjects s
                LEFT JOIN departments d ON s.department_id = d.department_id
                LEFT JOIN subject_grade_weightings gw ON s.subject_id = gw.subject_id
                WHERE 1=1";
        $params = [];

        if ($departmentId !== null && $departmentId > 0) {
            $sql .= " AND s.department_id = :dept_id";
            $params[':dept_id'] = $departmentId;
        }

        if ($category !== null && $category !== '') {
            $sql .= " AND s.category = :category";
            $params[':category'] = $category;
        }

        if ($status !== null && $status !== '') {
            $sql .= " AND s.status = :status";
            $params[':status'] = $status;
        }

        $sql .= " ORDER BY s.code ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Retrieve a subject by ID.
     */
    public function getById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT s.*, d.code AS department_code, d.name AS department_name
             FROM subjects s
             LEFT JOIN departments d ON s.department_id = d.department_id
             WHERE s.subject_id = :id
             LIMIT 1"
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Retrieve a subject by its course code.
     */
    public function getByCode(string $code): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT s.*, d.code AS department_code, d.name AS department_name
             FROM subjects s
             LEFT JOIN departments d ON s.department_id = d.department_id
             WHERE s.code = :code
             LIMIT 1"
        );
        $stmt->execute([':code' => strtoupper(trim($code))]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Create a new subject.
     */
    public function create(array $data): int
    {
        $lecUnits = (float) ($data['lecture_units'] ?? 3.0);
        $labUnits = (float) ($data['lab_units'] ?? 0.0);
        $defaultUnits = (float) ($data['default_units'] ?? ($lecUnits + $labUnits));

        $stmt = $this->db->prepare(
            "INSERT INTO subjects (department_id, code, title, description, lecture_units, lab_units, default_units, lecture_hours, lab_hours, category, status)
             VALUES (:dept_id, :code, :title, :desc, :lec_u, :lab_u, :def_u, :lec_h, :lab_h, :cat, :status)"
        );
        $stmt->execute([
            ':dept_id' => !empty($data['department_id']) ? (int) $data['department_id'] : null,
            ':code'    => strtoupper(trim((string) ($data['code'] ?? ''))),
            ':title'   => trim((string) ($data['title'] ?? '')),
            ':desc'    => !empty($data['description']) ? trim((string) $data['description']) : null,
            ':lec_u'   => $lecUnits,
            ':lab_u'   => $labUnits,
            ':def_u'   => $defaultUnits,
            ':lec_h'   => (float) ($data['lecture_hours'] ?? $lecUnits),
            ':lab_h'   => (float) ($data['lab_hours'] ?? ($labUnits * 3.0)),
            ':cat'     => $data['category'] ?? 'Major',
            ':status'  => $data['status'] ?? 'Active',
        ]);
        $subjectId = (int) $this->db->lastInsertId();

        // Initialize default grade weighting
        $this->saveGradeWeighting($subjectId, [
            'lecture_percentage' => $labUnits > 0 ? 50.00 : 100.00,
            'lab_percentage'     => $labUnits > 0 ? 50.00 : 0.00,
            'prelim_weight'      => 30.00,
            'midterm_weight'     => 30.00,
            'finals_weight'      => 40.00,
            'passing_grade'      => 75.00,
        ]);

        return $subjectId;
    }

    /**
     * Update an existing subject.
     */
    public function update(int $id, array $data): bool
    {
        $lecUnits = (float) ($data['lecture_units'] ?? 3.0);
        $labUnits = (float) ($data['lab_units'] ?? 0.0);
        $defaultUnits = (float) ($data['default_units'] ?? ($lecUnits + $labUnits));

        $stmt = $this->db->prepare(
            "UPDATE subjects
             SET department_id = :dept_id,
                 code = :code,
                 title = :title,
                 description = :desc,
                 lecture_units = :lec_u,
                 lab_units = :lab_u,
                 default_units = :def_u,
                 lecture_hours = :lec_h,
                 lab_hours = :lab_h,
                 category = :cat,
                 status = :status
             WHERE subject_id = :id"
        );
        return $stmt->execute([
            ':dept_id' => !empty($data['department_id']) ? (int) $data['department_id'] : null,
            ':code'    => strtoupper(trim((string) ($data['code'] ?? ''))),
            ':title'   => trim((string) ($data['title'] ?? '')),
            ':desc'    => !empty($data['description']) ? trim((string) $data['description']) : null,
            ':lec_u'   => $lecUnits,
            ':lab_u'   => $labUnits,
            ':def_u'   => $defaultUnits,
            ':lec_h'   => (float) ($data['lecture_hours'] ?? $lecUnits),
            ':lab_h'   => (float) ($data['lab_hours'] ?? ($labUnits * 3.0)),
            ':cat'     => $data['category'] ?? 'Major',
            ':status'  => $data['status'] ?? 'Active',
            ':id'      => $id,
        ]);
    }

    /**
     * Delete a subject.
     */
    public function delete(int $id): bool
    {
        $stmt = $this->db->prepare("DELETE FROM subjects WHERE subject_id = :id");
        return $stmt->execute([':id' => $id]);
    }

    /**
     * Retrieve prerequisites for a subject.
     */
    public function getPrerequisites(int $subjectId, ?int $curriculumId = null): array
    {
        $sql = "SELECT sp.*, ps.code AS prerequisite_code, ps.title AS prerequisite_title, ps.default_units
                FROM subject_prerequisites sp
                INNER JOIN subjects ps ON sp.prerequisite_subject_id = ps.subject_id
                WHERE sp.subject_id = :sid";
        $params = [':sid' => $subjectId];

        if ($curriculumId !== null) {
            $sql .= " AND (sp.curriculum_id = :cid OR sp.curriculum_id IS NULL)";
            $params[':cid'] = $curriculumId;
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Add a prerequisite link.
     */
    public function addPrerequisite(int $subjectId, int $prereqId, ?int $curriculumId = null, string $type = 'Prerequisite', ?float $minGrade = 75.00, ?int $yearStanding = null): bool
    {
        if ($subjectId === $prereqId) {
            throw new InvalidArgumentException("A subject cannot be a prerequisite of itself.");
        }

        $stmt = $this->db->prepare(
            "INSERT INTO subject_prerequisites (curriculum_id, subject_id, prerequisite_subject_id, type, min_grade, year_standing_required)
             VALUES (:cid, :sid, :pid, :type, :grade, :standing)"
        );
        return $stmt->execute([
            ':cid'      => $curriculumId,
            ':sid'      => $subjectId,
            ':pid'      => $prereqId,
            ':type'     => $type,
            ':grade'    => $minGrade,
            ':standing' => $yearStanding,
        ]);
    }

    /**
     * Delete a prerequisite link.
     */
    public function deletePrerequisite(int $id): bool
    {
        $stmt = $this->db->prepare("DELETE FROM subject_prerequisites WHERE id = :id");
        return $stmt->execute([':id' => $id]);
    }

    /**
     * Get subject equivalencies.
     */
    public function getEquivalencies(?int $targetSubjectId = null): array
    {
        $sql = "SELECT se.*, s.code AS target_code, s.title AS target_title, s.default_units AS target_units
                FROM subject_equivalencies se
                INNER JOIN subjects s ON se.target_subject_id = s.subject_id
                WHERE 1=1";
        $params = [];

        if ($targetSubjectId !== null) {
            $sql .= " AND se.target_subject_id = :tid";
            $params[':tid'] = $targetSubjectId;
        }

        $sql .= " ORDER BY se.created_at DESC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Add a subject equivalency.
     */
    public function addEquivalency(array $data): int
    {
        $stmt = $this->db->prepare(
            "INSERT INTO subject_equivalencies (curriculum_id, source_code, source_title, source_units, target_subject_id, institution, remarks, status)
             VALUES (:cid, :code, :title, :units, :tid, :inst, :remarks, :status)"
        );
        $stmt->execute([
            ':cid'     => !empty($data['curriculum_id']) ? (int) $data['curriculum_id'] : null,
            ':code'    => strtoupper(trim((string) ($data['source_code'] ?? ''))),
            ':title'   => trim((string) ($data['source_title'] ?? '')),
            ':units'   => (float) ($data['source_units'] ?? 3.0),
            ':tid'     => (int) ($data['target_subject_id'] ?? 0),
            ':inst'    => trim((string) ($data['institution'] ?? 'Bestlink College of the Philippines')),
            ':remarks' => !empty($data['remarks']) ? trim((string) $data['remarks']) : null,
            ':status'  => $data['status'] ?? 'Active',
        ]);
        return (int) $this->db->lastInsertId();
    }

    /**
     * Delete an equivalency.
     */
    public function deleteEquivalency(int $id): bool
    {
        $stmt = $this->db->prepare("DELETE FROM subject_equivalencies WHERE id = :id");
        return $stmt->execute([':id' => $id]);
    }

    /**
     * Get grade weighting setup for a subject.
     */
    public function getGradeWeighting(int $subjectId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT gw.*, s.code, s.title, s.lecture_units, s.lab_units
             FROM subject_grade_weightings gw
             INNER JOIN subjects s ON gw.subject_id = s.subject_id
             WHERE gw.subject_id = :sid
             LIMIT 1"
        );
        $stmt->execute([':sid' => $subjectId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Save grade weighting setup.
     */
    public function saveGradeWeighting(int $subjectId, array $weights): bool
    {
        $stmt = $this->db->prepare(
            "INSERT INTO subject_grade_weightings (subject_id, lecture_percentage, lab_percentage, prelim_weight, midterm_weight, finals_weight, passing_grade)
             VALUES (:sid, :lec, :lab, :prelim, :midterm, :finals, :passing)
             ON DUPLICATE KEY UPDATE lecture_percentage = VALUES(lecture_percentage),
                                     lab_percentage = VALUES(lab_percentage),
                                     prelim_weight = VALUES(prelim_weight),
                                     midterm_weight = VALUES(midterm_weight),
                                     finals_weight = VALUES(finals_weight),
                                     passing_grade = VALUES(passing_grade)"
        );
        return $stmt->execute([
            ':sid'     => $subjectId,
            ':lec'     => (float) ($weights['lecture_percentage'] ?? 60.00),
            ':lab'     => (float) ($weights['lab_percentage'] ?? 40.00),
            ':prelim'  => (float) ($weights['prelim_weight'] ?? 30.00),
            ':midterm' => (float) ($weights['midterm_weight'] ?? 30.00),
            ':finals'  => (float) ($weights['finals_weight'] ?? 40.00),
            ':passing' => (float) ($weights['passing_grade'] ?? 75.00),
        ]);
    }

    /**
     * Get subject offering history.
     */
    public function getOfferingHistory(int $subjectId): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM subject_offering_history
             WHERE subject_id = :sid
             ORDER BY academic_year DESC, semester DESC"
        );
        $stmt->execute([':sid' => $subjectId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Record subject offering.
     */
    public function recordOffering(array $data): bool
    {
        $stmt = $this->db->prepare(
            "INSERT INTO subject_offering_history (subject_id, academic_year, semester, sections_count, enrolled_students, status)
             VALUES (:sid, :ay, :sem, :sec, :enrolled, :status)"
        );
        return $stmt->execute([
            ':sid'      => (int) $data['subject_id'],
            ':ay'       => trim((string) $data['academic_year']),
            ':sem'      => (int) $data['semester'],
            ':sec'      => (int) ($data['sections_count'] ?? 1),
            ':enrolled' => (int) ($data['enrolled_students'] ?? 0),
            ':status'   => $data['status'] ?? 'Offered',
        ]);
    }

    /**
     * Get all academic strands.
     */
    public function getAcademicStrands(): array
    {
        $stmt = $this->db->query("SELECT * FROM academic_strands WHERE status = 'Active' ORDER BY code ASC");
        return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    }

    /**
     * Get strand subject mappings.
     */
    public function getStrandMappings(?int $strandId = null): array
    {
        $sql = "SELECT sm.*, ast.code AS strand_code, ast.name AS strand_name,
                       c.program_code, c.version AS curriculum_version,
                       s.code AS subject_code, s.title AS subject_title, s.default_units
                FROM strand_subject_mappings sm
                INNER JOIN academic_strands ast ON sm.strand_id = ast.strand_id
                INNER JOIN curriculums c ON sm.curriculum_id = c.curriculum_id
                INNER JOIN subjects s ON sm.subject_id = s.subject_id
                WHERE 1=1";
        $params = [];

        if ($strandId !== null) {
            $sql .= " AND sm.strand_id = :stid";
            $params[':stid'] = $strandId;
        }

        $sql .= " ORDER BY ast.code ASC, s.code ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Save strand subject mapping.
     */
    public function saveStrandMapping(array $data): bool
    {
        $stmt = $this->db->prepare(
            "INSERT INTO strand_subject_mappings (strand_id, curriculum_id, subject_id, mapping_type, remarks)
             VALUES (:stid, :cid, :sid, :type, :remarks)"
        );
        return $stmt->execute([
            ':stid'    => (int) $data['strand_id'],
            ':cid'     => (int) $data['curriculum_id'],
            ':sid'     => (int) $data['subject_id'],
            ':type'    => $data['mapping_type'] ?? 'Required',
            ':remarks' => !empty($data['remarks']) ? trim((string) $data['remarks']) : null,
        ]);
    }

    /**
     * Delete strand mapping.
     */
    public function deleteStrandMapping(int $id): bool
    {
        $stmt = $this->db->prepare("DELETE FROM strand_subject_mappings WHERE id = :id");
        return $stmt->execute([':id' => $id]);
    }
}
