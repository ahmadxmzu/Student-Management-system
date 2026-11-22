<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_role(['Admin', 'Academic Advisor']);
verify_csrf_token();

$advisorAccess = (current_user()['role'] ?? '') === 'Academic Advisor';
$riskSection = (string) ($_GET['section'] ?? 'levels');
if (!in_array($riskSection, $advisorAccess ? ['levels', 'analysis', 'interventions'] : ['levels', 'analysis'], true)) $riskSection = 'levels';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_type'] ?? '') === 'run_assessment_snapshot') {
    if ($advisorAccess) {
        http_response_code(403);
        exit('Only administrators can save system-wide risk assessment snapshots.');
    }
    try {
        $assessedCount = save_risk_assessment_snapshot();
        $_SESSION['flash'] = ['type' => 'success', 'message' => 'Risk assessment saved for ' . $assessedCount . ' student profiles.'];
    } catch (Throwable $error) {
        error_log('Risk assessment snapshot failed: ' . get_class($error));
        $_SESSION['flash'] = ['type' => 'danger', 'message' => 'The assessment could not be saved. Check the database and try again.'];
    }
    redirect('/Ahmad/pages/risk.php?section=analysis');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_type'] ?? '') === 'log_intervention' && !$advisorAccess) {
    http_response_code(403);
    exit('Only Academic Advisors can record student interventions.');
}
$interventionFormErrors = [];
$postedIntervention = $_POST;
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && isset($_GET['student_id'])) {
    $requestedStudentId = filter_var($_GET['student_id'], FILTER_VALIDATE_INT);
    if ($requestedStudentId !== false && $requestedStudentId > 0 && (!$advisorAccess || advisor_has_student_access((int) $requestedStudentId))) {
        $postedIntervention['student_id'] = (string) $requestedStudentId;
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $riskSection === 'interventions' && ($_POST['form_type'] ?? '') === 'log_intervention') {
    $studentId = filter_var($_POST['student_id'] ?? null, FILTER_VALIDATE_INT);
    $contactStatus = (string) ($_POST['contact_status'] ?? '');
    $contactDateInput = trim((string) ($_POST['contact_date'] ?? ''));
    $discussionStatus = (string) ($_POST['discussion_status'] ?? '');
    $problemsDiscussed = trim((string) ($_POST['problems_discussed'] ?? ''));
    $interventionStatus = (string) ($_POST['intervention_status'] ?? '');
    $interventionDetails = trim((string) ($_POST['intervention_details'] ?? ''));
    $followUpDateInput = trim((string) ($_POST['follow_up_date'] ?? ''));
    $followUpStatus = (string) ($_POST['follow_up_status'] ?? 'Pending');
    $caseStatus = (string) ($_POST['case_status'] ?? 'Open');
    $advisorNotes = trim((string) ($_POST['advisor_notes'] ?? ''));

    $allowedContactStatuses = ['Not contacted', 'Attempted', 'Reached'];
    $allowedDiscussionStatuses = ['Not discussed', 'Discussed'];
    $allowedInterventionStatuses = ['Not made', 'Planned', 'Made'];
    $allowedFollowUpStatuses = ['Pending', 'Completed', 'Not required'];
    $allowedCaseStatuses = ['Open', 'Monitoring', 'Resolved'];

    if ($studentId === false || $studentId < 1) $interventionFormErrors[] = 'Choose a student.';
    elseif ($advisorAccess && !advisor_has_student_access((int) $studentId)) $interventionFormErrors[] = 'You can only record follow-ups for students assigned to you.';
    if (!in_array($contactStatus, $allowedContactStatuses, true)) $interventionFormErrors[] = 'Choose a valid contact status.';
    if (!in_array($discussionStatus, $allowedDiscussionStatuses, true)) $interventionFormErrors[] = 'Choose a valid discussion status.';
    if (!in_array($interventionStatus, $allowedInterventionStatuses, true)) $interventionFormErrors[] = 'Choose a valid intervention status.';
    if (!in_array($followUpStatus, $allowedFollowUpStatuses, true)) $interventionFormErrors[] = 'Choose a valid follow-up status.';
    if (!in_array($caseStatus, $allowedCaseStatuses, true)) $interventionFormErrors[] = 'Choose a valid case status.';
    if ($discussionStatus === 'Discussed' && $problemsDiscussed === '') $interventionFormErrors[] = 'Add a short note about the problems discussed.';
    if (in_array($interventionStatus, ['Planned', 'Made'], true) && $interventionDetails === '') $interventionFormErrors[] = 'Describe the planned or completed intervention.';

    $contactDate = null;
    if ($contactStatus !== 'Not contacted') {
        $parsedContactDate = DateTimeImmutable::createFromFormat('!Y-m-d', $contactDateInput);
        if (!$parsedContactDate || $parsedContactDate->format('Y-m-d') !== $contactDateInput) {
            $interventionFormErrors[] = 'Enter a valid contact date for the outreach attempt.';
        } else {
            $contactDate = $contactDateInput;
        }
    }

    $followUpDate = null;
    if ($followUpDateInput !== '') {
        $parsedFollowUpDate = DateTimeImmutable::createFromFormat('!Y-m-d', $followUpDateInput);
        if (!$parsedFollowUpDate || $parsedFollowUpDate->format('Y-m-d') !== $followUpDateInput) {
            $interventionFormErrors[] = 'Enter a valid follow-up date.';
        } else {
            $followUpDate = $followUpDateInput;
        }
    }

    if (!$interventionFormErrors) {
        try {
            $studentExists = db()->prepare('SELECT COUNT(*) FROM students WHERE id = ?');
            $studentExists->execute([$studentId]);
            if ((int) $studentExists->fetchColumn() < 1) {
                $interventionFormErrors[] = 'That student profile could not be found. Refresh the page and try again.';
            } else {
                $insert = db()->prepare('INSERT INTO intervention_log (student_id, advisor_user_id, contact_status, contact_date, discussion_status, problems_discussed, intervention_status, intervention_details, follow_up_date, follow_up_status, case_status, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $insert->execute([
                    $studentId,
                    (int) current_user()['id'],
                    $contactStatus,
                    $contactDate,
                    $discussionStatus,
                    $problemsDiscussed !== '' ? $problemsDiscussed : null,
                    $interventionStatus,
                    $interventionDetails !== '' ? $interventionDetails : null,
                    $followUpDate,
                    $followUpStatus,
                    $caseStatus,
                    $advisorNotes !== '' ? $advisorNotes : null,
                ]);
                $_SESSION['flash'] = ['type' => 'success', 'message' => 'Advisor follow-up was recorded.'];
                redirect('/Ahmad/pages/risk.php?section=interventions');
            }
        } catch (Throwable $error) {
            error_log('Intervention log save failed: ' . get_class($error));
            $interventionFormErrors[] = 'The follow-up could not be saved. Check the database and try again.';
        }
    }
}
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$pageTitle = match ($riskSection) {
    'analysis' => 'Risk Analysis',
    'interventions' => 'Intervention Tracking',
    default => 'Risk Levels',
};
$activePage = 'risk';
$metrics = dashboard_metrics();
$students = fetch_students_with_risk();
$thresholds = risk_thresholds();
$snapshotMeta = null;
$savedAssessments = [];
if (!$advisorAccess && $riskSection === 'analysis') {
    $snapshotMeta = db()->query('SELECT COUNT(*) AS snapshots, MAX(assessed_at) AS assessed_at FROM risk_assessments WHERE assessed_by IS NOT NULL')->fetch();
    $savedAssessments = db()->query("SELECT ra.*, s.name AS student_name, s.matric_no, u.name AS assessor_name FROM risk_assessments ra JOIN (SELECT student_id, MAX(id) AS latest_id FROM risk_assessments WHERE assessed_by IS NOT NULL GROUP BY student_id) latest ON latest.latest_id = ra.id JOIN students s ON s.id = ra.student_id LEFT JOIN users u ON u.id = ra.assessed_by ORDER BY FIELD(ra.risk_level, 'High Risk', 'Medium Risk', 'Inconclusive', 'Low Risk'), s.name LIMIT 20")->fetchAll();
}
$groups = ['Low Risk' => [], 'Medium Risk' => [], 'High Risk' => [], 'Inconclusive' => []];
$reviewStudents = array_values(array_filter($students, static fn (array $student): bool => $student['requires_review']));
usort($reviewStudents, static function (array $left, array $right): int {
    $riskOrder = ['High Risk' => 0, 'Medium Risk' => 1, 'Inconclusive' => 2, 'Low Risk' => 3];
    $priority = ($riskOrder[$left['risk']] ?? 4) <=> ($riskOrder[$right['risk']] ?? 4);
    if ($priority !== 0) return $priority;
    $flagCount = count($right['review_flags']) <=> count($left['review_flags']);
    if ($flagCount !== 0) return $flagCount;
    return (float) $left['regression']['slope'] <=> (float) $right['regression']['slope'];
});
foreach ($students as $student) {
    if (isset($groups[$student['risk']])) $groups[$student['risk']][] = $student;
}
$latestInterventions = [];
$interventionHistory = [];
$followupReminders = [];
if ($riskSection === 'interventions') {
    $latestStmt = db()->prepare("SELECT il.*, s.name AS student_name, s.matric_no, s.programme, u.name AS advisor_name FROM intervention_log il JOIN (SELECT student_id, MAX(id) AS latest_id FROM intervention_log GROUP BY student_id) latest ON latest.latest_id = il.id JOIN students s ON s.id = il.student_id JOIN advisor_student_assignments asa ON asa.student_id = s.id AND asa.advisor_user_id = ? LEFT JOIN users u ON u.id = il.advisor_user_id ORDER BY CASE il.case_status WHEN 'Open' THEN 0 WHEN 'Monitoring' THEN 1 ELSE 2 END, il.follow_up_date IS NULL, il.follow_up_date, il.created_at DESC");
    $latestStmt->execute([(int) current_user()['id']]);
    $historyStmt = db()->prepare('SELECT il.*, s.name AS student_name, s.matric_no, u.name AS advisor_name FROM intervention_log il JOIN students s ON s.id = il.student_id JOIN advisor_student_assignments asa ON asa.student_id = s.id AND asa.advisor_user_id = ? LEFT JOIN users u ON u.id = il.advisor_user_id ORDER BY il.created_at DESC, il.id DESC');
    $historyStmt->execute([(int) current_user()['id']]);
    $latestInterventions = $latestStmt->fetchAll();
    $interventionHistory = $historyStmt->fetchAll();
    if ($advisorAccess) $followupReminders = advisor_followup_reminders((int) current_user()['id']);
}

