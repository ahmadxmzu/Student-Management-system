<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_role(['Student']);

$studentId = (int) (current_student_id() ?? 0);
if ($studentId < 1) {
    http_response_code(403);
    exit('Your account is not linked to a student profile. Contact an administrator.');
}
$studentStmt = db()->prepare('SELECT * FROM students WHERE id = ?');
$studentStmt->execute([$studentId]);
$student = $studentStmt->fetch();
if (!$student) {
    http_response_code(403);
    exit('Your student profile could not be found. Contact an administrator.');
}
$latestResultStmt = db()->prepare('SELECT cgpa FROM semester_results WHERE student_id = ? ORDER BY session_label DESC, semester_no DESC, id DESC LIMIT 1');
$latestResultStmt->execute([$studentId]);
$latestCgpa = $latestResultStmt->fetchColumn();

$termsStmt = db()->prepare("SELECT session_label, semester_no FROM (
    SELECT academic_sessions.session_label, academic_semesters.semester_no
    FROM course_enrollments
    JOIN course_offerings ON course_offerings.id = course_enrollments.offering_id
    JOIN academic_semesters ON academic_semesters.id = course_offerings.semester_id
    JOIN academic_sessions ON academic_sessions.id = academic_semesters.session_id
    WHERE course_enrollments.student_id = ?
    UNION
    SELECT session_label, semester_no
    FROM semester_results
    WHERE student_id = ?
) AS student_terms
ORDER BY session_label DESC, semester_no DESC");
$termsStmt->execute([$studentId, $studentId]);
$terms = $termsStmt->fetchAll();

$selectedSession = '';
$selectedSemester = null;
$requestedTerm = (string) ($_GET['term'] ?? '');
foreach ($terms as $term) {
    $termKey = (string) $term['session_label'] . '|' . (int) $term['semester_no'];
    if ($requestedTerm !== '' && hash_equals($termKey, $requestedTerm)) {
        $selectedSession = (string) $term['session_label'];
        $selectedSemester = (int) $term['semester_no'];
        break;
    }
}

$courseRows = [];
$semesterSummary = null;
if ($selectedSemester !== null) {
    $enrollmentStmt = db()->prepare('SELECT c.course_code, c.course_name, c.credit_hours, course_offerings.section_label, course_enrollments.status AS enrollment_status FROM course_enrollments JOIN course_offerings ON course_offerings.id = course_enrollments.offering_id JOIN courses c ON c.id = course_offerings.course_id JOIN academic_semesters ON academic_semesters.id = course_offerings.semester_id JOIN academic_sessions ON academic_sessions.id = academic_semesters.session_id WHERE course_enrollments.student_id = ? AND academic_sessions.session_label = ? AND academic_semesters.semester_no = ? ORDER BY c.course_code, course_offerings.section_label');
    $enrollmentStmt->execute([$studentId, $selectedSession, $selectedSemester]);
    foreach ($enrollmentStmt->fetchAll() as $course) {
        $courseRows[(string) $course['course_code']] = $course + ['grade' => null, 'grade_point' => null];
    }

    $resultStmt = db()->prepare('SELECT id FROM semester_results WHERE student_id = ? AND session_label = ? AND semester_no = ? ORDER BY id DESC LIMIT 1');
    $resultStmt->execute([$studentId, $selectedSession, $selectedSemester]);
    $semesterSummary = $resultStmt->fetch() ?: null;

    if ($semesterSummary) {
        $gradeStmt = db()->prepare('SELECT course_code, course_name, credit_hours, grade, grade_point FROM course_grades WHERE semester_result_id = ? ORDER BY course_code');
        $gradeStmt->execute([(int) $semesterSummary['id']]);
        foreach ($gradeStmt->fetchAll() as $grade) {
            $code = (string) $grade['course_code'];
            $existing = $courseRows[$code] ?? ['section_label' => null, 'enrollment_status' => null];
            $courseRows[$code] = array_merge($existing, $grade);
        }
    }
    uasort($courseRows, static fn(array $left, array $right): int => strcasecmp((string) $left['course_code'], (string) $right['course_code']));
}

