# Curriculum & Subject Management — Database Setup

This folder contains the database schema and initialization tools for the **Curriculum & Subject Management** module in SMS 2.

### Files:
1. `curriculum_db.sql` - Full DDL and seed data for:
   - `curriculums` (Programs, versioning, year validity, unit totals)
   - `subjects` (Course codes, titles, lecture/lab breakdown, units, category)
   - `curriculum_subjects` (Curriculum-to-subject year & semester allocations)
   - `subject_prerequisites` (Prerequisites, corequisites, year standing requirements)
   - `subject_equivalencies` (Transferee and legacy curriculum crediting)
   - `academic_strands` (SHS strands and mapping to collegiate subjects)
   - `strand_subject_mappings` (Strand bridging and prerequisite requirements)
   - `subject_grade_weightings` (Lecture/lab weight breakdowns and passing criteria)
   - `subject_offering_history` (Historical subject offerings per term)

2. `install.php` - Migration runner. Can be run via CLI:
   ```bash
   C:\xampp\php\php.exe modules/curriculum/database/install.php
   ```
   Or loaded in the browser by an administrator or registrar.
