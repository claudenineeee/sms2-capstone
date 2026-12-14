<?php
/**
 * SMS 2 - Faculty Management: CRAD API Key Management
 * Role  : Faculty Admin / Superadmin
 *
 * Requirements:
 * - Generates cryptographically secure random API keys with prefix `fms_crad_`
 * - Stores ONLY the SHA-256 hash in the database
 * - Displays the plaintext key ONCE upon generation in a modal with copy button
 * - Allows revoking, reactivating, and deleting keys
 * - Displays live usage statistics (last_used_at)
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../../config/config.php';
require_once ROOT_PATH . '/includes/authentication.php';
require_once ROOT_PATH . '/includes/security.php';
require_once ROOT_PATH . '/includes/audit.php';
require_once ROOT_PATH . '/config/database.php';

requireAuth();

$userRole = getCurrentUserRoleKey();
if (!in_array($userRole, ['faculty_admin', 'superadmin', 'super_admin', 'admin', 'dean'], true)) {
    http_response_code(403);
    exit('Access denied: Administrator privileges required.');
}

$pdo = db();
$currentUserId = (int) getCurrentUserId();
$flashSuccess = $_SESSION['flash_success'] ?? null;
$flashError = $_SESSION['flash_error'] ?? null;
$newRawKey = $_SESSION['flash_new_crad_key']['raw_key'] ?? null;
$newKeyName = $_SESSION['flash_new_crad_key']['name'] ?? null;
unset($_SESSION['flash_success'], $_SESSION['flash_error'], $_SESSION['flash_new_crad_key']);

// Handle Key Actions (POST) - with Post-Redirect-Get to prevent duplicate keys on reload
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfVerify()) {
        $_SESSION['flash_error'] = 'Invalid security token. Please refresh and try again.';
    } else {
        $action = trim((string) ($_POST['action'] ?? ''));

        if ($action === 'generate') {
            $name = trim((string) ($_POST['name'] ?? 'CRAD Production Key'));
            $team = 'crad'; // Exclusively locked to CRAD
            $scope = 'crad:faculty';

            if ($name === '') {
                $name = 'CRAD Production Key';
            }

            try {
                // Generate 24 bytes = 48 hex chars prefixed with fms_crad_
                $rawKeyHex = 'fms_crad_' . bin2hex(random_bytes(24));

                // Hash using SHA-256 — plaintext is NEVER stored in database
                $keyHash = hash('sha256', $rawKeyHex);

                $stmt = $pdo->prepare(
                    'INSERT INTO api_keys (name, key_hash, team, scope, is_active, created_by, created_at)
                     VALUES (:name, :hash, :team, :scope, 1, :created_by, NOW())'
                );
                $stmt->execute([
                    ':name' => $name,
                    ':hash' => $keyHash,
                    ':team' => $team,
                    ':scope' => $scope,
                    ':created_by' => $currentUserId,
                ]);

                $_SESSION['flash_new_crad_key'] = [
                    'raw_key' => $rawKeyHex,
                    'name' => $name,
                ];
                $_SESSION['flash_success'] = 'CRAD API key generated successfully! Copy it now; you will not be able to see it again.';

                logActivity('api_key_generate', "Generated CRAD API key [{$name}]", 'faculty', $currentUserId);
            } catch (PDOException $e) {
                if ($e->getCode() === '42S02' || str_contains($e->getMessage(), '1146')) {
                    $_SESSION['flash_error'] = 'Database key storage (api_keys table) is not enabled on this deployment. Set CRAD_API_KEY in .env or HostForge Environment Variables instead.';
                } else {
                    $_SESSION['flash_error'] = 'Failed to generate API key: ' . $e->getMessage();
                }
            } catch (Throwable $e) {
                $_SESSION['flash_error'] = 'Failed to generate API key: ' . $e->getMessage();
            }
        } elseif ($action === 'revoke') {
            $keyId = (int) ($_POST['key_id'] ?? 0);
            try {
                $stmt = $pdo->prepare(
                    'UPDATE api_keys
                     SET is_active = 0, revoked_at = NOW(), revoked_by = :revoked_by
                     WHERE id = :id AND team = "crad"'
                );
                $stmt->execute([':id' => $keyId, ':revoked_by' => $currentUserId]);
                $_SESSION['flash_success'] = 'CRAD API key revoked successfully.';
                logActivity('api_key_revoke', "Revoked CRAD API key ID #{$keyId}", 'faculty', $currentUserId);
            } catch (Throwable $e) {
                $_SESSION['flash_error'] = 'Failed to revoke API key: ' . $e->getMessage();
            }
        } elseif ($action === 'reactivate') {
            $keyId = (int) ($_POST['key_id'] ?? 0);
            try {
                $stmt = $pdo->prepare(
                    'UPDATE api_keys
                     SET is_active = 1, revoked_at = NULL, revoked_by = NULL
                     WHERE id = :id AND team = "crad"'
                );
                $stmt->execute([':id' => $keyId]);
                $_SESSION['flash_success'] = 'CRAD API key re-activated successfully.';
                logActivity('api_key_reactivate', "Re-activated CRAD API key ID #{$keyId}", 'faculty', $currentUserId);
            } catch (Throwable $e) {
                $_SESSION['flash_error'] = 'Failed to re-activate API key: ' . $e->getMessage();
            }
        } elseif ($action === 'delete') {
            $keyId = (int) ($_POST['key_id'] ?? 0);
            try {
                // Permanently delete key from database
                $stmt = $pdo->prepare('DELETE FROM api_keys WHERE id = :id AND team = "crad"');
                $stmt->execute([':id' => $keyId]);

                $_SESSION['flash_success'] = 'CRAD API key permanently deleted.';
                logActivity('api_key_delete', "Deleted CRAD API key ID #{$keyId}", 'faculty', $currentUserId);
            } catch (Throwable $e) {
                $_SESSION['flash_error'] = 'Failed to delete API key: ' . $e->getMessage();
            }
        }
    }

    // Redirect via GET so reloading the page will NEVER re-submit the form
    header('Location: ' . BASE_URL . '/modules/faculty/views/administrator/api-keys.php');
    exit;
}

// Fetch existing CRAD keys
$keys = [];
$envCradKeyConfigured = trim((string) sms2_env('CRAD_API_KEY', '')) !== '';
$apiKeysTableMissing = false;
$activeCradKeyCount = $envCradKeyConfigured ? 1 : 0;
$lastUsedDate = null;
if ($pdo) {
    try {
        $stmt = $pdo->query(
            "SELECT k.*, u.username AS creator_name
             FROM api_keys k
             LEFT JOIN users u ON u.id = k.created_by
             WHERE k.team = 'crad'
             ORDER BY k.created_at DESC"
        );
        $keys = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($keys as $k) {
            if ((int) $k['is_active'] === 1 && empty($k['revoked_at'])) {
                $activeCradKeyCount++;
            }
            if ($k['last_used_at'] && (!$lastUsedDate || strtotime($k['last_used_at']) > strtotime($lastUsedDate))) {
                $lastUsedDate = $k['last_used_at'];
            }
        }
    } catch (PDOException $e) {
        if ($e->getCode() === '42S02' || str_contains($e->getMessage(), '1146')) {
            $apiKeysTableMissing = true;
        } else {
            $flashError = 'Unable to fetch API keys: ' . $e->getMessage();
        }
    } catch (Throwable $e) {
        $flashError = 'Unable to fetch API keys: ' . $e->getMessage();
    }
}

$pageTitle = 'CRAD API Key Management';
$activeModule = 'faculty';
$activePage = 'crad-api-keys';
$breadcrumbs = [
    ['label' => 'Faculty Management', 'url' => BASE_URL . '/modules/faculty/index.php'],
    ['label' => 'Faculty Admin', 'url' => BASE_URL . '/modules/faculty/views/administrator/dashboard.php'],
    ['label' => 'CRAD API Key Management', 'url' => null],
];

require_once ROOT_PATH . '/includes/breadcrumbs.php';
require_once ROOT_PATH . '/includes/layout-start.php';
?>

<div class="container-fluid px-3 px-md-4 py-4">
    <!-- Header -->
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
        <div>
            <h2 class="h4 fw-bold mb-1">CRAD API Key Management</h2>
            <p class="text-muted small mb-0">
                Generate and administer cryptographically secure REST API keys for the CRAD system.
            </p>
        </div>
        <div>
            <?php if (!$apiKeysTableMissing): ?>
                <button type="button" class="btn btn-primary btn-sm shadow-sm" data-bs-toggle="modal"
                    data-bs-target="#generateKeyModal">
                    <i class="fas fa-key me-1"></i>Generate CRAD API Key
                </button>
            <?php else: ?>
                <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle px-2 py-2">
                    <i class="fas fa-sliders-h me-1"></i>Managed via .env (CRAD_API_KEY)
                </span>
            <?php endif; ?>
            <a href="<?= BASE_URL ?>/modules/faculty/views/administrator/dashboard.php"
                class="btn btn-outline-secondary btn-sm ms-2">
                <i class="fas fa-arrow-left me-1"></i>Back to Admin
            </a>
        </div>
    </div>

    <!-- Alert Messages -->
    <?php if ($flashSuccess): ?>
        <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
            <i class="fas fa-check-circle me-2"></i><?= htmlspecialchars($flashSuccess) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?php if ($flashError): ?>
        <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
            <i class="fas fa-exclamation-triangle me-2"></i><?= htmlspecialchars($flashError) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?php if ($envCradKeyConfigured): ?>
        <div class="alert alert-info shadow-sm small" role="alert">
            <i class="fas fa-shield-alt me-2"></i>
            <strong>Environment Key Active:</strong> <code>CRAD_API_KEY</code> is configured via <code>.env</code> / server
            environment variables and authorizes requests to <code>/api/crad.php?resource=faculty</code> without requiring
            the <code>api_keys</code> table.
        </div>
    <?php elseif ($apiKeysTableMissing): ?>
        <div class="alert alert-warning shadow-sm small" role="alert">
            <i class="fas fa-info-circle me-2"></i>
            Set <code>CRAD_API_KEY</code> in your <code>.env</code> or HostForge Environment Variables to authenticate CRAD
            API requests without creating the <code>api_keys</code> database table.
        </div>
    <?php endif; ?>

    <!-- NEW KEY GENERATED MODAL (Auto-opens once after generation) -->
    <?php if ($newRawKey): ?>
        <div class="modal fade" id="newApiKeyModal" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1"
            aria-labelledby="newApiKeyModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-lg">
                <div class="modal-content border-warning shadow-lg">
                    <div class="modal-header bg-warning-subtle border-warning-subtle">
                        <h5 class="modal-title fs-6 fw-bold text-warning-emphasis" id="newApiKeyModalLabel">
                            <i class="fas fa-exclamation-circle me-2"></i>Newly Generated CRAD API Key — Copy Immediately!
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p class="small text-muted mb-3">
                            This raw key is only shown once. <strong>Only its SHA-256 hash is saved in the
                                database</strong>. If lost, revoke this key and generate a replacement.
                        </p>
                        <div class="input-group mb-3">
                            <input type="text" id="rawApiKeyField"
                                class="form-control font-monospace bg-light text-dark fw-bold"
                                value="<?= htmlspecialchars($newRawKey) ?>" readonly>
                            <button class="btn btn-dark" type="button" onclick="copyApiKey()">
                                <i class="fas fa-copy me-1" id="copyIcon"></i><span id="copyBtnText">Copy Key</span>
                            </button>
                        </div>
                        <div class="d-flex flex-wrap align-items-center gap-3 small text-muted bg-light p-2 rounded border">
                            <span><strong>Label:</strong> <?= htmlspecialchars((string) $newKeyName) ?></span>
                            <span><strong>Prefix:</strong> <code>fms_crad_</code></span>
                            <span><strong>Scope:</strong> <code>crad:faculty</code></span>
                            <span><strong>Protection:</strong> SHA-256 Hashed</span>
                        </div>
                    </div>
                    <div class="modal-footer border-0 pt-0">
                        <button type="button" class="btn btn-sm btn-secondary px-3" data-bs-dismiss="modal">I Have Saved
                            This Key</button>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Status KPI Row -->
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-lg-3">
            <div class="card border-0 shadow-sm p-3">
                <div class="text-muted small fw-bold mb-1">API Status</div>
                <div class="d-flex align-items-center gap-2">
                    <span class="badge bg-success px-2 py-1"><i class="fas fa-circle me-1"
                            style="font-size:0.6rem"></i>Online</span>
                    <span class="small text-muted">Production Ready</span>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <div class="card border-0 shadow-sm p-3">
                <div class="text-muted small fw-bold mb-1">Active CRAD Keys</div>
                <div class="h5 mb-0 fw-bold <?= $activeCradKeyCount > 0 ? 'text-success' : 'text-danger' ?>">
                    <?= $activeCradKeyCount ?> Active
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <div class="card border-0 shadow-sm p-3">
                <div class="text-muted small fw-bold mb-1">Last Request</div>
                <div class="small fw-bold text-dark">
                    <?= $lastUsedDate ? htmlspecialchars(date('M d, Y H:i:s', strtotime($lastUsedDate))) : '<span class="text-muted">None recorded</span>' ?>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <div class="card border-0 shadow-sm p-3">
                <div class="text-muted small fw-bold mb-1">Rate Limit</div>
                <div class="h6 mb-0 text-primary">60 req / min</div>
            </div>
        </div>
    </div>

    <!-- CRAD API Keys Table -->
    <div class="row g-4">
        <div class="col-12">
            <div class="card border-0 shadow-sm rounded-3">
                <div class="card-header bg-white border-bottom py-3 d-flex align-items-center justify-content-between">
                    <h6 class="fw-bold mb-0 text-dark">
                        <i class="fas fa-key me-2 text-primary"></i>CRAD API Keys (SHA-256)
                    </h6>
                    <span class="badge bg-light text-muted border"><?= count($keys) ?> Keys</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead class="table-light text-muted">
                            <tr>
                                <th>Name</th>
                                <th>Hash (SHA-256)</th>
                                <th>Status</th>
                                <th>Last Used</th>
                                <th>Created</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($keys)): ?>
                                <tr>
                                    <td colspan="6" class="text-center py-4 text-muted">
                                        No CRAD API keys found. Click "Generate CRAD API Key" above.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($keys as $k): ?>
                                    <?php
                                    $isActive = (int) $k['is_active'] === 1 && empty($k['revoked_at']);
                                    $hashShort = substr($k['key_hash'], 0, 10) . '...' . substr($k['key_hash'], -8);
                                    ?>
                                    <tr>
                                        <td>
                                            <div class="fw-bold text-dark"><?= htmlspecialchars($k['name']) ?></div>
                                            <div class="text-muted" style="font-size:0.7rem;">
                                                Scope: <code><?= htmlspecialchars($k['scope'] ?: 'crad:faculty') ?></code>
                                            </div>
                                        </td>
                                        <td>
                                            <code class="text-muted"
                                                title="<?= htmlspecialchars($k['key_hash']) ?>"><?= htmlspecialchars($hashShort) ?></code>
                                        </td>
                                        <td>
                                            <?php if ($isActive): ?>
                                                <span
                                                    class="badge bg-success-subtle text-success border border-success-subtle">Active</span>
                                            <?php else: ?>
                                                <span
                                                    class="badge bg-danger-subtle text-danger border border-danger-subtle">Revoked</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-muted">
                                            <?= $k['last_used_at'] ? htmlspecialchars(date('M d, Y H:i', strtotime($k['last_used_at']))) : '<span class="opacity-50">Never used</span>' ?>
                                        </td>
                                        <td class="text-muted">
                                            <?= htmlspecialchars(date('M d, Y', strtotime($k['created_at']))) ?>
                                            <div style="font-size:0.7rem;">by
                                                <?= htmlspecialchars($k['creator_name'] ?? 'Admin') ?></div>
                                        </td>
                                        <td class="text-end text-nowrap">
                                            <?php if ($isActive): ?>
                                                <button type="button" class="btn btn-outline-warning btn-sm py-0 px-2"
                                                    onclick="promptKeyAction('revoke', <?= (int) $k['id'] ?>, <?= htmlspecialchars(json_encode($k['name']), ENT_QUOTES, 'UTF-8') ?>)"
                                                    title="Revoke Key">
                                                    Revoke
                                                </button>
                                            <?php else: ?>
                                                <button type="button" class="btn btn-outline-success btn-sm py-0 px-2"
                                                    onclick="promptKeyAction('reactivate', <?= (int) $k['id'] ?>, <?= htmlspecialchars(json_encode($k['name']), ENT_QUOTES, 'UTF-8') ?>)"
                                                    title="Reactivate Key">
                                                    Restore
                                                </button>
                                            <?php endif; ?>

                                            <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2 ms-1"
                                                onclick="promptKeyAction('delete', <?= (int) $k['id'] ?>, <?= htmlspecialchars(json_encode($k['name']), ENT_QUOTES, 'UTF-8') ?>)"
                                                title="Delete Key Permanently">
                                                <i class="fas fa-trash-alt me-1"></i>Delete
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Generate New CRAD API Key -->
<div class="modal fade" id="generateKeyModal" tabindex="-1" aria-labelledby="generateKeyModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="generate">
            <div class="modal-header">
                <h5 class="modal-title fs-6 fw-bold" id="generateKeyModalLabel">
                    <i class="fas fa-key me-2 text-primary"></i>Generate CRAD-Exclusive API Key
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body small">
                <div class="mb-3">
                    <label class="form-label fw-bold">Key Label</label>
                    <input type="text" name="name" class="form-control form-control-sm" value="CRAD Faculty Integration"
                        required>
                    <div class="form-text">Memorable identifier for audit logs.</div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-bold">Key Prefix &amp; Team</label>
                    <input type="text" class="form-control form-control-sm bg-light"
                        value="Prefix: fms_crad_  |  Team: crad" readonly>
                    <div class="form-text text-success">Guarantees exclusive authorization to CRAD faculty endpoint
                        only.</div>
                </div>
                <div class="alert alert-warning py-2 mb-0" style="font-size:0.75rem">
                    <i class="fas fa-shield-alt me-1"></i>
                    Uses PHP <code>random_bytes(24)</code>. The database will only store its SHA-256 hash.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-sm btn-primary">
                    <i class="fas fa-check me-1"></i>Generate Key
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Action Confirmation (Replaces browser "localhost says" popup) -->
<div class="modal fade" id="actionConfirmModal" tabindex="-1" aria-labelledby="actionConfirmModalLabel"
    aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" id="confirmActionForm" class="modal-content border-0 shadow">
            <?= csrfField() ?>
            <input type="hidden" name="action" id="confirmActionInput" value="">
            <input type="hidden" name="key_id" id="confirmKeyIdInput" value="">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fs-6 fw-bold" id="actionConfirmModalLabel">
                    <i id="confirmModalIcon" class="fas fa-exclamation-triangle me-2"></i>
                    <span id="confirmModalTitle">Confirm Action</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body py-3 small">
                <p id="confirmModalMessage" class="mb-2 text-dark"></p>
                <div class="bg-light p-2 rounded border font-monospace text-muted" id="confirmKeyTargetBox"></div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-sm btn-outline-secondary px-3"
                    data-bs-dismiss="modal">Cancel</button>
                <button type="submit" id="confirmModalSubmitBtn" class="btn btn-sm btn-danger px-3">
                    Confirm
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    function promptKeyAction(action, keyId, keyName) {
        const actionInput = document.getElementById('confirmActionInput');
        const keyIdInput = document.getElementById('confirmKeyIdInput');
        const titleEl = document.getElementById('confirmModalTitle');
        const iconEl = document.getElementById('confirmModalIcon');
        const msgEl = document.getElementById('confirmModalMessage');
        const targetBox = document.getElementById('confirmKeyTargetBox');
        const submitBtn = document.getElementById('confirmModalSubmitBtn');

        actionInput.value = action;
        keyIdInput.value = keyId;
        targetBox.innerHTML = `<strong>Target Key:</strong> ${escapeHtml(keyName)} (ID #${keyId})`;

        if (action === 'delete') {
            titleEl.innerText = 'Permanently Delete CRAD API Key';
            iconEl.className = 'fas fa-trash-alt text-danger me-2';
            msgEl.innerText = 'Permanently delete this CRAD API key from the database? This action cannot be undone, and any CRAD integration using this key will immediately fail.';
            submitBtn.className = 'btn btn-sm btn-danger px-3';
            submitBtn.innerHTML = '<i class="fas fa-trash-alt me-1"></i>Delete Permanently';
        } else if (action === 'revoke') {
            titleEl.innerText = 'Revoke CRAD API Key';
            iconEl.className = 'fas fa-ban text-warning me-2';
            msgEl.innerText = 'Revoke this CRAD key? CRAD API calls using this key will immediately receive HTTP 401 Unauthorized.';
            submitBtn.className = 'btn btn-sm btn-warning text-dark px-3 fw-bold';
            submitBtn.innerHTML = '<i class="fas fa-ban me-1"></i>Confirm Revoke';
        } else if (action === 'reactivate') {
            titleEl.innerText = 'Reactivate CRAD API Key';
            iconEl.className = 'fas fa-redo text-success me-2';
            msgEl.innerText = 'Re-activate this CRAD key? This key will become active again and permitted to access the CRAD faculty endpoint.';
            submitBtn.className = 'btn btn-sm btn-success px-3';
            submitBtn.innerHTML = '<i class="fas fa-check me-1"></i>Reactivate Key';
        }

        const modal = new bootstrap.Modal(document.getElementById('actionConfirmModal'));
        modal.show();
    }

    function escapeHtml(str) {
        return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function copyApiKey() {
        const field = document.getElementById('rawApiKeyField');
        if (!field) return;
        field.select();
        field.setSelectionRange(0, 99999);
        navigator.clipboard.writeText(field.value).then(() => {
            const text = document.getElementById('copyBtnText');
            const icon = document.getElementById('copyIcon');
            if (text) text.innerText = 'Copied!';
            if (icon) icon.className = 'fas fa-check me-1';
            setTimeout(() => {
                if (text) text.innerText = 'Copy Key';
                if (icon) icon.className = 'fas fa-copy me-1';
            }, 2500);
        });
    }

    <?php if ($newRawKey): ?>
        document.addEventListener('DOMContentLoaded', function () {
            const newKeyModalEl = document.getElementById('newApiKeyModal');
            if (newKeyModalEl) {
                new bootstrap.Modal(newKeyModalEl).show();
            }
        });
    <?php endif; ?>
</script>

<?php require_once ROOT_PATH . '/includes/layout-end.php'; ?>