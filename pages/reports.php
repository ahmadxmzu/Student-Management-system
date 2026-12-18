<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_role(['Admin', 'Academic Advisor']);
verify_csrf_token();

$reportSection = (string) ($_GET['section'] ?? 'academic-summary');
if (!in_array($reportSection, ['intervention', 'academic-summary'], true)) $reportSection = 'academic-summary';
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$pageTitle = match ($reportSection) {
    'intervention' => 'Intervention Report',
    default => 'Academic Summary',
};
$activePage = 'reports';
$metrics = dashboard_metrics();
$students = fetch_students_with_risk();
$highRisk = array_values(array_filter($students, static fn (array $student): bool => $student['risk'] === 'High Risk'));
$mediumRisk = array_values(array_filter($students, static fn (array $student): bool => $student['risk'] === 'Medium Risk'));
$inconclusive = array_values(array_filter($students, static fn (array $student): bool => $student['risk'] === 'Inconclusive'));
$interventionStudents = array_values(array_filter($students, static fn (array $student): bool => $student['requires_review']));
usort($interventionStudents, static function (array $left, array $right): int {
    $riskOrder = ['High Risk' => 0, 'Medium Risk' => 1, 'Inconclusive' => 2, 'Low Risk' => 3];
    $priority = ($riskOrder[$left['risk']] ?? 2) <=> ($riskOrder[$right['risk']] ?? 2);
    if ($priority !== 0) return $priority;
    $flagCount = count($right['review_flags']) <=> count($left['review_flags']);
    if ($flagCount !== 0) return $flagCount;
    $slopeOrder = (float) $left['regression']['slope'] <=> (float) $right['regression']['slope'];
    if ($slopeOrder !== 0) return $slopeOrder;
    $failureOrder = (int) ($right['failed_courses'] ?? 0) <=> (int) ($left['failed_courses'] ?? 0);
    if ($failureOrder !== 0) return $failureOrder;
    return (float) ($right['regression']['coefficient_of_variation'] ?? 0) <=> (float) ($left['regression']['coefficient_of_variation'] ?? 0);
});
$severeDeclines = count(array_filter($students, static fn (array $student): bool => $student['regression']['semester_count'] >= 3 && (float) $student['regression']['slope'] <= -0.5));
$decliningStudents = count(array_filter($students, static fn (array $student): bool => $student['regression']['semester_count'] >= 3 && (float) $student['regression']['slope'] < 0));
if (current_user()['role'] === 'Academic Advisor') {
    $gradeStatsJoin = 'LEFT JOIN (SELECT semester_result_id, COUNT(*) AS course_rows, SUM(CASE WHEN grade_point <= 0 THEN 1 ELSE 0 END) AS failure_count FROM course_grades GROUP BY semester_result_id) grade_stats ON grade_stats.semester_result_id = sr.id';
    $trendStmt = db()->prepare('SELECT sr.session_label, sr.semester_no, ROUND(AVG(sr.gpa), 2) AS avg_gpa, SUM(COALESCE(grade_stats.failure_count, 0)) AS failures, COUNT(sr.id) AS semester_results, SUM(CASE WHEN grade_stats.course_rows > 0 THEN 1 ELSE 0 END) AS graded_semester_results FROM semester_results sr JOIN advisor_student_assignments asa ON asa.student_id = sr.student_id ' . $gradeStatsJoin . ' WHERE asa.advisor_user_id = ? GROUP BY sr.session_label, sr.semester_no ORDER BY sr.session_label, sr.semester_no');
    $trendStmt->execute([(int) current_user()['id']]);
    $trendRows = $trendStmt->fetchAll();
} else {
    $gradeStatsJoin = 'LEFT JOIN (SELECT semester_result_id, COUNT(*) AS course_rows, SUM(CASE WHEN grade_point <= 0 THEN 1 ELSE 0 END) AS failure_count FROM course_grades GROUP BY semester_result_id) grade_stats ON grade_stats.semester_result_id = sr.id';
    $trendRows = db()->query('SELECT sr.session_label, sr.semester_no, ROUND(AVG(sr.gpa), 2) AS avg_gpa, SUM(COALESCE(grade_stats.failure_count, 0)) AS failures, COUNT(sr.id) AS semester_results, SUM(CASE WHEN grade_stats.course_rows > 0 THEN 1 ELSE 0 END) AS graded_semester_results FROM semester_results sr ' . $gradeStatsJoin . ' GROUP BY sr.session_label, sr.semester_no ORDER BY sr.session_label, sr.semester_no')->fetchAll();
}
$gradedSemesterResults = array_sum(array_map('intval', array_column($trendRows, 'graded_semester_results')));
$allSemesterResults = array_sum(array_map('intval', array_column($trendRows, 'semester_results')));
$trendLabels = array_map(static fn (array $row): string => $row['session_label'] . ' / S' . $row['semester_no'], $trendRows);
$facultyAbbreviations = [
    'Faculty of Civil Engineering and Built Environment' => 'FKAAB',
    'Faculty of Computer Science and Information Technology' => 'FSKTM',
    'Faculty of Electrical and Electronic Engineering' => 'FKEE',
    'Faculty of Mechanical and Manufacturing Engineering' => 'FKMP',
];
$facultyTotals = [];
foreach (academic_faculties() as $faculty) {
    $facultyTotals[(int) $faculty['id']] = ['faculty' => (string) $faculty['faculty_name'], 'sum' => 0.0, 'count' => 0];
}
foreach ($students as $student) {
    if ((int) $student['regression']['semester_count'] < 1) continue;
    $facultyId = (int) ($student['faculty_id'] ?? 0);
    if (!isset($facultyTotals[$facultyId])) continue;
    $facultyTotals[$facultyId]['sum'] += (float) $student['latest_gpa'];
    $facultyTotals[$facultyId]['count']++;
}
$facultyRows = [];
foreach ($facultyTotals as $totals) {
    $facultyRows[] = [
        'faculty' => $totals['faculty'],
        'chart_label' => $facultyAbbreviations[$totals['faculty']] ?? $totals['faculty'],
        'average_gpa' => $totals['count'] > 0 ? round($totals['sum'] / $totals['count'], 2) : null,
        'students' => $totals['count'],
    ];
}
$latestFailuresLabels = $trendLabels;
$riskDistribution = $metrics['distribution'];
$latestInterventions = [];
$interventionHistory = [];
$interventionActivity = ['reached' => 0, 'discussed' => 0, 'made' => 0, 'pending' => 0];
if ($reportSection === 'intervention') {
    if (current_user()['role'] === 'Academic Advisor') {
        $latestStmt = db()->prepare("SELECT il.*, s.name AS student_name, s.matric_no, s.programme, s.faculty, u.name AS advisor_name FROM intervention_log il JOIN (SELECT student_id, MAX(id) AS latest_id FROM intervention_log GROUP BY student_id) latest ON latest.latest_id = il.id JOIN students s ON s.id = il.student_id JOIN advisor_student_assignments asa ON asa.student_id = s.id AND asa.advisor_user_id = ? LEFT JOIN users u ON u.id = il.advisor_user_id ORDER BY CASE il.case_status WHEN 'Open' THEN 0 WHEN 'Monitoring' THEN 1 ELSE 2 END, il.follow_up_date IS NULL, il.follow_up_date, il.created_at DESC");
        $latestStmt->execute([(int) current_user()['id']]);
        $historyStmt = db()->prepare('SELECT il.*, s.name AS student_name, s.matric_no, s.programme, s.faculty, u.name AS advisor_name FROM intervention_log il JOIN students s ON s.id = il.student_id JOIN advisor_student_assignments asa ON asa.student_id = s.id AND asa.advisor_user_id = ? LEFT JOIN users u ON u.id = il.advisor_user_id ORDER BY il.created_at DESC, il.id DESC');
        $historyStmt->execute([(int) current_user()['id']]);
        $latestInterventions = $latestStmt->fetchAll();
        $interventionHistory = $historyStmt->fetchAll();
    } else {
        $latestInterventions = db()->query("SELECT il.*, s.name AS student_name, s.matric_no, s.programme, s.faculty, u.name AS advisor_name FROM intervention_log il JOIN (SELECT student_id, MAX(id) AS latest_id FROM intervention_log GROUP BY student_id) latest ON latest.latest_id = il.id JOIN students s ON s.id = il.student_id LEFT JOIN users u ON u.id = il.advisor_user_id ORDER BY CASE il.case_status WHEN 'Open' THEN 0 WHEN 'Monitoring' THEN 1 ELSE 2 END, il.follow_up_date IS NULL, il.follow_up_date, il.created_at DESC")->fetchAll();
        $interventionHistory = db()->query('SELECT il.*, s.name AS student_name, s.matric_no, s.programme, s.faculty, u.name AS advisor_name FROM intervention_log il JOIN students s ON s.id = il.student_id LEFT JOIN users u ON u.id = il.advisor_user_id ORDER BY il.created_at DESC, il.id DESC')->fetchAll();
    }
    $studentRiskById = array_column($students, null, 'id');
    foreach ($latestInterventions as &$log) {
        $profile = $studentRiskById[(int) $log['student_id']] ?? [];
        $log['latest_session_label'] = $profile['latest_session_label'] ?? null;
        $log['latest_semester_no'] = $profile['latest_semester_no'] ?? null;
        $log['latest_gpa'] = $profile['latest_gpa'] ?? null;
        $log['latest_cgpa'] = $profile['latest_cgpa'] ?? null;
        if ($log['contact_status'] === 'Reached') $interventionActivity['reached']++;
        if ($log['discussion_status'] === 'Discussed') $interventionActivity['discussed']++;
        if ($log['intervention_status'] === 'Made') $interventionActivity['made']++;
        if ($log['follow_up_status'] === 'Pending' && $log['case_status'] !== 'Resolved') $interventionActivity['pending']++;
    }
    unset($log);
}

