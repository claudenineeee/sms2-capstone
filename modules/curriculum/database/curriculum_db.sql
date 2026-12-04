-- ============================================================
-- SMS 2 - Curriculum & Subject Management Database Schema
-- Bestlink College of the Philippines
-- ============================================================

SET FOREIGN_KEY_CHECKS = 0;

-- --------------------------------------------------------
-- Table structure for table `departments`
-- Ensures reference compatibility if faculty_db is not installed
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `departments` (
  `department_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `campus_id` int(10) UNSIGNED DEFAULT NULL,
  `code` varchar(20) NOT NULL,
  `name` varchar(150) NOT NULL,
  `description` text DEFAULT NULL,
  `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`department_id`),
  UNIQUE KEY `idx_dept_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table structure for table `subjects`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `subjects` (
  `subject_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `department_id` int(10) UNSIGNED DEFAULT NULL,
  `code` varchar(30) NOT NULL,
  `title` varchar(200) NOT NULL,
  `description` text DEFAULT NULL,
  `lecture_units` decimal(4,1) NOT NULL DEFAULT 3.0,
  `lab_units` decimal(4,1) NOT NULL DEFAULT 0.0,
  `default_units` decimal(4,1) NOT NULL DEFAULT 3.0,
  `lecture_hours` decimal(4,1) NOT NULL DEFAULT 3.0,
  `lab_hours` decimal(4,1) NOT NULL DEFAULT 0.0,
  `category` enum('Major','General Education','Core','Elective','Mandatory','Bridging') NOT NULL DEFAULT 'Major',
  `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`subject_id`),
  UNIQUE KEY `idx_subject_code` (`code`),
  KEY `idx_subject_dept` (`department_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table structure for table `curriculums`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `curriculums` (
  `curriculum_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `department_id` int(10) UNSIGNED DEFAULT NULL,
  `program_code` varchar(30) NOT NULL,
  `curriculum_name` varchar(200) NOT NULL,
  `version` varchar(30) NOT NULL,
  `effective_year_start` int(4) NOT NULL,
  `effective_year_end` int(4) DEFAULT NULL,
  `total_units` decimal(5,1) NOT NULL DEFAULT 0.0,
  `description` text DEFAULT NULL,
  `status` enum('Draft','Active','Archived') NOT NULL DEFAULT 'Active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`curriculum_id`),
  UNIQUE KEY `idx_curriculum_prog_ver` (`program_code`, `version`),
  KEY `idx_curriculum_dept` (`department_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table structure for table `curriculum_subjects`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `curriculum_subjects` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `curriculum_id` int(10) UNSIGNED NOT NULL,
  `subject_id` int(10) UNSIGNED NOT NULL,
  `year_level` tinyint(3) UNSIGNED NOT NULL,
  `semester` tinyint(3) UNSIGNED NOT NULL,
  `is_elective` tinyint(1) NOT NULL DEFAULT 0,
  `elective_group` varchar(100) DEFAULT NULL,
  `sort_order` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_curr_subj` (`curriculum_id`, `subject_id`),
  KEY `idx_curr_subj_lookup` (`curriculum_id`, `year_level`, `semester`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table structure for table `subject_prerequisites`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `subject_prerequisites` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `curriculum_id` int(10) UNSIGNED DEFAULT NULL,
  `subject_id` int(10) UNSIGNED NOT NULL,
  `prerequisite_subject_id` int(10) UNSIGNED NOT NULL,
  `type` enum('Prerequisite','Corequisite','Year Standing') NOT NULL DEFAULT 'Prerequisite',
  `min_grade` decimal(4,2) DEFAULT NULL,
  `year_standing_required` tinyint(3) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_subj_prereq` (`subject_id`, `prerequisite_subject_id`),
  KEY `idx_curr_prereq` (`curriculum_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table structure for table `subject_equivalencies`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `subject_equivalencies` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `curriculum_id` int(10) UNSIGNED DEFAULT NULL,
  `source_code` varchar(30) NOT NULL,
  `source_title` varchar(200) NOT NULL,
  `source_units` decimal(4,1) NOT NULL DEFAULT 3.0,
  `target_subject_id` int(10) UNSIGNED NOT NULL,
  `institution` varchar(150) NOT NULL DEFAULT 'Bestlink College of the Philippines',
  `remarks` text DEFAULT NULL,
  `status` enum('Active','Deprecated') NOT NULL DEFAULT 'Active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_target_subj` (`target_subject_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table structure for table `academic_strands`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `academic_strands` (
  `strand_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` varchar(30) NOT NULL,
  `name` varchar(150) NOT NULL,
  `track` varchar(100) NOT NULL DEFAULT 'Academic Track',
  `description` text DEFAULT NULL,
  `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`strand_id`),
  UNIQUE KEY `idx_strand_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table structure for table `strand_subject_mappings`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `strand_subject_mappings` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `strand_id` int(10) UNSIGNED NOT NULL,
  `curriculum_id` int(10) UNSIGNED NOT NULL,
  `subject_id` int(10) UNSIGNED NOT NULL,
  `mapping_type` enum('Required','Credited','Bridging') NOT NULL DEFAULT 'Required',
  `remarks` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_strand_curr_subj` (`strand_id`, `curriculum_id`, `subject_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table structure for table `subject_grade_weightings`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `subject_grade_weightings` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `subject_id` int(10) UNSIGNED NOT NULL,
  `lecture_percentage` decimal(5,2) NOT NULL DEFAULT 60.00,
  `lab_percentage` decimal(5,2) NOT NULL DEFAULT 40.00,
  `prelim_weight` decimal(5,2) NOT NULL DEFAULT 30.00,
  `midterm_weight` decimal(5,2) NOT NULL DEFAULT 30.00,
  `finals_weight` decimal(5,2) NOT NULL DEFAULT 40.00,
  `passing_grade` decimal(4,2) NOT NULL DEFAULT 75.00,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_subj_weight` (`subject_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table structure for table `subject_offering_history`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `subject_offering_history` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `subject_id` int(10) UNSIGNED NOT NULL,
  `academic_year` varchar(20) NOT NULL,
  `semester` tinyint(3) UNSIGNED NOT NULL,
  `sections_count` int(10) UNSIGNED NOT NULL DEFAULT 1,
  `enrolled_students` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `status` enum('Offered','Dissolved','Projected') NOT NULL DEFAULT 'Offered',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_subj_offering` (`subject_id`, `academic_year`, `semester`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Seed Initial Departments (if not present)
-- --------------------------------------------------------
INSERT INTO `departments` (`department_id`, `code`, `name`, `description`, `status`) VALUES
(1, 'CCS', 'College of Computer Studies', 'Information Technology and Computer Science Programs', 'Active'),
(2, 'CBA', 'College of Business Administration', 'Business Administration, Marketing, and Accountancy', 'Active'),
(3, 'CHM', 'College of Hospitality Management', 'Hospitality Management and Culinary Arts', 'Active'),
(4, 'COE', 'College of Education', 'Teacher Education and Developmental Programs', 'Active')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- --------------------------------------------------------
-- Seed Initial Academic Strands
-- --------------------------------------------------------
INSERT INTO `academic_strands` (`strand_id`, `code`, `name`, `track`, `description`, `status`) VALUES
(1, 'STEM', 'Science, Technology, Engineering, and Mathematics', 'Academic Track', 'Prepares students for computing, engineering, and sciences', 'Active'),
(2, 'TVL-ICT', 'Technical-Vocational-Livelihood (ICT)', 'Technical-Vocational Track', 'Focuses on programming, animation, and networking', 'Active'),
(3, 'ABM', 'Accountancy, Business, and Management', 'Academic Track', 'Focuses on financial management, marketing, and enterprise', 'Active'),
(4, 'HUMSS', 'Humanities and Social Sciences', 'Academic Track', 'Focuses on communication, society, and education', 'Active'),
(5, 'GAS', 'General Academic Strand', 'Academic Track', 'Flexible foundational secondary track', 'Active')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- --------------------------------------------------------
-- Seed Core / Major Subjects
-- --------------------------------------------------------
INSERT INTO `subjects` (`subject_id`, `department_id`, `code`, `title`, `description`, `lecture_units`, `lab_units`, `default_units`, `lecture_hours`, `lab_hours`, `category`, `status`) VALUES
(1, 1, 'CC101', 'Introduction to Computing', 'Foundations of computing, digital logic, and hardware basics', 2.0, 1.0, 3.0, 2.0, 3.0, 'Core', 'Active'),
(2, 1, 'CC102', 'Fundamentals of Programming', 'Basic procedural programming concepts using C/C++', 2.0, 1.0, 3.0, 2.0, 3.0, 'Core', 'Active'),
(3, 1, 'CC103', 'Intermediate Programming', 'Object-oriented programming using Java/C#', 2.0, 1.0, 3.0, 2.0, 3.0, 'Core', 'Active'),
(4, 1, 'CC104', 'Data Structures and Algorithms', 'Arrays, lists, stacks, queues, trees, sorting algorithms', 2.0, 1.0, 3.0, 2.0, 3.0, 'Core', 'Active'),
(5, 1, 'IT201', 'Information Management', 'Database modeling, normalization, and relational databases (SQL)', 2.0, 1.0, 3.0, 2.0, 3.0, 'Major', 'Active'),
(6, 1, 'IT202', 'Web Systems and Technologies 1', 'HTML5, CSS3, modern JavaScript, and frontend architectures', 2.0, 1.0, 3.0, 2.0, 3.0, 'Major', 'Active'),
(7, 1, 'IT203', 'Networking 1', 'Network fundamentals, OSI model, IP addressing, routing', 2.0, 1.0, 3.0, 2.0, 3.0, 'Major', 'Active'),
(8, 1, 'IT301', 'Web Systems and Technologies 2', 'Full-stack development, server-side scripting (PHP), REST APIs', 2.0, 1.0, 3.0, 2.0, 3.0, 'Major', 'Active'),
(9, 1, 'IT302', 'Information Assurance and Security', 'Cybersecurity fundamentals, cryptography, risk assessment', 2.0, 1.0, 3.0, 2.0, 3.0, 'Major', 'Active'),
(10, 1, 'IT303', 'Systems Integration and Architecture', 'Middleware, enterprise integration patterns, API orchestration', 2.0, 1.0, 3.0, 2.0, 3.0, 'Major', 'Active'),
(11, 1, 'IT401', 'Capstone Project 1', 'Research methodology, systems analysis, and project proposal', 3.0, 0.0, 3.0, 3.0, 0.0, 'Major', 'Active'),
(12, 1, 'IT402', 'Capstone Project 2', 'Implementation, deployment, system evaluation, and defense', 3.0, 0.0, 3.0, 3.0, 0.0, 'Major', 'Active'),
(13, 1, 'GE001', 'Understanding the Self', 'General education personality development', 3.0, 0.0, 3.0, 3.0, 0.0, 'General Education', 'Active'),
(14, 1, 'GE002', 'Purposive Communication', 'Academic writing and professional communication', 3.0, 0.0, 3.0, 3.0, 0.0, 'General Education', 'Active'),
(15, 1, 'GE003', 'Mathematics in the Modern World', 'Practical mathematics and statistical analysis', 3.0, 0.0, 3.0, 3.0, 0.0, 'General Education', 'Active'),
(16, 1, 'ITELEC1', 'Mobile Application Development', 'Android and iOS cross-platform app development', 2.0, 1.0, 3.0, 2.0, 3.0, 'Elective', 'Active'),
(17, 1, 'ITELEC2', 'Cloud Computing Technologies', 'AWS, Azure, and cloud resource provisioning', 2.0, 1.0, 3.0, 2.0, 3.0, 'Elective', 'Active')
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `default_units` = VALUES(`default_units`);

-- --------------------------------------------------------
-- Seed Sample Curriculums
-- --------------------------------------------------------
INSERT INTO `curriculums` (`curriculum_id`, `department_id`, `program_code`, `curriculum_name`, `version`, `effective_year_start`, `effective_year_end`, `total_units`, `description`, `status`) VALUES
(1, 1, 'BSIT', 'Bachelor of Science in Information Technology', '2024-2025', 2024, 2028, 146.0, 'CHM CMO No. 25 Series of 2015 aligned BSIT program curriculum', 'Active'),
(2, 1, 'BSCS', 'Bachelor of Science in Computer Science', '2024-2025', 2024, 2028, 148.0, 'Computing science, algorithmic analysis, and AI curriculum', 'Active')
ON DUPLICATE KEY UPDATE `curriculum_name` = VALUES(`curriculum_name`);

-- --------------------------------------------------------
-- Seed Curriculum Subjects (BSIT 2024-2025)
-- --------------------------------------------------------
INSERT INTO `curriculum_subjects` (`curriculum_id`, `subject_id`, `year_level`, `semester`, `is_elective`, `elective_group`, `sort_order`) VALUES
(1, 1, 1, 1, 0, NULL, 1),
(1, 2, 1, 1, 0, NULL, 2),
(1, 13, 1, 1, 0, NULL, 3),
(1, 14, 1, 1, 0, NULL, 4),
(1, 3, 1, 2, 0, NULL, 1),
(1, 15, 1, 2, 0, NULL, 2),
(1, 4, 2, 1, 0, NULL, 1),
(1, 5, 2, 1, 0, NULL, 2),
(1, 6, 2, 1, 0, NULL, 3),
(1, 7, 2, 2, 0, NULL, 1),
(1, 8, 2, 2, 0, NULL, 2),
(1, 9, 3, 1, 0, NULL, 1),
(1, 10, 3, 1, 0, NULL, 2),
(1, 16, 3, 2, 1, 'Track 1: Mobile & Cloud', 1),
(1, 17, 3, 2, 1, 'Track 1: Mobile & Cloud', 2),
(1, 11, 4, 1, 0, NULL, 1),
(1, 12, 4, 2, 0, NULL, 1)
ON DUPLICATE KEY UPDATE `year_level` = VALUES(`year_level`);

-- --------------------------------------------------------
-- Seed Prerequisites
-- --------------------------------------------------------
INSERT INTO `subject_prerequisites` (`curriculum_id`, `subject_id`, `prerequisite_subject_id`, `type`, `min_grade`, `year_standing_required`) VALUES
(1, 3, 2, 'Prerequisite', 75.00, NULL), -- Intermediate Programming requires Fundamentals of Programming
(1, 4, 3, 'Prerequisite', 75.00, NULL), -- Data Structures requires Intermediate Programming
(1, 5, 3, 'Prerequisite', 75.00, NULL), -- Information Management requires Intermediate Programming
(1, 6, 2, 'Prerequisite', 75.00, NULL), -- Web Systems 1 requires Fundamentals of Programming
(1, 8, 6, 'Prerequisite', 75.00, NULL), -- Web Systems 2 requires Web Systems 1
(1, 10, 8, 'Prerequisite', 75.00, NULL),-- Systems Integration requires Web Systems 2
(1, 11, 10, 'Prerequisite', 75.00, 4),  -- Capstone 1 requires Systems Integration + 4th Year standing
(1, 12, 11, 'Prerequisite', 75.00, 4)   -- Capstone 2 requires Capstone 1
ON DUPLICATE KEY UPDATE `type` = VALUES(`type`);

-- --------------------------------------------------------
-- Seed Grade Weightings
-- --------------------------------------------------------
INSERT INTO `subject_grade_weightings` (`subject_id`, `lecture_percentage`, `lab_percentage`, `prelim_weight`, `midterm_weight`, `finals_weight`, `passing_grade`) VALUES
(1, 60.00, 40.00, 30.00, 30.00, 40.00, 75.00),
(2, 50.00, 50.00, 30.00, 30.00, 40.00, 75.00),
(3, 50.00, 50.00, 30.00, 30.00, 40.00, 75.00),
(4, 50.00, 50.00, 30.00, 30.00, 40.00, 75.00),
(6, 40.00, 60.00, 30.00, 30.00, 40.00, 75.00),
(8, 40.00, 60.00, 30.00, 30.00, 40.00, 75.00),
(11, 100.00, 0.00, 30.00, 30.00, 40.00, 75.00),
(12, 100.00, 0.00, 30.00, 30.00, 40.00, 75.00)
ON DUPLICATE KEY UPDATE `lecture_percentage` = VALUES(`lecture_percentage`);

SET FOREIGN_KEY_CHECKS = 1;
