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
        : ['matric_no', 'session', 'semester_no', 'course_code', 'course_name', 'credits', 'grade'];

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
    $semesterLookup = db()->prepare('SELECT id FROM semester_results WHERE student_id = ? AND session_label = ? AND semester_no = ? ORDER BY id DESC LIMIT 1');
    $semesterExists = db()->prepare('SELECT COUNT(*) FROM semester_results WHERE student_id = ? AND session_label = ? AND semester_no = ?');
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

        $semesterNo = filter_var($type === 'semester' ? $data[1] : $data[2], FILTER_VALIDATE_INT);
        $credits = filter_var($type === 'semester' ? $data[3] : $data[5], FILTER_VALIDATE_INT);
        if ($semesterNo === false || $semesterNo < 1 || $credits === false || $credits < 1) {
            $errors[] = "Line {$line}: semester and credit values must be positive whole numbers."; continue;
        }

        if ($type === 'semester') {
            $session = trim((string) $data[2]);
            $gpa = filter_var($data[4], FILTER_VALIDATE_FLOAT);
            $cgpa = filter_var($data[5], FILTER_VALIDATE_FLOAT);
            $failures = filter_var($data[6], FILTER_VALIDATE_INT);
            $key = $studentId . ':' . $session . ':' . $semesterNo;
            if (!preg_match('/^\d{4}\/\d{4}-[1-3]$/', $session) || $gpa === false || $cgpa === false || $gpa < 0 || $gpa > 4 || $cgpa < 0 || $cgpa > 4 || $failures === false || $failures < 0) {
                $errors[] = "Line {$line}: session, failures, GPA, or CGPA is invalid."; continue;
            }
            $semesterExists->execute([$studentId, $session, $semesterNo]);
            if (isset($seen[$key]) || (int) $semesterExists->fetchColumn() > 0) { $errors[] = "Line {$line}: duplicate semester {$semesterNo} in {$session} for {$matricNo}."; continue; }
            $seen[$key] = true;
            $rows[] = ['line' => $line, 'student_id' => $studentId, 'matric_no' => $matricNo, 'semester_no' => $semesterNo, 'session' => $session, 'credits' => $credits, 'gpa' => $gpa, 'cgpa' => $cgpa, 'failures' => $failures, 'remarks' => trim((string) $data[7])];
        } else {
            $session = trim((string) $data[1]);
            $courseCode = strtoupper(trim((string) $data[3]));
            $courseName = trim((string) $data[4]);
            $grade = strtoupper(trim((string) $data[6]));
            $allowed = ['A+', 'A', 'A-', 'B+', 'B', 'B-', 'C+', 'C', 'C-', 'D+', 'D', 'F'];
            if (!preg_match('/^\d{4}\/\d{4}-[1-3]$/', $session)) { $errors[] = "Line {$line}: enter the academic session as YYYY/YYYY-term."; continue; }
            $semesterLookup->execute([$studentId, $session, $semesterNo]);
            $resultId = (int) ($semesterLookup->fetchColumn() ?: 0);
            $key = $resultId . ':' . $courseCode;
            if ($courseCode === '' || $courseName === '' || !in_array($grade, $allowed, true)) { $errors[] = "Line {$line}: course details or letter grade are invalid."; continue; }
            if (!$resultId) { $errors[] = "Line {$line}: no semester summary exists for {$matricNo}, {$session} semester {$semesterNo}. Import semester summaries first."; continue; }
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
                    $stmt = $pdo->prepare('SELECT COUNT(*) FROM semester_results WHERE student_id = ? AND session_label = ? AND semester_no = ?');
                    $stmt->execute([$row['student_id'], $row['session'], $row['semester_no']]);
                    if ((int) $stmt->fetchColumn() > 0) throw new RuntimeException("Semester {$row['semester_no']} in {$row['session']} for {$row['matric_no']} was added after preview.");
                    [$sessionId, $semesterId] = sync_academic_term($pdo, (string) $row['session'], (int) $row['semester_no']);
                    $stmt = $pdo->prepare('INSERT INTO semester_results (student_id, semester_no, session_label, session_id, semester_id, credit_hours, gpa, cgpa, failed_courses, remarks) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                    $stmt->execute([$row['student_id'], $row['semester_no'], $row['session'], $sessionId, $semesterId, $row['credits'], $row['gpa'], $row['cgpa'], $row['failures'], $row['remarks']]);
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

                    if ($semesterNo === false || $semesterNo < 1 || $creditHours === false || $creditHours < 1 || $failedCourses === false || $failedCourses < 0 || !preg_match('/^\d{4}\/\d{4}-[1-3]$/', trim((string) $sessionLabel)) || $gpa === false || $cgpa === false || $gpa < 0 || $gpa > 4 || $cgpa < 0 || $cgpa > 4) {
                        $errors[] = "Line {$line}: semester, session, credits, failures, GPA, or CGPA is invalid.";
                        continue;
                    }

                    $duplicate = db()->prepare('SELECT COUNT(*) FROM semester_results WHERE student_id = ? AND session_label = ? AND semester_no = ?');
                    $duplicate->execute([$studentId, trim($sessionLabel), $semesterNo]);
                    if ((int) $duplicate->fetchColumn() > 0) {
                        $errors[] = "Line {$line}: semester {$semesterNo} in {$sessionLabel} already exists for {$matricNo}.";
                        continue;
                    }

                    [$sessionId, $semesterId] = sync_academic_term(db(), trim($sessionLabel), (int) $semesterNo);
                    $stmt = db()->prepare('INSERT INTO semester_results (student_id, semester_no, session_label, session_id, semester_id, credit_hours, gpa, cgpa, failed_courses, remarks) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                    $stmt->execute([
                        $studentId,
                        (int) $semesterNo,
                        trim($sessionLabel),
                        $sessionId,
                        $semesterId,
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
                [$matricNo, $sessionLabel, $semesterNo, $courseCode, $courseName, $credits, $grade] = array_pad($row, 7, '');
                $matricNo = trim($matricNo);
                $semesterNo = filter_var($semesterNo, FILTER_VALIDATE_INT);
                $credits = filter_var($credits, FILTER_VALIDATE_INT);
                $grade = strtoupper(trim($grade));
                $allowedGrades = ['A+', 'A', 'A-', 'B+', 'B', 'B-', 'C+', 'C', 'C-', 'D+', 'D', 'F'];
                $studentStmt = db()->prepare('SELECT id FROM students WHERE matric_no = ?');
                $studentStmt->execute([$matricNo]);
                $studentId = (int) ($studentStmt->fetchColumn() ?: 0);
                if (!$studentId) { $errors[] = "Line {$line}: unknown matric number {$matricNo}."; continue; }
                $sessionLabel = trim((string) $sessionLabel);
                if ($semesterNo === false || $semesterNo < 1 || !preg_match('/^\d{4}\/\d{4}-[1-3]$/', $sessionLabel) || $credits === false || $credits < 1 || trim($courseCode) === '' || trim($courseName) === '' || !in_array($grade, $allowedGrades, true)) {
                    $errors[] = "Line {$line}: invalid semester, course details, credits, or grade.";
                    continue;
                }
                $resultStmt = db()->prepare('SELECT id FROM semester_results WHERE student_id = ? AND session_label = ? AND semester_no = ? ORDER BY id DESC LIMIT 1');
                $resultStmt->execute([$studentId, $sessionLabel, $semesterNo]);
                $resultId = (int) ($resultStmt->fetchColumn() ?: 0);
                if (!$resultId) { $errors[] = "Line {$line}: no semester summary exists for {$matricNo}, {$sessionLabel} semester {$semesterNo}."; continue; }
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
        $sessionLabel = trim((string) ($_POST['session_label'] ?? ''));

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
        if (!preg_match('/^\d{4}\/\d{4}-[1-3]$/', $sessionLabel)) $recordErrors[] = 'Enter the academic session as YYYY/YYYY-term, for example 2026/2027-1.';
        if (!$recordErrors) {
            $duplicate = db()->prepare('SELECT COUNT(*) FROM semester_results WHERE student_id = ? AND session_label = ? AND semester_no = ? AND id <> ?');
            $duplicate->execute([$studentId, $sessionLabel, $semesterNo, $id]);
            if ((int) $duplicate->fetchColumn() > 0) $recordErrors[] = 'This student already has a result for that session and semester.';
        }
        if ($recordErrors) {
            $_SESSION['flash'] = ['type' => 'warning', 'message' => implode(' ', $recordErrors)];
            redirect($sectionUrl('add-records'));
        }

        [$sessionId, $semesterId] = sync_academic_term(db(), $sessionLabel, (int) $semesterNo);
        $data = [
            $studentId,
            $semesterNo,
            $sessionLabel,
            $sessionId,
            $semesterId,
            $creditHours,
            $gpa,
            $cgpa,
            $failedCourses,
            trim($_POST['remarks'] ?? ''),
        ];

        if ($id) {
            $data[] = $id;
            $stmt = db()->prepare('UPDATE semester_results SET student_id=?, semester_no=?, session_label=?, session_id=?, semester_id=?, credit_hours=?, gpa=?, cgpa=?, failed_courses=?, remarks=? WHERE id=?');
            $stmt->execute($data);
        } else {
            $stmt = db()->prepare('INSERT INTO semester_results (student_id, semester_no, session_label, session_id, semester_id, credit_hours, gpa, cgpa, failed_courses, remarks) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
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
$recordFacultyOptions = academic_faculties();
$recordProgramOptions = academic_programs();
$recordSessionOptions = academic_sessions();
$recordSemesterOptions = db()->query('SELECT DISTINCT semester_no FROM academic_semesters ORDER BY semester_no')->fetchAll();
if ($isAdmin) {
    $students = db()->query('SELECT id, matric_no, name FROM students ORDER BY name')->fetchAll();
    $records = db()->query('SELECT sr.*, s.name, s.matric_no, s.programme, s.faculty FROM semester_results sr JOIN students s ON s.id = sr.student_id ORDER BY sr.session_label ASC, sr.semester_no ASC, s.name ASC')->fetchAll();
    $gradeRows = db()->query('SELECT cg.*, sr.semester_no, sr.session_label, s.name, s.matric_no, s.programme, s.faculty FROM course_grades cg JOIN semester_results sr ON sr.id = cg.semester_result_id JOIN students s ON s.id = sr.student_id ORDER BY sr.session_label ASC, sr.semester_no ASC, s.name ASC, cg.course_code ASC')->fetchAll();
} else {
    $advisorId = (int) current_user()['id'];
    $studentStmt = db()->prepare('SELECT s.id, s.matric_no, s.name FROM students s JOIN advisor_student_assignments asa ON asa.student_id = s.id WHERE asa.advisor_user_id = ? ORDER BY s.name');
    $recordsStmt = db()->prepare('SELECT sr.*, s.name, s.matric_no, s.programme, s.faculty FROM semester_results sr JOIN students s ON s.id = sr.student_id JOIN advisor_student_assignments asa ON asa.student_id = s.id WHERE asa.advisor_user_id = ? ORDER BY sr.session_label ASC, sr.semester_no ASC, s.name ASC');
    $gradeStmt = db()->prepare('SELECT cg.*, sr.semester_no, sr.session_label, s.name, s.matric_no, s.programme, s.faculty FROM course_grades cg JOIN semester_results sr ON sr.id = cg.semester_result_id JOIN students s ON s.id = sr.student_id JOIN advisor_student_assignments asa ON asa.student_id = s.id WHERE asa.advisor_user_id = ? ORDER BY sr.session_label ASC, sr.semester_no ASC, s.name ASC, cg.course_code ASC');
    $studentStmt->execute([$advisorId]);
    $recordsStmt->execute([$advisorId]);
    $gradeStmt->execute([$advisorId]);
    $students = $studentStmt->fetchAll();
    $records = $recordsStmt->fetchAll();
    $gradeRows = $gradeStmt->fetchAll();
}
$semesterResultsForSelect = $records;
$semesterResultFaculties = array_values(array_unique(array_filter(array_map(static fn ($record) => trim((string) ($record['faculty'] ?? '')), $semesterResultsForSelect))));
$semesterResultProgrammes = array_values(array_unique(array_filter(array_map(static fn ($record) => trim((string) ($record['programme'] ?? '')), $semesterResultsForSelect))));
$semesterResultSessions = array_values(array_unique(array_filter(array_map(static fn ($record) => trim((string) ($record['session_label'] ?? '')), $semesterResultsForSelect))));
$semesterResultNumbers = array_values(array_unique(array_map(static fn ($record) => (int) ($record['semester_no'] ?? 0), $semesterResultsForSelect)));
sort($semesterResultFaculties, SORT_NATURAL | SORT_FLAG_CASE);
sort($semesterResultProgrammes, SORT_NATURAL | SORT_FLAG_CASE);
sort($semesterResultSessions, SORT_NATURAL | SORT_FLAG_CASE);
sort($semesterResultNumbers, SORT_NUMERIC);
$editingSemesterResult = null;
if ($gradeEdit) {
    foreach ($semesterResultsForSelect as $semesterResultOption) {
        if ((int) $semesterResultOption['id'] === (int) $gradeEdit['semester_result_id']) {
            $editingSemesterResult = $semesterResultOption;
            break;
        }
    }
}
$gpaHistoryFilters = [
    'faculty_id' => filter_var($_GET['faculty_id'] ?? '', FILTER_VALIDATE_INT) ?: null,
    'program_id' => filter_var($_GET['program_id'] ?? '', FILTER_VALIDATE_INT) ?: null,
    'session_id' => filter_var($_GET['session_id'] ?? '', FILTER_VALIDATE_INT) ?: null,
    'semester_no' => filter_var($_GET['semester_no'] ?? '', FILTER_VALIDATE_INT) ?: null,
];
$gpaHistoryRequested = isset($_GET['view_records']);
if ($isAdmin && $recordSection === 'gpa-history') {
    if ($gpaHistoryRequested) {
        $historySql = 'SELECT sr.*, s.name, s.matric_no, s.programme, s.faculty FROM semester_results sr JOIN students s ON s.id = sr.student_id WHERE 1=1';
        $historyParams = [];
        if ($gpaHistoryFilters['faculty_id']) { $historySql .= ' AND s.faculty_id = ?'; $historyParams[] = $gpaHistoryFilters['faculty_id']; }
        if ($gpaHistoryFilters['program_id']) { $historySql .= ' AND s.program_id = ?'; $historyParams[] = $gpaHistoryFilters['program_id']; }
        if ($gpaHistoryFilters['session_id']) { $historySql .= ' AND sr.session_id = ?'; $historyParams[] = $gpaHistoryFilters['session_id']; }
        if ($gpaHistoryFilters['semester_no']) { $historySql .= ' AND sr.semester_no = ?'; $historyParams[] = $gpaHistoryFilters['semester_no']; }
        $historySql .= ' ORDER BY sr.session_label, sr.semester_no, s.name';
        $historyStmt = db()->prepare($historySql);
        $historyStmt->execute($historyParams);
        $records = $historyStmt->fetchAll();
    } else {
        $records = [];
    }
}
$recordsForDisplay = $records;
if (!$isAdmin) {
    // Advisors need a current snapshot per student, not a repeated row for every term.
    usort($recordsForDisplay, static function (array $a, array $b): int {
        $sessionOrder = strcmp((string) ($b['session_label'] ?? ''), (string) ($a['session_label'] ?? ''));
        if ($sessionOrder !== 0) return $sessionOrder;

        $semesterOrder = (int) ($b['semester_no'] ?? 0) <=> (int) ($a['semester_no'] ?? 0);
        if ($semesterOrder !== 0) return $semesterOrder;

        return (int) ($b['id'] ?? 0) <=> (int) ($a['id'] ?? 0);
    });

    $latestRecordByStudent = [];
    foreach ($recordsForDisplay as $record) {
        $studentId = (int) ($record['student_id'] ?? 0);
        if ($studentId > 0 && !isset($latestRecordByStudent[$studentId])) {
            $latestRecordByStudent[$studentId] = $record;
        }
    }
    $recordsForDisplay = array_values($latestRecordByStudent);
    usort($recordsForDisplay, static fn (array $a, array $b): int => strcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? '')));
}
$managedFacultyId = filter_var($_GET['faculty_id'] ?? '', FILTER_VALIDATE_INT) ?: null;
$managedProgramId = filter_var($_GET['program_id'] ?? '', FILTER_VALIDATE_INT) ?: null;
$managedCourseSql = 'SELECT c.*, p.program_name AS normalized_programme, f.faculty_name AS normalized_faculty FROM courses c LEFT JOIN programs p ON p.id = c.program_id LEFT JOIN faculties f ON f.id = p.faculty_id WHERE 1=1';
$managedCourseParams = [];
if ($managedFacultyId) { $managedCourseSql .= ' AND f.id = ?'; $managedCourseParams[] = $managedFacultyId; }
if ($managedProgramId) { $managedCourseSql .= ' AND p.id = ?'; $managedCourseParams[] = $managedProgramId; }
$managedCourseSql .= ' ORDER BY f.faculty_name, p.program_name, c.course_code';
$managedCourseStmt = db()->prepare($managedCourseSql);
$managedCourseStmt->execute($managedCourseParams);
$managedCourseRows = $managedCourseStmt->fetchAll();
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
    <div class="col-12">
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
            <?php if ($isAdmin): ?>
            <form method="get" class="records-history-filters">
                <input type="hidden" name="section" value="gpa-history">
                <div class="records-filter-grid">
                    <div><label class="form-label">Faculty</label><select name="faculty_id" class="form-select"><option value="">All faculties</option><?php foreach ($recordFacultyOptions as $option): ?><option value="<?= (int) $option['id'] ?>" <?= $gpaHistoryFilters['faculty_id'] === (int) $option['id'] ? 'selected' : '' ?>><?= e($option['faculty_name']) ?></option><?php endforeach; ?></select></div>
                    <div><label class="form-label">Programme</label><select name="program_id" class="form-select" data-program-filter><option value="">All programmes</option><?php foreach ($recordProgramOptions as $option): ?><option value="<?= (int) $option['id'] ?>" data-faculty-id="<?= (int) $option['faculty_id'] ?>" <?= $gpaHistoryFilters['program_id'] === (int) $option['id'] ? 'selected' : '' ?>><?= e($option['program_name']) ?></option><?php endforeach; ?></select></div>
                    <div><label class="form-label">Session</label><select name="session_id" class="form-select"><option value="">All sessions</option><?php foreach ($recordSessionOptions as $option): ?><option value="<?= (int) $option['id'] ?>" <?= $gpaHistoryFilters['session_id'] === (int) $option['id'] ? 'selected' : '' ?>><?= e($option['session_label']) ?></option><?php endforeach; ?></select></div>
                    <div><label class="form-label">Semester</label><select name="semester_no" class="form-select"><option value="">All semesters</option><?php foreach ($recordSemesterOptions as $option): ?><option value="<?= (int) $option['semester_no'] ?>" <?= $gpaHistoryFilters['semester_no'] === (int) $option['semester_no'] ? 'selected' : '' ?>>Semester <?= (int) $option['semester_no'] ?></option><?php endforeach; ?></select></div>
                    <div class="records-filter-actions"><button class="btn btn-primary" name="view_records" value="1">View Records</button><a class="btn btn-light" href="<?= e($sectionUrl('gpa-history')) ?>">Reset</a></div>
                </div>
            </form>
            <?php endif; ?>
            <?php if (!$isAdmin || $gpaHistoryRequested): ?>
            <div class="table-responsive">
                <table class="table modern-table align-middle gpa-history-table">
                    <thead><tr><th>Student</th><th>Programme / faculty</th><th>Semester</th><th>GPA</th><th>CGPA</th><th>Failures</th><th class="table-actions">Actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($recordsForDisplay as $record): ?>
                        <tr>
                            <td><strong><?= e($record['name']) ?></strong><small><?= e($record['matric_no']) ?></small></td>
                            <td><?= e($record['programme']) ?><small><?= e($record['faculty']) ?></small></td>
                            <td><?= e($record['session_label']) ?><small>Semester <?= (int) $record['semester_no'] ?></small></td>
                            <td><?= gpa_health_markup((float) $record['gpa'], 'Semester GPA') ?></td>
                            <td><?= gpa_health_markup((float) $record['cgpa'], 'CGPA') ?></td>
                            <td class="table-number"><?= (int) $record['failed_courses'] ?></td>
                            <td class="table-actions">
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
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($isAdmin && in_array($recordSection, ['course-grades', 'add-records'], true)): ?>
<div class="row g-4 mt-1" id="course-grades">
    <?php if ($isAdmin): ?>
    <div class="col-12 course-grade-entry-column">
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
                    <small>Columns: matric_no, session, semester_no, course_code, course_name, credits, grade. Letter grades map to 0.00–4.00. <a href="/Ahmad/templates/course_grades_template.csv" download>Download template</a></small>
                </form>
                <form method="post" class="course-grade-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="form_type" value="grade">
                    <input type="hidden" name="grade_id" value="<?= e((string) ($gradeEdit['id'] ?? 0)) ?>">
                    <div class="col-12 semester-result-field">
                        <label class="form-label">Semester Result</label>
                        <div class="semester-result-picker" data-semester-result-picker>
                            <div class="semester-result-filters">
                                <div class="semester-result-search">
                                    <label class="form-label" for="semesterResultSearch">Find student</label>
                                    <input id="semesterResultSearch" type="search" class="form-control" placeholder="Name or matric number" autocomplete="off" value="<?= e($editingSemesterResult ? $editingSemesterResult['name'] . ' ' . $editingSemesterResult['matric_no'] : '') ?>" data-result-search>
                                </div>
                                <div>
                                    <label class="form-label" for="semesterResultFaculty">Faculty</label>
                                    <select id="semesterResultFaculty" class="form-select" data-result-faculty>
                                        <option value="">All faculties</option>
                                        <?php foreach ($semesterResultFaculties as $facultyOption): ?>
                                            <option value="<?= e($facultyOption) ?>" <?= ($editingSemesterResult['faculty'] ?? '') === $facultyOption ? 'selected' : '' ?>><?= e($facultyOption) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div>
                                    <label class="form-label" for="semesterResultProgramme">Programme</label>
                                    <select id="semesterResultProgramme" class="form-select" data-result-programme>
                                        <option value="">All programmes</option>
                                        <?php foreach ($semesterResultProgrammes as $programmeOption): ?>
                                            <option value="<?= e($programmeOption) ?>" <?= ($editingSemesterResult['programme'] ?? '') === $programmeOption ? 'selected' : '' ?>><?= e($programmeOption) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div>
                                    <label class="form-label" for="semesterResultSession">Session</label>
                                    <select id="semesterResultSession" class="form-select" data-result-session>
                                        <option value="">All sessions</option>
                                        <?php foreach ($semesterResultSessions as $sessionOption): ?>
                                            <option value="<?= e($sessionOption) ?>" <?= ($editingSemesterResult['session_label'] ?? '') === $sessionOption ? 'selected' : '' ?>><?= e($sessionOption) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div>
                                    <label class="form-label" for="semesterResultSemester">Semester</label>
                                    <select id="semesterResultSemester" class="form-select" data-result-semester>
                                        <option value="">All semesters</option>
                                        <?php foreach ($semesterResultNumbers as $semesterOption): ?>
                                            <option value="<?= (int) $semesterOption ?>" <?= (int) ($editingSemesterResult['semester_no'] ?? 0) === $semesterOption && $editingSemesterResult ? 'selected' : '' ?>>Semester <?= (int) $semesterOption ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <select name="semester_result_id" class="form-select" required data-result-options>
                                <option value=""><?= $editingSemesterResult ? 'Choose the semester result' : 'Select a student and academic term first' ?></option>
                            <?php foreach ($semesterResultsForSelect as $record): ?>
                                <option value="<?= (int) $record['id'] ?>" data-search="<?= e(strtolower($record['name'] . ' ' . $record['matric_no'])) ?>" data-faculty="<?= e($record['faculty'] ?? '') ?>" data-programme="<?= e($record['programme'] ?? '') ?>" data-session="<?= e($record['session_label']) ?>" data-semester="<?= (int) $record['semester_no'] ?>" <?= (int) ($gradeEdit['semester_result_id'] ?? 0) === (int) $record['id'] ? 'selected' : '' ?>>
                                    <?= e($record['name']) ?> · Sem <?= (int) $record['semester_no'] ?> (<?= e($record['session_label']) ?>)
                                </option>
                            <?php endforeach; ?>
                            </select>
                            <small class="semester-result-count" data-result-count aria-live="polite"><?= $editingSemesterResult ? '1 matching semester result' : 'Search or choose filters to see matching semester results.' ?></small>
                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="catalogCourseSelector">Course</label>
                        <select id="catalogCourseSelector" class="form-select">
                            <option value="">Select a course or enter details below</option>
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
                        <button class="btn btn-primary btn-update"><?= $gradeEdit ? 'Update Grade' : 'Add Course Grade' ?></button>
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
    <?php endif; ?>
    <?php if (!$isAdmin || $recordSection === 'course-grades'): ?>
    <div class="<?= $isAdmin ? 'col-12 course-catalogue-column' : 'col-12' ?>">
        <div class="glass-card table-card">
            <?php if ($isAdmin): ?>
            <form method="get" class="records-history-filters">
                <input type="hidden" name="section" value="course-grades">
                <div class="records-filter-grid">
                    <div><label class="form-label" for="catalogueFacultyFilter">Faculty</label><select id="catalogueFacultyFilter" name="faculty_id" class="form-select"><option value="">All faculties</option><?php foreach ($recordFacultyOptions as $option): ?><option value="<?= (int) $option['id'] ?>" <?= $managedFacultyId === (int) $option['id'] ? 'selected' : '' ?>><?= e($option['faculty_name']) ?></option><?php endforeach; ?></select></div>
                    <div><label class="form-label" for="catalogueProgramFilter">Programme</label><select id="catalogueProgramFilter" name="program_id" class="form-select" data-program-filter><option value="">All programmes</option><?php foreach ($recordProgramOptions as $option): ?><option value="<?= (int) $option['id'] ?>" data-faculty-id="<?= (int) $option['faculty_id'] ?>" <?= $managedProgramId === (int) $option['id'] ? 'selected' : '' ?>><?= e($option['program_name']) ?></option><?php endforeach; ?></select></div>
                    <div class="records-filter-actions"><button class="btn btn-primary">Apply</button><a class="btn btn-light" href="<?= e($sectionUrl('course-grades')) ?>">Reset</a></div>
                </div>
            </form>
            <div class="table-responsive"><table class="table modern-table align-middle course-grade-table"><thead><tr><th>Course code</th><th>Course name</th><th>Faculty</th><th>Programme</th><th>Credits</th><th>Status</th></tr></thead><tbody>
            <?php foreach ($managedCourseRows as $course): ?>
                <tr><td><strong><?= e($course['course_code']) ?></strong></td><td><?= e($course['course_name']) ?></td><td><?= e($course['normalized_faculty'] ?? 'Not assigned') ?></td><td><?= e($course['normalized_programme'] ?? $course['programme'] ?? 'Not assigned') ?></td><td class="table-number"><?= (int) $course['credit_hours'] ?></td><td class="course-status-text"><?= e($course['status']) ?></td></tr>
            <?php endforeach; ?>
            </tbody></table></div>
            <?php else: ?>
            <div class="table-responsive">
                <table class="table modern-table align-middle course-grade-table">
                    <thead><tr><th>Student</th><th>Programme / faculty</th><th>Course</th><th>Semester</th><th>Grade</th><th>Grade point</th><th class="table-actions">Actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($gradeRows as $grade): ?>
                        <tr>
                            <td><strong><?= e($grade['name']) ?></strong><small><?= e($grade['matric_no']) ?></small></td>
                            <td><?= e($grade['programme']) ?><small><?= e($grade['faculty']) ?></small></td>
                            <td><strong><?= e($grade['course_code']) ?></strong><small><?= e($grade['course_name']) ?> · <?= (int) $grade['credit_hours'] ?> credits</small></td>
                            <td><?= e($grade['session_label']) ?><small>Semester <?= (int) $grade['semester_no'] ?></small></td>
                            <td class="table-center academic-grade-cell"><span class="academic-grade-value"><?= e($grade['grade']) ?></span></td>
                            <td class="table-number"><?= number_format((float) $grade['grade_point'], 2) ?></td>
                            <td class="table-actions">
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
            <?php endif; ?>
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
