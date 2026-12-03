<?php
/**
 * SMS 2 - Curriculum & Subject Management Database Helper
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/../config/database.php';

/**
 * Get the PDO database connection for the Curriculum module.
 * Defaults to the shared system database connection.
 */
function getCurriculumDatabaseConnection(): PDO
{
    return getDatabaseConnection();
}
