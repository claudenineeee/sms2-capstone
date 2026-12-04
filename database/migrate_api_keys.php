<?php
/**
 * SMS 2 – Migration: api_keys table
 *
 * Run ONCE via browser: /sms2-capstone/database/migrate_api_keys.php
 * or CLI:  php database/migrate_api_keys.php
 *
 * Creates the `api_keys` table in sms2_db for CRAD API key management.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once ROOT_PATH . '/config/database.php';

$isCli = PHP_SAPI === 'cli';

function migOut(string $msg, bool $ok = true): void
{
    global $isCli;
    if ($isCli) {
        echo ($ok ? '[OK] ' : '[!!] ') . $msg . PHP_EOL;
    } else {
        $cls = $ok ? 'color:green' : 'color:red';
        echo '<p style="' . $cls . '"><b>' . ($ok ? '✔' : '✘') . '</b> ' . htmlspecialchars($msg) . '</p>';
    }
}

if (!$isCli) {
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">
    <title>API Keys Migration</title>
    <style>body{font-family:system-ui,sans-serif;max-width:680px;margin:3rem auto;padding:0 1.5rem;background:#f8fafc;color:#0f172a;}
    h1{font-size:1.4rem;border-bottom:2px solid #e2e8f0;padding-bottom:.5rem;}</style>
    </head><body><h1>SMS 2 – API Keys Table Migration</h1>';
}

try {
    $pdo = db();
    if (!$pdo) {
        throw new RuntimeException('Could not connect to sms2_db.');
    }

    $sql = "
CREATE TABLE IF NOT EXISTS `api_keys` (
  `id`           INT UNSIGNED    NOT NULL AUTO_INCREMENT,
  `name`         VARCHAR(100)    NOT NULL COMMENT 'Friendly label, e.g. \"CRAD Integration Key\"',
  `key_hash`     VARCHAR(64)     NOT NULL COMMENT 'SHA-256 hex of the raw key — never store the raw key',
  `team`         VARCHAR(60)     DEFAULT NULL COMMENT 'Owning team identifier, e.g. \"crad\"',
  `scope`        VARCHAR(255)    DEFAULT NULL COMMENT 'Comma-separated permission scopes, e.g. \"read:research\"',
  `is_active`    TINYINT(1)      NOT NULL DEFAULT 1,
  `last_used_at` DATETIME        DEFAULT NULL,
  `expires_at`   DATETIME        DEFAULT NULL COMMENT 'NULL = never expires',
  `created_by`   INT UNSIGNED    DEFAULT NULL COMMENT 'user_id of the admin who generated this key',
  `created_at`   TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `revoked_at`   DATETIME        DEFAULT NULL,
  `revoked_by`   INT UNSIGNED    DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_key_hash` (`key_hash`),
  KEY `idx_team` (`team`),
  KEY `idx_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='CRAD / external API key management – stores only SHA-256 hashes';
";

    $pdo->exec($sql);
    migOut('Table `api_keys` created (or already exists).');

} catch (Throwable $e) {
    migOut('Error: ' . $e->getMessage(), false);
    if (!$isCli) { echo '</body></html>'; }
    exit(1);
}

migOut('Migration complete.');
if (!$isCli) {
    echo '<p style="margin-top:1.5rem"><a href="../modules/user-management/pages/api-keys.php">→ Go to API Key Management</a></p></body></html>';
}
