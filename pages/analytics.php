<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_role(['Admin', 'Academic Advisor']);

$analyticsSection = 'trends';
$pageTitle = 'Performance Trends';
$activePage = 'analytics';
$metrics = dashboard_metrics();
$gradeStatsJoin = 'LEFT JOIN (SELECT semester_result_id, COUNT(*) AS course_rows, SUM(CASE WHEN grade_point <= 0 THEN 1 ELSE 0 END) AS failure_count FROM course_grades GROUP BY semester_result_id) grade_stats ON grade_stats.semester_result_id = sr.id';
if (current_user()['role'] === 'Academic Advisor') {
    $trendStmt = db()->prepare('SELECT sr.semester_no, ROUND(AVG(sr.gpa), 2) AS avg_gpa, COALESCE(ROUND(100 * STDDEV_POP(sr.gpa) / NULLIF(AVG(sr.gpa), 0), 2), 0) AS variability, SUM(COALESCE(grade_stats.failure_count, 0)) AS failures, COUNT(sr.id) AS semester_results, SUM(CASE WHEN grade_stats.course_rows > 0 THEN 1 ELSE 0 END) AS graded_semester_results FROM semester_results sr JOIN advisor_student_assignments asa ON asa.student_id = sr.student_id ' . $gradeStatsJoin . ' WHERE asa.advisor_user_id = ? GROUP BY sr.semester_no ORDER BY sr.semester_no');
    $trendStmt->execute([(int) current_user()['id']]);
    $programmeStmt = db()->prepare("SELECT s.programme, COALESCE(NULLIF(f.faculty_name, ''), NULLIF(s.faculty, ''), 'Faculty not assigned') AS faculty, ROUND(AVG(sr.gpa), 2) AS avg_gpa FROM semester_results sr JOIN students s ON s.id = sr.student_id LEFT JOIN faculties f ON f.id = s.faculty_id JOIN advisor_student_assignments asa ON asa.student_id = s.id WHERE asa.advisor_user_id = ? GROUP BY s.programme, COALESCE(NULLIF(f.faculty_name, ''), NULLIF(s.faculty, ''), 'Faculty not assigned') ORDER BY faculty, s.programme");
    $programmeStmt->execute([(int) current_user()['id']]);
    $facultyGpaStmt = db()->prepare('SELECT f.faculty_name AS faculty, ROUND(AVG(sr.gpa), 2) AS avg_gpa FROM faculties f LEFT JOIN students s ON s.faculty_id = f.id LEFT JOIN advisor_student_assignments asa ON asa.student_id = s.id AND asa.advisor_user_id = ? LEFT JOIN semester_results sr ON sr.student_id = s.id AND asa.student_id IS NOT NULL GROUP BY f.id, f.faculty_name ORDER BY f.faculty_name');
    $facultyGpaStmt->execute([(int) current_user()['id']]);
    $trendRows = $trendStmt->fetchAll();
    $programmes = $programmeStmt->fetchAll();
    $facultyGpas = $facultyGpaStmt->fetchAll();
} else {
    $trendRows = db()->query('SELECT sr.semester_no, ROUND(AVG(sr.gpa), 2) AS avg_gpa, COALESCE(ROUND(100 * STDDEV_POP(sr.gpa) / NULLIF(AVG(sr.gpa), 0), 2), 0) AS variability, SUM(COALESCE(grade_stats.failure_count, 0)) AS failures, COUNT(sr.id) AS semester_results, SUM(CASE WHEN grade_stats.course_rows > 0 THEN 1 ELSE 0 END) AS graded_semester_results FROM semester_results sr ' . $gradeStatsJoin . ' GROUP BY sr.semester_no ORDER BY sr.semester_no')->fetchAll();
    $programmes = db()->query("SELECT s.programme, COALESCE(NULLIF(f.faculty_name, ''), NULLIF(s.faculty, ''), 'Faculty not assigned') AS faculty, ROUND(AVG(sr.gpa), 2) AS avg_gpa FROM semester_results sr JOIN students s ON s.id = sr.student_id LEFT JOIN faculties f ON f.id = s.faculty_id GROUP BY s.programme, COALESCE(NULLIF(f.faculty_name, ''), NULLIF(s.faculty, ''), 'Faculty not assigned') ORDER BY faculty, s.programme")->fetchAll();
    $facultyGpas = db()->query('SELECT f.faculty_name AS faculty, ROUND(AVG(sr.gpa), 2) AS avg_gpa FROM faculties f LEFT JOIN students s ON s.faculty_id = f.id LEFT JOIN semester_results sr ON sr.student_id = s.id GROUP BY f.id, f.faculty_name ORDER BY f.faculty_name')->fetchAll();
}
$selectedProgramme = trim((string) ($_GET['programme'] ?? ''));
$programmeNames = array_column($programmes, 'programme');
if (!in_array($selectedProgramme, $programmeNames, true)) $selectedProgramme = (string) ($programmeNames[0] ?? '');
$programmeTrendRows = [];
if ($analyticsSection === 'trends' && $selectedProgramme !== '') {
    if (current_user()['role'] === 'Academic Advisor') {
        $programmeTrendStmt = db()->prepare('SELECT sr.session_label, sr.semester_no, ROUND(AVG(sr.gpa), 2) AS avg_gpa FROM semester_results sr JOIN students s ON s.id = sr.student_id JOIN advisor_student_assignments asa ON asa.student_id = s.id WHERE asa.advisor_user_id = ? AND s.programme = ? GROUP BY sr.session_label, sr.semester_no ORDER BY sr.session_label, sr.semester_no');
        $programmeTrendStmt->execute([(int) current_user()['id'], $selectedProgramme]);
    } else {
        $programmeTrendStmt = db()->prepare('SELECT sr.session_label, sr.semester_no, ROUND(AVG(sr.gpa), 2) AS avg_gpa FROM semester_results sr JOIN students s ON s.id = sr.student_id WHERE s.programme = ? GROUP BY sr.session_label, sr.semester_no ORDER BY sr.session_label, sr.semester_no');
        $programmeTrendStmt->execute([$selectedProgramme]);
    }
    $programmeTrendRows = $programmeTrendStmt->fetchAll();
}
$gradedSemesterResults = array_sum(array_map('intval', array_column($trendRows, 'graded_semester_results')));
$allSemesterResults = array_sum(array_map('intval', array_column($trendRows, 'semester_results')));

