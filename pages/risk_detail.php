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
    redirect('/Ahmad/pages/risk.php');
}

$resultsStmt = db()->prepare('SELECT * FROM semester_results WHERE student_id = ? ORDER BY session_label, semester_no, id');
$resultsStmt->execute([$id]);
$results = $resultsStmt->fetchAll();
$hasResults = count($results) > 0;
$latest = end($results) ?: ['gpa' => 0, 'failed_courses' => 0, 'cgpa' => 0];
$regression = performance_regression((int) $id);
$risk = risk_label((float) $latest['cgpa'], (float) $regression['slope'], count($results));
$riskAnalysisRows = [];
$historyThroughTerm = [];
foreach ($results as $result) {
    $historyThroughTerm[] = $result;
    $historyCount = count($historyThroughTerm);
    $historyX = range(1, $historyCount);
    $historyY = array_map(static fn(array $row): float => (float) $row['cgpa'], $historyThroughTerm);
    $meanX = array_sum($historyX) / $historyCount;
    $meanY = array_sum($historyY) / $historyCount;
    $numerator = 0.0;
    $denominator = 0.0;
    foreach ($historyThroughTerm as $index => $row) {
        $numerator += ($historyX[$index] - $meanX) * ($historyY[$index] - $meanY);
        $denominator += ($historyX[$index] - $meanX) ** 2;
    }
    $termSlope = $denominator > 0 ? $numerator / $denominator : 0.0;
    $riskAnalysisRows[] = [
        'result' => $result,
        'risk' => risk_label((float) $result['cgpa'], $termSlope, $historyCount),
    ];
}
$isStudent = current_user()['role'] === 'Student';
$minimumSemesters = (int) risk_thresholds()['minimum_semesters'];
$studentTrendNote = '';
if ($isStudent) {
    if (count($results) < $minimumSemesters) {
        $studentTrendNote = 'A CGPA trend needs more recorded semester results.';
    } elseif ($regression['trend'] === 'Improving') {
        $studentTrendNote = 'Your CGPA has been increasing across your recorded semesters.';
    } elseif ($regression['trend'] === 'Declining') {
        $studentTrendNote = 'Your CGPA has been decreasing across your recorded semesters. Consider speaking with your academic advisor.';
    } else {
        $studentTrendNote = 'Your CGPA has remained broadly stable across your recorded semesters.';
    }
}
$failureMetrics = course_grade_failure_metrics((int) $id);
$previousResult = count($results) > 1 ? $results[count($results) - 2] : null;
$latestGpaChange = null;
if ($previousResult !== null && (float) $previousResult['gpa'] !== 0.0) {
    $latestGpaChange = (((float) $latest['gpa'] - (float) $previousResult['gpa']) / abs((float) $previousResult['gpa'])) * 100;
}
$reviewFlags = $isStudent ? [] : risk_review_flags($risk, (float) $latest['cgpa'], (float) $regression['slope'], count($results), $regression['coefficient_of_variation'], $failureMetrics);
$recommendation = $isStudent ? '' : risk_action($risk, (float) $latest['cgpa'], (float) $regression['slope'], $regression['coefficient_of_variation'], count($results), $failureMetrics);

$pageTitle = $isStudent ? 'Risk Status' : 'Student Risk Details';
$activePage = 'risk';
if ($isStudent) $bodyClass = 'student-risk-page';
include __DIR__ . '/../includes/header.php';
?>
<section class="glass-card risk-detail-hero">
    <header class="transcript-institutional-header risk-status-institutional-header">
        <img src="/Ahmad/assets/uthm-logo.png" alt="Universiti Tun Hussein Onn Malaysia" class="transcript-institutional-logo">
        <h2>UNIVERSITI TUN HUSSEIN ONN MALAYSIA</h2>
        <h3>STUDENT RISK STATUS</h3>
    </header>
    <div class="risk-detail-profile">
        <div class="transcript-student-details risk-profile-details">
            <div class="transcript-detail-column">
                <div><span>Name</span><strong><?= e($student['name']) ?></strong></div>
                <div><span>Matric No</span><strong><?= e($student['matric_no']) ?></strong></div>
                <div><span>Programme</span><strong><?= e($student['programme'] ?: 'Not recorded') ?></strong></div>
                <div><span>Faculty</span><strong><?= e($student['faculty'] ?: 'Not recorded') ?></strong></div>
                <div><span>Academic Advisor</span><strong><?= e($student['advisor_name'] ?: 'Unassigned') ?></strong></div>
            </div>
            <div class="transcript-detail-column">
                <div><span>Registration Status</span><strong><?= e($student['status'] ?: 'Not recorded') ?></strong></div>
                <div><span>CGPA</span><?= $hasResults ? gpa_health_markup((float) $latest['cgpa'], 'CGPA') : gpa_health_markup(null, 'CGPA') ?></div>
                <div><span>Intake Year</span><strong><?= e((string) ($student['intake_year'] ?? 'Not recorded')) ?></strong></div>
                <div><span>Email</span><strong><?= e($student['email'] ?: 'Not recorded') ?></strong></div>
            </div>
        </div>
        <?php if (current_user()['role'] === 'Academic Advisor'): ?><a class="btn btn-primary btn-strong-action risk-detail-intervention-link" href="/Ahmad/pages/risk.php?section=interventions&amp;student_id=<?= (int) $student['id'] ?>#intervention-form">Start student follow-up</a><?php endif; ?>
    </div>
