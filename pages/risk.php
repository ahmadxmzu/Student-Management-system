<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_role(['Admin', 'Academic Advisor']);
verify_csrf_token();

$advisorAccess = (current_user()['role'] ?? '') === 'Academic Advisor';
$riskSection = (string) ($_GET['section'] ?? 'levels');
if (!in_array($riskSection, $advisorAccess ? ['levels', 'interventions'] : ['levels', 'analysis'], true)) $riskSection = 'levels';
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
    'interventions' => 'Student Follow-ups',
    default => 'Risk Levels',
};
$bodyClass = $riskSection === 'interventions' && $advisorAccess ? 'page-student-followups' : '';
$activePage = 'risk';
$metrics = dashboard_metrics();
$riskFacultyId = filter_var($_GET['faculty_id'] ?? '', FILTER_VALIDATE_INT) ?: null;
$riskProgramId = filter_var($_GET['program_id'] ?? '', FILTER_VALIDATE_INT) ?: null;
$riskSessionId = filter_var($_GET['session_id'] ?? '', FILTER_VALIDATE_INT) ?: null;
$riskSemesterNo = filter_var($_GET['semester_no'] ?? '', FILTER_VALIDATE_INT) ?: null;
$riskFaculties = academic_faculties();
$riskPrograms = academic_programs();
$followupProgramId = filter_var($_GET['followup_program_id'] ?? '', FILTER_VALIDATE_INT) ?: null;
$riskSessions = academic_sessions();
$riskSemesters = db()->query('SELECT DISTINCT semester_no FROM academic_semesters ORDER BY semester_no')->fetchAll();
$students = fetch_students_with_risk(null, null, $riskFacultyId, $riskProgramId, $riskSessionId, $riskSemesterNo);
$thresholds = risk_thresholds();
$savedAssessments = [];
$assessmentRuns = [];
if (!$advisorAccess && $riskSection === 'analysis') {
    $assessmentRuns = db()->query("SELECT MIN(ra.assessed_at) AS assessed_at, ra.assessed_by, u.name AS assessor_name, COUNT(*) AS student_count, SUM(ra.risk_level = 'Low Risk') AS low_count, SUM(ra.risk_level = 'Medium Risk') AS medium_count, SUM(ra.risk_level = 'High Risk') AS high_count, SUM(ra.risk_level = 'Inconclusive') AS inconclusive_count FROM risk_assessments ra LEFT JOIN users u ON u.id = ra.assessed_by WHERE ra.assessed_by IS NOT NULL GROUP BY DATE_FORMAT(ra.assessed_at, '%Y-%m-%d %H:%i:%s'), ra.assessed_by, u.name ORDER BY assessed_at DESC LIMIT 20")->fetchAll();
    $savedAssessments = db()->query("SELECT ra.*, s.name AS student_name, s.matric_no, s.programme, s.faculty, u.name AS assessor_name FROM risk_assessments ra JOIN (SELECT student_id, MAX(id) AS latest_id FROM risk_assessments WHERE assessed_by IS NOT NULL GROUP BY student_id) latest ON latest.latest_id = ra.id JOIN students s ON s.id = ra.student_id LEFT JOIN users u ON u.id = ra.assessed_by ORDER BY FIELD(ra.risk_level, 'High Risk', 'Medium Risk', 'Inconclusive', 'Low Risk'), s.name LIMIT 20")->fetchAll();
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
$analysisCoverage = ['students_without_results' => 0, 'students_without_course_grades' => 0, 'semester_records' => 0, 'covered_semester_records' => 0, 'students_with_insufficient_history' => 0];
foreach ($students as $student) {
    $failureMetrics = $student['failure_metrics'];
    $analysisCoverage['semester_records'] += (int) $failureMetrics['semesters_total'];
    $analysisCoverage['covered_semester_records'] += (int) $failureMetrics['semesters_with_course_grades'];
    if ((int) $student['regression']['semester_count'] === 0) $analysisCoverage['students_without_results']++;
    if (!(bool) $failureMetrics['has_course_grade_data']) $analysisCoverage['students_without_course_grades']++;
    if ((int) $student['regression']['semester_count'] < (int) $thresholds['minimum_semesters']) $analysisCoverage['students_with_insufficient_history']++;
}
$analysisCoverage['course_grade_percent'] = $analysisCoverage['semester_records'] > 0 ? round(100 * $analysisCoverage['covered_semester_records'] / $analysisCoverage['semester_records'], 1) : 0.0;
$latestInterventions = [];
$interventionHistory = [];
$followupReminders = [];
if ($riskSection === 'interventions') {
    $latestStmt = db()->prepare("SELECT il.*, s.name AS student_name, s.matric_no, s.programme, s.faculty, u.name AS advisor_name FROM intervention_log il JOIN (SELECT student_id, MAX(id) AS latest_id FROM intervention_log GROUP BY student_id) latest ON latest.latest_id = il.id JOIN students s ON s.id = il.student_id JOIN advisor_student_assignments asa ON asa.student_id = s.id AND asa.advisor_user_id = ? LEFT JOIN users u ON u.id = il.advisor_user_id ORDER BY CASE il.case_status WHEN 'Open' THEN 0 WHEN 'Monitoring' THEN 1 ELSE 2 END, il.follow_up_date IS NULL, il.follow_up_date, il.created_at DESC");
    $latestStmt->execute([(int) current_user()['id']]);
    $historyStmt = db()->prepare('SELECT il.*, s.name AS student_name, s.matric_no, s.programme, s.faculty, u.name AS advisor_name FROM intervention_log il JOIN students s ON s.id = il.student_id JOIN advisor_student_assignments asa ON asa.student_id = s.id AND asa.advisor_user_id = ? LEFT JOIN users u ON u.id = il.advisor_user_id ORDER BY il.created_at DESC, il.id DESC');
    $historyStmt->execute([(int) current_user()['id']]);
    $latestInterventions = $latestStmt->fetchAll();
    $interventionHistory = $historyStmt->fetchAll();
    $studentRiskById = array_column($students, null, 'id');
    foreach ($latestInterventions as &$log) {
        $profile = $studentRiskById[(int) $log['student_id']] ?? [];
        $log['latest_session_label'] = $profile['latest_session_label'] ?? null;
        $log['latest_semester_no'] = $profile['latest_semester_no'] ?? null;
        $log['latest_gpa'] = $profile['latest_gpa'] ?? null;
        $log['latest_cgpa'] = $profile['latest_cgpa'] ?? null;
    }
    unset($log);
    if ($advisorAccess) $followupReminders = advisor_followup_reminders((int) current_user()['id'], $followupProgramId);
}

include __DIR__ . '/../includes/header.php';
?>
<?php if ($riskSection === 'levels'): ?>
<?php if (!$advisorAccess): ?>
<div class="risk-level-page-actions"><a class="chart-pill" href="/Ahmad/pages/risk.php?section=analysis">View risk analysis</a></div>
<?php endif; ?>
<?php elseif (!$advisorAccess): ?>
<div class="risk-level-page-actions"><a class="chart-pill" href="/Ahmad/pages/risk.php?section=levels">View risk levels</a></div>
<?php endif; ?>

<?php if ($riskSection === 'levels'): ?>
<div class="risk-level-kpis">
    <article class="metric-card glass-card dashboard-stat risk-count-high"><p><?= risk_icon_markup('High Risk') ?>High risk</p><h3><?= count($groups['High Risk']) ?></h3></article>
    <article class="metric-card glass-card dashboard-stat risk-count-medium"><p><?= risk_icon_markup('Medium Risk') ?>Medium risk</p><h3><?= count($groups['Medium Risk']) ?></h3></article>
    <article class="metric-card glass-card dashboard-stat risk-count-low"><p><?= risk_icon_markup('Low Risk') ?>Low risk</p><h3><?= count($groups['Low Risk']) ?></h3></article>
    <article class="metric-card glass-card dashboard-stat risk-count-inconclusive"><p><?= risk_icon_markup('Inconclusive') ?>Inconclusive</p><h3><?= count($groups['Inconclusive']) ?></h3></article>
    <article class="metric-card glass-card dashboard-stat stat-risk"><img class="kpi-profile-icon" src="/Ahmad/assets/nav-students-profile.svg" alt="" aria-hidden="true"><p>Students to review</p><h3><?= count($reviewStudents) ?></h3></article>
</div>
<section class="glass-card table-card mt-4 risk-review-queue">
    <div class="section-heading"><div><p class="eyebrow">Early detection</p><h3>Students flagged for review</h3><p class="dashboard-intro">Includes threshold-classified students and students with elevated GPA variability or recent/repeated failures. Supporting indicators trigger review without changing the slope-based risk category.</p><small class="chart-subtitle">Additional triggers: GPA coefficient of variation ≥ 25% with at least three semesters, any latest-semester F grade, or F grades in two or more semesters.</small></div><span class="chart-pill"><?= count($reviewStudents) ?> students</span></div>
    <form method="get" class="risk-dimension-filters"><input type="hidden" name="section" value="levels"><label>Faculty<select class="form-select" name="faculty_id"><option value="">All faculties</option><?php foreach ($riskFaculties as $row): ?><option value="<?= (int) $row['id'] ?>" <?= $riskFacultyId === (int) $row['id'] ? 'selected' : '' ?>><?= e($row['faculty_name']) ?></option><?php endforeach; ?></select></label><label>Programme<select class="form-select" name="program_id" data-program-filter><option value="">All programmes</option><?php foreach ($riskPrograms as $row): ?><option value="<?= (int) $row['id'] ?>" data-faculty-id="<?= (int) $row['faculty_id'] ?>" <?= $riskProgramId === (int) $row['id'] ? 'selected' : '' ?>><?= e($row['program_name']) ?></option><?php endforeach; ?></select></label><label>Session<select class="form-select" name="session_id"><option value="">All sessions</option><?php foreach ($riskSessions as $row): ?><option value="<?= (int) $row['id'] ?>" <?= $riskSessionId === (int) $row['id'] ? 'selected' : '' ?>><?= e($row['session_label']) ?></option><?php endforeach; ?></select></label><label>Semester<select class="form-select" name="semester_no"><option value="">All</option><?php foreach ($riskSemesters as $row): ?><option value="<?= (int) $row['semester_no'] ?>" <?= $riskSemesterNo === (int) $row['semester_no'] ? 'selected' : '' ?>><?= (int) $row['semester_no'] ?></option><?php endforeach; ?></select></label><button class="btn btn-primary">Filter</button><a class="btn btn-light" href="/Ahmad/pages/risk.php?section=levels">Reset</a></form>
    <div class="table-responsive"><table class="table modern-table align-middle"><thead><tr><th>Student</th><th>Programme / faculty</th><th>Latest term</th><th>Latest GPA / CGPA</th><th>Risk level</th><th>Review triggers</th><th>Action</th></tr></thead><tbody>
    <?php foreach ($reviewStudents as $student): ?>
        <tr><td><strong><?= e($student['name']) ?></strong><small><?= e($student['matric_no']) ?></small></td><td><?= e($student['programme']) ?><small><?= e($student['faculty']) ?></small></td><td><?= $student['latest_session_label'] ? e($student['latest_session_label']) . ' · Sem ' . (int) $student['latest_semester_no'] : 'No results yet' ?></td><td><?= gpa_health_markup((float) $student['latest_gpa'], 'Latest GPA') ?><small>CGPA <?= number_format((float) $student['latest_cgpa'], 2) ?></small></td><td><?= risk_status_pill_markup($student['risk']) ?></td><td><?= e(implode(' · ', $student['review_flags'])) ?><small>Course-grade coverage: <?= (int) $student['failure_metrics']['semesters_with_course_grades'] ?> / <?= (int) $student['failure_metrics']['semesters_total'] ?> terms</small></td><td><div class="risk-row-actions"><a class="btn btn-sm btn-view" href="/Ahmad/pages/risk_detail.php?id=<?= (int) $student['id'] ?>">Review profile</a><?php if ($advisorAccess): ?><a class="btn btn-sm btn-primary" href="/Ahmad/pages/risk.php?section=interventions&amp;student_id=<?= (int) $student['id'] ?>#intervention-form">Start follow-up</a><?php endif; ?></div></td></tr>
    <?php endforeach; ?>
    <?php if (!$reviewStudents): ?><tr><td colspan="7">No students currently meet the review triggers.</td></tr><?php endif; ?>
    </tbody></table></div>
</section>
<?php if ($advisorAccess): ?>
<section class="glass-card table-card risk-analysis-table risk-admin-regression-table mt-4">
    <div class="section-heading"><div><h3>Regression Analysis</h3></div></div>
    <div class="table-responsive"><table class="table modern-table align-middle"><thead><tr><th>Student</th><th>Programme / faculty</th><th>Latest term</th><th>GPA / CGPA</th><th>CGPA slope</th><th>Trend</th><th>Risk</th><th>Suggested action</th></tr></thead><tbody>
    <?php foreach ($students as $student): ?>
        <tr><td><strong><?= e($student['name']) ?></strong><small><?= e($student['matric_no']) ?></small></td><td><?= e($student['programme']) ?><small><?= e($student['faculty']) ?></small></td><td><?= $student['latest_session_label'] ? e($student['latest_session_label']) . ' · Sem ' . (int) $student['latest_semester_no'] : 'No results yet' ?></td><td><?= gpa_health_markup((float) $student['latest_gpa'], 'Latest GPA') ?><small>CGPA <?= number_format((float) $student['latest_cgpa'], 2) ?></small></td><td class="table-number"><?= number_format((float) $student['regression']['slope'], 3) ?></td><td><span class="badge trend-badge"><?= e($student['regression']['trend']) ?></span></td><td><?= risk_status_pill_markup($student['risk']) ?></td><td><?= e($student['risk_action']) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$students): ?><tr><td colspan="8">No academic records are available for analysis.</td></tr><?php endif; ?>
    </tbody></table></div>