include __DIR__ . '/../includes/header.php';
?>
<?php if ($flash): ?>
    <div class="alert alert-<?= e($flash['type'] === 'success' ? 'success' : 'danger') ?>" role="status"><?= e($flash['message']) ?></div>
<?php endif; ?>
<div class="print-toolbar report-toolbar report-toolbar-actions-only">
    <button onclick="window.print()" class="btn btn-primary"><img class="print-button-icon" src="/Ahmad/assets/printer-print-button.png" alt="" aria-hidden="true">Print / Save as PDF</button>
</div>

<?php if ($reportSection === 'intervention'): ?>
<section class="report-kpi-grid report-kpi-grid-four" aria-label="Intervention indicators">
    <article class="report-kpi report-kpi-critical"><span><?= risk_icon_markup('High Risk') ?>High risk</span><strong><?= count($highRisk) ?></strong><small>Priority follow-up</small></article>
    <article class="report-kpi report-kpi-risk"><span><?= risk_icon_markup('Medium Risk') ?>Medium risk</span><strong><?= count($mediumRisk) ?></strong><small>Targeted monitoring</small></article>
    <article class="report-kpi report-kpi-failures"><span>Declining CGPA trends</span><strong><?= $decliningStudents ?></strong><small><?= $severeDeclines ?> with slope ≤ −0.50</small></article>
    <article class="report-kpi"><span><?= risk_icon_markup('Inconclusive') ?>Awaiting classification</span><strong><?= count($inconclusive) ?></strong><small>Fewer than three semesters</small></article>
