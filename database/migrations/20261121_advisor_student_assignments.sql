CREATE TABLE IF NOT EXISTS advisor_student_assignments (
  student_id INT PRIMARY KEY,
  advisor_user_id INT NOT NULL,
  assigned_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  assigned_by INT NULL,
  INDEX idx_advisor_assignments_advisor (advisor_user_id),
  CONSTRAINT fk_advisor_assignments_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  CONSTRAINT fk_advisor_assignments_advisor FOREIGN KEY (advisor_user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_advisor_assignments_assigned_by FOREIGN KEY (assigned_by) REFERENCES users(id) ON DELETE SET NULL
);

INSERT IGNORE INTO advisor_student_assignments (student_id, advisor_user_id)
SELECT s.id, MIN(u.id)
FROM students s
JOIN users u ON u.role = 'Academic Advisor' AND LOWER(TRIM(u.name)) = LOWER(TRIM(s.advisor_name))
GROUP BY s.id
HAVING COUNT(DISTINCT u.id) = 1;
