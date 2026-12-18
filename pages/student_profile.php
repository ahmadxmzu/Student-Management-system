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
$journeyTermIds = array_map(static fn(array $row): int => (int) $row['id'], $results);
$journeyTermRaw = $_GET['term_filter'] ?? '';
$journeyTermFilter = $journeyTermRaw === '' ? null : filter_var($journeyTermRaw, FILTER_VALIDATE_INT);
if ($journeyTermFilter === false || ($journeyTermFilter !== null && !in_array((int) $journeyTermFilter, $journeyTermIds, true))) $journeyTermFilter = null;
$journeyResults = $journeyTermFilter === null
    ? $results
    : array_values(array_filter($results, static fn(array $row): bool => (int) $row['id'] === (int) $journeyTermFilter));
$courseStmt = db()->prepare('SELECT cg.*, sr.id AS result_id, sr.session_label FROM course_grades cg JOIN semester_results sr ON sr.id = cg.semester_result_id WHERE sr.student_id = ? ORDER BY sr.session_label, sr.semester_no, cg.course_code');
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
$previousLatest = count($results) > 1 ? $results[count($results) - 2] : null;
$journeyGpaChange = null;
$journeyCgpaChange = null;
if ($previousLatest) {
    $previousGpa = (float) $previousLatest['gpa'];
    $previousCgpa = (float) $previousLatest['cgpa'];
    $journeyGpaChange = $previousGpa != 0.0 ? (((float) $latest['gpa'] - $previousGpa) / abs($previousGpa)) * 100 : null;
    $journeyCgpaChange = $previousCgpa != 0.0 ? (((float) $latest['cgpa'] - $previousCgpa) / abs($previousCgpa)) * 100 : null;
}
$failureMetrics = course_grade_failure_metrics($id);
$pageTitle = 'Student Academic Journey';
$activePage = 'students';
include __DIR__ . '/../includes/header.php';
?>
<section class="student-profile-kpis" aria-label="Academic indicators">
    <article class="metric-card student-profile-kpi student-dashboard-kpi">
        <span class="student-kpi-icon" aria-hidden="true"><img src="/Ahmad/assets/kpi-gpa.svg?v=20261202" alt=""></span>
        <p>Latest GPA</p>
        <h3><?= $results ? gpa_health_markup((float) $latest['gpa'], 'Latest GPA') : gpa_health_markup(null, 'Latest GPA') ?></h3>
        <?php if ($journeyGpaChange !== null): ?><small class="student-kpi-change <?= $journeyGpaChange > 0 ? 'is-up' : ($journeyGpaChange < 0 ? 'is-down' : 'is-flat') ?>"><span aria-hidden="true"><?= $journeyGpaChange > 0 ? '↑' : ($journeyGpaChange < 0 ? '↓' : '→') ?></span> <?= number_format(abs($journeyGpaChange), 1) ?>% <?= $journeyGpaChange > 0 ? 'increase' : ($journeyGpaChange < 0 ? 'decrease' : 'no change') ?> from last sem</small><?php else: ?><small><?= $results ? 'No previous term to compare' : 'Awaiting results' ?></small><?php endif; ?>
    </article>
    <article class="metric-card student-profile-kpi student-dashboard-kpi">
        <span class="student-kpi-icon" aria-hidden="true"><img src="/Ahmad/assets/kpi-gpa.svg?v=20261202" alt=""></span>
        <p>Latest CGPA</p>
        <h3><?= $results ? gpa_health_markup((float) $latest['cgpa'], 'Current CGPA') : gpa_health_markup(null, 'Current CGPA') ?></h3>
        <?php if ($journeyCgpaChange !== null): ?><small class="student-kpi-change <?= $journeyCgpaChange > 0 ? 'is-up' : ($journeyCgpaChange < 0 ? 'is-down' : 'is-flat') ?>"><span aria-hidden="true"><?= $journeyCgpaChange > 0 ? '↑' : ($journeyCgpaChange < 0 ? '↓' : '→') ?></span> <?= number_format(abs($journeyCgpaChange), 1) ?>% <?= $journeyCgpaChange > 0 ? 'increase' : ($journeyCgpaChange < 0 ? 'decrease' : 'no change') ?> from last sem</small><?php else: ?><small><?= $results ? 'No previous term to compare' : 'Awaiting results' ?></small><?php endif; ?>
    </article>
    <article class="metric-card student-profile-kpi student-dashboard-kpi">
        <span class="student-kpi-icon" aria-hidden="true"><img src="/Ahmad/assets/kpi-semesters.svg?v=20261202" alt=""></span>
        <p>Semesters recorded</p>
        <h3><?= count($results) ?></h3>
        <small><?= count($results) === 1 ? 'term' : 'terms' ?></small>
    </article>
    <article class="metric-card student-profile-kpi student-dashboard-kpi">
        <span class="student-kpi-icon" aria-hidden="true"><img src="/Ahmad/assets/admin-kpi-failure.png" alt=""></span>
        <p>Recorded F grades</p>
        <h3><?= $failureMetrics['total_failed_courses'] === null ? '—' : (int) $failureMetrics['total_failed_courses'] ?></h3>
        <small><?= (int) $failureMetrics['semesters_with_course_grades'] ?> semesters with course grades</small>
    </article>
</section>