include __DIR__ . '/../includes/header.php';
?>
<div class="section-heading mb-4">
    <div>
        <p class="eyebrow">Risk radar</p>
        <h2><?= e($pageTitle) ?></h2>
        <p class="dashboard-intro"><?= match ($riskSection) { 'analysis' => 'Review the indicators and trends behind student risk classifications.', 'interventions' => 'Record advisor outreach, challenges discussed, support provided, and planned follow-up.', default => 'See the current student groups and open a profile for individual context.' } ?></p>
    </div>
    <?php if ($riskSection === 'levels'): ?>
        <a class="chart-pill" href="/Ahmad/pages/risk.php?section=analysis">View risk analysis</a>
    <?php else: ?>
        <a class="chart-pill" href="/Ahmad/pages/risk.php?section=levels">View risk levels</a>
    <?php endif; ?>
</div>

<?php if ($riskSection === 'levels'): ?>
<div class="row g-3 mb-4 analytics-metrics">
    <div class="col-sm-6 col-xl"><div class="metric-card glass-card dashboard-stat risk-count-high"><p>High risk</p><h3><?= count($groups['High Risk']) ?></h3></div></div>
    <div class="col-sm-6 col-xl"><div class="metric-card glass-card dashboard-stat risk-count-medium"><p>Medium risk</p><h3><?= count($groups['Medium Risk']) ?></h3></div></div>
    <div class="col-sm-6 col-xl"><div class="metric-card glass-card dashboard-stat risk-count-low"><p>Low risk</p><h3><?= count($groups['Low Risk']) ?></h3></div></div>
    <div class="col-sm-6 col-xl"><div class="metric-card glass-card dashboard-stat risk-count-inconclusive"><p>Inconclusive</p><h3><?= count($groups['Inconclusive']) ?></h3><small>Fewer than three semesters</small></div></div>
    <div class="col-sm-6 col-xl"><div class="metric-card glass-card dashboard-stat stat-risk"><p>Students to review</p><h3><?= count($reviewStudents) ?></h3></div></div>