</section>

<section class="report-kpi-grid report-contact-kpis" aria-label="Advisor follow-up activity">
    <article class="report-kpi"><span>Students reached</span><strong><?= $interventionActivity['reached'] ?></strong><small>Latest logged contact status</small></article>
    <article class="report-kpi"><span>Problems discussed</span><strong><?= $interventionActivity['discussed'] ?></strong><small>Latest logged discussion status</small></article>
    <article class="report-kpi"><span>Interventions made</span><strong><?= $interventionActivity['made'] ?></strong><small>Latest logged support action</small></article>
    <article class="report-kpi report-kpi-risk"><span>Follow-ups pending</span><strong><?= $interventionActivity['pending'] ?></strong><small>Open or monitoring cases</small></article>
</section>

<div class="report-chart-grid report-intervention-charts">
    <section class="glass-card chart-card report-chart-panel">
        <div class="chart-card-header"><div><p class="eyebrow">Cohort status</p><h3>Risk distribution</h3><small class="chart-subtitle">High, medium, low, and awaiting sufficient history.</small></div></div>
        <div class="chart-canvas-shell chart-donut-shell report-donut-frame"><canvas id="riskDistributionChart" height="205" role="img" aria-label="Intervention report risk distribution" data-values='<?= e(json_encode(array_values($riskDistribution))) ?>'></canvas></div>
    </section>
    <section class="glass-card chart-card report-chart-panel">
        <div class="chart-card-header"><div><p class="eyebrow">Supporting signal</p><h3>F Grades by Semester</h3><small class="chart-subtitle">Derived from course-grade rows. Grade detail covers <?= $gradedSemesterResults ?> of <?= $allSemesterResults ?> recorded terms.</small></div></div>
        <div class="chart-canvas-shell report-chart-frame"><canvas id="failureBySemesterChart" height="190" role="img" aria-label="Failed courses by academic semester in intervention report" data-label-prefix="" data-labels='<?= e(json_encode($latestFailuresLabels)) ?>' data-values='<?= e(json_encode(array_map('intval', array_column($trendRows, 'failures')))) ?>'></canvas></div>
    </section>
