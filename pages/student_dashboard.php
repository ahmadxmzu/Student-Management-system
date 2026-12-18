<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_role(['Student']);

$id = current_student_id();
if (!$id) {
    $_SESSION = [];
    session_destroy();
    redirect('/Ahmad/login.php');
}

$stmt = db()->prepare('SELECT * FROM students WHERE id = ?');
$stmt->execute([$id]);
$student = $stmt->fetch();

if (!$student) {
    $_SESSION = [];
    session_destroy();
    redirect('/Ahmad/login.php');
}

$resultsStmt = db()->prepare('SELECT * FROM semester_results WHERE student_id = ? ORDER BY session_label, semester_no, id');
$resultsStmt->execute([$id]);
$results = $resultsStmt->fetchAll();
$hasResults = count($results) > 0;
$latest = end($results) ?: ['gpa' => 0, 'cgpa' => 0, 'failed_courses' => 0, 'semester_no' => 0];
$previous = count($results) > 1 ? $results[count($results) - 2] : $latest;
$regression = performance_regression((int) $id);
$risk = risk_label((float) $latest['cgpa'], (float) $regression['slope'], count($results));
$hasPreviousSemester = count($results) > 1;
$momentum = $hasPreviousSemester ? (float) $latest['gpa'] - (float) $previous['gpa'] : null;
$gpaChangePercent = null;
$cgpaChangePercent = null;
if ($hasPreviousSemester) {
    $previousGpa = (float) $previous['gpa'];
    $previousCgpa = (float) $previous['cgpa'];
    $gpaChangePercent = $previousGpa != 0.0 ? (((float) $latest['gpa'] - $previousGpa) / abs($previousGpa)) * 100 : null;
    $cgpaChangePercent = $previousCgpa != 0.0 ? (((float) $latest['cgpa'] - $previousCgpa) / abs($previousCgpa)) * 100 : null;
}
$completedCredits = array_sum(array_map(fn ($row) => (int) $row['credit_hours'], $results));
$latestTerm = $hasResults ? $latest : null;
$latestFailedCourses = $latestTerm && $latestTerm['failed_courses'] !== null
    ? (int) $latestTerm['failed_courses']
    : null;
if ($latestTerm) {
    $latestCourseStats = db()->prepare('SELECT COUNT(*) AS course_count, COALESCE(SUM(CASE WHEN grade_point <= 0 THEN 1 ELSE 0 END), 0) AS failed_count FROM course_grades WHERE semester_result_id = ?');
    $latestCourseStats->execute([(int) $latestTerm['id']]);
    $courseStats = $latestCourseStats->fetch();
    if ((int) ($courseStats['course_count'] ?? 0) > 0) {
        $latestFailedCourses = (int) $courseStats['failed_count'];
    }
}
$pageTitle = 'Student Dashboard';
$activePage = 'dashboard';
include __DIR__ . '/../includes/header.php';
?>
<div class="row g-3 mb-4 student-dashboard-kpis">
    <div class="col-sm-6 col-xl-3">
        <div class="metric-card glass-card student-dashboard-kpi">
            <span class="student-kpi-icon" aria-hidden="true"><img src="/Ahmad/assets/kpi-gpa.svg?v=20261202" alt=""></span>
            <p>Latest semester GPA</p>
            <div class="student-kpi-value-line">
                <h3 class="student-kpi-health-value"><?= $hasResults ? gpa_health_markup((float) $latest['gpa'], 'Latest semester GPA') : '<span class="gpa-health gpa-health-unavailable">Awaiting results</span>' ?></h3>
                <?php if ($gpaChangePercent !== null): ?><small class="student-kpi-change <?= $gpaChangePercent > 0 ? 'is-up' : ($gpaChangePercent < 0 ? 'is-down' : 'is-flat') ?>"><span aria-hidden="true"><?= $gpaChangePercent > 0 ? '↑' : ($gpaChangePercent < 0 ? '↓' : '→') ?></span> <?= number_format(abs($gpaChangePercent), 1) ?>% <?= $gpaChangePercent > 0 ? 'increase' : ($gpaChangePercent < 0 ? 'decrease' : 'no change') ?> from last sem</small><?php endif; ?>
            </div>
            <small><?= $hasResults ? e($latest['session_label']) . ' | Semester ' . (int) $latest['semester_no'] : 'No semester results recorded' ?></small>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="metric-card glass-card student-dashboard-kpi">
            <span class="student-kpi-icon" aria-hidden="true"><img src="/Ahmad/assets/kpi-gpa.svg?v=20261202" alt=""></span>
            <p>Cumulative GPA</p>
            <div class="student-kpi-value-line">
                <h3 class="student-kpi-health-value"><?= $hasResults ? gpa_health_markup((float) $latest['cgpa'], 'Cumulative GPA') : '<span class="gpa-health gpa-health-unavailable">Awaiting results</span>' ?></h3>
                <?php if ($cgpaChangePercent !== null): ?><small class="student-kpi-change <?= $cgpaChangePercent > 0 ? 'is-up' : ($cgpaChangePercent < 0 ? 'is-down' : 'is-flat') ?>"><span aria-hidden="true"><?= $cgpaChangePercent > 0 ? '↑' : ($cgpaChangePercent < 0 ? '↓' : '→') ?></span> <?= number_format(abs($cgpaChangePercent), 1) ?>% <?= $cgpaChangePercent > 0 ? 'increase' : ($cgpaChangePercent < 0 ? 'decrease' : 'no change') ?> from last sem</small><?php endif; ?>
            </div>
            <small>Overall academic average</small>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="metric-card glass-card student-dashboard-kpi">
            <span class="student-kpi-icon" aria-hidden="true"><img src="/Ahmad/assets/kpi-semesters.svg?v=20261202" alt=""></span>
            <p>Semesters recorded</p>
            <h3><?= count($results) ?></h3>
            <small><?= (int) $completedCredits ?> credit hours recorded</small>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="metric-card glass-card student-dashboard-kpi student-dashboard-risk-kpi">
            <span class="student-kpi-icon student-kpi-risk-icon" aria-hidden="true"><img src="/Ahmad/assets/nav-risk.png?v=20261202" alt=""></span>
            <p>Risk status</p>
            <h3 class="risk-value risk-value-<?= e(risk_class($risk)) ?>"><?= risk_icon_markup($risk) ?><span><?= e($risk) ?></span></h3>
            <small><?= !$hasResults ? 'Awaiting results' : ($risk === 'Inconclusive' ? 'More semester history is needed to assess risk' : 'Based on your GPA and semester trend') ?></small>
        </div>
    </div>
