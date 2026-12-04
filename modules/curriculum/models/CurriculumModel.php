<?php
/**
 * SMS 2 - CurriculumModel
 * Handles data access for curriculums, prospectus structures, and subject associations.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

class CurriculumModel
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? getCurriculumDatabaseConnection();
    }

    /**
     * Retrieve all curriculums, optionally filtered by department or status.
     */
    public function getAll(?int $departmentId = null, ?string $status = null): array
    {
        $sql = "SELECT c.*, d.code AS department_code, d.name AS department_name,
                       (SELECT COUNT(*) FROM curriculum_subjects cs WHERE cs.curriculum_id = c.curriculum_id) AS total_subjects
                FROM curriculums c
                LEFT JOIN departments d ON c.department_id = d.department_id
                WHERE 1=1";
        $params = [];

        if ($departmentId !== null && $departmentId > 0) {
            $sql .= " AND c.department_id = :dept_id";
            $params[':dept_id'] = $departmentId;
        }

        if ($status !== null && $status !== '') {
            $sql .= " AND c.status = :status";
            $params[':status'] = $status;
        }

        $sql .= " ORDER BY c.program_code ASC, c.version DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Retrieve a single curriculum by its primary ID.
     */
    public function getById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT c.*, d.code AS department_code, d.name AS department_name
             FROM curriculums c
             LEFT JOIN departments d ON c.department_id = d.department_id
             WHERE c.curriculum_id = :id
             LIMIT 1"
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Retrieve all subjects assigned to a specific curriculum, grouped by year and semester.
     */
    public function getSubjects(int $curriculumId): array
    {
        $sql = "SELECT cs.id AS mapping_id, cs.curriculum_id, cs.year_level, cs.semester,
                       cs.is_elective, cs.elective_group, cs.sort_order,
                       s.subject_id, s.code, s.title, s.description, s.lecture_units,
                       s.lab_units, s.default_units, s.lecture_hours, s.lab_hours, s.category,
                       s.department_id, d.code AS department_code
                FROM curriculum_subjects cs
                INNER JOIN subjects s ON cs.subject_id = s.subject_id
                LEFT JOIN departments d ON s.department_id = d.department_id
                WHERE cs.curriculum_id = :cid
                ORDER BY cs.year_level ASC, cs.semester ASC, cs.sort_order ASC, s.code ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([':cid' => $curriculumId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Fetch prerequisites for these subjects in one go
        $prereqStmt = $this->db->prepare(
            "SELECT sp.subject_id, sp.type, sp.min_grade, sp.year_standing_required,
                    ps.code AS prereq_code, ps.title AS prereq_title
             FROM subject_prerequisites sp
             INNER JOIN subjects ps ON sp.prerequisite_subject_id = ps.subject_id
             WHERE sp.curriculum_id = :cid OR sp.curriculum_id IS NULL"
        );
        $prereqStmt->execute([':cid' => $curriculumId]);
        $allPrereqs = $prereqStmt->fetchAll(PDO::FETCH_ASSOC);

        $prereqMap = [];
        foreach ($allPrereqs as $p) {
            $prereqMap[$p['subject_id']][] = $p;
        }

        foreach ($rows as &$row) {
            $row['prerequisites'] = $prereqMap[$row['subject_id']] ?? [];
        }
        unset($row);

        return $rows;
    }

    /**
     * Create a new curriculum entry.
     */
    public function create(array $data): int
    {
        $stmt = $this->db->prepare(
            "INSERT INTO curriculums (department_id, program_code, curriculum_name, version, effective_year_start, effective_year_end, total_units, description, status)
             VALUES (:dept_id, :program_code, :name, :version, :start_year, :end_year, :units, :description, :status)"
        );
        $stmt->execute([
            ':dept_id'      => !empty($data['department_id']) ? (int) $data['department_id'] : null,
            ':program_code' => strtoupper(trim((string) ($data['program_code'] ?? ''))),
            ':name'         => trim((string) ($data['curriculum_name'] ?? '')),
            ':version'      => trim((string) ($data['version'] ?? '')),
            ':start_year'   => (int) ($data['effective_year_start'] ?? date('Y')),
            ':end_year'     => !empty($data['effective_year_end']) ? (int) $data['effective_year_end'] : null,
            ':units'        => (float) ($data['total_units'] ?? 0.0),
            ':description'  => !empty($data['description']) ? trim((string) $data['description']) : null,
            ':status'       => $data['status'] ?? 'Active',
        ]);
        return (int) $this->db->lastInsertId();
    }

    /**
     * Update an existing curriculum.
     */
    public function update(int $id, array $data): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE curriculums
             SET department_id = :dept_id,
                 program_code = :program_code,
                 curriculum_name = :name,
                 version = :version,
                 effective_year_start = :start_year,
                 effective_year_end = :end_year,
                 description = :description,
                 status = :status
             WHERE curriculum_id = :id"
        );
        return $stmt->execute([
            ':dept_id'      => !empty($data['department_id']) ? (int) $data['department_id'] : null,
            ':program_code' => strtoupper(trim((string) ($data['program_code'] ?? ''))),
            ':name'         => trim((string) ($data['curriculum_name'] ?? '')),
            ':version'      => trim((string) ($data['version'] ?? '')),
            ':start_year'   => (int) ($data['effective_year_start'] ?? date('Y')),
            ':end_year'     => !empty($data['effective_year_end']) ? (int) $data['effective_year_end'] : null,
            ':description'  => !empty($data['description']) ? trim((string) $data['description']) : null,
            ':status'       => $data['status'] ?? 'Active',
            ':id'           => $id,
        ]);
    }

    /**
     * Delete a curriculum and all its subject associations.
     */
    public function delete(int $id): bool
    {
        $this->db->beginTransaction();
        try {
            $stmt1 = $this->db->prepare("DELETE FROM curriculum_subjects WHERE curriculum_id = :id");
            $stmt1->execute([':id' => $id]);

            $stmt2 = $this->db->prepare("DELETE FROM subject_prerequisites WHERE curriculum_id = :id");
            $stmt2->execute([':id' => $id]);

            $stmt3 = $this->db->prepare("DELETE FROM curriculums WHERE curriculum_id = :id");
            $stmt3->execute([':id' => $id]);

            $this->db->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Assign a subject into a curriculum semester slot.
     */
    public function addSubject(int $curriculumId, int $subjectId, int $yearLevel, int $semester, bool $isElective = false, ?string $electiveGroup = null): bool
    {
        $stmt = $this->db->prepare(
            "INSERT INTO curriculum_subjects (curriculum_id, subject_id, year_level, semester, is_elective, elective_group)
             VALUES (:cid, :sid, :yr, :sem, :elective, :group)
             ON DUPLICATE KEY UPDATE year_level = VALUES(year_level), semester = VALUES(semester),
                                     is_elective = VALUES(is_elective), elective_group = VALUES(elective_group)"
        );
        $ok = $stmt->execute([
            ':cid'      => $curriculumId,
            ':sid'      => $subjectId,
            ':yr'       => $yearLevel,
            ':sem'      => $semester,
            ':elective' => $isElective ? 1 : 0,
            ':group'    => $electiveGroup,
        ]);

        $this->syncTotalUnits($curriculumId);
        return $ok;
    }

    /**
     * Remove a subject from a curriculum.
     */
    public function removeSubject(int $curriculumId, int $subjectId): bool
    {
        $stmt = $this->db->prepare(
            "DELETE FROM curriculum_subjects WHERE curriculum_id = :cid AND subject_id = :sid"
        );
        $ok = $stmt->execute([':cid' => $curriculumId, ':sid' => $subjectId]);
        $this->syncTotalUnits($curriculumId);
        return $ok;
    }

    /**
     * Recalculate and update the total units cache for a curriculum.
     */
    public function syncTotalUnits(int $curriculumId): float
    {
        $stmt = $this->db->prepare(
            "SELECT COALESCE(SUM(s.default_units), 0.0) AS total
             FROM curriculum_subjects cs
             INNER JOIN subjects s ON cs.subject_id = s.subject_id
             WHERE cs.curriculum_id = :cid"
        );
        $stmt->execute([':cid' => $curriculumId]);
        $total = (float) ($stmt->fetchColumn() ?: 0.0);

        $up = $this->db->prepare("UPDATE curriculums SET total_units = :units WHERE curriculum_id = :cid");
        $up->execute([':units' => $total, ':cid' => $curriculumId]);
        return $total;
    }

    /**
     * Retrieve all available departments for selection dropdowns.
     */
    public function getDepartments(): array
    {
        $stmt = $this->db->query("SELECT department_id, code, name FROM departments WHERE status = 'Active' ORDER BY name ASC");
        return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    }
}
