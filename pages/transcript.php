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

$resultsStmt = db()->prepare('SELECT * FROM semester_results WHERE student_id = ? ORDER BY semester_no');
$resultsStmt->execute([$id]);
$results = $resultsStmt->fetchAll();

$gradeStmt = db()->prepare('SELECT cg.*, sr.semester_no FROM course_grades cg JOIN semester_results sr ON sr.id = cg.semester_result_id WHERE sr.student_id = ? ORDER BY sr.semester_no, cg.course_code');
$gradeStmt->execute([$id]);
$grades = $gradeStmt->fetchAll();

$pageTitle = 'Academic Transcript';
$activePage = 'records';
include __DIR__ . '/../includes/header.php';
?>
<div class="print-toolbar">
    <a href="/Ahmad/pages/student_profile.php?id=<?= $id ?>" class="btn btn-light"><span class="btn-glyph">←</span> Back</a>
    <button onclick="window.print()" class="btn btn-primary"><span class="btn-glyph">P</span> Print Transcript</button>
</div>

<section class="glass-card transcript-card">
    <div class="transcript-header">
        <div>
            <p class="eyebrow">Official academic journey view</p>
            <h2>UTHM Academic Transcript</h2>
            <p><?= e($student['name']) ?> · <?= e($student['matric_no']) ?> · <?= e($student['programme']) ?></p>
        </div>
        <div class="brand-mark">U</div>
    </div>

    <h4>Semester Results</h4>
    <div class="table-responsive mb-4">
        <table class="table modern-table transcript-table transcript-results-table">
            <thead><tr><th>Semester</th><th>Session</th><th>Credit Hours</th><th>GPA</th><th>CGPA</th><th>Remarks</th></tr></thead>
            <tbody>
            <?php foreach ($results as $row): ?>
                <tr>
                    <td><?= (int) $row['semester_no'] ?></td>
                    <td><?= e($row['session_label']) ?></td>
                    <td><?= (int) $row['credit_hours'] ?></td>
                    <td><?= number_format((float) $row['gpa'], 2) ?></td>
                    <td><?= number_format((float) $row['cgpa'], 2) ?></td>
                    <td><?= e($row['remarks']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($grades): ?>
        <h4>Course Grades</h4>
        <div class="table-responsive">
            <table class="table modern-table transcript-table transcript-course-table">
                <thead><tr><th>Semester</th><th>Course</th><th>Credit</th><th>Grade</th><th>Point</th></tr></thead>
                <tbody>
                <?php foreach ($grades as $grade): ?>
                    <tr>
                        <td><?= (int) $grade['semester_no'] ?></td>
                        <td><strong><?= e($grade['course_code']) ?></strong> · <?= e($grade['course_name']) ?></td>
                        <td><?= (int) $grade['credit_hours'] ?></td>
                        <td><?= e($grade['grade']) ?></td>
                        <td><?= number_format((float) $grade['grade_point'], 2) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php include __DIR__ . '/../includes/footer.php'; ?>
