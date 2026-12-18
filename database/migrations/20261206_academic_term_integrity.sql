-- Academic term integrity: one semester summary per student, session, and semester.
-- Before applying, check for existing collisions with:
-- SELECT student_id, session_label, semester_no, COUNT(*) AS records
-- FROM semester_results
-- GROUP BY student_id, session_label, semester_no
-- HAVING COUNT(*) > 1;
-- Resolve any returned rows before applying this unique key.
USE uthm_academic_analytics;

ALTER TABLE semester_results
  ADD UNIQUE KEY uq_semester_results_student_term (student_id, session_label, semester_no);
