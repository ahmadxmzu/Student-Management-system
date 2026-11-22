<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_role(['Admin', 'Academic Advisor']);

$analyticsSection = (string) ($_GET['section'] ?? 'overview');
if (!in_array($analyticsSection, ['overview', 'trends'], true)) $analyticsSection = 'overview';
$pageTitle = $analyticsSection === 'trends' ? 'Performance Trends' : 'Analytics Overview';
$activePage = 'analytics';
$metrics = dashboard_metrics();
$gradeStatsJoin = 'LEFT JOIN (SELECT semester_result_id, COUNT(*) AS course_rows, SUM(CASE WHEN grade_point <= 0 THEN 1 ELSE 0 END) AS failure_count FROM course_grades GROUP BY semester_result_id) grade_stats ON grade_stats.semester_result_id = sr.id';
if (current_user()['role'] === 'Academic Advisor') {
    $trendStmt = db()->prepare('SELECT sr.semester_no, ROUND(AVG(sr.gpa), 2) AS avg_gpa, COALESCE(ROUND(100 * STDDEV_POP(sr.gpa) / NULLIF(AVG(sr.gpa), 0), 2), 0) AS variability, SUM(COALESCE(grade_stats.failure_count, 0)) AS failures, COUNT(sr.id) AS semester_results, SUM(CASE WHEN grade_stats.course_rows > 0 THEN 1 ELSE 0 END) AS graded_semester_results FROM semester_results sr JOIN advisor_student_assignments asa ON asa.student_id = sr.student_id ' . $gradeStatsJoin . ' WHERE asa.advisor_user_id = ? GROUP BY sr.semester_no ORDER BY sr.semester_no');
    $trendStmt->execute([(int) current_user()['id']]);
    $programmeStmt = db()->prepare('SELECT s.programme, ROUND(AVG(sr.gpa), 2) AS avg_gpa FROM semester_results sr JOIN students s ON s.id = sr.student_id JOIN advisor_student_assignments asa ON asa.student_id = s.id WHERE asa.advisor_user_id = ? GROUP BY s.programme ORDER BY avg_gpa DESC');
    $programmeStmt->execute([(int) current_user()['id']]);
    $trendRows = $trendStmt->fetchAll();
    $programmes = $programmeStmt->fetchAll();
} else {
    $trendRows = db()->query('SELECT sr.semester_no, ROUND(AVG(sr.gpa), 2) AS avg_gpa, COALESCE(ROUND(100 * STDDEV_POP(sr.gpa) / NULLIF(AVG(sr.gpa), 0), 2), 0) AS variability, SUM(COALESCE(grade_stats.failure_count, 0)) AS failures, COUNT(sr.id) AS semester_results, SUM(CASE WHEN grade_stats.course_rows > 0 THEN 1 ELSE 0 END) AS graded_semester_results FROM semester_results sr ' . $gradeStatsJoin . ' GROUP BY sr.semester_no ORDER BY sr.semester_no')->fetchAll();
    $programmes = db()->query('SELECT s.programme, ROUND(AVG(sr.gpa), 2) AS avg_gpa FROM semester_results sr JOIN students s ON s.id = sr.student_id GROUP BY s.programme ORDER BY avg_gpa DESC')->fetchAll();
}
$gradedSemesterResults = array_sum(array_map('intval', array_column($trendRows, 'graded_semester_results')));
$allSemesterResults = array_sum(array_map('intval', array_column($trendRows, 'semester_results')));

include __DIR__ . '/../includes/header.php';
?>
<div class="section-heading mb-4">
    <div>
        <p class="eyebrow">Academic performance</p>
        <h2><?= e($pageTitle) ?></h2>
        <p class="dashboard-intro">A clear view of student outcomes across recorded semesters.</p>
    </div>
    <a class="chart-pill" href="/Ahmad/pages/risk.php?section=levels">Open Risk Radar</a>
</div>

<?php if ($analyticsSection === 'overview'): ?>
<div class="row g-3 mb-4 analytics-metrics">
    <div class="col-sm-6 col-xl-3"><div class="metric-card glass-card dashboard-stat stat-academic"><p>Average GPA</p><h3><?= number_format((float) $metrics['average_gpa'], 2) ?><small> / 4.00</small></h3></div></div>
    <div class="col-sm-6 col-xl-3"><div class="metric-card glass-card dashboard-stat stat-students"><p>Students</p><h3><?= (int) $metrics['total_students'] ?></h3></div></div>
    <div class="col-sm-6 col-xl-3"><div class="metric-card glass-card dashboard-stat stat-risk"><p>Students at risk</p><h3><?= (int) $metrics['at_risk'] ?></h3></div></div>
    <div class="col-sm-6 col-xl-3"><div class="metric-card glass-card dashboard-stat stat-semester"><p>Semesters recorded</p><h3><?= count($trendRows) ?></h3></div></div>