</div>

<?php if ((current_user()['role'] ?? '') === 'Admin'): ?>
<section class="glass-card table-card intervention-tracker-card">
    <div class="section-heading report-section-heading"><div><p class="eyebrow">Current tracking status</p><h3>Latest advisor follow-up by student</h3><p class="dashboard-intro">Admin view-only monitoring. Advisors enter follow-ups in Risk Radar; the most recent entry for each student determines the displayed case and follow-up status.</p></div><span class="chart-pill"><?= count($latestInterventions) ?> tracked</span></div>
    <?php if ($latestInterventions): ?>
    <div class="table-responsive"><table class="table modern-table align-middle intervention-tracker-table"><thead><tr><th>Student</th><th>Programme / faculty</th><th>Latest term</th><th>GPA / CGPA</th><th>Contact</th><th>Discussion</th><th>Intervention</th><th>Next follow-up</th><th>Case</th><th>Advisor</th></tr></thead><tbody>
        <?php foreach ($latestInterventions as $log): ?>
            <tr>
                <td><strong><?= e($log['student_name']) ?></strong><small><?= e($log['matric_no']) ?></small></td>
                <td><?= e($log['programme'] ?? 'Not recorded') ?><small><?= e($log['faculty'] ?? 'Faculty not recorded') ?></small></td>
                <td><?= $log['latest_session_label'] ? e($log['latest_session_label']) . ' · Sem ' . (int) $log['latest_semester_no'] : 'No results yet' ?></td>
                <td><?= gpa_health_markup($log['latest_gpa'] === null ? null : (float) $log['latest_gpa'], 'Latest GPA') ?><small>CGPA <?= $log['latest_cgpa'] === null ? '—' : number_format((float) $log['latest_cgpa'], 2) ?></small></td>
                <td><span class="tracking-status tracking-<?= $log['contact_status'] === 'Reached' ? 'complete' : ($log['contact_status'] === 'Attempted' ? 'pending' : 'neutral') ?>"><?= e($log['contact_status']) ?></span><small><?= $log['contact_date'] ? e(date('d M Y', strtotime($log['contact_date']))) : 'No contact date' ?></small></td>
                <td><strong><?= e($log['discussion_status']) ?></strong><?php if ($log['problems_discussed']): ?><small><?= e($log['problems_discussed']) ?></small><?php endif; ?></td>
                <td><span class="tracking-status tracking-<?= $log['intervention_status'] === 'Made' ? 'complete' : ($log['intervention_status'] === 'Planned' ? 'pending' : 'neutral') ?>"><?= e($log['intervention_status']) ?></span><?php if ($log['intervention_details']): ?><small><?= e($log['intervention_details']) ?></small><?php endif; ?></td>
                <td><strong><?= $log['follow_up_date'] ? e(date('d M Y', strtotime($log['follow_up_date']))) : 'Not scheduled' ?></strong><small><?= e($log['follow_up_status']) ?></small></td>
                <td><span class="tracking-status tracking-case-<?= strtolower(e($log['case_status'])) ?>"><?= e($log['case_status']) ?></span></td>
                <td><?= e($log['advisor_name'] ?? 'Account removed') ?><small><?= e(date('d M Y', strtotime($log['created_at']))) ?></small></td>
            </tr>
        <?php endforeach; ?>
    </tbody></table></div>
    <?php else: ?><p class="report-empty-state">No advisor follow-up has been recorded yet.</p><?php endif; ?>
