CREATE DATABASE IF NOT EXISTS uthm_academic_analytics
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE uthm_academic_analytics;

DROP TABLE IF EXISTS risk_assessments;
DROP TABLE IF EXISTS intervention_log;
DROP TABLE IF EXISTS course_enrollments;
DROP TABLE IF EXISTS course_offerings;
DROP TABLE IF EXISTS course_grades;
DROP TABLE IF EXISTS courses;
DROP TABLE IF EXISTS semester_results;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS students;
DROP TABLE IF EXISTS programs;
DROP TABLE IF EXISTS academic_semesters;
DROP TABLE IF EXISTS academic_sessions;
DROP TABLE IF EXISTS faculties;

CREATE TABLE faculties (
  id INT AUTO_INCREMENT PRIMARY KEY,
  faculty_name VARCHAR(160) NOT NULL UNIQUE,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE programs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  faculty_id INT NOT NULL,
  program_name VARCHAR(160) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_program_faculty_name (faculty_id, program_name),
  FOREIGN KEY (faculty_id) REFERENCES faculties(id) ON DELETE CASCADE
);

CREATE TABLE academic_sessions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  session_label VARCHAR(30) NOT NULL UNIQUE,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE academic_semesters (
  id INT AUTO_INCREMENT PRIMARY KEY,
  session_id INT NOT NULL,
  semester_no INT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_session_semester (session_id, semester_no),
  FOREIGN KEY (session_id) REFERENCES academic_sessions(id) ON DELETE CASCADE
);

CREATE TABLE students (
  id INT AUTO_INCREMENT PRIMARY KEY,
  matric_no VARCHAR(30) NOT NULL UNIQUE,
  name VARCHAR(160) NOT NULL,
  email VARCHAR(160) NOT NULL,
  phone VARCHAR(30),
  programme VARCHAR(120) NOT NULL,
  faculty VARCHAR(160) NOT NULL,
  program_id INT NULL,
  faculty_id INT NULL,
  intake_year YEAR NOT NULL,
  advisor_name VARCHAR(120) NOT NULL,
  status ENUM('Active', 'Probation', 'Graduated', 'Deferred') DEFAULT 'Active',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (program_id) REFERENCES programs(id) ON DELETE SET NULL,
  FOREIGN KEY (faculty_id) REFERENCES faculties(id) ON DELETE SET NULL
);

CREATE TABLE courses (
  id INT AUTO_INCREMENT PRIMARY KEY,
  course_code VARCHAR(20) NOT NULL UNIQUE,
  course_name VARCHAR(160) NOT NULL,
  credit_hours TINYINT UNSIGNED NOT NULL,
  programme VARCHAR(160) NULL,
  program_id INT NULL,
  status ENUM('Active', 'Inactive') NOT NULL DEFAULT 'Active',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (program_id) REFERENCES programs(id) ON DELETE SET NULL
);

CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  username VARCHAR(60) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('Admin', 'Academic Advisor', 'Student') NOT NULL,
  student_id INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE SET NULL
);