</div>
<section class="glass-card table-card mt-4 risk-review-queue">
    <div class="section-heading"><div><p class="eyebrow">Early detection</p><h3>Students flagged for review</h3><p class="dashboard-intro">Includes threshold-classified students and students with elevated GPA variability or recent/repeated failures. Supporting indicators trigger review without changing the slope-based risk category.</p><small class="chart-subtitle">Additional triggers: GPA coefficient of variation ≥ 25% with at least three semesters, any latest-semester F grade, or F grades in two or more semesters.</small></div><span class="chart-pill"><?= count($reviewStudents) ?> students</span></div>
    <div class="table-responsive"><table class="table modern-table align-middle"><thead><tr><th>Student</th><th>Risk level</th><th>CGPA slope</th><th>Review triggers</th><th>Action</th></tr></thead><tbody>
    <?php foreach ($reviewStudents as $student): ?>
        <tr><td><strong><?= e($student['name']) ?></strong><small><?= e($student['matric_no']) ?></small></td><td><span class="badge bg-<?= e(risk_class($student['risk'])) ?>"><?= e($student['risk']) ?></span></td><td><?= number_format((float) $student['regression']['slope'], 3) ?></td><td><?= e(implode(' · ', $student['review_flags'])) ?><small>Course-grade coverage: <?= (int) $student['failure_metrics']['semesters_with_course_grades'] ?> / <?= (int) $student['failure_metrics']['semesters_total'] ?> terms</small></td><td><div class="risk-row-actions"><a class="btn btn-sm btn-view" href="/Ahmad/pages/risk_detail.php?id=<?= (int) $student['id'] ?>">Review profile</a><?php if ($advisorAccess): ?><a class="btn btn-sm btn-primary" href="/Ahmad/pages/risk.php?section=interventions&amp;student_id=<?= (int) $student['id'] ?>#intervention-form">Start follow-up</a><?php endif; ?></div></td></tr>
    <?php endforeach; ?>
    <?php if (!$reviewStudents): ?><tr><td colspan="5">No students currently meet the review triggers.</td></tr><?php endif; ?>
    </tbody></table></div>