</div>

<div class="row g-3 student-dashboard-overview">
    <div class="col-xl-4">
        <div class="glass-card chart-card student-dashboard-chart">
            <div class="chart-card-header">
                <div>
                    <h3>Semester GPA trend</h3>
                    <p class="student-chart-caption"><?= $hasPreviousSemester ? 'Compare your GPA across recorded semesters.' : 'Your semester-by-semester performance.' ?></p>
                </div>
                <?php if ($hasResults): ?><span class="student-term-count"><?= count($results) ?> <?= count($results) === 1 ? 'term' : 'terms' ?></span><?php endif; ?>
            </div>
            <?php if ($hasResults && $hasPreviousSemester): ?><div class="advisor-chart-frame advisor-gpa-trend-frame student-gpa-chart-frame">
                <canvas id="studentGpaChart" height="300" role="img" aria-label="Personal GPA by academic term" data-label-prefix=""
                    data-labels='<?= e(json_encode(array_map(static fn(array $row): string => substr($row['session_label'], 2, 2) . '/' . substr($row['session_label'], 7, 2) . ' S' . $row['semester_no'], $results))) ?>'
                    data-values='<?= e(json_encode(array_column($results, 'gpa'))) ?>'></canvas>
            </div><?php elseif ($hasResults): ?><div class="student-single-term-state">
                <span class="student-single-term-label">Semester GPA</span>
                <?= gpa_health_markup((float) $latest['gpa'], 'Latest GPA') ?>
                <span class="student-single-term-session"><?= e($latest['session_label']) ?> | Semester <?= (int) $latest['semester_no'] ?></span>
                <p>Your trend will appear after another semester result is recorded.</p>
            </div><?php else: ?><div class="journey-empty"><strong>Your GPA trend will appear here.</strong><p>There are no semester results in your record yet.</p></div><?php endif; ?>
        </div>
    </div>
    <div class="col-xl-8">
        <section class="glass-card student-latest-term" aria-labelledby="studentLatestTermTitle">
            <div class="section-heading"><h3 id="studentLatestTermTitle">Latest academic term</h3></div>
            <?php if ($latestTerm): ?>
                <div class="table-responsive student-latest-term-table-wrap">
                    <table class="table modern-table student-latest-term-table no-sort">
                        <thead><tr><th>Session</th><th>Semester</th><th>Credits</th><th>Failed courses</th><th>Semester GPA</th><th>CGPA</th></tr></thead>
                        <tbody>
                            <tr>
                                <td><?= e($latestTerm['session_label']) ?></td>
                                <td><?= (int) $latestTerm['semester_no'] ?></td>
                                <td><?= (int) $latestTerm['credit_hours'] ?></td>
                                <td><?= $latestFailedCourses === null ? 'Not recorded' : $latestFailedCourses ?></td>
                                <td><?= gpa_health_markup((float) $latestTerm['gpa'], 'Semester GPA') ?></td>
                                <td><?= gpa_health_markup((float) $latestTerm['cgpa'], 'CGPA') ?></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="journey-empty"><strong>No results recorded yet.</strong></div>
            <?php endif; ?>
            <div class="student-dashboard-actions">
                <a class="btn btn-primary" href="/Ahmad/pages/student_performance.php">Course Performance</a>
                <a class="btn btn-light" href="/Ahmad/pages/transcript.php?id=<?= (int) $id ?>">Transcript</a>
            </div>
        </section>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
