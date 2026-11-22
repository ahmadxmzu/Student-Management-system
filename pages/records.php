<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_role(['Admin', 'Academic Advisor']);
verify_csrf_token();

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$isAdmin = current_user()['role'] === 'Admin';
$recordSections = ['course-grades', 'gpa-history', 'add-records'];
$recordSection = $isAdmin ? (string) ($_GET['section'] ?? 'add-records') : 'all-records';
if ($isAdmin && !in_array($recordSection, $recordSections, true)) $recordSection = 'add-records';
$sectionUrl = static fn (string $section): string => '/Ahmad/pages/records.php?section=' . rawurlencode($section);

function grade_point_from_letter(string $grade): float
{
    return match (strtoupper(trim($grade))) {
        'A+', 'A' => 4.00,
        'A-' => 3.67,
        'B+' => 3.33,
        'B' => 3.00,
        'B-' => 2.67,
        'C+' => 2.33,
        'C' => 2.00,
        'C-' => 1.67,
        'D+' => 1.33,
        'D' => 1.00,
        default => 0.00,
    };
}

function build_record_import_preview(array $upload, string $type): array
{
    $errors = [];
    $rows = [];
    $expected = $type === 'semester'
        ? ['matric_no', 'semester_no', 'session', 'credits', 'gpa', 'cgpa', 'failures', 'remarks']
        : ['matric_no', 'semester_no', 'course_code', 'course_name', 'credits', 'grade'];

    if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'] ?? '')) {
        return ['rows' => [], 'errors' => ['Upload did not complete. Choose a CSV file and try again.']];
    }
    if ((int) ($upload['size'] ?? 0) > 5 * 1024 * 1024) {
        return ['rows' => [], 'errors' => ['CSV files must be 5 MB or smaller.']];
    }
    $handle = fopen($upload['tmp_name'], 'r');
    if ($handle === false) return ['rows' => [], 'errors' => ['The uploaded file could not be read.']];

    $header = fgetcsv($handle);
    if ($header) $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
    if (!$header || array_map(fn ($value) => strtolower(trim((string) $value)), $header) !== $expected) {
        fclose($handle);
        return ['rows' => [], 'errors' => ['The column headings do not match the template. Download a fresh template and keep its first row unchanged.']];
    }

    $studentLookup = db()->prepare('SELECT id FROM students WHERE matric_no = ? LIMIT 1');
    $semesterLookup = db()->prepare('SELECT id FROM semester_results WHERE student_id = ? AND semester_no = ? LIMIT 1');
    $semesterExists = db()->prepare('SELECT COUNT(*) FROM semester_results WHERE student_id = ? AND semester_no = ?');
    $gradeExists = db()->prepare('SELECT COUNT(*) FROM course_grades WHERE semester_result_id = ? AND course_code = ?');
    $seen = [];
    $line = 1;
    while (($data = fgetcsv($handle)) !== false) {
        $line++;
        if (count($rows) + count($errors) >= 2000) { $errors[] = 'The file exceeds the 2,000-row import limit.'; break; }
        if (count($data) !== count($expected)) { $errors[] = "Line {$line}: expected " . count($expected) . ' columns.'; continue; }
        $matricNo = strtoupper(trim((string) $data[0]));
        $studentLookup->execute([$matricNo]);
        $studentId = (int) ($studentLookup->fetchColumn() ?: 0);
        if (!$studentId) { $errors[] = "Line {$line}: student ID {$matricNo} was not found."; continue; }

        $semesterNo = filter_var($data[1], FILTER_VALIDATE_INT);
        $credits = filter_var($type === 'semester' ? $data[3] : $data[4], FILTER_VALIDATE_INT);
        if ($semesterNo === false || $semesterNo < 1 || $credits === false || $credits < 1) {
            $errors[] = "Line {$line}: semester and credit values must be positive whole numbers."; continue;
        }

        if ($type === 'semester') {
            $session = trim((string) $data[2]);
            $gpa = filter_var($data[4], FILTER_VALIDATE_FLOAT);
            $cgpa = filter_var($data[5], FILTER_VALIDATE_FLOAT);
            $failures = filter_var($data[6], FILTER_VALIDATE_INT);
            $key = $studentId . ':' . $semesterNo;
            if ($session === '' || $gpa === false || $cgpa === false || $gpa < 0 || $gpa > 4 || $cgpa < 0 || $cgpa > 4 || $failures === false || $failures < 0) {
                $errors[] = "Line {$line}: session, failures, GPA, or CGPA is invalid."; continue;
            }
            $semesterExists->execute([$studentId, $semesterNo]);
            if (isset($seen[$key]) || (int) $semesterExists->fetchColumn() > 0) { $errors[] = "Line {$line}: duplicate semester {$semesterNo} for {$matricNo}."; continue; }
            $seen[$key] = true;
            $rows[] = ['line' => $line, 'student_id' => $studentId, 'matric_no' => $matricNo, 'semester_no' => $semesterNo, 'session' => $session, 'credits' => $credits, 'gpa' => $gpa, 'cgpa' => $cgpa, 'failures' => $failures, 'remarks' => trim((string) $data[7])];
        } else {
            $courseCode = strtoupper(trim((string) $data[2]));
            $courseName = trim((string) $data[3]);
            $grade = strtoupper(trim((string) $data[5]));
            $allowed = ['A+', 'A', 'A-', 'B+', 'B', 'B-', 'C+', 'C', 'C-', 'D+', 'D', 'F'];
            $semesterLookup->execute([$studentId, $semesterNo]);
            $resultId = (int) ($semesterLookup->fetchColumn() ?: 0);
            $key = $resultId . ':' . $courseCode;
            if ($courseCode === '' || $courseName === '' || !in_array($grade, $allowed, true)) { $errors[] = "Line {$line}: course details or letter grade are invalid."; continue; }
            if (!$resultId) { $errors[] = "Line {$line}: no semester summary exists for {$matricNo}, semester {$semesterNo}. Import semester summaries first."; continue; }
            $gradeExists->execute([$resultId, $courseCode]);
            if (isset($seen[$key]) || (int) $gradeExists->fetchColumn() > 0) { $errors[] = "Line {$line}: course {$courseCode} is already recorded for {$matricNo}, semester {$semesterNo}."; continue; }
            $seen[$key] = true;
            $rows[] = ['line' => $line, 'student_id' => $studentId, 'semester_result_id' => $resultId, 'matric_no' => $matricNo, 'semester_no' => $semesterNo, 'course_code' => $courseCode, 'course_name' => $courseName, 'credits' => $credits, 'grade' => $grade, 'grade_point' => grade_point_from_letter($grade)];
        }
    }
    fclose($handle);
    if (!$rows && !$errors) $errors[] = 'The CSV has a header but no data rows.';
    return ['rows' => $rows, 'errors' => $errors];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_role(['Admin']);
    $formType = $_POST['form_type'] ?? 'semester';

    if ($formType === 'delete_semester') {
        $deleteId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        if ($deleteId !== false && $deleteId > 0) {
            $stmt = db()->prepare('DELETE FROM semester_results WHERE id = ?');
            $stmt->execute([$deleteId]);
        }
        redirect($sectionUrl('gpa-history'));
    }

    if ($formType === 'delete_grade') {
        $deleteId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        if ($deleteId !== false && $deleteId > 0) {
            $stmt = db()->prepare('DELETE FROM course_grades WHERE id = ?');
            $stmt->execute([$deleteId]);
        }
        redirect($sectionUrl('course-grades'));
    }

    if ($formType === 'cancel_import') {
        $previewType = $_SESSION['record_import_preview']['type'] ?? 'semester';
        unset($_SESSION['record_import_preview']);
        redirect($sectionUrl($previewType === 'courses' ? 'course-grades' : 'add-records'));
    }

    if (in_array($formType, ['preview_semester', 'preview_courses'], true)) {
        $type = $formType === 'preview_semester' ? 'semester' : 'courses';
        $uploadName = $type === 'semester' ? 'semester_csv' : 'course_csv';
        $preview = build_record_import_preview($_FILES[$uploadName] ?? [], $type);
        $_SESSION['record_import_preview'] = [
            'type' => $type,
            'token' => bin2hex(random_bytes(24)),
            'created_at' => time(),
            'rows' => $preview['rows'],
            'errors' => $preview['errors'],
        ];
        redirect($sectionUrl($type === 'courses' ? 'course-grades' : 'add-records') . '&import_preview=1');
    }

    if ($formType === 'confirm_import') {
        $preview = $_SESSION['record_import_preview'] ?? null;
        $tokenMatches = is_array($preview) && isset($preview['token']) && hash_equals($preview['token'], (string) ($_POST['import_token'] ?? ''));
        if (!$tokenMatches || time() - (int) ($preview['created_at'] ?? 0) > 1800 || !empty($preview['errors']) || empty($preview['rows'])) {
            $_SESSION['flash'] = ['type' => 'warning', 'message' => 'This import preview expired or contains issues. Upload the corrected CSV to preview it again.'];
            unset($_SESSION['record_import_preview']);
            redirect($sectionUrl(is_array($preview) && ($preview['type'] ?? '') === 'courses' ? 'course-grades' : 'add-records'));
        }

        $pdo = db();
        $count = 0;
        try {
            $pdo->beginTransaction();
            foreach ($preview['rows'] as $row) {
                if ($preview['type'] === 'semester') {
                    $stmt = $pdo->prepare('SELECT COUNT(*) FROM semester_results WHERE student_id = ? AND semester_no = ?');
                    $stmt->execute([$row['student_id'], $row['semester_no']]);
                    if ((int) $stmt->fetchColumn() > 0) throw new RuntimeException("Semester {$row['semester_no']} for {$row['matric_no']} was added after preview.");
                    $stmt = $pdo->prepare('INSERT INTO semester_results (student_id, semester_no, session_label, credit_hours, gpa, cgpa, failed_courses, remarks) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                    $stmt->execute([$row['student_id'], $row['semester_no'], $row['session'], $row['credits'], $row['gpa'], $row['cgpa'], $row['failures'], $row['remarks']]);
                } else {
                    $stmt = $pdo->prepare('SELECT COUNT(*) FROM course_grades WHERE semester_result_id = ? AND course_code = ?');
                    $stmt->execute([$row['semester_result_id'], $row['course_code']]);
                    if ((int) $stmt->fetchColumn() > 0) throw new RuntimeException("Course {$row['course_code']} for {$row['matric_no']} was added after preview.");
                    $stmt = $pdo->prepare('INSERT INTO course_grades (semester_result_id, course_code, course_name, credit_hours, grade, grade_point) VALUES (?, ?, ?, ?, ?, ?)');
                    $stmt->execute([$row['semester_result_id'], $row['course_code'], $row['course_name'], $row['credits'], $row['grade'], $row['grade_point']]);
                }
                $count++;
            }
            $pdo->commit();
            $_SESSION['flash'] = ['type' => 'success', 'message' => $count . ($preview['type'] === 'semester' ? ' semester records' : ' course grades') . ' imported successfully.'];
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Academic record import failed with ' . get_class($error) . '.');
            $_SESSION['flash'] = ['type' => 'warning', 'message' => 'Nothing was imported. The database rejected the import; review the file and try again.'];
        }
        $targetSection = ($preview['type'] ?? '') === 'courses' ? 'course-grades' : 'add-records';
        unset($_SESSION['record_import_preview']);
        redirect($sectionUrl($targetSection));
    }

    if ($formType === 'bulk_semester') {
        $uploaded = $_FILES['semester_csv'] ?? null;
        $imported = 0;
        $errors = [];

        if (!$uploaded || (int) $uploaded['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Upload failed. Please select a valid CSV file.';
        } else {
            $handle = fopen($uploaded['tmp_name'], 'r');
            if ($handle === false) {
                $errors[] = 'Unable to read uploaded CSV file.';
            } else {
                db()->beginTransaction();
                $line = 0;
                while (($row = fgetcsv($handle)) !== false) {
                    $line++;
                    if ($line === 1 && strtolower(trim($row[0] ?? '')) === 'matric_no') {
                        continue;
                    }

                    [$matricNo, $semesterNo, $sessionLabel, $creditHours, $gpa, $cgpa, $failedCourses, $remarks] = array_pad($row, 8, '');
                    $matricNo = trim($matricNo);
                    $semesterNo = filter_var($semesterNo, FILTER_VALIDATE_INT);
                    $creditHours = filter_var($creditHours, FILTER_VALIDATE_INT);
                    $failedCourses = filter_var($failedCourses, FILTER_VALIDATE_INT);
                    $gpa = filter_var($gpa, FILTER_VALIDATE_FLOAT);
                    $cgpa = filter_var($cgpa, FILTER_VALIDATE_FLOAT);

                    $stmt = db()->prepare('SELECT id FROM students WHERE matric_no = ? LIMIT 1');
                    $stmt->execute([$matricNo]);
                    $studentId = (int) ($stmt->fetchColumn() ?: 0);

                    if (!$studentId) {
                        $errors[] = "Line {$line}: unknown matric number {$matricNo}.";
                        continue;
                    }

                    if ($semesterNo === false || $semesterNo < 1 || $creditHours === false || $creditHours < 1 || $failedCourses === false || $failedCourses < 0 || $sessionLabel === '' || $gpa === false || $cgpa === false || $gpa < 0 || $gpa > 4 || $cgpa < 0 || $cgpa > 4) {
                        $errors[] = "Line {$line}: semester, session, credits, failures, GPA, or CGPA is invalid.";
                        continue;
                    }

                    $duplicate = db()->prepare('SELECT COUNT(*) FROM semester_results WHERE student_id = ? AND semester_no = ?');
                    $duplicate->execute([$studentId, $semesterNo]);
                    if ((int) $duplicate->fetchColumn() > 0) {
                        $errors[] = "Line {$line}: semester {$semesterNo} already exists for {$matricNo}.";
                        continue;
                    }

                    $stmt = db()->prepare('INSERT INTO semester_results (student_id, semester_no, session_label, credit_hours, gpa, cgpa, failed_courses, remarks) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                    $stmt->execute([
                        $studentId,
                        (int) $semesterNo,
                        trim($sessionLabel),
                        (int) $creditHours,
                        $gpa,
                        $cgpa,
                        (int) $failedCourses,
                        trim($remarks),
                    ]);
                    $imported++;
                }
                fclose($handle);
                if ($errors) {
                    db()->rollBack();
                    $imported = 0;
                } else {
                    db()->commit();
                }
            }
        }

        $_SESSION['flash'] = [
            'type' => $errors ? 'warning' : 'success',
            'message' => $imported . ' semester records imported.' . ($errors ? ' Issues: ' . implode(' ', array_slice($errors, 0, 3)) : ''),
        ];
    } elseif ($formType === 'bulk_courses') {
        $uploaded = $_FILES['course_csv'] ?? null;
        $errors = [];
        $imported = 0;
        if (!$uploaded || (int) $uploaded['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Upload failed. Select a valid course CSV file.';
        } elseif (($handle = fopen($uploaded['tmp_name'], 'r')) === false) {
            $errors[] = 'Unable to read uploaded course CSV file.';
        } else {
            db()->beginTransaction();
            $line = 0;
            while (($row = fgetcsv($handle)) !== false) {
                $line++;
                if ($line === 1 && strtolower(trim($row[0] ?? '')) === 'matric_no') continue;
                [$matricNo, $semesterNo, $courseCode, $courseName, $credits, $grade] = array_pad($row, 6, '');
                $matricNo = trim($matricNo);
                $semesterNo = filter_var($semesterNo, FILTER_VALIDATE_INT);
                $credits = filter_var($credits, FILTER_VALIDATE_INT);
                $grade = strtoupper(trim($grade));
                $allowedGrades = ['A+', 'A', 'A-', 'B+', 'B', 'B-', 'C+', 'C', 'C-', 'D+', 'D', 'F'];
                $studentStmt = db()->prepare('SELECT id FROM students WHERE matric_no = ?');
                $studentStmt->execute([$matricNo]);
                $studentId = (int) ($studentStmt->fetchColumn() ?: 0);
                if (!$studentId) { $errors[] = "Line {$line}: unknown matric number {$matricNo}."; continue; }
                if ($semesterNo === false || $semesterNo < 1 || $credits === false || $credits < 1 || trim($courseCode) === '' || trim($courseName) === '' || !in_array($grade, $allowedGrades, true)) {
                    $errors[] = "Line {$line}: invalid semester, course details, credits, or grade.";
                    continue;
                }
                $resultStmt = db()->prepare('SELECT id FROM semester_results WHERE student_id = ? AND semester_no = ?');
                $resultStmt->execute([$studentId, $semesterNo]);
                $resultId = (int) ($resultStmt->fetchColumn() ?: 0);
                if (!$resultId) { $errors[] = "Line {$line}: no semester summary exists for {$matricNo}, semester {$semesterNo}."; continue; }
                $insert = db()->prepare('INSERT INTO course_grades (semester_result_id, course_code, course_name, credit_hours, grade, grade_point) VALUES (?, ?, ?, ?, ?, ?)');
                $insert->execute([$resultId, trim($courseCode), trim($courseName), $credits, $grade, grade_point_from_letter($grade)]);
                $imported++;
            }
            fclose($handle);
            if ($errors) { db()->rollBack(); $imported = 0; } else { db()->commit(); }
        }
        $_SESSION['flash'] = ['type' => $errors ? 'warning' : 'success', 'message' => $imported . ' course records imported.' . ($errors ? ' No records were saved. Issues: ' . implode(' ', array_slice($errors, 0, 3)) : '')];
        redirect($sectionUrl('course-grades'));
    } elseif ($formType === 'grade') {
        $grade = strtoupper(trim($_POST['grade'] ?? ''));
        $allowedGrades = ['A+', 'A', 'A-', 'B+', 'B', 'B-', 'C+', 'C', 'C-', 'D+', 'D', 'F'];
        $courseCredits = filter_var($_POST['course_credit_hours'] ?? null, FILTER_VALIDATE_INT);
        $semesterResultId = filter_var($_POST['semester_result_id'] ?? null, FILTER_VALIDATE_INT);
        $courseCode = strtoupper(trim($_POST['course_code'] ?? ''));
        $courseName = trim($_POST['course_name'] ?? '');
        $gradeId = (int) ($_POST['grade_id'] ?? 0);
        $gradeErrors = [];
        if ($semesterResultId === false || $semesterResultId < 1) $gradeErrors[] = 'Choose a semester result first.';
        if ($courseCode === '') $gradeErrors[] = 'Enter a course code.';
        if ($courseName === '') $gradeErrors[] = 'Enter a course name.';
        if ($courseCredits === false || $courseCredits < 1) $gradeErrors[] = 'Course credits must be a whole number greater than zero.';
        if (!in_array($grade, $allowedGrades, true)) $gradeErrors[] = 'Choose a valid letter grade from A+ to F.';
        if (!$gradeErrors) {
            $duplicate = db()->prepare('SELECT COUNT(*) FROM course_grades WHERE semester_result_id = ? AND course_code = ? AND id <> ?');
            $duplicate->execute([$semesterResultId, $courseCode, $gradeId]);
            if ((int) $duplicate->fetchColumn() > 0) $gradeErrors[] = 'That course code is already recorded for this semester.';
        }
        if ($gradeErrors) {
            $_SESSION['flash'] = ['type' => 'warning', 'message' => implode(' ', $gradeErrors)];
            redirect($sectionUrl('course-grades'));
        }
        $id = $gradeId;
        $data = [
            $semesterResultId,
            $courseCode,
            $courseName,
            $courseCredits,
            $grade,
            grade_point_from_letter($grade),
        ];

        if ($id) {
            $data[] = $id;
            $stmt = db()->prepare('UPDATE course_grades SET semester_result_id=?, course_code=?, course_name=?, credit_hours=?, grade=?, grade_point=? WHERE id=?');
            $stmt->execute($data);
        } else {
            $stmt = db()->prepare('INSERT INTO course_grades (semester_result_id, course_code, course_name, credit_hours, grade, grade_point) VALUES (?, ?, ?, ?, ?, ?)');
            $stmt->execute($data);
        }
    } else {
        $id = (int) ($_POST['id'] ?? 0);
        $gpa = filter_var($_POST['gpa'] ?? null, FILTER_VALIDATE_FLOAT);
        $cgpa = filter_var($_POST['cgpa'] ?? null, FILTER_VALIDATE_FLOAT);
        $semesterNo = filter_var($_POST['semester_no'] ?? null, FILTER_VALIDATE_INT);
        $creditHours = filter_var($_POST['credit_hours'] ?? null, FILTER_VALIDATE_INT);
        $failedCourses = filter_var($_POST['failed_courses'] ?? 0, FILTER_VALIDATE_INT);

        $studentId = filter_var($_POST['student_id'] ?? null, FILTER_VALIDATE_INT);
        $recordErrors = [];
        if ($studentId === false || $studentId < 1) $recordErrors[] = 'Choose a student.';
        else {
            $studentExists = db()->prepare('SELECT COUNT(*) FROM students WHERE id = ?');
            $studentExists->execute([$studentId]);
            if ((int) $studentExists->fetchColumn() === 0) $recordErrors[] = 'The selected student could not be found. Refresh the page and select the student again.';
        }
        if ($gpa === false || $gpa < 0 || $gpa > 4) $recordErrors[] = 'GPA must be a number between 0.00 and 4.00.';
        if ($cgpa === false || $cgpa < 0 || $cgpa > 4) $recordErrors[] = 'CGPA must be a number between 0.00 and 4.00.';
        if ($semesterNo === false || $semesterNo < 1) $recordErrors[] = 'Semester number must be a whole number greater than zero.';
        if ($creditHours === false || $creditHours < 1) $recordErrors[] = 'Credit hours must be a whole number greater than zero.';
        if ($failedCourses === false || $failedCourses < 0) $recordErrors[] = 'Failed courses must be zero or a positive whole number.';
        if (trim($_POST['session_label'] ?? '') === '') $recordErrors[] = 'Enter the academic session.';
        if (!$recordErrors) {
            $duplicate = db()->prepare('SELECT COUNT(*) FROM semester_results WHERE student_id = ? AND semester_no = ? AND id <> ?');
            $duplicate->execute([$studentId, $semesterNo, $id]);
            if ((int) $duplicate->fetchColumn() > 0) $recordErrors[] = 'This student already has a result for that semester.';
        }
        if ($recordErrors) {
            $_SESSION['flash'] = ['type' => 'warning', 'message' => implode(' ', $recordErrors)];
            redirect($sectionUrl('add-records'));
        }

        $data = [
            $studentId,
            $semesterNo,
            trim($_POST['session_label']),
            $creditHours,
            $gpa,
            $cgpa,
            $failedCourses,
            trim($_POST['remarks'] ?? ''),
        ];

        if ($id) {
            $data[] = $id;
            $stmt = db()->prepare('UPDATE semester_results SET student_id=?, semester_no=?, session_label=?, credit_hours=?, gpa=?, cgpa=?, failed_courses=?, remarks=? WHERE id=?');
            $stmt->execute($data);
        } else {
            $stmt = db()->prepare('INSERT INTO semester_results (student_id, semester_no, session_label, credit_hours, gpa, cgpa, failed_courses, remarks) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute($data);
        }
    }

    redirect($sectionUrl($formType === 'grade' ? 'course-grades' : 'add-records'));
}

$edit = null;
if ($isAdmin && isset($_GET['edit'])) {
    $stmt = db()->prepare('SELECT * FROM semester_results WHERE id = ?');
    $stmt->execute([(int) $_GET['edit']]);
    $edit = $stmt->fetch();
}

$gradeEdit = null;
if ($isAdmin && isset($_GET['edit_grade'])) {
    $stmt = db()->prepare('SELECT * FROM course_grades WHERE id = ?');
    $stmt->execute([(int) $_GET['edit_grade']]);
    $gradeEdit = $stmt->fetch();
}

if ($isAdmin) {
    if ($edit) $recordSection = 'add-records';
    if ($gradeEdit) $recordSection = 'course-grades';
}

$catalogCourses = db()->query("SELECT course_code, course_name, credit_hours FROM courses WHERE status = 'Active' ORDER BY course_code")->fetchAll();
if ($isAdmin) {
    $students = db()->query('SELECT id, matric_no, name FROM students ORDER BY name')->fetchAll();
    $records = db()->query('SELECT sr.*, s.name, s.matric_no FROM semester_results sr JOIN students s ON s.id = sr.student_id ORDER BY sr.session_label ASC, sr.semester_no ASC, s.name ASC')->fetchAll();
    $gradeRows = db()->query('SELECT cg.*, sr.semester_no, sr.session_label, s.name, s.matric_no FROM course_grades cg JOIN semester_results sr ON sr.id = cg.semester_result_id JOIN students s ON s.id = sr.student_id ORDER BY sr.session_label ASC, sr.semester_no ASC, s.name ASC, cg.course_code ASC')->fetchAll();
} else {
    $advisorId = (int) current_user()['id'];
    $studentStmt = db()->prepare('SELECT s.id, s.matric_no, s.name FROM students s JOIN advisor_student_assignments asa ON asa.student_id = s.id WHERE asa.advisor_user_id = ? ORDER BY s.name');
    $recordsStmt = db()->prepare('SELECT sr.*, s.name, s.matric_no FROM semester_results sr JOIN students s ON s.id = sr.student_id JOIN advisor_student_assignments asa ON asa.student_id = s.id WHERE asa.advisor_user_id = ? ORDER BY sr.session_label ASC, sr.semester_no ASC, s.name ASC');
    $gradeStmt = db()->prepare('SELECT cg.*, sr.semester_no, sr.session_label, s.name, s.matric_no FROM course_grades cg JOIN semester_results sr ON sr.id = cg.semester_result_id JOIN students s ON s.id = sr.student_id JOIN advisor_student_assignments asa ON asa.student_id = s.id WHERE asa.advisor_user_id = ? ORDER BY sr.session_label ASC, sr.semester_no ASC, s.name ASC, cg.course_code ASC');
    $studentStmt->execute([$advisorId]);
    $recordsStmt->execute([$advisorId]);
    $gradeStmt->execute([$advisorId]);
    $students = $studentStmt->fetchAll();
    $records = $recordsStmt->fetchAll();
    $gradeRows = $gradeStmt->fetchAll();
}
$matricSearch = trim($_GET['matric'] ?? '');
$selectedStudentId = (int) ($edit['student_id'] ?? 0);
if ($matricSearch !== '') {
    $stmt = db()->prepare('SELECT id FROM students WHERE matric_no = ? LIMIT 1');
    $stmt->execute([$matricSearch]);
    $selectedStudentId = (int) ($stmt->fetchColumn() ?: $selectedStudentId);
}
if (!$isAdmin && $selectedStudentId > 0 && !advisor_has_student_access($selectedStudentId)) $selectedStudentId = 0;

$pageTitle = match ($recordSection) {
    'course-grades' => 'Course Grades',
    'gpa-history' => 'GPA History Records',
    'add-records' => 'Add Semester Results and Grades',
    default => 'Academic Records',
};
$activePage = 'records';
$importPreview = !empty($_GET['import_preview']) ? ($_SESSION['record_import_preview'] ?? null) : null;
if ($importPreview && time() - (int) ($importPreview['created_at'] ?? 0) > 1800) {
    unset($_SESSION['record_import_preview']);
    $importPreview = null;
}
include __DIR__ . '/../includes/header.php';
?>
<?php if ($flash): ?>
    <div class="alert alert-<?= e($flash['type'] === 'success' ? 'info' : 'danger') ?>"><?= e($flash['message']) ?></div>
<?php endif; ?>
<?php if ($importPreview): ?>
    <section class="glass-card import-preview mb-4" aria-labelledby="importPreviewTitle">
        <div class="section-heading">
            <div><p class="eyebrow">Step 2 · Review</p><h2 id="importPreviewTitle">Import preview: <?= $importPreview['type'] === 'semester' ? 'semester summaries' : 'course grades' ?></h2><p><?= count($importPreview['rows']) ?> valid rows ready. No records have been saved yet.</p></div>
            <form method="post" class="inline-action-form"><?= csrf_field() ?><input type="hidden" name="form_type" value="cancel_import"><button class="btn btn-light">Cancel import</button></form>
        </div>
        <?php if ($importPreview['errors']): ?>
            <div class="import-issues" role="alert"><strong>Fix these issues in the CSV, then upload it again:</strong><ul><?php foreach (array_slice($importPreview['errors'], 0, 20) as $issue): ?><li><?= e($issue) ?></li><?php endforeach; ?></ul><?php if (count($importPreview['errors']) > 20): ?><small>And <?= count($importPreview['errors']) - 20 ?> more issue(s).</small><?php endif; ?></div>
        <?php endif; ?>
        <?php if ($importPreview['rows']): ?>
            <?php $previewHidden = array_flip(['line', 'student_id', 'semester_result_id', 'grade_point']); $previewColumns = array_diff_key($importPreview['rows'][0], $previewHidden); ?>
            <div class="table-responsive"><table class="table modern-table"><thead><tr><?php foreach (array_keys($previewColumns) as $column): ?><th><?= e(str_replace('_', ' ', ucfirst($column))) ?></th><?php endforeach; ?></tr></thead><tbody><?php foreach (array_slice($importPreview['rows'], 0, 12) as $row): ?><tr><?php foreach (array_diff_key($row, $previewHidden) as $value): ?><td><?= e((string) $value) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div>
            <?php if (count($importPreview['rows']) > 12): ?><p class="text-muted">Showing 12 of <?= count($importPreview['rows']) ?> valid rows.</p><?php endif; ?>
        <?php endif; ?>
        <div class="import-actions"><form method="post"><?= csrf_field() ?><input type="hidden" name="form_type" value="confirm_import"><input type="hidden" name="import_token" value="<?= e($importPreview['token']) ?>"><button class="btn btn-primary" <?= $importPreview['errors'] || !$importPreview['rows'] ? 'disabled' : '' ?>>Confirm and import <?= count($importPreview['rows']) ?> rows</button></form><span>Preview expires after 30 minutes.</span></div>
    </section>
<?php endif; ?>
<?php if (!$isAdmin || in_array($recordSection, ['add-records', 'gpa-history'], true)): ?>
<div class="row g-4">
    <?php if ($isAdmin && $recordSection === 'add-records'): ?>
    <div class="<?= $isAdmin ? 'col-12 col-xl-7' : 'col-xl-4' ?>">
        <div class="glass-card sticky-panel semester-entry-panel" id="record-entry">
            <h3>Semester Result</h3>
            <?php if (current_user()['role'] === 'Admin'): ?>
                <form method="post" enctype="multipart/form-data" class="record-lookup semester-result-import">
                    <?= csrf_field() ?>
                    <input type="hidden" name="form_type" value="preview_semester">
                    <label class="form-label">Bulk Upload CSV</label>
                    <div class="lookup-row">
                        <input type="file" name="semester_csv" class="form-control" accept=".csv" required>
                        <button class="btn btn-add">Preview import</button>
                    </div>
                    <small>Columns: matric_no, semester_no, session, credits, gpa, cgpa, failures, remarks. <a href="/Ahmad/templates/semester_results_template.csv" download>Download template</a></small>
                </form>
                <form method="get" class="record-lookup student-record-search">
                    <input type="hidden" name="section" value="add-records">
                    <label class="form-label">Find Student</label>
                    <div class="lookup-row">
                        <input name="matric" class="form-control" value="<?= e($matricSearch) ?>" placeholder="Matric number">
                        <button class="btn btn-primary">Find</button>
                    </div>
                </form>
                <form method="post" class="semester-result-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="form_type" value="semester">
                    <input type="hidden" name="id" value="<?= e((string) ($edit['id'] ?? 0)) ?>">
                    <div class="col-12">
                        <label class="form-label">Student</label>
                        <select name="student_id" class="form-select" required>
                            <?php foreach ($students as $student): ?>
                                <option value="<?= (int) $student['id'] ?>" <?= $selectedStudentId === (int) $student['id'] ? 'selected' : '' ?>>
                                    <?= e($student['name']) ?> (<?= e($student['matric_no']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label">Semester</label>
                        <input type="number" name="semester_no" class="form-control" value="<?= e((string) ($edit['semester_no'] ?? 1)) ?>" min="1" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label">Session</label>
                        <input name="session_label" class="form-control" value="<?= e($edit['session_label'] ?? '2024/2025-1') ?>" required>
                    </div>
                    <div class="col-4">
                        <label class="form-label">Credits</label>
                        <input type="number" name="credit_hours" class="form-control" value="<?= e((string) ($edit['credit_hours'] ?? 18)) ?>" min="1" step="1" required>
                    </div>
                    <div class="col-4">
                        <label class="form-label">GPA</label>
                        <input type="number" step="0.01" min="0" max="4" name="gpa" class="form-control" value="<?= e((string) ($edit['gpa'] ?? '3.00')) ?>" required>
                    </div>
                    <div class="col-4">
                        <label class="form-label">CGPA</label>
                        <input type="number" step="0.01" min="0" max="4" name="cgpa" class="form-control" value="<?= e((string) ($edit['cgpa'] ?? '3.00')) ?>" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Failed Courses</label>
                        <input type="number" name="failed_courses" class="form-control" value="<?= e((string) ($edit['failed_courses'] ?? 0)) ?>" min="0" step="1">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Advisor Remarks</label>
                        <textarea name="remarks" class="form-control" rows="3"><?= e($edit['remarks'] ?? '') ?></textarea>
                    </div>
                    <div class="col-12 d-grid">
                        <button class="btn btn-primary btn-update"><span class="btn-glyph"><?= $edit ? 'U' : '+' ?></span><?= $edit ? 'Update Result' : 'Add Result' ?></button>
                        <?php if ($edit): ?>
                            <a href="<?= e($sectionUrl('add-records')) ?>" class="btn btn-light mt-2">Cancel Edit</a>
                        <?php endif; ?>
                    </div>
                </form>
            <?php else: ?>
                <div class="recommendation-box">
                    <strong>Advisor View</strong>
                    <p>View-only access.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
    <?php if (!$isAdmin || $recordSection === 'gpa-history'): ?>
    <div class="col-12">
        <div class="glass-card table-card" id="gpa-history">
            <div class="section-heading">
                <div>
                    <h2>GPA History Records</h2>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table modern-table align-middle gpa-history-table">
                    <thead><tr><th>Student</th><th>Semester</th><th>GPA</th><th>CGPA</th><th>Failures</th><th class="text-end">Actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($records as $record): ?>
                        <tr>
                            <td><strong><?= e($record['name']) ?></strong><small><?= e($record['matric_no']) ?></small></td>
                            <td><?= e($record['session_label']) ?> · Sem <?= (int) $record['semester_no'] ?></td>
                            <td><?= number_format((float) $record['gpa'], 2) ?></td>
                            <td><?= number_format((float) $record['cgpa'], 2) ?></td>
                            <td><?= (int) $record['failed_courses'] ?></td>
                            <td class="text-end">
                                <div class="action-group">
                                <?php if (current_user()['role'] === 'Admin'): ?>
                                    <a class="btn btn-sm btn-edit" href="<?= e($sectionUrl('add-records')) ?>&amp;edit=<?= (int) $record['id'] ?>">Edit</a>
                                <?php endif; ?>
                                <a class="btn btn-sm btn-view" href="/Ahmad/pages/transcript.php?id=<?= (int) $record['student_id'] ?>">Transcript</a>
                                <?php if (current_user()['role'] === 'Admin'): ?>
                                    <form method="post" class="inline-action-form" onsubmit="return confirm('Delete this result?')"><?= csrf_field() ?><input type="hidden" name="form_type" value="delete_semester"><input type="hidden" name="id" value="<?= (int) $record['id'] ?>"><button class="btn btn-sm btn-delete">Delete</button></form>
                                <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if (!$isAdmin || in_array($recordSection, ['course-grades', 'add-records'], true)): ?>
<div class="row g-4 mt-1" id="course-grades">
    <div class="<?= $isAdmin && $recordSection === 'add-records' ? 'col-12 col-xl-7' : 'col-xl-4' ?>">
        <div class="glass-card course-grade-panel">
            <h3><?= $gradeEdit ? 'Update Course Grade' : 'Add Course Grade' ?></h3>
            <?php if (current_user()['role'] === 'Admin'): ?>
                <form method="post" enctype="multipart/form-data" class="record-lookup course-grade-import">
                    <?= csrf_field() ?>
                    <input type="hidden" name="form_type" value="preview_courses">
                    <label class="form-label">Bulk Upload Course Grades</label>
                    <div class="lookup-row">
                        <input type="file" name="course_csv" class="form-control" accept=".csv" required>
                        <button class="btn btn-add">Preview import</button>
                    </div>
                    <small>Columns: matric_no, semester_no, course_code, course_name, credits, grade. Letter grades map to 0.00–4.00. <a href="/Ahmad/templates/course_grades_template.csv" download>Download template</a></small>
                </form>
                <form method="post" class="course-grade-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="form_type" value="grade">
                    <input type="hidden" name="grade_id" value="<?= e((string) ($gradeEdit['id'] ?? 0)) ?>">
                    <div class="col-12">
                        <label class="form-label">Semester Result</label>
                        <select name="semester_result_id" class="form-select" required>
                            <?php foreach ($records as $record): ?>
                                <option value="<?= (int) $record['id'] ?>" <?= (int) ($gradeEdit['semester_result_id'] ?? 0) === (int) $record['id'] ? 'selected' : '' ?>>
                                    <?= e($record['name']) ?> · Sem <?= (int) $record['semester_no'] ?> (<?= e($record['session_label']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="catalogCourseSelector">Course Catalogue</label>
                        <select id="catalogCourseSelector" class="form-select">
                            <option value="">Select a catalogue course or enter details below</option>
                            <?php foreach ($catalogCourses as $catalogCourse): ?>
                                <option value="<?= e($catalogCourse['course_code']) ?>" data-course-name="<?= e($catalogCourse['course_name']) ?>" data-credit-hours="<?= (int) $catalogCourse['credit_hours'] ?>" <?= ($gradeEdit['course_code'] ?? '') === $catalogCourse['course_code'] ? 'selected' : '' ?>><?= e($catalogCourse['course_code']) ?> · <?= e($catalogCourse['course_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <small class="form-text">Selecting a course fills its code, title, and credit hours. Historical course details can still be entered manually.</small>
                    </div>
                    <div class="col-6">
                        <label class="form-label" for="gradeCourseCode">Course Code</label>
                        <input id="gradeCourseCode" name="course_code" class="form-control" value="<?= e($gradeEdit['course_code'] ?? '') ?>" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label" for="gradeCourseCredits">Credit</label>
                        <input id="gradeCourseCredits" type="number" name="course_credit_hours" class="form-control" value="<?= e((string) ($gradeEdit['credit_hours'] ?? 3)) ?>" min="1" step="1" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="gradeCourseName">Course Name</label>
                        <input id="gradeCourseName" name="course_name" class="form-control" value="<?= e($gradeEdit['course_name'] ?? '') ?>" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Grade</label>
                        <select name="grade" class="form-select" required>
                            <?php foreach (['A+', 'A', 'A-', 'B+', 'B', 'B-', 'C+', 'C', 'C-', 'D+', 'D', 'F'] as $gradeOption): ?>
                                <option value="<?= e($gradeOption) ?>" <?= ($gradeEdit['grade'] ?? 'A') === $gradeOption ? 'selected' : '' ?>><?= e($gradeOption) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 d-grid">
                        <button class="btn btn-primary btn-update"><span class="btn-glyph"><?= $gradeEdit ? 'U' : '+' ?></span><?= $gradeEdit ? 'Update Grade' : 'Add Course Grade' ?></button>
                        <?php if ($gradeEdit): ?>
                            <a href="<?= e($sectionUrl('course-grades')) ?>" class="btn btn-light mt-2">Cancel Edit</a>
                        <?php endif; ?>
                    </div>
                </form>
            <?php else: ?>
                <div class="recommendation-box">
                    <strong>Grade History</strong>
                    <p>View-only access.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php if (!$isAdmin || $recordSection === 'course-grades'): ?>
    <div class="col-xl-8">
        <div class="glass-card table-card">
            <div class="section-heading">
                <div>
                    <h3>Course Grade Records</h3>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table modern-table align-middle course-grade-table">
                    <thead><tr><th>Student</th><th>Course</th><th>Semester</th><th>Grade</th><th class="text-end">Actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($gradeRows as $grade): ?>
                        <tr>
                            <td><strong><?= e($grade['name']) ?></strong><small><?= e($grade['matric_no']) ?></small></td>
                            <td><strong><?= e($grade['course_code']) ?></strong><small><?= e($grade['course_name']) ?> · <?= (int) $grade['credit_hours'] ?> credits</small></td>
                            <td><?= e($grade['session_label']) ?> · Sem <?= (int) $grade['semester_no'] ?></td>
                            <td><?= e($grade['grade']) ?></td>
                            <td class="text-end">
                                <?php if (current_user()['role'] === 'Admin'): ?>
                                    <div class="action-group">
                                        <a class="btn btn-sm btn-edit" href="<?= e($sectionUrl('course-grades')) ?>&amp;edit_grade=<?= (int) $grade['id'] ?>">Edit</a>
                                        <form method="post" class="inline-action-form" onsubmit="return confirm('Delete this grade?')"><?= csrf_field() ?><input type="hidden" name="form_type" value="delete_grade"><input type="hidden" name="id" value="<?= (int) $grade['id'] ?>"><button class="btn btn-sm btn-delete">Delete</button></form>
                                    </div>
                                <?php else: ?>
                                    <span class="badge text-bg-primary">View Only</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>
<script>
(() => {
    const selector = document.getElementById('catalogCourseSelector');
    if (!selector) return;
    selector.addEventListener('change', () => {
        const option = selector.selectedOptions[0];
        if (!option || !option.value) return;
        document.getElementById('gradeCourseCode').value = option.value;
        document.getElementById('gradeCourseName').value = option.dataset.courseName || '';
        document.getElementById('gradeCourseCredits').value = option.dataset.creditHours || '';
    });
})();
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