</section>
<div class="row g-4 align-items-stretch">
    <div class="col-xl-4"><div class="glass-card chart-card risk-summary-card"><div class="chart-card-header"><div><p class="eyebrow">Risk distribution</p><h3>Classification mix</h3><small class="chart-subtitle">Share of students by current risk level.</small></div></div><div class="chart-canvas-shell chart-donut-shell"><canvas id="riskDistributionChart" height="240" data-values='<?= e(json_encode(array_values($metrics['distribution']))) ?>'></canvas></div></div></div>
    <div class="col-xl-8">
        <div class="row g-3 risk-level-columns">
            <?php foreach ($groups as $risk => $items): ?>
                <div class="col-md-6"><section class="risk-column glass-card risk-column-<?= e(risk_class($risk)) ?>">
                    <div class="risk-column-head"><span class="risk-dot <?= e(risk_class($risk)) ?>"></span><div><h3><?= e($risk) ?></h3><p><?= count($items) ?> students</p></div></div>
                    <?php if (!$items): ?><p class="risk-empty-state">No students are currently classified as <?= e(strtolower($risk)) ?>.</p><?php endif; ?>
                    <?php foreach ($items as $student): ?>
                        <a class="risk-student-card" href="/Ahmad/pages/risk_detail.php?id=<?= (int) $student['id'] ?>">
                            <div class="student-cell"><span class="avatar"><?= e(substr($student['name'], 0, 1)) ?></span><div><strong><?= e($student['name']) ?></strong><small>GPA <?= number_format((float) $student['latest_gpa'], 2) ?> · <?= $student['failed_courses'] === null ? 'Course grades unavailable' : (int) $student['failed_courses'] . ' latest F grades' ?></small></div></div>
                            <span class="chevron">›</span>
                        </a>
                    <?php endforeach; ?>
                </section></div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php elseif ($riskSection === 'analysis'): ?>
<?php if (!$advisorAccess): ?>
    <?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?>" role="status"><?= e($flash['message']) ?></div><?php endif; ?>
    <section class="glass-card risk-snapshot-panel mb-4">
        <div><p class="eyebrow">Assessment record</p><h3>Save a system-wide risk snapshot</h3><p class="dashboard-intro">Store the current risk level, CGPA slope, variability, failure flags, and course-grade coverage for each student. This creates a dated assessment record and does not alter academic source records.</p>
            <small class="chart-subtitle"><?= (int) ($snapshotMeta['snapshots'] ?? 0) ?> saved assessment records<?= !empty($snapshotMeta['assessed_at']) ? ' · Latest run ' . e(date('d M Y, H:i', strtotime($snapshotMeta['assessed_at']))) : ' · No assessment run saved yet' ?></small>
        </div>
        <form method="post" action="/Ahmad/pages/risk.php?section=analysis" onsubmit="return confirm('Save a new risk assessment snapshot for all students?');">
            <?= csrf_field() ?><input type="hidden" name="form_type" value="run_assessment_snapshot">
            <button type="submit" class="btn btn-primary btn-strong-action">Run and save assessment</button>
        </form>
    </section>
<?php endif; ?>
<div class="row g-4 align-items-stretch">
    <div class="col-xl-4"><div class="glass-card chart-card risk-summary-card"><div class="chart-card-header"><div><p class="eyebrow">Risk distribution</p><h3>Classification mix</h3><small class="chart-subtitle">Students currently grouped by risk level.</small></div></div><div class="chart-canvas-shell chart-donut-shell"><canvas id="riskDistributionChart" height="240" data-values='<?= e(json_encode(array_values($metrics['distribution']))) ?>'></canvas></div></div></div>
    <div class="col-xl-8"><div class="glass-card table-card risk-analysis-table">
        <div class="section-heading"><div><p class="eyebrow">Performance trajectory</p><h3>Regression Analysis</h3><p class="dashboard-intro">Slope and current standing used to guide advisor review.</p></div></div>
        <div class="table-responsive"><table class="table modern-table align-middle"><thead><tr><th>Student</th><th>CGPA</th><th>Slope</th><th>Trend</th><th>Risk</th><th>Suggested action</th></tr></thead><tbody>
        <?php foreach ($students as $student): ?>
            <tr><td><strong><?= e($student['name']) ?></strong><small><?= e($student['matric_no']) ?></small></td><td><?= number_format((float) $student['latest_cgpa'], 2) ?></td><td><?= number_format((float) $student['regression']['slope'], 3) ?></td><td><span class="badge trend-badge"><?= e($student['regression']['trend']) ?></span></td><td><span class="badge bg-<?= e(risk_class($student['risk'])) ?>"><?= e($student['risk']) ?></span></td><td><?= e($student['risk_action']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$students): ?><tr><td colspan="6">No academic records are available for analysis.</td></tr><?php endif; ?>
        </tbody></table></div>
    </div></div>
