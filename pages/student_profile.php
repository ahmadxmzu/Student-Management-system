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
$courseStmt = db()->prepare('SELECT cg.*, sr.id AS result_id FROM course_grades cg JOIN semester_results sr ON sr.id = cg.semester_result_id WHERE sr.student_id = ? ORDER BY sr.semester_no, cg.course_code');
$courseStmt->execute([$id]);
$coursesBySemester = [];
$failedBySemester = [];
foreach ($courseStmt->fetchAll() as $course) {
    $resultId = (int) $course['result_id'];
    $coursesBySemester[$resultId][] = $course;
    if (!isset($failedBySemester[$resultId])) $failedBySemester[$resultId] = 0;
    if ((float) $course['grade_point'] <= 0.0) $failedBySemester[$resultId]++;
}
$latest = end($results) ?: ['gpa' => 0, 'failed_courses' => 0, 'cgpa' => 0];
$failureMetrics = course_grade_failure_metrics($id);
$regression = performance_regression((int) $id);
$risk = risk_label((float) $latest['cgpa'], (float) $regression['slope'], count($results));

$pageTitle = 'Student Academic Journey';
$activePage = 'students';
include __DIR__ . '/../includes/header.php';
?>
<div class="profile-hero glass-card">
    <div class="student-cell">
        <span class="avatar large student-profile-avatar" aria-hidden="true"><img src="/Ahmad/assets/nav-students-profile.svg" alt=""></span>
        <div>
            <p class="eyebrow mb-1"><?= e($student['matric_no']) ?></p>
            <h2><?= e($student['name']) ?></h2>
            <p class="mb-0"><?= e($student['programme']) ?> · <?= e($student['faculty']) ?></p>
            <div class="student-risk-status">
                <span class="risk-status-label">Risk status</span>
                <span class="badge risk-badge risk-badge-<?= e(strtolower(str_replace(' ', '-', $risk))) ?>"><?= e($risk) ?></span>
                <?php if ($risk === 'Inconclusive'): ?><small>At least three recorded semesters are needed for classification.</small><?php endif; ?>
            </div>
        </div>
    </div>
    <div class="profile-actions">
        <?php if (current_user()['role'] === 'Admin'): ?>
            <a href="/Ahmad/pages/student_form.php?id=<?= $id ?>" class="btn btn-edit">Edit Profile</a>
        <?php endif; ?>
        <a href="/Ahmad/pages/transcript.php?id=<?= $id ?>" class="btn btn-primary student-profile-transcript">View Transcript</a>
    </div>
</div>

<section class="student-profile-kpis" aria-label="Academic indicators">
    <article class="metric-card student-profile-kpi">
        <p>Latest GPA</p>
        <h3><?= number_format((float) $latest['gpa'], 2) ?></h3>
        <small>CGPA <?= number_format((float) $latest['cgpa'], 2) ?></small>
    </article>
    <article class="metric-card student-profile-kpi">
        <p>Semesters recorded</p>
        <h3><?= count($results) ?></h3>
        <small>Academic terms in this history</small>
    </article>
    <article class="metric-card student-profile-kpi">
        <p>Recorded F grades</p>
        <h3><?= $failureMetrics['total_failed_courses'] === null ? '—' : (int) $failureMetrics['total_failed_courses'] ?></h3>
        <small>Course-grade detail for <?= (int) $failureMetrics['semesters_with_course_grades'] ?> of <?= count($results) ?> semesters</small>
    </article>
</section>

<div class="row g-4 mt-1 journey-overview">
    <div class="col-12">
        <div class="glass-card chart-card student-trajectory-card">
            <div class="section-heading">
                <div>
                    <p class="eyebrow">GPA history</p>
                    <h3>Learning Trajectory</h3>
                </div>
            </div>
            <canvas id="studentGpaChart" height="130"
                data-labels='<?= e(json_encode(array_column($results, 'session_label'))) ?>'
                data-values='<?= e(json_encode(array_column($results, 'gpa'))) ?>'></canvas>
        </div>
    </div>
</div>

<section class="glass-card detailed-journey mt-4" aria-labelledby="journeyTimelineTitle">
    <div class="section-heading journey-section-heading">
        <div><p class="eyebrow">My Academic Journey</p><h3 id="journeyTimelineTitle">Semester-by-semester record</h3><p>Review the results and course grades recorded for each semester.</p></div>
        <span class="journey-count"><?= count($results) ?> <?= count($results) === 1 ? 'semester' : 'semesters' ?> recorded</span>
    </div>
    <?php if (!$results): ?>
        <div class="journey-empty"><strong>No semester results have been recorded yet.</strong><p>Your academic journey will appear here after your first result is added.</p></div>
    <?php else: ?>
        <div class="detailed-timeline">
            <?php $previousGpa = null; foreach ($results as $row):
                $semesterCourses = $coursesBySemester[(int) $row['id']] ?? [];
                $gpaChange = $previousGpa === null ? null : (float) $row['gpa'] - $previousGpa;
            ?>
                <article class="journey-term">
                    <div class="journey-term-marker" aria-hidden="true"></div>
                    <div class="journey-term-body">
                        <header class="journey-term-header">
                            <div><p class="eyebrow">Semester <?= (int) $row['semester_no'] ?></p><h4><?= e($row['session_label']) ?></h4></div>
                            <?php if ($gpaChange !== null): ?><span class="journey-change <?= $gpaChange >= 0 ? 'positive' : 'negative' ?>"><?= $gpaChange >= 0 ? '+' : '' ?><?= number_format($gpaChange, 2) ?> GPA change</span><?php else: ?><span class="journey-change neutral">First recorded semester</span><?php endif; ?>
                        </header>
                        <div class="journey-term-stats">
                            <div><span>Semester GPA</span><strong><?= number_format((float) $row['gpa'], 2) ?></strong></div>
                            <div><span>Cumulative GPA</span><strong><?= number_format((float) $row['cgpa'], 2) ?></strong></div>
                            <div><span>Credits</span><strong><?= (int) $row['credit_hours'] ?></strong></div>
                            <div><span>F grades</span><strong><?= array_key_exists((int) $row['id'], $coursesBySemester) ? (int) ($failedBySemester[(int) $row['id']] ?? 0) : '—' ?></strong></div>
                        </div>
                        <?php if (!empty($row['remarks'])): ?><p class="journey-remarks"><strong>Advisor note</strong><?= e($row['remarks']) ?></p><?php endif; ?>
                        <?php if ($semesterCourses): ?>
                            <details class="journey-courses">
                                <summary><?= count($semesterCourses) ?> course <?= count($semesterCourses) === 1 ? 'result' : 'results' ?></summary>
                                <div class="table-responsive"><table class="table modern-table"><thead><tr><th>Course</th><th>Credits</th><th>Grade</th><th>Grade point</th></tr></thead><tbody>
                                    <?php foreach ($semesterCourses as $course): ?><tr><td><strong><?= e($course['course_code']) ?></strong><small><?= e($course['course_name']) ?></small></td><td><?= (int) $course['credit_hours'] ?></td><td><?= e($course['grade']) ?></td><td><?= number_format((float) $course['grade_point'], 2) ?></td></tr><?php endforeach; ?>
                                </tbody></table></div>
                            </details>
                        <?php else: ?>
                            <p class="journey-no-courses">Course-level grades have not been entered for this semester.</p>
                        <?php endif; ?>
                    </div>
                </article>
            <?php $previousGpa = (float) $row['gpa']; endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php include __DIR__ . '/../includes/footer.php'; ?>