</section>

<details class="intervention-history-panel">
    <summary>View follow-up history (<?= count($interventionHistory) ?> entries)</summary>
    <?php if ($interventionHistory): ?>
    <div class="table-responsive"><table class="table modern-table align-middle intervention-tracker-table"><thead><tr><th>Logged</th><th>Student</th><th>Programme / faculty</th><th>Contact</th><th>Problems discussed</th><th>Intervention</th><th>Follow-up / case status</th><th>Advisor notes</th><th>Advisor</th></tr></thead><tbody>
        <?php foreach ($interventionHistory as $log): ?>
            <tr>
                <td><?= e(date('d M Y', strtotime($log['created_at']))) ?></td>
                <td><strong><?= e($log['student_name']) ?></strong><small><?= e($log['matric_no']) ?></small></td>
                <td><?= e($log['programme'] ?? 'Not recorded') ?><small><?= e($log['faculty'] ?? 'Faculty not recorded') ?></small></td>
                <td><?= e($log['contact_status']) ?><small><?= $log['contact_date'] ? e(date('d M Y', strtotime($log['contact_date']))) : 'No contact date' ?></small></td>
                <td><?= e($log['discussion_status']) ?><?php if ($log['problems_discussed']): ?><small><?= e($log['problems_discussed']) ?></small><?php endif; ?></td>
                <td><?= e($log['intervention_status']) ?><?php if ($log['intervention_details']): ?><small><?= e($log['intervention_details']) ?></small><?php endif; ?></td>
                <td><?= $log['follow_up_date'] ? e(date('d M Y', strtotime($log['follow_up_date']))) : 'No date' ?><small><?= e($log['follow_up_status']) ?> · <?= e($log['case_status']) ?></small></td>
                <td><?= e($log['notes'] ?? '') ?></td>
                <td><?= e($log['advisor_name'] ?? 'Account removed') ?></td>
            </tr>
        <?php endforeach; ?>
    </tbody></table></div>
    <?php else: ?><p class="report-empty-state">History entries will appear here after an advisor records a follow-up.</p><?php endif; ?>
</details>
<?php endif; ?>

