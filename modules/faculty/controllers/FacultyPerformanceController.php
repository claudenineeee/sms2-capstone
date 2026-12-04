<?php
// controllers/FacultyPerformanceController.php

require_once __DIR__ . '/../models/FacultyModel.php';

class FacultyPerformanceController {
    private $model;
    private $pdo;

    public function __construct($pdo = null) {
        $this->pdo   = $pdo instanceof \PDO ? $pdo : (function_exists('facultyDb') ? facultyDb() : null);
        $this->model = new FacultyModel($this->pdo);
    }

    public function handleRequest() {
        $userDeptId     = trim((string)($_SESSION['designated_department'] ?? ''));
        $headDepartment = trim((string)($_SESSION['department_name'] ?? $_SESSION['user_department'] ?? ''));

        if ($userDeptId === '' && $this->pdo instanceof \PDO) {
            $uid   = (int)($_SESSION['user_id'] ?? $_SESSION['id'] ?? 0);
            $email = trim((string)($_SESSION['user_email'] ?? $_SESSION['email'] ?? ''));
            try {
                if ($uid > 0) {
                    $st = $this->pdo->prepare("SELECT designated_department FROM faculty_profiles WHERE user_id = :uid LIMIT 1");
                    $st->execute([':uid' => $uid]);
                    $userDeptId = trim((string)($st->fetchColumn() ?: ''));
                }
                if ($userDeptId === '' && $email !== '') {
                    $st = $this->pdo->prepare("SELECT designated_department FROM faculty_profiles WHERE LOWER(TRIM(email)) = LOWER(TRIM(:email)) LIMIT 1");
                    $st->execute([':email' => $email]);
                    $userDeptId = trim((string)($st->fetchColumn() ?: ''));
                }
            } catch (Throwable $e) {
                // fallback below
            }
        }

        if ($userDeptId === '') {
            $userDeptId = $headDepartment !== '' ? $headDepartment : (string)($_SESSION['department_id'] ?? $_SESSION['user_department_id'] ?? '1');
        }
        if ($headDepartment === '') {
            $headDepartment = ($userDeptId !== '' && $userDeptId !== '1') ? $userDeptId : 'Your Department';
        }

        $searchName   = trim($_GET['search_name'] ?? '');
        $searchPeriod = trim($_GET['evaluation_period'] ?? '');
        $ratingRange  = trim($_GET['rating_range'] ?? '');

        $limit = 10;
        $page  = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
        if ($page < 1) { $page = 1; }

        $summary       = $this->model->getPerformanceMetrics($userDeptId);
        $topPerformers = $this->model->getTopPerformers($userDeptId);

        $totalRows  = $this->model->getPerformanceListCount($userDeptId, $searchName, $ratingRange);
        $totalPages = max(1, (int)ceil($totalRows / $limit));
        if ($page > $totalPages) { $page = $totalPages; }
        $offset     = ($page - 1) * $limit;

        $facultyList = $this->model->getPerformanceList($userDeptId, $searchName, $ratingRange, $limit, $offset);

        $isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

        if ($isAjax) {
            $this->renderAjaxResponse($facultyList, $page, $totalPages);
            exit;
        }

        return [
            'headDepartment' => $headDepartment,
            'searchName'     => $searchName,
            'searchPeriod'   => $searchPeriod,
            'ratingRange'    => $ratingRange,
            'page'           => $page,
            'totalPages'     => $totalPages,
            'facultyList'    => $facultyList,
            'summary'        => $summary,
            'topPerformers'  => $topPerformers
        ];
    }

    private function renderRow(array $row): string {
        ob_start();
        ?>
        <tr>
            <td><strong><?= htmlspecialchars($row['full_name']) ?></strong></td>
            <td>
                <?php if (!is_null($row['overall'])): ?>
                    <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 px-2 py-1">
                        <?= number_format((float)$row['overall'], 1) ?>
                    </span>
                <?php else: ?>
                    <span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25 px-2 py-1">N/A</span>
                <?php endif; ?>
            </td>
            <td><?= isset($row['teaching_score']) && !is_null($row['teaching_score']) ? number_format((float)$row['teaching_score'], 1) : '—' ?></td>
            <td><?= isset($row['peer_score']) && !is_null($row['peer_score']) ? number_format((float)$row['peer_score'], 1) : '—' ?></td>
            <td><?= isset($row['student_score']) && !is_null($row['student_score']) ? number_format((float)$row['student_score'], 1) : '—' ?></td>
            <td class="text-end">
                <div class="btn-group btn-group-sm">
                    <button type="button"
                            class="btn btn-outline-secondary js-view-details"
                            data-id="<?= (int)$row['id'] ?>"
                            data-name="<?= htmlspecialchars($row['full_name'], ENT_QUOTES, 'UTF-8') ?>"
                            title="View Details">
                        <i class="fas fa-eye text-primary"></i>
                    </button>
                    <button type="button"
                            class="btn btn-outline-secondary js-ai-insight"
                            data-id="<?= (int)$row['id'] ?>"
                            data-name="<?= htmlspecialchars($row['full_name'], ENT_QUOTES, 'UTF-8') ?>"
                            title="AI Insight">
                        <i class="fas fa-wand-magic-sparkles text-warning"></i>
                    </button>
                </div>
            </td>
        </tr>
        <?php
        return ob_get_clean();
    }

    private function renderAjaxResponse(array $facultyPerformanceList, int $page, int $totalPages) {
        ob_start();
        ?>
        <tbody id="tableBody">
            <?php if (!empty($facultyPerformanceList)): ?>
                <?php foreach ($facultyPerformanceList as $row): ?>
                    <?= $this->renderRow($row) ?>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="6" class="text-center text-muted py-4">No faculty members found matching your search in this department.</td>
                </tr>
            <?php endif; ?>
        </tbody>
        <?php
        $tbodyHtml = ob_get_clean();

        ob_start();
        if ($totalPages > 1): ?>
            <nav class="d-flex justify-content-end mt-3" id="paginationNav">
                <ul class="pagination pagination-sm mb-0">
                    <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                        <a class="page-link js-page" href="#" data-page="<?= $page - 1 ?>">Previous</a>
                    </li>
                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                        <li class="page-item <?= ($page == $i) ? 'active' : '' ?>">
                            <a class="page-link js-page" href="#" data-page="<?= $i ?>"><?= $i ?></a>
                        </li>
                    <?php endfor; ?>
                    <li class="page-item <?= ($page >= $totalPages) ? 'disabled' : '' ?>">
                        <a class="page-link js-page" href="#" data-page="<?= $page + 1 ?>">Next</a>
                    </li>
                </ul>
            </nav>
        <?php endif;
        $paginationHtml = ob_get_clean();

        header('Content-Type: application/json');
        echo json_encode(['tbody' => $tbodyHtml, 'pagination' => $paginationHtml]);
    }

    public function renderRowPublic(array $row): string {
        return $this->renderRow($row);
    }
}