</section>
<?php endif; ?>
<section class="glass-card risk-classification-section" aria-labelledby="riskClassificationTitle">
    <h3 id="riskClassificationTitle">Classification mix</h3>
    <div class="row g-3 risk-classification-grid">
        <?php foreach (['Low Risk', 'High Risk', 'Medium Risk', 'Inconclusive'] as $risk): $items = $groups[$risk] ?? []; ?>
            <div class="col-12"><section class="glass-card risk-category-panel">
                <div class="risk-category-heading"><h4><?= risk_icon_markup($risk) ?><?= e($risk) ?></h4><span><?= count($items) ?> <?= count($items) === 1 ? 'student' : 'students' ?></span></div>
                <?php if (!$items): ?><p class="risk-empty-state">No students in this category.</p><?php else: ?>
                    <div class="table-responsive"><table class="table modern-table align-middle risk-category-table"><thead><tr><th>Student</th><th>Programme</th><th>Latest term</th><th>GPA / CGPA</th><th>Profile</th></tr></thead><tbody>
                    <?php foreach ($items as $student): ?>
                        <tr><td><strong><?= e($student['name']) ?></strong><small><?= e($student['matric_no']) ?></small></td><td><?= e($student['programme']) ?><small><?= e($student['faculty']) ?></small></td><td><?= $student['latest_session_label'] ? e($student['latest_session_label']) . ' · Sem ' . (int) $student['latest_semester_no'] : 'No results yet' ?></td><td><?= gpa_health_markup((float) $student['latest_gpa'], 'Latest GPA') ?><small>CGPA <?= number_format((float) $student['latest_cgpa'], 2) ?></small></td><td><a class="btn btn-sm btn-view" href="/Ahmad/pages/risk_detail.php?id=<?= (int) $student['id'] ?>">View</a></td></tr>
                    <?php endforeach; ?>
                    </tbody></table></div>
                <?php endif; ?>
            </section></div>
        <?php endforeach; ?>
    </div>
