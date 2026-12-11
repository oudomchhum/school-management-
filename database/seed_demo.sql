-- Demo data (safe to run once on a fresh install).
USE `student_management`;

INSERT INTO `users` (`username`, `email`, `password`, `role`, `full_name`)
VALUES ('jdoe', 'jdoe@school.com', '$2y$12$q0qQoxPbDLhKPedOZwjeWODHRwmXEU.gnvX2dCGlxmuqYnIDz3qOy', 'teacher', 'Jane Doe');

INSERT INTO `teachers` (`staff_number`, `full_name`, `email`, `phone`, `department`, `specialization`)
VALUES ('TCH-001', 'Jane Doe', 'jdoe@school.com', '555-0100', 'Computer Science', 'Algorithms');

INSERT INTO `classes` (`code`, `name`, `description`, `teacher_id`)
VALUES ('CS-201', 'Computer Science Year 2', 'Second-year CS cohort', 1);

INSERT INTO `students` (`reg_number`, `full_name`, `email`, `course`, `year_of_study`, `academic_year`, `class_id`)
VALUES
  ('STD-001', 'Alice Johnson',  'alice@school.com',  'Computer Science', 'Year 2', '2026/2027', 1),
  ('STD-002', 'Bob Smith',      'bob@school.com',    'Computer Science', 'Year 2', '2026/2027', 1),
  ('STD-003', 'Clara Nebu',     'clara@school.com',  'Computer Science', 'Year 2', '2026/2027', 1);

INSERT INTO `subjects` (`code`, `name`, `class_id`, `teacher_id`, `credits`)
VALUES
  ('MTH-101', 'Linear Algebra',   1, 1, 4),
  ('CSC-201', 'Data Structures',  1, 1, 5);

INSERT INTO `enrollments` (`student_id`, `subject_id`, `academic_year`)
VALUES
  (1, 1, '2026/2027'), (1, 2, '2026/2027'),
  (2, 1, '2026/2027'), (2, 2, '2026/2027'),
  (3, 1, '2026/2027'), (3, 2, '2026/2027');

INSERT INTO `attendance` (`student_id`, `subject_id`, `attendance_date`, `status`, `recorded_by`)
VALUES
  (1, 1, CURDATE(), 'present', 1),
  (2, 1, CURDATE(), 'absent',  1),
  (3, 1, CURDATE(), 'late',    1),
  (1, 2, CURDATE(), 'present', 1),
  (2, 2, CURDATE(), 'present', 1),
  (3, 2, CURDATE(), 'excused', 1);

INSERT INTO `grades` (`student_id`, `subject_id`, `term`, `assessment`, `score`, `max_score`, `recorded_by`)
VALUES
  (1, 1, '2026/2027 - Term 1', 'exam',       82, 100, 1),
  (1, 1, '2026/2027 - Term 1', 'assignment', 45,  50, 1),
  (2, 1, '2026/2027 - Term 1', 'exam',       55, 100, 1),
  (3, 1, '2026/2027 - Term 1', 'exam',       91, 100, 1),
  (1, 2, '2026/2027 - Term 1', 'exam',       77, 100, 1),
  (2, 2, '2026/2027 - Term 1', 'exam',       64, 100, 1),
  (3, 2, '2026/2027 - Term 1', 'exam',       88, 100, 1);

INSERT INTO `notifications` (`recipient_id`, `title`, `message`, `type`, `created_by`)
VALUES (1, 'Welcome to the system', 'International English Language School system is installed and running. Explore the modules from the sidebar.', 'success', NULL);

-- ---------------- Fees & payments demo ----------------
INSERT INTO `fee_structures` (`class_id`, `academic_year`, `term`, `item_name`, `amount`, `created_by`)
VALUES
  (NULL, '2026/2027', 'Term 1', 'Tuition',   1200.00, 1),
  (1,    '2026/2027', 'Term 1', 'Exam fee',    50.00, 1);

INSERT INTO `fee_discounts` (`student_id`, `academic_year`, `term`, `kind`, `percent`, `reason`, `created_by`)
VALUES (3, '2026/2027', NULL, 'scholarship', 10.00, 'Merit scholarship — 10% off every term', 1);

INSERT INTO `fee_invoices` (`student_id`, `academic_year`, `term`, `issue_date`, `due_date`, `note`, `created_by`)
VALUES
  (1, '2026/2027', 'Term 1', CURDATE(), DATE_ADD(CURDATE(), INTERVAL 30 DAY), 'Payable at the school office', 1),
  (2, '2026/2027', 'Term 1', CURDATE(), DATE_ADD(CURDATE(), INTERVAL 30 DAY), 'Payable at the school office', 1),
  (3, '2026/2027', 'Term 1', CURDATE(), DATE_ADD(CURDATE(), INTERVAL 30 DAY), 'Payable at the school office', 1);

INSERT INTO `fee_invoice_items` (`invoice_id`, `label`, `amount`)
VALUES
  (1, 'Tuition',   1200.00),
  (1, 'Exam fee',    50.00),
  (2, 'Tuition',   1200.00),
  (2, 'Exam fee',    50.00),
  (3, 'Tuition',   1200.00),
  (3, 'Exam fee',    50.00),
  (3, 'Discount — scholarship (10%)', -125.00);

INSERT INTO `fee_payments` (`invoice_id`, `student_id`, `type`, `amount`, `method`, `reference`, `receipt_no`, `paid_at`, `received_by`, `note`)
VALUES
  (1, 1, 'payment', 1250.00, 'cash',           NULL,        'R-000001', CONCAT(CURDATE(), ' 09:15:00'), 1, 'Paid in full'),
  (2, 2, 'payment',  600.00, 'bank_transfer',  'TRF-88231', 'R-000002', CONCAT(CURDATE(), ' 11:40:00'), 1, 'First installment');

INSERT INTO `audit_logs` (`user_id`, `username`, `action`, `entity`, `entity_id`, `details`, `ip_address`)
VALUES (NULL, 'system', 'install', 'database', NULL, 'Seed data loaded', '127.0.0.1');