</section>

<?php if ($isStudent): ?>
    <section class="student-profile-kpis student-risk-context-kpis" aria-label="Academic risk context">
        <article class="metric-card student-profile-kpi student-dashboard-kpi">
            <span class="student-kpi-icon" aria-hidden="true"><img src="/Ahmad/assets/kpi-gpa.svg?v=20261202" alt=""></span>
            <p>Latest GPA</p>
            <h3><?= $hasResults ? gpa_health_markup((float) $latest['gpa'], 'Latest GPA') : gpa_health_markup(null, 'Latest GPA') ?></h3>
            <?php if ($latestGpaChange !== null): ?><small class="student-kpi-change <?= $latestGpaChange > 0 ? 'is-up' : ($latestGpaChange < 0 ? 'is-down' : 'is-flat') ?>"><span aria-hidden="true"><?= $latestGpaChange > 0 ? '↑' : ($latestGpaChange < 0 ? '↓' : '→') ?></span> <?= number_format(abs($latestGpaChange), 1) ?>% <?= $latestGpaChange > 0 ? 'increase' : ($latestGpaChange < 0 ? 'decrease' : 'no change') ?> from last sem</small><?php else: ?><small><?= $hasResults ? 'No previous term to compare' : 'Awaiting results' ?></small><?php endif; ?>
        </article>
        <article class="metric-card student-profile-kpi student-dashboard-kpi">
            <span class="student-kpi-icon" aria-hidden="true"><img src="/Ahmad/assets/kpi-semesters.svg?v=20261202" alt=""></span>
            <p>Semesters recorded</p>
            <h3><?= count($results) ?></h3>
        </article>
        <article class="metric-card student-profile-kpi student-dashboard-kpi">
            <span class="student-kpi-icon" aria-hidden="true"><img src="/Ahmad/assets/admin-kpi-failure.png" alt=""></span>
            <p>Recorded F grades</p>
            <h3><?= $failureMetrics['total_failed_courses'] === null ? 'Unavailable' : (int) $failureMetrics['total_failed_courses'] ?></h3>
            <small><?= $failureMetrics['total_failed_courses'] === null ? 'No course-grade data recorded' : 'From posted course grades' ?></small>
        </article>
        <article class="metric-card student-profile-kpi student-dashboard-kpi student-dashboard-risk-kpi">
            <span class="student-kpi-icon student-kpi-risk-icon" aria-hidden="true"><?= risk_icon_markup($risk) ?: '<span class="risk-status-neutral-icon">•</span>' ?></span>
            <p>Risk status</p>
            <h3 class="student-risk-status-value <?= e(risk_class($risk)) ?>"><?= e($risk) ?></h3>
        </article>
    </section>
    <section class="glass-card chart-card student-risk-trajectory-card" aria-labelledby="studentRiskTrajectoryTitle">
        <div class="section-heading"><h3 id="studentRiskTrajectoryTitle">CGPA Trajectory</h3></div>
        <?php if ($results): ?>
            <div class="advisor-chart-frame student-risk-trajectory-frame"><canvas id="studentCgpaChart" height="270" data-metric="CGPA" role="img" aria-label="Cumulative GPA trajectory by academic semester"
                data-labels='<?= e(json_encode(array_map(static fn(array $row): string => $row['session_label'] . ' · Sem ' . $row['semester_no'], $results))) ?>'
                data-values='<?= e(json_encode(array_map(static fn(array $row): float => (float) $row['cgpa'], $results))) ?>'></canvas></div>
            <p class="student-risk-trend-note"><?= e($studentTrendNote) ?></p>
        <?php else: ?>
            <div class="journey-empty"><strong>No results recorded yet.</strong></div>
        <?php endif; ?>
    </section>