CREATE TABLE advisor_student_assignments (
  student_id INT PRIMARY KEY,
  advisor_user_id INT NOT NULL,
  assigned_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  assigned_by INT NULL,
  INDEX idx_advisor_assignments_advisor (advisor_user_id),
  FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  FOREIGN KEY (advisor_user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (assigned_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE course_offerings (
  id INT AUTO_INCREMENT PRIMARY KEY,
  course_id INT NOT NULL,
  semester_id INT NOT NULL,
  section_label VARCHAR(20) NOT NULL DEFAULT '1',
  status ENUM('Open', 'Closed') NOT NULL DEFAULT 'Open',
  created_by INT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_offering_course_term_section (course_id, semester_id, section_label),
  INDEX idx_offerings_term_status (semester_id, status),
  FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
  FOREIGN KEY (semester_id) REFERENCES academic_semesters(id) ON DELETE CASCADE,
  FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE course_enrollments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  student_id INT NOT NULL,
  offering_id INT NOT NULL,
  status ENUM('Enrolled', 'Dropped') NOT NULL DEFAULT 'Enrolled',
  enrolled_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  dropped_at TIMESTAMP NULL DEFAULT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_student_course_offering (student_id, offering_id),
  INDEX idx_enrollments_student_status (student_id, status),
  FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  FOREIGN KEY (offering_id) REFERENCES course_offerings(id) ON DELETE CASCADE
);

CREATE TABLE intervention_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  student_id INT NOT NULL,
  advisor_user_id INT NULL,
  contact_status ENUM('Not contacted', 'Attempted', 'Reached') NOT NULL DEFAULT 'Not contacted',
  contact_date DATE NULL,
  discussion_status ENUM('Not discussed', 'Discussed') NOT NULL DEFAULT 'Not discussed',
  problems_discussed TEXT NULL,
  intervention_status ENUM('Not made', 'Planned', 'Made') NOT NULL DEFAULT 'Not made',
  intervention_details TEXT NULL,
  follow_up_date DATE NULL,
  follow_up_status ENUM('Pending', 'Completed', 'Not required') NOT NULL DEFAULT 'Pending',
  case_status ENUM('Open', 'Monitoring', 'Resolved') NOT NULL DEFAULT 'Open',
  notes TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_intervention_student_latest (student_id, id),
  INDEX idx_intervention_follow_up (case_status, follow_up_date),
  FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  FOREIGN KEY (advisor_user_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE semester_results (
  id INT AUTO_INCREMENT PRIMARY KEY,
  student_id INT NOT NULL,
  semester_no INT NOT NULL,
  session_label VARCHAR(30) NOT NULL,
  session_id INT NULL,
  semester_id INT NULL,
  credit_hours INT NOT NULL,
  gpa DECIMAL(3,2) NOT NULL,
  cgpa DECIMAL(3,2) NOT NULL,
  failed_courses INT DEFAULT 0,
  remarks VARCHAR(255),
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_semester_results_student_term (student_id, session_label, semester_no),
  FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  FOREIGN KEY (session_id) REFERENCES academic_sessions(id) ON DELETE SET NULL,
  FOREIGN KEY (semester_id) REFERENCES academic_semesters(id) ON DELETE SET NULL
);

CREATE TABLE course_grades (
  id INT AUTO_INCREMENT PRIMARY KEY,
  semester_result_id INT NOT NULL,
  course_code VARCHAR(20) NOT NULL,
  course_name VARCHAR(160) NOT NULL,
  credit_hours INT NOT NULL,
  grade VARCHAR(3) NOT NULL,
  grade_point DECIMAL(3,2) NOT NULL,
  FOREIGN KEY (semester_result_id) REFERENCES semester_results(id) ON DELETE CASCADE
);

CREATE TABLE risk_assessments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  student_id INT NOT NULL,
  risk_level ENUM('Low Risk', 'Medium Risk', 'High Risk', 'Inconclusive') NOT NULL,
  gpa_snapshot DECIMAL(3,2) NOT NULL,
  failed_courses INT NOT NULL,
  reason VARCHAR(255) NOT NULL,
  recommendation TEXT NOT NULL,
  gpa_slope DECIMAL(7,3) NULL,
  coefficient_of_variation DECIMAL(7,2) NULL,
  semester_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  review_flags JSON NULL,
  course_grade_data_available TINYINT(1) NOT NULL DEFAULT 0,
  assessed_by INT NULL,
  assessed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_risk_assessments_student_date (student_id, assessed_at),
  FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  FOREIGN KEY (assessed_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE risk_configuration (
  id TINYINT UNSIGNED PRIMARY KEY,
  minimum_semesters SMALLINT UNSIGNED NOT NULL DEFAULT 3,
  severe_slope DECIMAL(7,3) NOT NULL DEFAULT -0.500,
  cgpa_threshold DECIMAL(3,2) NOT NULL DEFAULT 2.50,
  cv_threshold DECIMAL(7,2) NOT NULL DEFAULT 25.00,
  latest_fail_course_count SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  repeated_fail_semesters SMALLINT UNSIGNED NOT NULL DEFAULT 2,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  updated_by INT NULL,
  FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
);

INSERT INTO risk_configuration (id) VALUES (1);

INSERT INTO students (matric_no, name, email, phone, programme, faculty, intake_year, advisor_name, status) VALUES
('AI220001', 'Ahmad Hakimi Roslan', 'ai220001@student.uthm.edu.my', '011-2244 8891', 'Bachelor of Computer Science (Software Engineering) with Honours', 'Faculty of Computer Science and Information Technology', 2022, 'Dr. Nur Aisyah Rahman', 'Active'),
('AI220014', 'Siti Balqis Zainal', 'ai220014@student.uthm.edu.my', '012-7711 2045', 'Bachelor of Computer Science (Information Security) with Honours', 'Faculty of Computer Science and Information Technology', 2022, 'Dr. Nur Aisyah Rahman', 'Active'),
('AI220027', 'Muhammad Danish Faiz', 'ai220027@student.uthm.edu.my', '013-6620 1188', 'Bachelor of Information Technology with Honours', 'Faculty of Computer Science and Information Technology', 2022, 'Dr. Nur Aisyah Rahman', 'Probation'),
('AI220039', 'Nur Imanina Ismail', 'ai220039@student.uthm.edu.my', '019-8871 3340', 'Bachelor of Multimedia Computing with Honours', 'Faculty of Computer Science and Information Technology', 2022, 'Dr. Nur Aisyah Rahman', 'Active'),
('AI220045', 'Tan Wei Jun', 'ai220045@student.uthm.edu.my', '016-4419 8320', 'Bachelor of Civil Engineering with Honours', 'Faculty of Civil Engineering and Built Environment', 2022, 'Dr. Nur Aisyah Rahman', 'Active'),
('AI210087', 'Priya A/P Kumar', 'ai210087@student.uthm.edu.my', '014-2283 7102', 'Bachelor of Electrical Engineering with Honours', 'Faculty of Electrical and Electronic Engineering', 2021, 'Assoc. Prof. Dr. Farid Musa', 'Active'),
('AI210102', 'Mohd Hariz Azman', 'ai210102@student.uthm.edu.my', '017-9954 2011', 'Bachelor of Mechanical Engineering with Honours', 'Faculty of Mechanical and Manufacturing Engineering', 2021, 'Assoc. Prof. Dr. Farid Musa', 'Probation'),
('AI210133', 'Nurul Huda Karim', 'ai210133@student.uthm.edu.my', '018-3210 5677', 'Bachelor of Technology Management with Honours', 'Faculty of Technology Management and Business', 2021, 'Assoc. Prof. Dr. Farid Musa', 'Active');

INSERT IGNORE INTO faculties (faculty_name) SELECT DISTINCT faculty FROM students WHERE TRIM(faculty) <> '';
INSERT IGNORE INTO programs (faculty_id, program_name)
SELECT f.id, s.programme FROM students s JOIN faculties f ON f.faculty_name = s.faculty WHERE TRIM(s.programme) <> '';
UPDATE students s JOIN faculties f ON f.faculty_name = s.faculty JOIN programs p ON p.faculty_id = f.id AND p.program_name = s.programme
SET s.faculty_id = f.id, s.program_id = p.id;

INSERT INTO users (name, username, password_hash, role, student_id) VALUES
('System Administrator', 'admin', SHA2('admin123', 256), 'Admin', NULL),
('Dr. Nur Aisyah Rahman', 'advisor', SHA2('advisor123', 256), 'Academic Advisor', NULL),
('Ahmad Hakimi Roslan', 'student', SHA2('student123', 256), 'Student', 1);

INSERT IGNORE INTO advisor_student_assignments (student_id, advisor_user_id)
SELECT s.id, MIN(u.id)
FROM students s
JOIN users u ON u.role = 'Academic Advisor' AND LOWER(TRIM(u.name)) = LOWER(TRIM(s.advisor_name))
GROUP BY s.id
HAVING COUNT(DISTINCT u.id) = 1;

INSERT INTO semester_results (student_id, semester_no, session_label, credit_hours, gpa, cgpa, failed_courses, remarks) VALUES
(1, 1, '2022/2023-1', 16, 3.10, 3.10, 0, 'Stable transition into programme'),
(1, 2, '2022/2023-2', 17, 3.28, 3.19, 0, 'Positive academic momentum'),
(1, 3, '2023/2024-1', 18, 3.42, 3.27, 0, 'Improving learning trajectory'),
(2, 1, '2022/2023-1', 16, 3.62, 3.62, 0, 'Excellent start'),
(2, 2, '2022/2023-2', 17, 3.71, 3.66, 0, 'Strong checkpoint completion'),
(2, 3, '2023/2024-1', 18, 3.80, 3.71, 0, 'Dean list potential'),
(3, 1, '2022/2023-1', 15, 2.22, 2.22, 1, 'Needs programming support'),
(3, 2, '2022/2023-2', 16, 1.86, 2.03, 3, 'Critical risk signal'),
(3, 3, '2023/2024-1', 15, 2.08, 2.05, 2, 'Recovery plan required'),
(4, 1, '2022/2023-1', 16, 3.05, 3.05, 0, 'Healthy academic pulse'),
(4, 2, '2022/2023-2', 17, 2.92, 2.98, 0, 'Slight dip, still stable'),
(4, 3, '2023/2024-1', 18, 3.18, 3.05, 0, 'Recovered momentum'),
(5, 1, '2022/2023-1', 16, 2.84, 2.84, 0, 'Moderate performance'),
(5, 2, '2022/2023-2', 17, 2.58, 2.71, 1, 'Needs attention in mathematics'),
(5, 3, '2023/2024-1', 18, 2.73, 2.72, 0, 'Improving after intervention'),
(6, 1, '2021/2022-1', 16, 3.48, 3.48, 0, 'Strong foundation'),
(6, 2, '2021/2022-2', 17, 3.35, 3.41, 0, 'Consistent progress'),
(6, 3, '2022/2023-1', 18, 3.56, 3.47, 0, 'Good analytics readiness'),
(7, 1, '2021/2022-1', 15, 2.41, 2.41, 1, 'Early warning'),
(7, 2, '2021/2022-2', 15, 2.05, 2.23, 2, 'Performance health declining'),
(7, 3, '2022/2023-1', 15, 1.74, 2.07, 4, 'Critical intervention needed'),
(8, 1, '2021/2022-1', 16, 3.22, 3.22, 0, 'Stable'),
(8, 2, '2021/2022-2', 17, 3.01, 3.11, 0, 'Manageable variability'),
(8, 3, '2022/2023-1', 18, 3.30, 3.18, 0, 'Positive trajectory');

INSERT IGNORE INTO academic_sessions (session_label) SELECT DISTINCT session_label FROM semester_results;
INSERT IGNORE INTO academic_semesters (session_id, semester_no)
SELECT a.id, sr.semester_no FROM semester_results sr JOIN academic_sessions a ON a.session_label = sr.session_label GROUP BY a.id, sr.semester_no;
UPDATE semester_results sr JOIN academic_sessions a ON a.session_label = sr.session_label JOIN academic_semesters sem ON sem.session_id = a.id AND sem.semester_no = sr.semester_no
SET sr.session_id = a.id, sr.semester_id = sem.id;

INSERT INTO course_grades (semester_result_id, course_code, course_name, credit_hours, grade, grade_point) VALUES
(1, 'BIC10103', 'Programming Fundamentals', 3, 'B+', 3.33),
(1, 'BIC10203', 'Discrete Mathematics', 3, 'B', 3.00),
(2, 'BIC20303', 'Data Structures', 3, 'B+', 3.33),
(3, 'BIC30403', 'Database Systems', 3, 'A-', 3.67),
(7, 'BIT10103', 'Computer Organization', 3, 'C', 2.00),
(8, 'BIT20203', 'Object Oriented Programming', 3, 'F', 0.00),
(8, 'BIT20403', 'Calculus for Computing', 3, 'F', 0.00),
(9, 'BIT30503', 'Web Application Development', 3, 'C+', 2.33),
(14, 'BIS20103', 'Software Requirements Engineering', 3, 'C+', 2.33),
(15, 'BIS30203', 'Software Design', 3, 'B-', 2.67),
(21, 'BIT30103', 'Network Security', 3, 'F', 0.00),
(21, 'BIT30303', 'Operating Systems', 3, 'F', 0.00),
(21, 'BIT30403', 'Statistics for Computing', 3, 'F', 0.00),
(21, 'BIT30603', 'Database Administration', 3, 'F', 0.00),
(24, 'BIM30203', 'Human Computer Interaction', 3, 'B+', 3.33);

INSERT IGNORE INTO courses (course_code, course_name, credit_hours, programme, status)
SELECT course_code, MAX(course_name), MAX(credit_hours), NULL, 'Active'
FROM course_grades
GROUP BY course_code;

UPDATE courses c JOIN (SELECT program_name, MIN(id) AS id FROM programs GROUP BY program_name HAVING COUNT(*) = 1) p ON p.program_name = TRIM(c.programme) SET c.program_id = p.id WHERE c.programme IS NOT NULL;

INSERT INTO risk_assessments (student_id, risk_level, gpa_snapshot, failed_courses, reason, recommendation) VALUES
(1, 'Low Risk', 3.42, 0, 'Consistent GPA growth across three semesters.', 'Maintain enrichment track and encourage peer mentoring.'),
(2, 'Low Risk', 3.80, 0, 'High GPA and no failed courses.', 'Recommend leadership in academic excellence activities.'),
(3, 'High Risk', 2.08, 2, 'GPA remains below target with repeated failed courses.', 'Schedule advisor meeting, tutoring plan, and weekly progress monitoring.'),
(4, 'Low Risk', 3.18, 0, 'Recovered after minor GPA dip.', 'Continue normal monitoring and project-based support.'),
(5, 'Medium Risk', 2.73, 0, 'CGPA near watch threshold after one failed course in previous semester.', 'Review mathematics support and monitor next checkpoint.'),
(6, 'Low Risk', 3.56, 0, 'Stable high performance.', 'Offer research assistantship exposure.'),
(7, 'High Risk', 1.74, 4, 'Critical GPA drop and high failure frequency.', 'Immediate intervention, reduced load review, and counselling referral.'),
(8, 'Low Risk', 3.30, 0, 'Healthy performance with positive recovery.', 'Maintain trajectory with capstone readiness plan.');