<section class="glass-card table-card report-queue-card">
    <div class="section-heading report-section-heading">
        <div><p class="eyebrow">Advisor follow-up queue</p><h3>Students requiring review</h3><p class="dashboard-intro">Risk categories follow the slope and CGPA thresholds. Elevated variability or recent and repeated failures can also add students to this queue.</p></div>
        <span class="chart-pill"><?= count($interventionStudents) ?> students</span>
    </div>
    <?php if ($interventionStudents): ?>
    <div class="table-responsive">
        <table class="table modern-table align-middle intervention-table">
            <thead><tr><th>Priority / student</th><th>Programme / faculty</th><th>Latest term</th><th>Latest GPA / CGPA</th><th>CGPA slope</th><th>Latest F grades</th><th>GPA CV</th><th>Suggested follow-up</th></tr></thead>
            <tbody>
            <?php foreach ($interventionStudents as $student): ?>
                <?php
                    $slope = (float) $student['regression']['slope'];
                    $variability = $student['regression']['coefficient_of_variation'];
                    $riskIsHigh = $student['risk'] === 'High Risk';
                    $followUp = $riskIsHigh
                        ? (($slope <= -0.5) ? 'Arrange prompt advisor review; examine the sustained CGPA decline and agree on academic support.' : 'Prioritize an individual check-in; review current standing and identify course-level support.')
                        : (($slope < 0) ? 'Schedule a progress check-in and monitor the next CGPA update.' : 'Offer targeted academic support and review any current failed courses.');
                    $signals = $student['review_flags'];
                ?>
                <tr>
                    <td><div class="intervention-student"><span class="risk-tag risk-tag-<?= e(risk_class($student['risk'])) ?>"><?= $riskIsHigh ? 'High priority' : ($student['risk'] === 'Medium Risk' ? 'Monitor' : 'Review flag') ?></span><a href="/Ahmad/pages/risk_detail.php?id=<?= (int) $student['id'] ?>"><strong><?= e($student['name']) ?></strong><small><?= e($student['matric_no']) ?> · <?= risk_icon_markup($student['risk']) ?><?= e($student['risk']) ?></small></a></div></td>
                    <td><?= e($student['programme'] ?? 'Not recorded') ?><small><?= e($student['faculty'] ?? 'Faculty not recorded') ?></small></td>
                    <td><?= $student['latest_session_label'] ? e($student['latest_session_label']) . ' · Sem ' . (int) $student['latest_semester_no'] : 'No results yet' ?></td>
                    <td><?= gpa_health_markup((float) $student['latest_gpa'], 'Latest GPA') ?><small>CGPA <?= number_format((float) $student['latest_cgpa'], 2) ?></small></td>
                    <td><strong class="<?= $slope < 0 ? 'report-negative-slope' : 'report-positive-slope' ?>"><?= $slope > 0 ? '+' : '' ?><?= number_format($slope, 3) ?></strong><small><?= e($student['regression']['trend']) ?> · <?= (int) $student['regression']['semester_count'] ?> semesters</small></td>
                    <td><?= $student['failed_courses'] === null ? 'No course grades' : (int) $student['failed_courses'] ?></td>
                    <td><?= $variability === null ? '—' : number_format((float) $variability, 1) . '%' ?><small><?= $variability === null ? 'Not available' : ($variability >= 25 ? 'Elevated' : 'Below threshold') ?></small></td>
                    <td><strong><?= e($followUp) ?></strong><small><?= e(implode(' · ', $signals)) ?></small></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php else: ?>
        <p class="report-empty-state">No students currently meet the risk or early-review triggers.</p>
    <?php endif; ?>
</section>
<?php if ($inconclusive): ?>
<section class="report-inconclusive-note"><strong>Awaiting sufficient history:</strong> <?= count($inconclusive) ?> student<?= count($inconclusive) === 1 ? '' : 's' ?> have fewer than three recorded semesters, so the slope model does not assign a risk category. Recorded failure indicators may still trigger advisor review.</section>
<?php endif; ?>
<?php endif; ?>

<?php if ($reportSection === 'academic-summary'): ?>
<section class="report-kpi-grid" aria-label="Academic summary indicators">
    <article class="report-kpi"><span>Student profiles</span><strong><?= (int) $metrics['total_students'] ?></strong><small>All programmes</small></article>
    <article class="report-kpi"><span>Average latest GPA</span><strong><?= number_format((float) $metrics['average_gpa'], 2) ?><small> / 4.00</small></strong><small>Latest recorded terms</small></article>
    <article class="report-kpi report-kpi-risk"><span><?= risk_icon_markup('Medium Risk') ?><?= risk_icon_markup('High Risk') ?>Medium or high risk</span><strong><?= (int) $metrics['at_risk'] ?></strong><small>Students for review</small></article>
    <article class="report-kpi report-kpi-failures"><span><?= risk_icon_markup('Inconclusive') ?>Awaiting history</span><strong><?= count($inconclusive) ?></strong><small>Fewer than three semesters</small></article>
</section>
<div class="report-chart-grid report-academic-charts">
    <section class="glass-card chart-card report-chart-panel">
        <div class="chart-card-header"><div><p class="eyebrow">Cohort trajectory</p><h3>Average GPA by academic semester</h3><small class="chart-subtitle">Average recorded GPA, scale 0–4.</small></div></div>
        <div class="chart-canvas-shell report-chart-frame"><canvas id="gpaTrendChart" height="190" role="img" aria-label="Academic summary average GPA trend" data-label-prefix="" data-labels='<?= e(json_encode($trendLabels)) ?>' data-values='<?= e(json_encode(array_map('floatval', array_column($trendRows, 'avg_gpa')))) ?>'></canvas></div>
    </section>
    <section class="glass-card chart-card report-chart-panel">
        <div class="chart-card-header"><div><p class="eyebrow">Risk status</p><h3>Student distribution</h3><small class="chart-subtitle">Current slope-based categories.</small></div></div>
        <div class="chart-canvas-shell chart-donut-shell report-donut-frame"><canvas id="riskDistributionChart" height="220" role="img" aria-label="Academic summary student risk distribution" data-values='<?= e(json_encode(array_values($riskDistribution))) ?>'></canvas></div>
    </section>