<div class="journey-overview <?= $journeyTermFilter !== null ? 'journey-overview--filtered' : '' ?>">
    <form method="get" action="/Ahmad/pages/student_profile.php" class="student-journey-filters" aria-label="Filter semester records">
        <input type="hidden" name="id" value="<?= (int) $id ?>">
        <div class="journey-term-filter-field">
            <label for="journeyTermFilter" class="form-label">SESSION / SEMESTER:</label>
            <select id="journeyTermFilter" name="term_filter" class="form-select">
                <option value="">All sessions / semesters</option>
                <?php foreach ($results as $termOption): ?>
                    <option value="<?= (int) $termOption['id'] ?>" <?= $journeyTermFilter !== null && (int) $journeyTermFilter === (int) $termOption['id'] ? 'selected' : '' ?>><?= e($termOption['session_label']) ?> / <?= (int) $termOption['semester_no'] ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-primary" type="submit">View</button>
        </div>
    </form>
    <div class="journey-chart-column">
        <div class="glass-card chart-card student-trajectory-card">
            <div class="section-heading">
                <div>
                    <p class="eyebrow">GPA history</p>
                    <h3>Learning Trajectory</h3>
                </div>
            </div>
            <?php if ($results): ?><div class="advisor-chart-frame advisor-gpa-trend-frame student-gpa-chart-frame"><canvas id="studentGpaChart" height="300" role="img" aria-label="GPA history by academic term" data-label-prefix=""
                data-labels='<?= e(json_encode(array_map(static fn(array $row): string => substr($row['session_label'], 2, 2) . '/' . substr($row['session_label'], 7, 2) . ' S' . $row['semester_no'], $results))) ?>'
                data-values='<?= e(json_encode(array_column($results, 'gpa'))) ?>'></canvas></div>
            <?php else: ?><div class="journey-empty"><strong>No results recorded yet.</strong></div><?php endif; ?>
        </div>
    </div>
    <?php if ($journeyTermFilter === null): ?>
        <section class="glass-card detailed-journey journey-summary-panel" aria-labelledby="journeyTimelineTitle">
            <div class="section-heading journey-section-heading">
                <div><h3 id="journeyTimelineTitle">Semester-by-semester record</h3></div>
                <span class="journey-count"><?= count($journeyResults) ?> semesters</span>
            </div>
            <?php if (!$results): ?>
                <div class="journey-empty"><strong>No semester results have been recorded yet.</strong><p>Your academic journey will appear here after your first result is added.</p></div>
            <?php else: ?>
                <div class="table-responsive journey-history-table-wrap">
                    <table class="table modern-table journey-history-table journey-summary-table no-sort">
                        <thead><tr><th>Session</th><th>Semester</th><th>GPA</th><th>CGPA</th><th>Credits</th><th>Failed courses</th></tr></thead>
                        <tbody>
                        <?php foreach ($journeyResults as $row):
                            $resultId = (int) $row['id'];
                            $failedCount = array_key_exists($resultId, $coursesBySemester)
                                ? (int) ($failedBySemester[$resultId] ?? 0)
                                : ($row['failed_courses'] === null ? null : (int) $row['failed_courses']);
                        ?>
                            <tr>
                                <td><?= e($row['session_label']) ?></td>
                                <td><?= (int) $row['semester_no'] ?></td>
                                <td><?= gpa_health_markup((float) $row['gpa'], 'Semester GPA') ?></td>
                                <td><?= gpa_health_markup((float) $row['cgpa'], 'CGPA') ?></td>
                                <td><?= (int) $row['credit_hours'] ?></td>
                                <td><?= $failedCount === null ? 'Not recorded' : $failedCount ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
    <?php if ($journeyTermFilter !== null): ?>
        <?php $selectedTerm = $journeyResults[0] ?? null; $selectedCourses = $selectedTerm ? ($coursesBySemester[(int) $selectedTerm['id']] ?? []) : []; ?>
            <section class="glass-card detailed-journey journey-expanded-courses" aria-labelledby="journeyCoursesTitle">
                <?php if ($selectedTerm && $selectedCourses): ?>
                    <div class="journey-expanded-heading">
                        <h3 id="journeyCoursesTitle">Course grades · <?= e($selectedTerm['session_label']) ?> / Semester <?= (int) $selectedTerm['semester_no'] ?></h3>
                        <span><?= count($selectedCourses) ?> courses</span>
                    </div>
                    <div class="journey-selected-term" aria-label="Selected semester summary">
                        <span>Semester GPA <b><?= number_format((float) $selectedTerm['gpa'], 2) ?></b></span>
                        <span>CGPA <b><?= number_format((float) $selectedTerm['cgpa'], 2) ?></b></span>
                        <span>Credits <b><?= (int) $selectedTerm['credit_hours'] ?></b></span>
                    </div>
                    <div class="table-responsive journey-history-table-wrap">
                        <table class="table modern-table journey-history-table journey-course-table no-sort">
                            <thead><tr><th>Course code</th><th>Course name</th><th>Credits</th><th>Grade</th><th>Grade point</th></tr></thead>
                            <tbody>
                            <?php foreach ($selectedCourses as $course): ?>
                                <tr><td><strong><?= e($course['course_code']) ?></strong></td><td><?= e($course['course_name']) ?></td><td><?= (int) $course['credit_hours'] ?></td><td class="academic-grade-cell"><span class="academic-grade-value"><?= e($course['grade']) ?></span></td><td><?= number_format((float) $course['grade_point'], 2) ?></td></tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <h3 id="journeyCoursesTitle">Course grades</h3>
                    <div class="journey-empty"><strong>No course grades are recorded for this semester.</strong><p>Select another session / semester to view its courses.</p></div>
                <?php endif; ?>
            </section>
    <?php endif; ?>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