<?php else: ?>
    <section class="student-profile-kpis student-risk-context-kpis risk-staff-context-kpis" aria-label="Risk assessment summary">
        <article class="metric-card student-profile-kpi student-dashboard-kpi student-dashboard-risk-kpi">
            <span class="student-kpi-icon student-kpi-risk-icon" aria-hidden="true"><?= risk_icon_markup($risk) ?: '<span class="risk-status-neutral-icon">•</span>' ?></span>
            <p>Risk status</p>
            <h3 class="student-risk-status-value <?= e(risk_class($risk)) ?>"><?= e($risk) ?></h3>
        </article>
        <article class="metric-card student-profile-kpi student-dashboard-kpi">
            <span class="student-kpi-icon" aria-hidden="true"><img src="/Ahmad/assets/kpi-gpa.svg?v=20261202" alt=""></span>
            <p>Current CGPA</p>
            <h3><?= $hasResults ? gpa_health_markup((float) $latest['cgpa'], 'Current CGPA') : gpa_health_markup(null, 'Current CGPA') ?></h3>
        </article>
        <article class="metric-card student-profile-kpi student-dashboard-kpi">
            <span class="student-kpi-icon" aria-hidden="true"><img src="/Ahmad/assets/kpi-gpa.svg?v=20261202" alt=""></span>
            <p>CGPA slope</p>
            <h3><?= number_format((float) $regression['slope'], 3) ?></h3>
        </article>
        <article class="metric-card student-profile-kpi student-dashboard-kpi">
            <span class="student-kpi-icon" aria-hidden="true"><img src="/Ahmad/assets/kpi-semesters.svg?v=20261202" alt=""></span>
            <p>Semesters analysed</p>
            <h3><?= count($results) ?> / <?= $minimumSemesters ?> required</h3>
        </article>
    </section>
<?php endif; ?>

<div class="row g-4 mt-1">
    <div class="col-12">
        <div class="glass-card chart-card risk-result-card">
            <div class="section-heading risk-chart-heading">
                <div><h3>Risk Analysis</h3></div>
                <div class="risk-analysis-cumulative">
                    <span>Cumulative risk status</span>
                    <strong><?= risk_icon_markup($risk) ?><?= e($risk) ?></strong>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table modern-table risk-history-table no-sort">
                    <thead><tr><th>Academic session</th><th>Semester</th><th>Semester GPA</th><th>CGPA</th><th>Risk status at term</th></tr></thead>
                    <tbody>
                    <?php if (!$riskAnalysisRows): ?>
                        <tr><td colspan="5" class="risk-history-empty">No semester results are available yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($riskAnalysisRows as $analysisRow): $term = $analysisRow['result']; ?>
                            <tr>
                                <td><?= e($term['session_label']) ?></td>
                                <td><?= (int) $term['semester_no'] ?></td>
                                <td><?= gpa_health_markup((float) $term['gpa'], 'Semester GPA') ?></td>
                                <td><?= gpa_health_markup((float) $term['cgpa'], 'CGPA') ?></td>
                                <td class="risk-history-status"><?= risk_icon_markup($analysisRow['risk']) ?><span><?= e($analysisRow['risk']) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php if (!$isStudent): ?>
    <div class="col-xl-5">
        <div class="glass-card">
            <p class="eyebrow">Classification</p>
            <h3>Classification Details</h3>
            <ul class="risk-rules">
                <li><span class="risk-dot danger"></span> High: m &lt; 0 and CGPA &lt; 2.50.</li>
                <li><span class="risk-dot danger"></span> High: severe drop, m ≤ -0.50.</li>
                <li><span class="risk-dot warning"></span> Medium: m &lt; 0 and CGPA ≥ 2.50.</li>
                <li><span class="risk-dot warning"></span> Medium: non-declining slope with CGPA &lt; 2.50.</li>
                <li><span class="risk-dot success"></span> Low: non-declining slope and CGPA ≥ 2.50.</li>
                <li><?= risk_icon_markup('Inconclusive') ?> Inconclusive: fewer than <?= (int) risk_thresholds()['minimum_semesters'] ?> recorded semesters.</li>
            </ul>
            <div class="settings-row"><span>Slope (m)</span><strong><?= number_format((float) $regression['slope'], 3) ?></strong></div>
            <div class="settings-row"><span>Current CGPA</span><strong><?= number_format((float) $latest['cgpa'], 2) ?></strong></div>
            <div class="settings-row"><span>GPA coefficient of variation</span><strong><?= $regression['coefficient_of_variation'] === null ? '—' : number_format((float) $regression['coefficient_of_variation'], 1) . '%' ?></strong></div>
            <div class="settings-row"><span>Latest-term F grades</span><strong><?= $failureMetrics['latest_failed_courses'] === null ? 'No course grades' : (int) $failureMetrics['latest_failed_courses'] ?></strong></div>
            <div class="settings-row"><span>Semesters with failures</span><strong><?= (int) $failureMetrics['failed_semesters'] ?></strong></div>
            <div class="settings-row"><span>Course-grade coverage</span><strong><?= (int) $failureMetrics['semesters_with_course_grades'] ?> / <?= (int) $failureMetrics['semesters_total'] ?></strong></div>
            <div class="recommendation-box">
                <strong>Review triggers</strong>
                <?php if ($reviewFlags): ?><ul class="risk-review-trigger-list"><?php foreach ($reviewFlags as $flag): ?><li><?= e($flag) ?></li><?php endforeach; ?></ul><?php else: ?><p>No current early-review triggers.</p><?php endif; ?>
                <small>Variability and failure signals prompt review but do not alter the slope-based risk category.</small>
            </div>
            <div class="recommendation-box">
                <strong>System Action</strong>
                <p><?= e($recommendation) ?></p>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
