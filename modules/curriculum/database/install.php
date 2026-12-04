<?php
/**
 * SMS 2 - Curriculum & Subject Management Database Installer
 * Run via CLI: php modules/curriculum/database/install.php
 * or via browser as an authorized admin/registrar.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../config/config.php';
require_once ROOT_PATH . '/config/database.php';

$isCli = (PHP_SAPI === 'cli');

function installOut(string $msg, bool $ok = true): void
{
    global $isCli;
    if ($isCli) {
        echo ($ok ? '[OK] ' : '[ERR] ') . $msg . PHP_EOL;
    } else {
        $color = $ok ? '#198754' : '#dc3545';
        $icon = $ok ? '✔' : '✖';
        echo "<div style='color:{$color};font-family:monospace;padding:4px 0;'><strong>[{$icon}]</strong> " . htmlspecialchars($msg) . "</div>";
    }
}

if (!$isCli) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    // Minimal safety check if accessed via browser
    $role = $_SESSION['role'] ?? ($_SESSION['user_role'] ?? '');
    if (!empty($role) && !in_array($role, ['superadmin', 'admin', 'registrar'], true)) {
        http_response_code(403);
        die('Forbidden: Administrator or Registrar privileges required.');
    }

    echo "<!DOCTYPE html><html><head><meta charset='utf-8'><title>Curriculum Database Installer</title>";
    echo "<style>body{background:#f8f9fa;font-family:sans-serif;max-width:760px;margin:40px auto;padding:24px;border-radius:8px;box-shadow:0 2px 12px rgba(0,0,0,0.08);background:#fff;}</style>";
    echo "</head><body><h2>Curriculum & Subject Management Installer</h2><hr>";
}

try {
    $pdo = getDatabaseConnection();
    installOut("Connected to primary database: " . DB_NAME);
} catch (Throwable $e) {
    installOut("Database connection failed: " . $e->getMessage(), false);
    exit(1);
}

$sqlFile = __DIR__ . '/curriculum_db.sql';
if (!is_readable($sqlFile)) {
    installOut("curriculum_db.sql not found at " . $sqlFile, false);
    exit(1);
}

try {
    $sql = file_get_contents($sqlFile);
    if ($sql === false) {
        throw new RuntimeException("Unable to read " . $sqlFile);
    }

    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, true);
    $pdo->exec($sql);
    installOut("Successfully executed SQL migration script.");

    // Verify key tables
    $checkTables = [
        'curriculums',
        'subjects',
        'curriculum_subjects',
        'subject_prerequisites',
        'subject_equivalencies',
        'academic_strands',
        'subject_grade_weightings'
    ];

    foreach ($checkTables as $tbl) {
        $stmt = $pdo->query("SHOW TABLES LIKE '{$tbl}'");
        if ($stmt && $stmt->rowCount() > 0) {
            installOut("Verified table: `{$tbl}`");
        } else {
            installOut("Warning: table `{$tbl}` was not detected.", false);
        }
    }

    installOut("Curriculum & Subject Management database setup completed successfully!");

} catch (Throwable $e) {
    installOut("Migration failed: " . $e->getMessage(), false);
    exit(1);
}

if (!$isCli) {
    echo "<hr><p><a href='../index.php' style='display:inline-block;padding:8px 16px;background:#0d6efd;color:#fff;text-decoration:none;border-radius:4px;'>Go to Curriculum Module</a></p></body></html>";
}