</div>
<div class="glass-card mt-4 table-card risk-rule-card">
    <div class="section-heading"><div><p class="eyebrow">Classification reference</p><h3>Risk Rule Matrix</h3></div></div>
    <div class="table-responsive"><table class="table modern-table align-middle"><thead><tr><th>Risk level</th><th>Performance signal</th><th>Current CGPA</th><th>Advisor response</th></tr></thead><tbody>
        <tr><td><span class="badge bg-danger">High Risk</span></td><td>Declining slope</td><td>Below <?= number_format((float) $thresholds['cgpa_threshold'], 2) ?></td><td>Prioritize advisor follow-up.</td></tr>
        <tr><td><span class="badge bg-danger">High Risk</span></td><td>Sharp decline (slope ≤ <?= number_format((float) $thresholds['severe_slope'], 2) ?>)</td><td>Any</td><td>Arrange early intervention.</td></tr>
        <tr><td><span class="badge bg-warning">Medium Risk</span></td><td>Declining slope</td><td><?= number_format((float) $thresholds['cgpa_threshold'], 2) ?> or above</td><td>Monitor next semester results.</td></tr>
        <tr><td><span class="badge bg-warning">Medium Risk</span></td><td>Stable or improving slope</td><td>Below <?= number_format((float) $thresholds['cgpa_threshold'], 2) ?></td><td>Offer targeted academic support.</td></tr>
        <tr><td><span class="badge bg-success">Low Risk</span></td><td>Stable or improving</td><td><?= number_format((float) $thresholds['cgpa_threshold'], 2) ?> or above</td><td>Continue routine monitoring.</td></tr>
        <tr><td><span class="badge bg-secondary">Inconclusive</span></td><td>Fewer than <?= (int) $thresholds['minimum_semesters'] ?> recorded semesters</td><td>Any</td><td>Wait for sufficient history; do not infer low risk.</td></tr>
    </tbody></table></div>
</div>
<?php if (!$advisorAccess): ?>
<section class="glass-card table-card mt-4 risk-saved-assessments">
    <div class="section-heading"><div><p class="eyebrow">Saved assessment results</p><h3>Latest snapshot by student</h3><p class="dashboard-intro">A saved record of the last assessment run. The live risk view above recalculates from current academic data.</p></div></div>
    <div class="table-responsive"><table class="table modern-table align-middle"><thead><tr><th>Student</th><th>Assessed</th><th>Risk level</th><th>CGPA</th><th>Slope</th><th>CV</th><th>F courses</th><th>Review signals</th></tr></thead><tbody>
    <?php foreach ($savedAssessments as $assessment):
        $snapshotFlags = json_decode((string) ($assessment['review_flags'] ?? '[]'), true);
        if (!is_array($snapshotFlags)) $snapshotFlags = [];
    ?>
        <tr><td><strong><?= e($assessment['student_name']) ?></strong><small><?= e($assessment['matric_no']) ?></small></td><td><?= e(date('d M Y, H:i', strtotime($assessment['assessed_at']))) ?><small><?= e($assessment['assessor_name'] ?? 'Admin account unavailable') ?></small></td><td><span class="badge bg-<?= e(risk_class($assessment['risk_level'])) ?>"><?= e($assessment['risk_level']) ?></span></td><td><?= number_format((float) $assessment['gpa_snapshot'], 2) ?></td><td><?= $assessment['gpa_slope'] === null ? 'Not available' : number_format((float) $assessment['gpa_slope'], 3) ?></td><td><?= $assessment['coefficient_of_variation'] === null ? 'Not available' : number_format((float) $assessment['coefficient_of_variation'], 1) . '%' ?></td><td><?= (int) $assessment['failed_courses'] ?><?= !(int) $assessment['course_grade_data_available'] ? ' · detail missing' : '' ?></td><td><?= $snapshotFlags ? e(implode(' · ', $snapshotFlags)) : 'No active review triggers' ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$savedAssessments): ?><tr><td colspan="8">No saved assessments yet. Run an assessment to create the first snapshot.</td></tr><?php endif; ?>
    </tbody></table></div>