include __DIR__ . '/../includes/header.php';
?>
<div class="glass-card programme-summary analytics-programme-kpis">
    <div class="section-heading"><div><h3>Average GPA by Faculty</h3></div></div>
    <?php if (!$facultyGpas): ?><p class="risk-empty-state">No faculty results are available yet.</p><?php endif; ?>
    <div class="faculty-gpa-kpi-grid">
        <?php foreach ($facultyGpas as $facultyGpa): ?>
            <article class="programme-gpa-kpi"><h4><?= e($facultyGpa['faculty']) ?></h4><?php if ($facultyGpa['avg_gpa'] !== null): ?><strong><?= number_format((float) $facultyGpa['avg_gpa'], 2) ?><small>/ 4.00</small></strong><div class="progress slim" role="progressbar" aria-label="Average GPA for <?= e($facultyGpa['faculty']) ?>" aria-valuemin="0" aria-valuemax="4" aria-valuenow="<?= e((string) $facultyGpa['avg_gpa']) ?>"><div class="progress-bar" style="width: <?= min(100, ((float) $facultyGpa['avg_gpa'] / 4) * 100) ?>%"></div></div><?php else: ?><span class="faculty-no-gpa">No GPA data</span><?php endif; ?></article>
        <?php endforeach; ?>
    </div>
</div>
<div class="row g-3 analytics-trends-charts">
<div class="col-xxl-3 col-md-6"><div class="glass-card chart-card chart-card-featured">
    <div class="chart-card-header"><div><p class="eyebrow">Longitudinal view</p><h3>GPA Growth Indicator</h3><small class="chart-subtitle">Average semester GPA across the selected programme.</small></div>
        <form method="get" class="programme-trend-filter"><input type="hidden" name="section" value="trends"><label class="visually-hidden" for="trendProgramme">Programme</label><select id="trendProgramme" name="programme" class="form-select" <?= !$programmes ? 'disabled' : '' ?>><?php foreach ($programmes as $programme): ?><option value="<?= e($programme['programme']) ?>" <?= $selectedProgramme === (string) $programme['programme'] ? 'selected' : '' ?>><?= e($programme['programme']) ?></option><?php endforeach; ?></select><button class="btn btn-primary" <?= !$programmes ? 'disabled' : '' ?>>View</button></form>
    </div>
    <div class="chart-canvas-shell chart-line-shell"><canvas id="gpaTrendChart" height="220" data-label-prefix="" data-labels='<?= e(json_encode(array_map(static fn(array $row): string => substr($row['session_label'], 2, 2) . '/' . substr($row['session_label'], 7, 2) . ' S' . $row['semester_no'], $programmeTrendRows))) ?>' data-values='<?= e(json_encode(array_map('floatval', array_column($programmeTrendRows, 'avg_gpa')))) ?>'></canvas></div>
</div></div>
    <div class="col-xxl-3 col-md-6"><div class="glass-card chart-card chart-card-featured"><div class="chart-card-header"><div><p class="eyebrow">Failure frequency</p><h3>Failed Courses by Semester</h3></div><span class="chart-pill chart-pill-warning">Course grades</span></div><div class="chart-canvas-shell"><canvas id="failureChart" height="180" data-labels='<?= e(json_encode(array_column($trendRows, 'semester_no'))) ?>' data-values='<?= e(json_encode(array_column($trendRows, 'failures'))) ?>'></canvas></div></div></div>
    <div class="col-xxl-3 col-md-6"><div class="glass-card chart-card chart-card-featured"><div class="chart-card-header"><div><p class="eyebrow">Performance variability</p><h3>GPA Coefficient of Variation</h3></div><span class="chart-pill chart-pill-neutral">CV · percent</span></div><div class="chart-canvas-shell"><canvas id="variabilityChart" height="180" data-labels='<?= e(json_encode(array_column($trendRows, 'semester_no'))) ?>' data-values='<?= e(json_encode(array_column($trendRows, 'variability'))) ?>'></canvas></div></div></div>
    <div class="col-xxl-3 col-md-6"><div class="glass-card chart-card chart-card-featured analytics-risk-distribution"><div class="chart-card-header"><div><h3>Student risk levels</h3></div></div><div class="chart-canvas-shell"><canvas id="riskDistributionChart" height="180" data-values='<?= e(json_encode(array_values($metrics['distribution']))) ?>'></canvas></div><?= risk_legend_markup() ?><a class="panel-text-link" href="/Ahmad/pages/risk.php?section=levels">Review risk levels</a></div></div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
