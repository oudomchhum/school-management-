-- ================================================================
-- 022_assessments.sql
-- Grading: introduce `assessments` (graded items per subject+term)
-- and tighten what a grade points at.
--
-- Before: grades carried a free-text `assessment` label and pointed at
-- (student, subject, term) directly.
-- After:  grades reference enrollments directly (grades.enrollment_id)
--         and optionally the assessment definition they score
--         (grades.assessment_id). The legacy text/max columns are kept
--         in sync so report cards and averages keep working unchanged.
-- ================================================================

USE `student_management`;

-- ---------------------------------------------------------------
-- Assessment definitions
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `assessments` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subject_id` INT UNSIGNED NOT NULL,
  `term`       VARCHAR(20)  NOT NULL,
  `name`       VARCHAR(80)  NOT NULL,
  `type`       ENUM('exam','assignment','quiz','project') NOT NULL DEFAULT 'exam',
  `max_score`  DECIMAL(5,2) NOT NULL DEFAULT 100.00,
  `weight`     DECIMAL(5,2) NULL,
  `created_by` INT UNSIGNED NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_assessment` (`subject_id`, `term`, `name`),
  KEY `idx_assessments_term` (`term`),
  CONSTRAINT `fk_assessments_subject` FOREIGN KEY (`subject_id`)
    REFERENCES `subjects` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_assessments_created_by` FOREIGN KEY (`created_by`)
    REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------
-- grades: link to enrollment + assessment
-- ---------------------------------------------------------------
ALTER TABLE `grades`
  ADD COLUMN `enrollment_id` INT UNSIGNED NULL AFTER `student_id`,
  ADD COLUMN `assessment_id` INT UNSIGNED NULL AFTER `enrollment_id`,
  ADD KEY `idx_grades_enrollment` (`enrollment_id`),
  ADD KEY `idx_grades_assessment` (`assessment_id`),
  ADD CONSTRAINT `fk_grades_enrollment` FOREIGN KEY (`enrollment_id`)
    REFERENCES `enrollments` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_grades_assessment` FOREIGN KEY (`assessment_id`)
    REFERENCES `assessments` (`id`) ON DELETE SET NULL;

-- Backfill assessments from existing grade rows: one assessment per
-- (subject, term, label) with the average max_score.
INSERT IGNORE INTO `assessments` (`subject_id`, `term`, `name`, `type`, `max_score`)
SELECT g.subject_id, g.term, g.assessment,
       CASE WHEN g.assessment IN ('exam', 'assignment', 'quiz', 'project')
            THEN g.assessment ELSE 'exam' END,
       ROUND(AVG(g.max_score), 2)
FROM grades g
GROUP BY g.subject_id, g.term, g.assessment;

UPDATE grades g
JOIN assessments a
  ON a.subject_id = g.subject_id AND a.term = g.term AND a.name = g.assessment
SET g.assessment_id = a.id
WHERE g.assessment_id IS NULL;

-- Backfill enrollment links: term strings start with the academic year
-- ("2026/2027 - Term 1"); fall back to prefix matching.
UPDATE grades g
JOIN enrollments e
  ON e.student_id = g.student_id
 AND e.subject_id = g.subject_id
 AND e.academic_year = TRIM(SUBSTRING_INDEX(g.term, '-', 1))
SET g.enrollment_id = e.id
WHERE g.enrollment_id IS NULL;

UPDATE grades g
JOIN enrollments e
  ON e.student_id = g.student_id
 AND e.subject_id = g.subject_id
 AND e.academic_year = LEFT(TRIM(SUBSTRING_INDEX(g.term, '-', 1)), 9)
SET g.enrollment_id = e.id
WHERE g.enrollment_id IS NULL
  AND g.term LIKE '%/%';