</section>
<?php endif; ?>
<?php else: ?>
<?php if ($flash): ?>
    <div class="alert alert-<?= e($flash['type'] === 'success' ? 'success' : 'danger') ?>" role="status"><?= e($flash['message']) ?></div>
<?php endif; ?>
<?php if ($advisorAccess): ?>
<?php
    $overdueFollowups = count(array_filter($followupReminders, static fn (array $item): bool => followup_urgency($item['follow_up_date']) === 'Overdue'));
    $todayFollowups = count(array_filter($followupReminders, static fn (array $item): bool => followup_urgency($item['follow_up_date']) === 'Due today'));
    $soonFollowups = count(array_filter($followupReminders, static fn (array $item): bool => followup_urgency($item['follow_up_date']) === 'Due soon'));
    $unscheduledFollowups = count(array_filter($followupReminders, static fn (array $item): bool => followup_urgency($item['follow_up_date']) === 'Unscheduled'));
?>
<section class="glass-card followup-reminder-panel">
    <div class="section-heading report-section-heading">
        <div><p class="eyebrow">Advisor follow-up queue</p><h3>Due and upcoming follow-ups</h3><p class="dashboard-intro">Pending follow-ups due within seven days, overdue, or still missing a date.</p></div>
        <div class="followup-queue-counts"><span class="followup-count followup-count-overdue"><?= $overdueFollowups ?> overdue</span><span class="followup-count followup-count-today"><?= $todayFollowups ?> due today</span><span class="followup-count followup-count-due-soon"><?= $soonFollowups ?> due this week</span><span class="followup-count followup-count-unscheduled"><?= $unscheduledFollowups ?> unscheduled</span></div>
    </div>
    <?php if ($followupReminders): ?>
    <div class="table-responsive"><table class="table modern-table align-middle followup-reminder-table"><thead><tr><th>Student</th><th>Due date</th><th>Case</th><th>Action</th></tr></thead><tbody>
        <?php foreach (array_slice($followupReminders, 0, 8) as $reminder): $urgency = followup_urgency($reminder['follow_up_date']); ?>
            <tr><td><a class="admin-student-link" href="/Ahmad/pages/risk_detail.php?id=<?= (int) $reminder['student_id'] ?>"><strong><?= e($reminder['student_name']) ?></strong><small><?= e($reminder['matric_no']) ?> · <?= e($reminder['programme'] ?? '') ?></small></a></td><td><span class="followup-count followup-count-<?= e(strtolower(str_replace(' ', '-', $urgency))) ?>"><?= e($urgency) ?></span><small><?= $reminder['follow_up_date'] ? e(date('d M Y', strtotime($reminder['follow_up_date']))) : 'Set a date when logging the update' ?></small></td><td><?= e($reminder['case_status']) ?><small><?= e($reminder['follow_up_status']) ?></small></td><td><a class="btn btn-sm btn-primary" href="/Ahmad/pages/risk.php?section=interventions&amp;student_id=<?= (int) $reminder['student_id'] ?>#intervention-form">Log follow-up</a></td></tr>
        <?php endforeach; ?>
    </tbody></table></div>
    <?php else: ?><p class="followup-empty-state">No follow-ups are due in the next seven days. Future follow-ups will appear here when they are due.</p><?php endif; ?>
</section>
<?php endif; ?>
<section class="report-kpi-grid report-kpi-grid-four intervention-status-kpis" aria-label="Advisor follow-up status">
    <?php
    $reachedCount = count(array_filter($latestInterventions, static fn (array $log): bool => $log['contact_status'] === 'Reached'));
    $discussedCount = count(array_filter($latestInterventions, static fn (array $log): bool => $log['discussion_status'] === 'Discussed'));
    $interventionCount = count(array_filter($latestInterventions, static fn (array $log): bool => $log['intervention_status'] === 'Made'));
    $pendingCount = count(array_filter($latestInterventions, static fn (array $log): bool => $log['follow_up_status'] === 'Pending' && $log['case_status'] !== 'Resolved'));
    ?>
    <article class="report-kpi"><span>Students reached</span><strong><?= $reachedCount ?></strong><small>Latest logged contact</small></article>
    <article class="report-kpi"><span>Problems discussed</span><strong><?= $discussedCount ?></strong><small>Latest logged discussion</small></article>
    <article class="report-kpi report-kpi-failures"><span>Interventions made</span><strong><?= $interventionCount ?></strong><small>Latest logged support</small></article>
    <article class="report-kpi report-kpi-risk"><span>Follow-ups pending</span><strong><?= $pendingCount ?></strong><small>Open or monitoring cases</small></article>