</div>
<div class="report-chart-grid report-chart-grid-secondary">
    <section class="glass-card chart-card report-chart-panel">
        <div class="chart-card-header"><div><p class="eyebrow">Failure frequency</p><h3>F Grades by Semester</h3><small class="chart-subtitle">Derived from course-grade rows. Grade detail covers <?= $gradedSemesterResults ?> of <?= $allSemesterResults ?> recorded terms.</small></div></div>
        <div class="chart-canvas-shell report-chart-frame"><canvas id="failureBySemesterChart" height="190" role="img" aria-label="Failed course counts by academic semester" data-label-prefix="" data-labels='<?= e(json_encode($latestFailuresLabels)) ?>' data-values='<?= e(json_encode(array_map('intval', array_column($trendRows, 'failures')))) ?>'></canvas></div>
    </section>
    <section class="glass-card chart-card report-chart-panel">
        <div class="chart-card-header"><div><p class="eyebrow">Faculty comparison</p><h3>Latest GPA by faculty</h3><small class="chart-subtitle">Average of each student's latest recorded GPA by faculty.</small></div><span class="chart-pill">Scale 0–4</span></div>
        <div class="chart-canvas-shell report-chart-frame"><canvas id="programmeGpaChart" height="190" role="img" aria-label="Average latest GPA by faculty" data-labels='<?= e(json_encode(array_column($facultyRows, 'chart_label'))) ?>' data-values='<?= e(json_encode(array_column($facultyRows, 'average_gpa'))) ?>'></canvas></div>
    </section>
</div>
<section class="glass-card table-card report-queue-card">
    <div class="section-heading report-section-heading"><div><p class="eyebrow">Student-level view</p><h3>Academic Monitoring Summary</h3><p class="dashboard-intro">Open a student’s risk details to review the trajectory and supporting indicators.</p></div><span class="chart-pill"><?= count($students) ?> students</span></div>
    <div class="table-responsive academic-monitoring-table-wrap">
        <table class="table modern-table align-middle academic-monitoring-table">
            <thead><tr><th>Student</th><th>Programme / faculty</th><th>GPA / CGPA</th><th>Trend / failures</th><th>Risk</th><th>Action</th></tr></thead>
            <tbody>
            <?php foreach ($students as $student): ?>
                <tr>
                    <td><strong><?= e($student['name']) ?></strong><small><?= e($student['matric_no']) ?></small><small><?= $student['latest_session_label'] ? e($student['latest_session_label']) . ' · Sem ' . (int) $student['latest_semester_no'] : 'No results yet' ?></small></td>
                    <td><?= e($student['programme'] ?? 'Not recorded') ?><small><?= e($student['faculty'] ?? 'Faculty not recorded') ?></small></td>
                    <td><?= gpa_health_markup((float) $student['latest_gpa'], 'Latest GPA') ?><small>CGPA <?= number_format((float) $student['latest_cgpa'], 2) ?></small></td>
                    <td><strong><?= (float) $student['regression']['slope'] > 0 ? '+' : '' ?><?= number_format((float) $student['regression']['slope'], 3) ?></strong><small><?= e($student['regression']['trend']) ?> · <?= $student['failed_courses'] === null ? 'No grade detail' : (int) $student['failed_courses'] . ' F grades' ?></small></td>
                    <td><span class="risk-tag risk-tag-<?= e(risk_class($student['risk'])) ?>"><?= risk_icon_markup($student['risk']) ?><?= e($student['risk']) ?></span></td>
                    <td><a class="btn btn-sm btn-view" href="/Ahmad/pages/risk_detail.php?id=<?= (int) $student['id'] ?>">View details</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