</section>
<?php elseif ($riskSection === 'analysis'): ?>
<?php if (!$advisorAccess): ?>
    <?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?>" role="status"><?= e($flash['message']) ?></div><?php endif; ?>
    <div class="risk-analysis-kpis">
        <article class="metric-card glass-card"><p><?= risk_icon_markup('High Risk') ?>High risk</p><strong><?= count($groups['High Risk']) ?></strong></article>
        <article class="metric-card glass-card"><p><?= risk_icon_markup('Medium Risk') ?>Medium risk</p><strong><?= count($groups['Medium Risk']) ?></strong></article>
        <article class="metric-card glass-card"><p><?= risk_icon_markup('Low Risk') ?>Low risk</p><strong><?= count($groups['Low Risk']) ?></strong></article>
        <article class="metric-card glass-card"><p><?= risk_icon_markup('Inconclusive') ?>Inconclusive</p><strong><?= count($groups['Inconclusive']) ?></strong></article>
        <article class="metric-card glass-card"><p><img class="risk-level-icon risk-profile-kpi-icon" src="/Ahmad/assets/nav-students-profile.svg" alt="" aria-hidden="true">Students to review</p><strong><?= count($reviewStudents) ?></strong></article>
    </div>
    <div class="glass-card risk-analysis-filter-panel">
    <form method="get" class="risk-dimension-filters risk-analysis-filters">
        <input type="hidden" name="section" value="analysis">
        <label>Faculty<select class="form-select" name="faculty_id"><option value="">All faculties</option><?php foreach ($riskFaculties as $row): ?><option value="<?= (int) $row['id'] ?>" <?= $riskFacultyId === (int) $row['id'] ? 'selected' : '' ?>><?= e($row['faculty_name']) ?></option><?php endforeach; ?></select></label>
        <label>Programme<select class="form-select" name="program_id" data-program-filter><option value="">All programmes</option><?php foreach ($riskPrograms as $row): ?><option value="<?= (int) $row['id'] ?>" data-faculty-id="<?= (int) $row['faculty_id'] ?>" <?= $riskProgramId === (int) $row['id'] ? 'selected' : '' ?>><?= e($row['program_name']) ?></option><?php endforeach; ?></select></label>
        <label>Session<select class="form-select" name="session_id"><option value="">All sessions</option><?php foreach ($riskSessions as $row): ?><option value="<?= (int) $row['id'] ?>" <?= $riskSessionId === (int) $row['id'] ? 'selected' : '' ?>><?= e($row['session_label']) ?></option><?php endforeach; ?></select></label>
        <label>Semester<select class="form-select" name="semester_no"><option value="">All semesters</option><?php foreach ($riskSemesters as $row): ?><option value="<?= (int) $row['semester_no'] ?>" <?= $riskSemesterNo === (int) $row['semester_no'] ? 'selected' : '' ?>>Semester <?= (int) $row['semester_no'] ?></option><?php endforeach; ?></select></label>
        <button class="btn btn-primary">Apply filters</button><a class="btn btn-light" href="/Ahmad/pages/risk.php?section=analysis">Reset</a>
    </form>
    </div>
    <section class="glass-card table-card risk-analysis-table risk-admin-regression-table">
        <div class="section-heading"><div><h3>Regression Analysis</h3></div></div>
        <div class="table-responsive"><table class="table modern-table align-middle"><thead><tr><th>Student</th><th>Programme / faculty</th><th>Latest term</th><th>GPA / CGPA</th><th>CGPA slope</th><th>Trend</th><th>Risk</th><th>Suggested action</th></tr></thead><tbody>
        <?php foreach ($students as $student): ?>
            <tr><td><strong><?= e($student['name']) ?></strong><small><?= e($student['matric_no']) ?></small></td><td><?= e($student['programme']) ?><small><?= e($student['faculty']) ?></small></td><td><?= $student['latest_session_label'] ? e($student['latest_session_label']) . ' · Sem ' . (int) $student['latest_semester_no'] : 'No results yet' ?></td><td><?= gpa_health_markup((float) $student['latest_gpa'], 'Latest GPA') ?><small>CGPA <?= number_format((float) $student['latest_cgpa'], 2) ?></small></td><td class="table-number"><?= number_format((float) $student['regression']['slope'], 3) ?></td><td><span class="badge trend-badge"><?= e($student['regression']['trend']) ?></span></td><td><?= risk_status_pill_markup($student['risk']) ?></td><td><?= e($student['risk_action']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$students): ?><tr><td colspan="8">No academic records are available for the selected filters.</td></tr><?php endif; ?>
        </tbody></table></div>
    </section>
    <section class="glass-card table-card risk-admin-flagged-table">
        <div class="section-heading"><div><h3>Students flagged for review</h3></div><span class="chart-pill"><?= count($reviewStudents) ?> students</span></div>
        <div class="table-responsive"><table class="table modern-table align-middle"><thead><tr><th>Student</th><th>Faculty / programme</th><th>Latest term</th><th>Risk</th><th>CGPA</th><th>CGPA slope</th><th>Variability</th><th>Failures</th><th>Review signals</th></tr></thead><tbody>
        <?php foreach ($reviewStudents as $student): ?>
            <tr><td><strong><?= e($student['name']) ?></strong><small><?= e($student['matric_no']) ?></small></td><td><?= e($student['faculty']) ?><small><?= e($student['programme']) ?></small></td><td><?= $student['latest_session_label'] ? e($student['latest_session_label']) . ' · Sem ' . (int) $student['latest_semester_no'] : 'No results yet' ?></td><td><?= risk_status_pill_markup($student['risk']) ?></td><td class="table-number"><?= number_format((float) $student['latest_cgpa'], 2) ?></td><td class="table-number"><?= number_format((float) $student['regression']['slope'], 3) ?></td><td class="table-number"><?= $student['regression']['coefficient_of_variation'] === null ? '—' : number_format((float) $student['regression']['coefficient_of_variation'], 1) . '%' ?></td><td class="table-number"><?= $student['failure_metrics']['total_failed_courses'] === null ? 'No detail' : (int) $student['failure_metrics']['total_failed_courses'] ?></td><td><?= $student['review_flags'] ? e(implode(' · ', $student['review_flags'])) : 'Risk classification' ?><small>Course-grade coverage: <?= (int) $student['failure_metrics']['semesters_with_course_grades'] ?> / <?= (int) $student['failure_metrics']['semesters_total'] ?> terms</small></td></tr>
        <?php endforeach; ?>
        <?php if (!$reviewStudents): ?><tr><td colspan="9">No students currently meet the review triggers for these filters.</td></tr><?php endif; ?>
        </tbody></table></div>
    </section>
    <div class="risk-analysis-admin-grid">
        <section class="glass-card risk-admin-coverage">
            <h3>Data coverage</h3>
            <div class="risk-admin-coverage-row"><span>Course-grade coverage</span><strong><?= (int) $analysisCoverage['covered_semester_records'] ?> / <?= (int) $analysisCoverage['semester_records'] ?> terms <small>(<?= number_format((float) $analysisCoverage['course_grade_percent'], 1) ?>%)</small></strong></div>
            <div class="risk-admin-coverage-row"><span>Students without course-grade detail</span><strong><?= (int) $analysisCoverage['students_without_course_grades'] ?></strong></div>
            <div class="risk-admin-coverage-row"><span>Students with insufficient history</span><strong><?= (int) $analysisCoverage['students_with_insufficient_history'] ?></strong></div>
            <div class="risk-admin-coverage-row"><span>Students without semester results</span><strong><?= (int) $analysisCoverage['students_without_results'] ?></strong></div>
            <p>Coverage is calculated across the selected students’ complete academic histories.</p>
        </section>
        <section class="glass-card risk-admin-model">
            <h3>Active model settings</h3>
            <div class="risk-admin-model-row"><span>Minimum history</span><strong><?= (int) $thresholds['minimum_semesters'] ?> semesters</strong></div>
            <div class="risk-admin-model-row"><span>Severe decline</span><strong>Slope ≤ <?= number_format((float) $thresholds['severe_slope'], 3) ?></strong></div>
            <div class="risk-admin-model-row"><span>CGPA boundary</span><strong><?= number_format((float) $thresholds['cgpa_threshold'], 2) ?> / 4.00</strong></div>
            <div class="risk-admin-model-row"><span>Elevated variability</span><strong>CV ≥ <?= number_format((float) $thresholds['cv_threshold'], 1) ?>%</strong></div>
            <div class="risk-admin-model-row"><span>Failure review triggers</span><strong><?= (int) $thresholds['latest_fail_course_count'] ?> latest · <?= (int) $thresholds['repeated_fail_semesters'] ?> repeated terms</strong></div>
            <a class="btn btn-light" href="/Ahmad/pages/settings.php?section=risk-thresholds">Configure thresholds</a>
        </section>
    </div>
