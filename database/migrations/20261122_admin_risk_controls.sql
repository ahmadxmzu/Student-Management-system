CREATE TABLE IF NOT EXISTS risk_configuration (
  id TINYINT UNSIGNED PRIMARY KEY,
  minimum_semesters SMALLINT UNSIGNED NOT NULL DEFAULT 3,
  severe_slope DECIMAL(7,3) NOT NULL DEFAULT -0.500,
  cgpa_threshold DECIMAL(3,2) NOT NULL DEFAULT 2.50,
  cv_threshold DECIMAL(7,2) NOT NULL DEFAULT 25.00,
  latest_fail_course_count SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  repeated_fail_semesters SMALLINT UNSIGNED NOT NULL DEFAULT 2,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  updated_by INT NULL,
  CONSTRAINT fk_risk_configuration_updated_by FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
);

INSERT IGNORE INTO risk_configuration (id) VALUES (1);

ALTER TABLE risk_assessments
  MODIFY risk_level ENUM('Low Risk', 'Medium Risk', 'High Risk', 'Inconclusive') NOT NULL,
  ADD COLUMN gpa_slope DECIMAL(7,3) NULL AFTER recommendation,
  ADD COLUMN coefficient_of_variation DECIMAL(7,2) NULL AFTER gpa_slope,
  ADD COLUMN semester_count SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER coefficient_of_variation,
  ADD COLUMN review_flags JSON NULL AFTER semester_count,
  ADD COLUMN course_grade_data_available TINYINT(1) NOT NULL DEFAULT 0 AFTER review_flags,
  ADD COLUMN assessed_by INT NULL AFTER course_grade_data_available,
  ADD INDEX idx_risk_assessments_student_date (student_id, assessed_at),
  ADD CONSTRAINT fk_risk_assessments_assessed_by FOREIGN KEY (assessed_by) REFERENCES users(id) ON DELETE SET NULL;
