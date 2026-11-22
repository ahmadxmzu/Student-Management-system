USE uthm_academic_analytics;

CREATE TABLE IF NOT EXISTS courses (
  id INT AUTO_INCREMENT PRIMARY KEY,
  course_code VARCHAR(20) NOT NULL UNIQUE,
  course_name VARCHAR(160) NOT NULL,
  credit_hours TINYINT UNSIGNED NOT NULL,
  programme VARCHAR(160) NULL,
  status ENUM('Active', 'Inactive') NOT NULL DEFAULT 'Active',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

INSERT IGNORE INTO courses (course_code, course_name, credit_hours, programme, status)
SELECT course_code, MAX(course_name), MAX(credit_hours), NULL, 'Active'
FROM course_grades
GROUP BY course_code;