<?php endif; ?>
<?php if ($advisorAccess && $riskSection === 'analysis'): ?>
<div class="glass-card chart-card risk-summary-card mt-4"><div class="chart-card-header"><div><p class="eyebrow">Risk distribution</p><h3>Classification mix</h3><small class="chart-subtitle">Students currently grouped by risk level.</small></div></div><div class="chart-canvas-shell chart-donut-shell"><canvas id="riskDistributionChart" height="240" data-values='<?= e(json_encode(array_map('count', [$groups['Low Risk'], $groups['Medium Risk'], $groups['High Risk'], $groups['Inconclusive']]))) ?>'></canvas></div><?= risk_legend_markup() ?></div>
<?php else: ?>
<div class="glass-card chart-card risk-summary-card mt-4"><div class="chart-card-header"><div><h3>Classification mix</h3></div></div><div class="chart-canvas-shell chart-donut-shell"><canvas id="riskDistributionChart" height="240" data-values='<?= e(json_encode(array_map('count', [$groups['Low Risk'], $groups['Medium Risk'], $groups['High Risk'], $groups['Inconclusive']]))) ?>'></canvas></div><?= risk_legend_markup() ?></div>
<?php endif; ?>
<div class="glass-card mt-4 table-card risk-rule-card">
    <div class="section-heading"><div><p class="eyebrow">Classification reference</p><h3>Risk Rule Matrix</h3></div></div>
    <div class="table-responsive"><table class="table modern-table align-middle"><thead><tr><th>Risk level</th><th>Performance signal</th><th>Current CGPA</th><th>System classification / review</th></tr></thead><tbody>
        <tr><td><?= risk_status_pill_markup('High Risk') ?></td><td>Declining slope</td><td>Below <?= number_format((float) $thresholds['cgpa_threshold'], 2) ?></td><td>Prioritize advisor follow-up.</td></tr>
        <tr><td><?= risk_status_pill_markup('High Risk') ?></td><td>Sharp decline (slope ≤ <?= number_format((float) $thresholds['severe_slope'], 2) ?>)</td><td>Any</td><td>Arrange early intervention.</td></tr>
        <tr><td><?= risk_status_pill_markup('Medium Risk') ?></td><td>Declining slope</td><td><?= number_format((float) $thresholds['cgpa_threshold'], 2) ?> or above</td><td>Monitor next semester results.</td></tr>
        <tr><td><?= risk_status_pill_markup('Medium Risk') ?></td><td>Stable or improving slope</td><td>Below <?= number_format((float) $thresholds['cgpa_threshold'], 2) ?></td><td>Offer targeted academic support.</td></tr>
        <tr><td><?= risk_status_pill_markup('Low Risk') ?></td><td>Stable or improving</td><td><?= number_format((float) $thresholds['cgpa_threshold'], 2) ?> or above</td><td>Continue routine monitoring.</td></tr>
        <tr><td><?= risk_status_pill_markup('Inconclusive') ?></td><td>Fewer than <?= (int) $thresholds['minimum_semesters'] ?> recorded semesters</td><td>Any</td><td>Wait for sufficient history; do not infer low risk.</td></tr>
        <tr><td>Review flag</td><td>GPA coefficient of variation ≥ <?= number_format((float) $thresholds['cv_threshold'], 1) ?>%</td><td>Any, after sufficient history</td><td>Flag for review; does not independently change the slope-based risk level.</td></tr>
        <tr><td>Review flag</td><td><?= (int) $thresholds['latest_fail_course_count'] ?> or more latest-term failures, or failures in <?= (int) $thresholds['repeated_fail_semesters'] ?> or more terms</td><td>Any</td><td>Flag for review; does not independently change the slope-based risk level.</td></tr>
    </tbody></table></div>