</section>

    <section class="glass-card intervention-log-panel">
    <div class="section-heading report-section-heading">
        <div><p class="eyebrow">Advisor follow-up</p><h3>Record a student contact</h3><p class="dashboard-intro">Each entry creates a dated history record. Add a new entry when contact or case progress changes.</p></div>
    </div>
    <?php if ($interventionFormErrors): ?>
        <div class="form-feedback" role="alert"><strong>Follow-up not saved.</strong><ul><?php foreach ($interventionFormErrors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>
    <form id="intervention-form" method="post" action="/Ahmad/pages/risk.php?section=interventions" class="intervention-log-form">
        <?= csrf_field() ?>
        <input type="hidden" name="form_type" value="log_intervention">
        <div class="intervention-form-field intervention-form-student"><label for="interventionStudent">Student</label><select id="interventionStudent" name="student_id" required><option value="">Select a student</option><?php foreach ($students as $student): ?><option value="<?= (int) $student['id'] ?>" <?= (string) ($postedIntervention['student_id'] ?? '') === (string) $student['id'] ? 'selected' : '' ?>><?= e($student['name']) ?> · <?= e($student['matric_no']) ?> · <?= e($student['risk']) ?></option><?php endforeach; ?></select></div>
        <div class="intervention-form-field"><label for="contactStatus">Contact status</label><select id="contactStatus" name="contact_status" required><?php foreach (['Not contacted', 'Attempted', 'Reached'] as $option): ?><option value="<?= e($option) ?>" <?= ($postedIntervention['contact_status'] ?? 'Not contacted') === $option ? 'selected' : '' ?>><?= e($option) ?></option><?php endforeach; ?></select></div>
        <div class="intervention-form-field"><label for="contactDate">Contact date</label><input id="contactDate" type="date" name="contact_date" value="<?= e((string) ($postedIntervention['contact_date'] ?? date('Y-m-d'))) ?>"></div>
        <div class="intervention-form-field"><label for="discussionStatus">Problems discussed?</label><select id="discussionStatus" name="discussion_status" required><?php foreach (['Not discussed', 'Discussed'] as $option): ?><option value="<?= e($option) ?>" <?= ($postedIntervention['discussion_status'] ?? 'Not discussed') === $option ? 'selected' : '' ?>><?= e($option) ?></option><?php endforeach; ?></select></div>
        <div class="intervention-form-field intervention-form-wide"><label for="problemsDiscussed">Problems or barriers discussed</label><textarea id="problemsDiscussed" name="problems_discussed" rows="3" maxlength="4000" placeholder="For example, course difficulty, health, finances, or workload"><?= e((string) ($postedIntervention['problems_discussed'] ?? '')) ?></textarea></div>
        <div class="intervention-form-field"><label for="interventionStatus">Intervention status</label><select id="interventionStatus" name="intervention_status" required><?php foreach (['Not made', 'Planned', 'Made'] as $option): ?><option value="<?= e($option) ?>" <?= ($postedIntervention['intervention_status'] ?? 'Not made') === $option ? 'selected' : '' ?>><?= e($option) ?></option><?php endforeach; ?></select></div>
        <div class="intervention-form-field"><label for="caseStatus">Case status</label><select id="caseStatus" name="case_status" required><?php foreach (['Open', 'Monitoring', 'Resolved'] as $option): ?><option value="<?= e($option) ?>" <?= ($postedIntervention['case_status'] ?? 'Open') === $option ? 'selected' : '' ?>><?= e($option) ?></option><?php endforeach; ?></select></div>
        <div class="intervention-form-field intervention-form-wide"><label for="interventionDetails">Support provided or planned</label><textarea id="interventionDetails" name="intervention_details" rows="3" maxlength="4000" placeholder="Record tutoring, referral, study plan, or other agreed support"><?= e((string) ($postedIntervention['intervention_details'] ?? '')) ?></textarea></div>
        <div class="intervention-form-field"><label for="followUpDate">Next follow-up date</label><input id="followUpDate" type="date" name="follow_up_date" value="<?= e((string) ($postedIntervention['follow_up_date'] ?? '')) ?>"></div>
        <div class="intervention-form-field"><label for="followUpStatus">Follow-up status</label><select id="followUpStatus" name="follow_up_status" required><?php foreach (['Pending', 'Completed', 'Not required'] as $option): ?><option value="<?= e($option) ?>" <?= ($postedIntervention['follow_up_status'] ?? 'Pending') === $option ? 'selected' : '' ?>><?= e($option) ?></option><?php endforeach; ?></select></div>
        <div class="intervention-form-field intervention-form-wide"><label for="advisorNotes">Additional advisor notes</label><textarea id="advisorNotes" name="advisor_notes" rows="2" maxlength="4000" placeholder="Optional context for the next advisor review"><?= e((string) ($postedIntervention['advisor_notes'] ?? '')) ?></textarea></div>
        <div class="intervention-form-actions"><button class="btn btn-primary" type="submit">Save follow-up entry</button><small>Notes are shared with authorized advisors and administrators for monitoring.</small></div>
    </form>
</section>

<section class="glass-card table-card intervention-tracker-card">
    <div class="section-heading report-section-heading"><div><p class="eyebrow">Current tracking status</p><h3>Latest follow-up by student</h3><p class="dashboard-intro">The latest entry for each student shows their current case and follow-up status.</p></div><span class="chart-pill"><?= count($latestInterventions) ?> tracked</span></div>
    <?php if ($latestInterventions): ?>
    <div class="table-responsive"><table class="table modern-table align-middle intervention-tracker-table"><thead><tr><th>Student</th><th>Contact</th><th>Discussion</th><th>Intervention</th><th>Next follow-up</th><th>Case</th><th>Advisor</th></tr></thead><tbody>
        <?php foreach ($latestInterventions as $log): ?>
            <tr>
                <td><strong><?= e($log['student_name']) ?></strong><small><?= e($log['matric_no']) ?> · <?= e($log['programme'] ?? '') ?></small></td>
                <td><span class="tracking-status tracking-<?= $log['contact_status'] === 'Reached' ? 'complete' : ($log['contact_status'] === 'Attempted' ? 'pending' : 'neutral') ?>"><?= e($log['contact_status']) ?></span><small><?= $log['contact_date'] ? e(date('d M Y', strtotime($log['contact_date']))) : 'No contact date' ?></small></td>
                <td><strong><?= e($log['discussion_status']) ?></strong><?php if ($log['problems_discussed']): ?><small><?= e($log['problems_discussed']) ?></small><?php endif; ?></td>
                <td><span class="tracking-status tracking-<?= $log['intervention_status'] === 'Made' ? 'complete' : ($log['intervention_status'] === 'Planned' ? 'pending' : 'neutral') ?>"><?= e($log['intervention_status']) ?></span><?php if ($log['intervention_details']): ?><small><?= e($log['intervention_details']) ?></small><?php endif; ?></td>
                <td><strong><?= $log['follow_up_date'] ? e(date('d M Y', strtotime($log['follow_up_date']))) : 'Not scheduled' ?></strong><small><?= e($log['follow_up_status']) ?></small></td>
                <td><span class="tracking-status tracking-case-<?= strtolower(e($log['case_status'])) ?>"><?= e($log['case_status']) ?></span></td>
                <td><?= e($log['advisor_name'] ?? 'Account removed') ?><small><?= e(date('d M Y', strtotime($log['created_at']))) ?></small></td>
            </tr>
        <?php endforeach; ?>
    </tbody></table></div>
    <?php else: ?><p class="report-empty-state">No follow-ups are recorded yet. Use the form above to add the first entry.</p><?php endif; ?>
</section>

<details class="intervention-history-panel">
    <summary>View full follow-up history (<?= count($interventionHistory) ?> entries)</summary>
    <?php if ($interventionHistory): ?>
    <div class="table-responsive"><table class="table modern-table align-middle intervention-tracker-table"><thead><tr><th>Logged</th><th>Student</th><th>Contact</th><th>Problems discussed</th><th>Intervention</th><th>Follow-up / case status</th><th>Advisor notes</th><th>Advisor</th></tr></thead><tbody>
        <?php foreach ($interventionHistory as $log): ?>
            <tr>
                <td><?= e(date('d M Y', strtotime($log['created_at']))) ?></td>
                <td><strong><?= e($log['student_name']) ?></strong><small><?= e($log['matric_no']) ?></small></td>
                <td><?= e($log['contact_status']) ?><small><?= $log['contact_date'] ? e(date('d M Y', strtotime($log['contact_date']))) : 'No contact date' ?></small></td>
                <td><?= e($log['discussion_status']) ?><?php if ($log['problems_discussed']): ?><small><?= e($log['problems_discussed']) ?></small><?php endif; ?></td>
                <td><?= e($log['intervention_status']) ?><?php if ($log['intervention_details']): ?><small><?= e($log['intervention_details']) ?></small><?php endif; ?></td>
                <td><?= $log['follow_up_date'] ? e(date('d M Y', strtotime($log['follow_up_date']))) : 'No date' ?><small><?= e($log['follow_up_status']) ?> · <?= e($log['case_status']) ?></small></td>
                <td><?= e($log['notes'] ?? '') ?></td>
                <td><?= e($log['advisor_name'] ?? 'Account removed') ?></td>
            </tr>
        <?php endforeach; ?>
    </tbody></table></div>
    <?php else: ?><p class="report-empty-state">History entries will appear here after a follow-up is recorded.</p><?php endif; ?>
</details>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
