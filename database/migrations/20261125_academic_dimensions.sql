USE uthm_academic_analytics;

CREATE TABLE IF NOT EXISTS faculties (
  id INT AUTO_INCREMENT PRIMARY KEY,
  faculty_name VARCHAR(160) NOT NULL UNIQUE,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS programs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  faculty_id INT NOT NULL,
  program_name VARCHAR(160) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_program_faculty_name (faculty_id, program_name),
  CONSTRAINT fk_programs_faculty_lookup FOREIGN KEY (faculty_id) REFERENCES faculties(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS academic_sessions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  session_label VARCHAR(30) NOT NULL UNIQUE,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS academic_semesters (
  id INT AUTO_INCREMENT PRIMARY KEY,
  session_id INT NOT NULL,
  semester_no INT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_session_semester (session_id, semester_no),
  CONSTRAINT fk_academic_semesters_session FOREIGN KEY (session_id) REFERENCES academic_sessions(id) ON DELETE CASCADE
);

ALTER TABLE students
  ADD COLUMN IF NOT EXISTS faculty_id INT NULL,
  ADD COLUMN IF NOT EXISTS program_id INT NULL;
ALTER TABLE courses ADD COLUMN IF NOT EXISTS program_id INT NULL;
ALTER TABLE semester_results
  ADD COLUMN IF NOT EXISTS session_id INT NULL,
  ADD COLUMN IF NOT EXISTS semester_id INT NULL;

INSERT IGNORE INTO faculties (faculty_name)
SELECT DISTINCT TRIM(faculty) FROM students WHERE TRIM(faculty) <> '';
INSERT IGNORE INTO programs (faculty_id, program_name)
SELECT f.id, TRIM(s.programme)
FROM students s JOIN faculties f ON f.faculty_name = TRIM(s.faculty)
WHERE TRIM(s.programme) <> '';
UPDATE students s
JOIN faculties f ON f.faculty_name = TRIM(s.faculty)
JOIN programs p ON p.faculty_id = f.id AND p.program_name = TRIM(s.programme)
SET s.faculty_id = f.id, s.program_id = p.id
WHERE s.faculty_id IS NULL OR s.program_id IS NULL;
UPDATE courses c
JOIN (SELECT program_name, MIN(id) AS id FROM programs GROUP BY program_name HAVING COUNT(*) = 1) p ON p.program_name = TRIM(c.programme)
SET c.program_id = p.id
WHERE c.programme IS NOT NULL AND TRIM(c.programme) <> '' AND c.program_id IS NULL;

INSERT IGNORE INTO academic_sessions (session_label)
SELECT DISTINCT TRIM(session_label) FROM semester_results WHERE TRIM(session_label) <> '';
INSERT IGNORE INTO academic_semesters (session_id, semester_no)
SELECT a.id, sr.semester_no FROM semester_results sr
JOIN academic_sessions a ON a.session_label = TRIM(sr.session_label)
GROUP BY a.id, sr.semester_no;
UPDATE semester_results sr
JOIN academic_sessions a ON a.session_label = TRIM(sr.session_label)
JOIN academic_semesters sem ON sem.session_id = a.id AND sem.semester_no = sr.semester_no
SET sr.session_id = a.id, sr.semester_id = sem.id
WHERE sr.session_id IS NULL OR sr.semester_id IS NULL;

ALTER TABLE students
  ADD CONSTRAINT fk_students_faculty_lookup FOREIGN KEY (faculty_id) REFERENCES faculties(id) ON DELETE SET NULL,
  ADD CONSTRAINT fk_students_program_lookup FOREIGN KEY (program_id) REFERENCES programs(id) ON DELETE SET NULL;
ALTER TABLE courses
  ADD CONSTRAINT fk_courses_program_lookup FOREIGN KEY (program_id) REFERENCES programs(id) ON DELETE SET NULL;
ALTER TABLE semester_results
  ADD CONSTRAINT fk_results_session_lookup FOREIGN KEY (session_id) REFERENCES academic_sessions(id) ON DELETE SET NULL,
  ADD CONSTRAINT fk_results_semester_lookup FOREIGN KEY (semester_id) REFERENCES academic_semesters(id) ON DELETE SET NULL;