</div>
<?php if (!$advisorAccess): ?>
<section class="glass-card table-card mt-4 risk-assessment-runs">
    <div class="section-heading"><div><h3>Assessment history</h3></div><span class="chart-pill"><?= count($assessmentRuns) ?> runs</span></div>
    <div class="table-responsive"><table class="table modern-table align-middle"><thead><tr><th>Run date</th><th>Assessed by</th><th>Students</th><th>Low</th><th>Medium</th><th>High</th><th><?= risk_icon_markup('Inconclusive') ?>Inconclusive</th></tr></thead><tbody>
    <?php foreach ($assessmentRuns as $run): ?>
        <tr><td><?= e(date('d M Y, H:i', strtotime($run['assessed_at']))) ?></td><td><?= e($run['assessor_name'] ?? 'Admin account unavailable') ?></td><td class="table-number"><?= (int) $run['student_count'] ?></td><td class="table-number"><?= (int) $run['low_count'] ?></td><td class="table-number"><?= (int) $run['medium_count'] ?></td><td class="table-number"><?= (int) $run['high_count'] ?></td><td class="table-number"><?= (int) $run['inconclusive_count'] ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$assessmentRuns): ?><tr><td colspan="7">No assessment runs have been saved yet.</td></tr><?php endif; ?>
    </tbody></table></div>