</div>
<div class="row g-4">
    <div class="col-xl-8">
        <div class="glass-card chart-card chart-card-featured">
            <div class="chart-card-header"><div><p class="eyebrow">Semester overview</p><h3>Average GPA</h3><small class="chart-subtitle">Average GPA across recorded semesters.</small></div><span class="chart-pill">Scale 0–4</span></div>
            <div class="chart-canvas-shell chart-line-shell"><canvas id="gpaTrendChart" height="240" data-labels='<?= e(json_encode(array_column($trendRows, 'semester_no'))) ?>' data-values='<?= e(json_encode(array_column($trendRows, 'avg_gpa'))) ?>'></canvas></div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="glass-card chart-card">
            <div class="chart-card-header"><div><p class="eyebrow">Risk distribution</p><h3>Student risk levels</h3><small class="chart-subtitle">Current classifications across the student body.</small></div></div>
            <div class="chart-canvas-shell chart-donut-shell"><canvas id="riskDistributionChart" height="240" data-values='<?= e(json_encode(array_values($metrics['distribution']))) ?>'></canvas></div>
            <a class="panel-text-link" href="/Ahmad/pages/risk.php?section=levels">Review risk levels</a>
        </div>
    </div>
</div>
<?php else: ?>
<div class="glass-card chart-card chart-card-featured">
    <div class="chart-card-header"><div><p class="eyebrow">Longitudinal view</p><h3>GPA Growth Indicator</h3><small class="chart-subtitle">Average semester GPA trend across recorded academic history.</small></div><span class="chart-pill">Line trend</span></div>
    <div class="chart-canvas-shell chart-line-shell"><canvas id="gpaTrendChart" height="260" data-labels='<?= e(json_encode(array_column($trendRows, 'semester_no'))) ?>' data-values='<?= e(json_encode(array_column($trendRows, 'avg_gpa'))) ?>'></canvas></div>
</div>
<div class="row g-4 mt-1">
    <div class="col-xl-6"><div class="glass-card chart-card"><div class="chart-card-header"><div><p class="eyebrow">Failure frequency</p><h3>Failed Courses by Semester</h3><small class="chart-subtitle">Counts grade-point 0.00 course rows. Course-grade coverage: <?= $gradedSemesterResults ?> of <?= $allSemesterResults ?> semester records.</small></div><span class="chart-pill chart-pill-warning">From course grades</span></div><div class="chart-canvas-shell"><canvas id="failureChart" height="250" data-labels='<?= e(json_encode(array_column($trendRows, 'semester_no'))) ?>' data-values='<?= e(json_encode(array_column($trendRows, 'failures'))) ?>'></canvas></div></div></div>
    <div class="col-xl-6"><div class="glass-card chart-card"><div class="chart-card-header"><div><p class="eyebrow">Performance variability</p><h3>GPA Coefficient of Variation</h3><small class="chart-subtitle">Cohort GPA standard deviation relative to mean GPA for each semester.</small></div><span class="chart-pill chart-pill-neutral">CV · percent</span></div><div class="chart-canvas-shell"><canvas id="variabilityChart" height="250" data-labels='<?= e(json_encode(array_column($trendRows, 'semester_no'))) ?>' data-values='<?= e(json_encode(array_column($trendRows, 'variability'))) ?>'></canvas></div></div></div>
</div>
<div class="glass-card mt-4 programme-summary">
    <div class="section-heading"><div><p class="eyebrow">Programme comparison</p><h3>Average GPA by Programme</h3></div></div>
    <?php if (!$programmes): ?><p class="risk-empty-state">No programme results are available yet.</p><?php endif; ?>
    <div class="row g-3">
        <?php foreach ($programmes as $programme): ?>
            <div class="col-lg-6"><div class="heat-row"><span><?= e($programme['programme']) ?></span><div class="progress slim"><div class="progress-bar" style="width: <?= min(100, ((float) $programme['avg_gpa'] / 4) * 100) ?>%"></div></div><strong><?= number_format((float) $programme['avg_gpa'], 2) ?></strong></div></div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
