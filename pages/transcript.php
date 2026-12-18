<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_login();

$id = (int) ($_GET['id'] ?? 0);
require_student_access($id);
$stmt = db()->prepare('SELECT * FROM students WHERE id = ?');
$stmt->execute([$id]);
$student = $stmt->fetch();

if (!$student) {
    redirect('/Ahmad/pages/students.php');
}

$resultsStmt = db()->prepare('SELECT * FROM semester_results WHERE student_id = ? ORDER BY session_label, semester_no, id');
$resultsStmt->execute([$id]);
$results = $resultsStmt->fetchAll();

$gradeStmt = db()->prepare('SELECT cg.*, sr.semester_no, sr.session_label FROM course_grades cg JOIN semester_results sr ON sr.id = cg.semester_result_id WHERE sr.student_id = ? ORDER BY sr.session_label, sr.semester_no, cg.course_code');
$gradeStmt->execute([$id]);
$grades = $gradeStmt->fetchAll();
$latestResult = $results ? $results[array_key_last($results)] : null;

$pageTitle = 'Academic Transcript';
$activePage = 'records';
include __DIR__ . '/../includes/header.php';
?>
<div class="print-toolbar">
    <a href="/Ahmad/pages/student_profile.php?id=<?= $id ?>" class="btn btn-light"><span class="btn-glyph">←</span> Back</a>
    <button onclick="window.print()" class="btn btn-primary"><img class="print-button-icon" src="/Ahmad/assets/printer-print-button.png" alt="" aria-hidden="true">Print</button>
</div>

<section class="glass-card transcript-card">
    <header class="transcript-institutional-header">
        <img src="/Ahmad/assets/uthm-logo.png" alt="Universiti Tun Hussein Onn Malaysia" class="transcript-institutional-logo">
        <h2>UNIVERSITI TUN HUSSEIN ONN MALAYSIA</h2>
        <h3>STUDENT ACADEMIC TRANSCRIPT</h3>
    </header>

    <div class="transcript-student-details">
        <div class="transcript-detail-column">
            <div><span>Name</span><strong><?= e($student['name']) ?></strong></div>
            <div><span>Matric No</span><strong><?= e($student['matric_no']) ?></strong></div>
            <div><span>Programme</span><strong><?= e($student['programme'] ?: 'Not recorded') ?></strong></div>
            <div><span>Faculty</span><strong><?= e($student['faculty'] ?: 'Not recorded') ?></strong></div>
            <div><span>Academic Advisor</span><strong><?= e($student['advisor_name'] ?: 'Unassigned') ?></strong></div>
        </div>
        <div class="transcript-detail-column">
            <div><span>Registration Status</span><strong><?= e($student['status'] ?: 'Not recorded') ?></strong></div>
            <div><span>CGPA</span><?= $latestResult ? gpa_health_markup((float) $latestResult['cgpa'], 'CGPA') : gpa_health_markup(null, 'CGPA') ?></div>
            <div><span>Intake Year</span><strong><?= e((string) ($student['intake_year'] ?? 'Not recorded')) ?></strong></div>
            <div><span>Email</span><strong><?= e($student['email'] ?: 'Not recorded') ?></strong></div>
        </div>
    </div>

    <section class="transcript-course-results" aria-labelledby="transcriptCourseResultsTitle">
        <h4 id="transcriptCourseResultsTitle">Course Results</h4>
        <div class="table-responsive">
            <table class="table modern-table transcript-table transcript-course-table">
                <thead><tr><th>Session</th><th>Semester</th><th>Course code</th><th>Course title</th><th>Credits</th><th>Grade</th><th>Grade point</th></tr></thead>
                <tbody>
                <?php if (!$grades): ?>
                    <tr><td colspan="7" class="transcript-empty-courses">No course grades have been recorded for this student.</td></tr>
                <?php else: ?>
                    <?php foreach ($grades as $grade): ?>
                        <tr>
                            <td><?= e($grade['session_label']) ?></td>
                            <td><?= (int) $grade['semester_no'] ?></td>
                            <td><strong><?= e($grade['course_code']) ?></strong></td>
                            <td><?= e($grade['course_name']) ?></td>
                            <td><?= (int) $grade['credit_hours'] ?></td>
                            <td class="academic-grade-cell"><span class="academic-grade-value"><strong><?= e($grade['grade']) ?></strong></span></td>
                            <td><?= number_format((float) $grade['grade_point'], 2) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</section>
<?php include __DIR__ . '/../includes/footer.php'; ?>