</section>
<section class="glass-card table-card mt-4 risk-saved-assessments">
    <div class="section-heading"><div><p class="eyebrow">Saved assessment results</p><h3>Latest snapshot by student</h3><p class="dashboard-intro">A saved record of the last assessment run. The live risk view above recalculates from current academic data.</p></div></div>
    <div class="table-responsive"><table class="table modern-table align-middle"><thead><tr><th>Student</th><th>Programme / faculty</th><th>Assessed</th><th>Risk level</th><th>CGPA</th><th>Slope</th><th>CV</th><th>F courses</th><th>Review signals</th></tr></thead><tbody>
    <?php foreach ($savedAssessments as $assessment):
        $snapshotFlags = json_decode((string) ($assessment['review_flags'] ?? '[]'), true);
        if (!is_array($snapshotFlags)) $snapshotFlags = [];
    ?>
        <tr><td><strong><?= e($assessment['student_name']) ?></strong><small><?= e($assessment['matric_no']) ?></small></td><td><?= e($assessment['programme']) ?><small><?= e($assessment['faculty']) ?></small></td><td><?= e(date('d M Y, H:i', strtotime($assessment['assessed_at']))) ?><small><?= e($assessment['assessor_name'] ?? 'Admin account unavailable') ?></small></td><td><?= risk_status_pill_markup($assessment['risk_level']) ?></td><td class="table-number"><?= number_format((float) $assessment['gpa_snapshot'], 2) ?></td><td class="table-number"><?= $assessment['gpa_slope'] === null ? 'Not available' : number_format((float) $assessment['gpa_slope'], 3) ?></td><td class="table-number"><?= $assessment['coefficient_of_variation'] === null ? 'Not available' : number_format((float) $assessment['coefficient_of_variation'], 1) . '%' ?></td><td class="table-number"><?= (int) $assessment['failed_courses'] ?><?= !(int) $assessment['course_grade_data_available'] ? ' · detail missing' : '' ?></td><td><?= $snapshotFlags ? e(implode(' · ', $snapshotFlags)) : 'No active review triggers' ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$savedAssessments): ?><tr><td colspan="9">No saved assessments yet. Run an assessment to create the first snapshot.</td></tr><?php endif; ?>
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
    $followupStatusFilter = (string) ($_GET['followup_status'] ?? '');
    $followupStatusFilter = in_array($followupStatusFilter, ['overdue', 'today', 'week', 'unscheduled'], true) ? $followupStatusFilter : '';
    $selectedFollowupProgramName = '';
    foreach ($riskPrograms as $program) {
        if ((int) $program['id'] === (int) $followupProgramId) $selectedFollowupProgramName = (string) $program['program_name'];
    }
    $visibleFollowups = array_values(array_filter($followupReminders, static function (array $item) use ($followupStatusFilter): bool {
        if ($followupStatusFilter === '') return true;
        $urgency = followup_urgency($item['follow_up_date']);
        return match ($followupStatusFilter) {
            'overdue' => $urgency === 'Overdue',
            'today' => $urgency === 'Due today',
            'week' => $urgency === 'Due soon',
            'unscheduled' => $urgency === 'Unscheduled',
        };
    }));
    $followupFilterUrl = static function (string $status) use ($followupProgramId): string {
        $query = ['section' => 'interventions'];
        if ($followupProgramId) $query['followup_program_id'] = $followupProgramId;
        if ($status !== '') $query['followup_status'] = $status;
        return '/Ahmad/pages/risk.php?' . http_build_query($query) . '#followupQueue';
    };