$pageTitle = 'Course Performance';
$activePage = 'performance';
include __DIR__ . '/../includes/header.php';
?>
<section class="glass-card student-performance-panel" aria-labelledby="studentPerformanceTitle">
    <header class="transcript-institutional-header student-performance-institutional-header">
        <img src="/Ahmad/assets/uthm-logo.png" alt="Universiti Tun Hussein Onn Malaysia" class="transcript-institutional-logo">
        <h2>UNIVERSITI TUN HUSSEIN ONN MALAYSIA</h2>
        <h3 id="studentPerformanceTitle">STUDENT COURSE PERFORMANCE</h3>
    </header>
    <div class="transcript-student-details student-performance-details">
        <div class="transcript-detail-column">
            <div><span>Name</span><strong><?= e($student['name']) ?></strong></div>
            <div><span>Matric No</span><strong><?= e($student['matric_no']) ?></strong></div>
            <div><span>Programme</span><strong><?= e($student['programme'] ?: 'Not recorded') ?></strong></div>
            <div><span>Faculty</span><strong><?= e($student['faculty'] ?: 'Not recorded') ?></strong></div>
            <div><span>Academic Advisor</span><strong><?= e($student['advisor_name'] ?: 'Unassigned') ?></strong></div>
        </div>
        <div class="transcript-detail-column">
            <div><span>Registration Status</span><strong><?= e($student['status'] ?: 'Not recorded') ?></strong></div>
            <div><span>CGPA</span><?= $latestCgpa === false ? gpa_health_markup(null, 'CGPA') : gpa_health_markup((float) $latestCgpa, 'CGPA') ?></div>
            <div><span>Intake Year</span><strong><?= e((string) ($student['intake_year'] ?? 'Not recorded')) ?></strong></div>
            <div><span>Email</span><strong><?= e($student['email'] ?: 'Not recorded') ?></strong></div>
        </div>
    </div>
</section>
<div class="student-performance-controls">
    <form method="get" class="student-performance-filter" aria-label="Choose an academic session and semester">
        <label for="performanceTerm">SESSION / SEMESTER:</label>
        <select class="form-select" id="performanceTerm" name="term" <?= !$terms ? 'disabled' : '' ?>>
            <option value="" <?= $selectedSemester === null ? 'selected' : '' ?>>- Please choose -</option>
            <?php foreach ($terms as $term): $termKey = (string) $term['session_label'] . '|' . (int) $term['semester_no']; ?>
                <option value="<?= e($termKey) ?>" <?= $selectedSession === (string) $term['session_label'] && $selectedSemester === (int) $term['semester_no'] ? 'selected' : '' ?>>Sem <?= (int) $term['semester_no'] ?> · <?= e($term['session_label']) ?></option>
            <?php endforeach; ?>
        </select>
        <button class="btn btn-primary" type="submit" <?= !$terms ? 'disabled' : '' ?>>View</button>
    </form>
    <div class="print-toolbar student-performance-print-toolbar">
        <button type="button" onclick="window.print()" class="btn btn-primary"><img class="print-button-icon" src="/Ahmad/assets/printer-print-button.png" alt="" aria-hidden="true">Print</button>
    </div>
</div>

<div class="student-performance-results">
        <?php if ($courseRows): ?>
            <div class="student-performance-term-heading"><h3><?= e($selectedSession) ?></h3></div>
            <div class="table-responsive student-performance-table-wrap">
                <table class="table modern-table align-middle student-performance-table no-sort">
                    <thead><tr><th>Course code</th><th>Course name</th><th>Section</th><th>Credits</th><th>Grade</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php foreach ($courseRows as $course): ?>
                        <?php
                        $hasGrade = $course['grade'] !== null;
                        $passed = $hasGrade && (float) $course['grade_point'] > 0.0;
                        $courseStatus = $hasGrade
                            ? ($passed ? 'Pass' : 'Fail')
                            : ((string) ($course['enrollment_status'] ?? '') === 'Dropped' ? 'Dropped' : 'Pending');
                        ?>
                        <tr>
                            <td><strong><?= e($course['course_code']) ?></strong></td>
                            <td><?= e($course['course_name']) ?></td>
                            <td><?= $course['section_label'] === null ? '—' : e($course['section_label']) ?></td>
                            <td><?= (int) $course['credit_hours'] ?></td>
                            <td><?= $course['grade'] === null ? '—' : e($course['grade']) ?></td>
                            <td><?= e($courseStatus) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php elseif ($selectedSemester !== null): ?>
            <div class="enrollment-empty student-performance-empty"><strong>No courses are recorded for this semester.</strong><p>Check Course Registration for current offerings, or choose a different semester.</p><a class="btn btn-primary" href="/Ahmad/pages/enrollment.php">Course Registration</a></div>
        <?php elseif ($terms): ?>
            <div class="enrollment-empty student-performance-empty"><strong>Choose a session and semester.</strong><p>Select a term above and press View to display your courses and results.</p></div>
        <?php else: ?>
            <div class="enrollment-empty student-performance-empty"><strong>No course records yet.</strong><p>Your enrolled courses and posted results will appear here.</p><a class="btn btn-primary" href="/Ahmad/pages/enrollment.php">Course Registration</a></div>
        <?php endif; ?>
    </div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