?>
<section class="followup-page-intro" aria-labelledby="pageTitle">
    <a class="btn btn-primary followup-add-button" href="#intervention-form">Add follow-up</a>
</section>
<form method="get" class="followup-program-toolbar" aria-label="Filter follow-ups by programme">
    <input type="hidden" name="section" value="interventions">
    <?php if ($followupStatusFilter !== ''): ?><input type="hidden" name="followup_status" value="<?= e($followupStatusFilter) ?>"><?php endif; ?>
    <label for="followupProgramFilter">Programme</label>
    <select id="followupProgramFilter" name="followup_program_id" class="form-select" aria-label="Select programme">
        <option value="">All programmes</option>
        <?php foreach ($riskPrograms as $program): ?><option value="<?= (int) $program['id'] ?>" <?= $followupProgramId === (int) $program['id'] ? 'selected' : '' ?>><?= e($program['program_name']) ?></option><?php endforeach; ?>
    </select>
    <button class="btn btn-primary" type="submit">Filter</button>
    <?php if ($followupProgramId): ?><a class="btn btn-light" href="/Ahmad/pages/risk.php?section=interventions<?= $followupStatusFilter !== '' ? '&amp;followup_status=' . e($followupStatusFilter) : '' ?>#followupQueue">Reset</a><?php endif; ?>
    <?php if ($followupProgramId): ?><span class="followup-active-filter">Filtered: <?= e($selectedFollowupProgramName) ?></span><?php endif; ?>
</form>
<div class="followup-queue-counts" aria-label="Follow-up schedule. Select a status to filter the queue.">
    <a class="followup-queue-kpi followup-kpi-overdue <?= $followupStatusFilter === 'overdue' ? 'is-active' : '' ?>" href="<?= e($followupFilterUrl($followupStatusFilter === 'overdue' ? '' : 'overdue')) ?>" <?= $followupStatusFilter === 'overdue' ? 'aria-current="true"' : '' ?>><span>Overdue</span><strong><?= $overdueFollowups ?></strong></a>
    <a class="followup-queue-kpi followup-kpi-today <?= $followupStatusFilter === 'today' ? 'is-active' : '' ?>" href="<?= e($followupFilterUrl($followupStatusFilter === 'today' ? '' : 'today')) ?>" <?= $followupStatusFilter === 'today' ? 'aria-current="true"' : '' ?>><span>Due today</span><strong><?= $todayFollowups ?></strong></a>
    <a class="followup-queue-kpi followup-kpi-week <?= $followupStatusFilter === 'week' ? 'is-active' : '' ?>" href="<?= e($followupFilterUrl($followupStatusFilter === 'week' ? '' : 'week')) ?>" <?= $followupStatusFilter === 'week' ? 'aria-current="true"' : '' ?>><span>Due this week</span><strong><?= $soonFollowups ?></strong></a>
    <a class="followup-queue-kpi followup-kpi-unscheduled <?= $followupStatusFilter === 'unscheduled' ? 'is-active' : '' ?>" href="<?= e($followupFilterUrl($followupStatusFilter === 'unscheduled' ? '' : 'unscheduled')) ?>" <?= $followupStatusFilter === 'unscheduled' ? 'aria-current="true"' : '' ?>><span>Unscheduled</span><strong><?= $unscheduledFollowups ?></strong></a>
</div>
<section id="followupQueue" class="glass-card table-card followup-reminder-panel" aria-labelledby="followupQueueHeading">
    <div class="section-heading followup-queue-heading"><h3 id="followupQueueHeading">Follow-up queue</h3><div class="followup-queue-heading-meta"><span class="chart-pill"><?= count($visibleFollowups) ?> <?= count($visibleFollowups) === 1 ? 'record' : 'records' ?></span><?php if ($followupStatusFilter !== ''): ?><a class="followup-clear-status" href="<?= e($followupFilterUrl('')) ?>">Show all statuses</a><?php endif; ?></div></div>
    <?php if ($visibleFollowups): ?>
    <div class="table-responsive followup-table-scroll" tabindex="0" role="region" aria-label="Follow-up records table. Scroll horizontally to view all columns."><table class="table modern-table align-middle followup-reminder-table"><thead><tr><th scope="col">Student</th><th scope="col">Programme / Faculty</th><th scope="col">Due date</th><th scope="col">Case status</th><th scope="col">Follow-up status</th><th scope="col">Action</th></tr></thead><tbody>
        <?php foreach ($visibleFollowups as $reminder): $urgency = followup_urgency($reminder['follow_up_date']); ?>
            <tr class="<?= $urgency === 'Overdue' ? 'followup-row-overdue' : '' ?>"><td><a class="admin-student-link" href="/Ahmad/pages/risk_detail.php?id=<?= (int) $reminder['student_id'] ?>"><strong><?= e($reminder['student_name']) ?></strong><small><?= e($reminder['matric_no']) ?></small></a></td><td><?= e($reminder['programme'] ?? '') ?><small><?= e($reminder['faculty'] ?? '') ?></small></td><td><span class="followup-count followup-count-<?= e(strtolower(str_replace(' ', '-', $urgency))) ?>"><?= e($urgency) ?></span><small><?= $reminder['follow_up_date'] ? e(date('d M Y', strtotime($reminder['follow_up_date']))) : 'Set a date when logging the update' ?></small></td><td><?= e($reminder['case_status']) ?></td><td><?= e($reminder['follow_up_status']) ?></td><td><a class="btn btn-sm btn-primary" href="/Ahmad/pages/risk.php?section=interventions&amp;student_id=<?= (int) $reminder['student_id'] ?>#intervention-form">Log follow-up</a></td></tr>
        <?php endforeach; ?>
    </tbody></table></div>
    <?php else: ?><div class="followup-empty-state"><strong>No matching follow-ups</strong><p><?= $followupStatusFilter !== '' ? 'No student cases match this status and programme selection.' : 'There are no follow-ups due in the next seven days.' ?></p><a class="btn btn-primary" href="#intervention-form">Add follow-up</a><?php if ($followupStatusFilter !== '' || $followupProgramId): ?><a class="btn btn-light" href="/Ahmad/pages/risk.php?section=interventions#followupQueue">Clear filters</a><?php endif; ?></div><?php endif; ?>
</section>
<?php endif; ?>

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
    <div class="table-responsive"><table class="table modern-table align-middle intervention-tracker-table intervention-latest-table"><thead><tr><th>Student</th><th>Contact &amp; concerns</th><th>Support</th><th>Next follow-up</th><th>Case</th></tr></thead><tbody>
        <?php foreach ($latestInterventions as $log): ?>
            <tr>
                <td><a class="admin-student-link" href="/Ahmad/pages/risk_detail.php?id=<?= (int) $log['student_id'] ?>"><strong><?= e($log['student_name']) ?></strong><small><?= e($log['matric_no']) ?></small></a></td>
                <td><span class="tracking-status tracking-<?= $log['contact_status'] === 'Reached' ? 'complete' : ($log['contact_status'] === 'Attempted' ? 'pending' : 'neutral') ?>"><?= e($log['contact_status']) ?></span><small><?= $log['contact_date'] ? e(date('d M Y', strtotime($log['contact_date']))) : 'No contact date' ?></small><small><strong><?= e($log['discussion_status']) ?>:</strong> <?= $log['problems_discussed'] ? e($log['problems_discussed']) : 'No concerns noted' ?></small></td>
                <td><span class="tracking-status tracking-<?= $log['intervention_status'] === 'Made' ? 'complete' : ($log['intervention_status'] === 'Planned' ? 'pending' : 'neutral') ?>"><?= e($log['intervention_status']) ?></span><?php if ($log['intervention_details']): ?><small><?= e($log['intervention_details']) ?></small><?php endif; ?></td>
                <td><strong><?= $log['follow_up_date'] ? e(date('d M Y', strtotime($log['follow_up_date']))) : 'Not scheduled' ?></strong><small><?= e($log['follow_up_status']) ?></small></td>
                <td><span class="tracking-status tracking-case-<?= strtolower(e($log['case_status'])) ?>"><?= e($log['case_status']) ?></span></td>
            </tr>
        <?php endforeach; ?>
    </tbody></table></div>
    <?php else: ?><p class="report-empty-state">No follow-ups are recorded yet. Use the form above to add the first entry.</p><?php endif; ?>
</section>

<details class="intervention-history-panel">
    <summary>View full follow-up history (<?= count($interventionHistory) ?> entries)</summary>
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
    <?php else: ?><p class="report-empty-state">History entries will appear here after a follow-up is recorded.</p><?php endif; ?>
</details>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
