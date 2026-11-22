<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/functions.php';
require_login();

if (current_user()['role'] === 'Student') {
    redirect('/Ahmad/pages/student_dashboard.php');
}

$isAdmin = current_user()['role'] === 'Admin';
$pageTitle = $isAdmin ? 'Administration Dashboard' : 'Advisor Dashboard';
$activePage = 'dashboard';
$metrics = dashboard_metrics();
if ($isAdmin) {
    $trendRows = db()->query('SELECT semester_no, ROUND(AVG(gpa), 2) AS avg_gpa FROM semester_results GROUP BY semester_no ORDER BY semester_no')->fetchAll();
} else {
    $trendStmt = db()->prepare('SELECT sr.semester_no, ROUND(AVG(sr.gpa), 2) AS avg_gpa FROM semester_results sr JOIN advisor_student_assignments asa ON asa.student_id = sr.student_id WHERE asa.advisor_user_id = ? GROUP BY sr.semester_no ORDER BY sr.semester_no');
    $trendStmt->execute([(int) current_user()['id']]);
    $trendRows = $trendStmt->fetchAll();
}

if ($isAdmin) {
    $adminCounts = [
        'active_courses' => (int) db()->query("SELECT COUNT(*) FROM courses WHERE status = 'Active'")->fetchColumn(),
        'users' => (int) db()->query('SELECT COUNT(*) FROM users')->fetchColumn(),
        'semester_records' => (int) db()->query('SELECT COUNT(*) FROM semester_results')->fetchColumn(),
        'unlinked_student_users' => (int) db()->query("SELECT COUNT(*) FROM users WHERE role = 'Student' AND student_id IS NULL")->fetchColumn(),
        'students_without_results' => (int) db()->query('SELECT COUNT(*) FROM students s LEFT JOIN semester_results sr ON sr.student_id = s.id WHERE sr.id IS NULL')->fetchColumn(),
        'inactive_courses' => (int) db()->query("SELECT COUNT(*) FROM courses WHERE status = 'Inactive'")->fetchColumn(),
        'semester_records_without_course_grades' => (int) db()->query('SELECT COUNT(*) FROM semester_results sr WHERE NOT EXISTS (SELECT 1 FROM course_grades cg WHERE cg.semester_result_id = sr.id)')->fetchColumn(),
    ];
    $students = fetch_students_with_risk();
    $adminReviewStudents = array_values(array_filter($students, static fn (array $student): bool => $student['requires_review']));
    usort($adminReviewStudents, static function (array $left, array $right): int {
        $riskOrder = ['High Risk' => 0, 'Medium Risk' => 1, 'Inconclusive' => 2, 'Low Risk' => 3];
        $priority = ($riskOrder[$left['risk']] ?? 4) <=> ($riskOrder[$right['risk']] ?? 4);
        if ($priority !== 0) return $priority;
        $flags = count($right['review_flags']) <=> count($left['review_flags']);
        return $flags !== 0 ? $flags : ((float) $left['regression']['slope'] <=> (float) $right['regression']['slope']);
    });
    $recentRecords = db()->query('SELECT sr.id, sr.semester_no, sr.session_label, sr.gpa, sr.cgpa, sr.created_at, s.id AS student_id, s.name, s.matric_no FROM semester_results sr JOIN students s ON s.id = sr.student_id ORDER BY sr.created_at DESC, sr.id DESC LIMIT 6')->fetchAll();
} else {
    $students = fetch_students_with_risk();
    $alerts = array_values(array_filter($students, static fn (array $student): bool => $student['requires_review']));
    $advisorFollowups = advisor_followup_reminders((int) current_user()['id']);
    usort($alerts, static function (array $left, array $right): int {
        $riskOrder = ['High Risk' => 0, 'Medium Risk' => 1, 'Inconclusive' => 2, 'Low Risk' => 3];
        $priority = ($riskOrder[$left['risk']] ?? 4) <=> ($riskOrder[$right['risk']] ?? 4);
        if ($priority !== 0) return $priority;
        $flags = count($right['review_flags']) <=> count($left['review_flags']);
        if ($flags !== 0) return $flags;
        return (float) $left['regression']['slope'] <=> (float) $right['regression']['slope'];
    });
}

include __DIR__ . '/includes/header.php';
?>
<?php if ($isAdmin): ?>
<section class="admin-dashboard">
    <div class="admin-metric-grid">
        <article class="metric-card admin-metric-card"><p>Student profiles</p><strong><?= (int) $metrics['total_students'] ?></strong><small>Across all programmes</small></article>
        <article class="metric-card admin-metric-card"><p>Active courses</p><strong><?= $adminCounts['active_courses'] ?></strong><small>In the course catalogue</small></article>
        <article class="metric-card admin-metric-card"><p>System accounts</p><strong><?= $adminCounts['users'] ?></strong><small>Administrators, advisors, and students</small></article>
        <article class="metric-card admin-metric-card"><p>Semester records</p><strong><?= $adminCounts['semester_records'] ?></strong><small>Academic result entries</small></article>
    </div>

    <div class="row g-4 admin-dashboard-charts">
        <div class="col-xl-8">
            <section class="glass-card chart-card admin-chart-panel">
                <div class="section-heading"><div><p class="eyebrow">Academic outcomes</p><h3>Average GPA by Semester</h3><p class="dashboard-intro">A cohort-level view of recorded semester performance.</p></div><span class="chart-period">By semester</span></div>
                <div class="advisor-chart-frame"><canvas id="gpaTrendChart" height="180" role="img" aria-label="Average GPA by semester" data-labels='<?= e(json_encode(array_column($trendRows, 'semester_no'))) ?>' data-values='<?= e(json_encode(array_column($trendRows, 'avg_gpa'))) ?>'></canvas></div>
            </section>
        </div>
        <div class="col-xl-4">
            <section class="glass-card chart-card admin-chart-panel">
                <div class="section-heading"><div><p class="eyebrow">Risk indicators</p><h3>Risk Distribution</h3><p class="dashboard-intro"><?= (int) $metrics['at_risk'] ?> students currently classified medium or high risk.</p></div></div>
                <div class="advisor-chart-frame risk-chart-frame"><canvas id="riskDistributionChart" height="220" role="img" aria-label="Students by low, medium, high, and inconclusive status" data-values='<?= e(json_encode(array_values($metrics['distribution']))) ?>'></canvas></div>
                <a class="admin-panel-link" href="/Ahmad/pages/risk.php?section=levels">View all risk levels</a>
            </section>
        </div>
    </div>

    <div class="row g-4 mt-1 admin-review-row">
        <div class="col-xl-8">
            <section class="glass-card table-card admin-review-queue">
                <div class="section-heading"><div><p class="eyebrow">Early review</p><h3>Students needing attention</h3><p class="dashboard-intro">Current slope, CGPA, variability, and course-failure signals.</p></div><a class="admin-panel-link" href="/Ahmad/pages/risk.php?section=levels">Open Risk Radar</a></div>
                <?php if ($adminReviewStudents): ?><div class="table-responsive"><table class="table modern-table align-middle"><thead><tr><th>Student</th><th>Risk</th><th>CGPA</th><th>Review signals</th></tr></thead><tbody>
                    <?php foreach (array_slice($adminReviewStudents, 0, 6) as $student): ?><tr><td><a class="admin-student-link" href="/Ahmad/pages/student_profile.php?id=<?= (int) $student['id'] ?>"><strong><?= e($student['name']) ?></strong><small><?= e($student['matric_no']) ?></small></a></td><td><span class="badge bg-<?= e(risk_class($student['risk'])) ?>"><?= e($student['risk']) ?></span></td><td><?= number_format((float) $student['latest_cgpa'], 2) ?></td><td><?= e(implode(' · ', $student['review_flags'])) ?></td></tr><?php endforeach; ?>
                </tbody></table></div><?php else: ?><p class="admin-empty-state">No students currently meet the early-review triggers.</p><?php endif; ?>
            </section>
        </div>
        <div class="col-xl-4">
            <section class="glass-card admin-data-checks admin-grade-coverage">
                <div class="section-heading"><div><p class="eyebrow">Failure analysis coverage</p><h3>Course-grade detail</h3></div></div>
                <strong class="coverage-count"><?= $adminCounts['semester_records_without_course_grades'] ?></strong>
                <p class="dashboard-intro">Semester result records have no linked course-grade detail. Failure signals may be incomplete for these records.</p>
                <a class="btn btn-outline-primary" href="/Ahmad/pages/records.php?section=course-grades">Review course grades</a>
            </section>
        </div>
    </div>

    <div class="row g-4 admin-dashboard-lower">
        <div class="col-xl-8">
            <section class="glass-card table-card admin-recent-records">
                <div class="section-heading"><div><p class="eyebrow">Academic data</p><h3>Recently Added Semester Records</h3><p class="dashboard-intro">Latest result entries in the system.</p></div><a class="admin-panel-link" href="/Ahmad/pages/records.php?section=gpa-history">Open GPA history</a></div>
                <?php if ($recentRecords): ?>
                    <div class="table-responsive"><table class="table modern-table align-middle"><thead><tr><th>Student</th><th>Academic session</th><th>GPA</th><th>CGPA</th><th>Date added</th></tr></thead><tbody>
                        <?php foreach ($recentRecords as $record): ?><tr><td><a class="admin-student-link" href="/Ahmad/pages/student_profile.php?id=<?= (int) $record['student_id'] ?>"><strong><?= e($record['name']) ?></strong><small><?= e($record['matric_no']) ?></small></a></td><td><?= e($record['session_label']) ?> · Sem <?= (int) $record['semester_no'] ?></td><td><?= number_format((float) $record['gpa'], 2) ?></td><td><?= number_format((float) $record['cgpa'], 2) ?></td><td><?= e(date('d M Y', strtotime($record['created_at']))) ?></td></tr><?php endforeach; ?>
                    </tbody></table></div>
                <?php else: ?><p class="admin-empty-state">No semester results have been entered yet.</p><?php endif; ?>
            </section>
        </div>
        <div class="col-xl-4">
            <section class="glass-card admin-data-checks">
                <div class="section-heading"><div><p class="eyebrow">Data readiness</p><h3>Items to Review</h3></div></div>
                <a href="/Ahmad/pages/users.php?section=student-links" class="admin-check-row"><span>Student logins without a profile link</span><strong><?= $adminCounts['unlinked_student_users'] ?></strong></a>
                <a href="/Ahmad/pages/students.php?section=directory" class="admin-check-row"><span>Students without semester results</span><strong><?= $adminCounts['students_without_results'] ?></strong></a>
                <a href="/Ahmad/pages/risk.php?section=levels" class="admin-check-row"><span>Students awaiting enough history for risk classification</span><strong><?= $metrics['distribution']['Inconclusive'] ?></strong></a>
                <a href="/Ahmad/pages/courses.php?section=catalogue" class="admin-check-row"><span>Inactive courses</span><strong><?= $adminCounts['inactive_courses'] ?></strong></a>
                <a href="/Ahmad/pages/records.php?section=course-grades" class="admin-check-row"><span>Semester results missing course-grade detail</span><strong><?= $adminCounts['semester_records_without_course_grades'] ?></strong></a>
                <a href="/Ahmad/pages/settings.php?section=risk-thresholds" class="admin-check-row"><span>Risk model thresholds</span><strong>Configure</strong></a>
                <nav class="admin-data-links" aria-label="Manage academic data"><a href="/Ahmad/pages/students.php?section=directory">Student directory</a><a href="/Ahmad/pages/courses.php?section=catalogue">Course catalogue</a></nav>
            </section>
        </div>
    </div>
</section>
<?php else: ?>
<div class="dashboard-metrics mb-4">
    <article class="metric-card kpi-card kpi-enrolment"><p>Total students</p><h3 data-counter="<?= $metrics['total_students'] ?>">0</h3></article>
    <article class="metric-card kpi-card kpi-watch"><p>Students to review</p><h3 data-counter="<?= $metrics['review_required'] ?>">0</h3></article>
    <article class="metric-card kpi-card kpi-average"><p>Average latest GPA</p><h3><?= number_format((float) $metrics['average_gpa'], 2) ?></h3></article>
    <article class="metric-card kpi-card kpi-critical"><p>High risk</p><h3><?= (int) $metrics['distribution']['High Risk'] ?></h3></article>
</div>

<div class="row g-4">
    <div class="col-xl-8"><div class="glass-card chart-card trajectory-card"><div class="section-heading"><div><p class="eyebrow">Learning trajectory</p><h3>Average GPA Trend</h3></div><span class="chart-period">By semester</span></div><div class="advisor-chart-frame"><canvas id="gpaTrendChart" height="150" role="img" aria-label="Average GPA by semester" data-labels='<?= e(json_encode(array_column($trendRows, 'semester_no'))) ?>' data-values='<?= e(json_encode(array_column($trendRows, 'avg_gpa'))) ?>'></canvas></div></div></div>
    <div class="col-xl-4"><div class="glass-card chart-card"><div class="section-heading"><div><p class="eyebrow">Performance health</p><h3>Risk Distribution</h3></div></div><div class="advisor-chart-frame risk-chart-frame"><canvas id="riskDistributionChart" height="220" role="img" aria-label="Students by low, medium, high, and inconclusive status" data-values='<?= e(json_encode(array_values($metrics['distribution']))) ?>'></canvas></div></div></div>
</div>

<div class="row g-4 mt-1">
    <div class="col-xl-7"><div class="glass-card"><div class="section-heading"><div><p class="eyebrow">Recent alerts</p><h3>Advisor Attention Queue</h3></div><a href="/Ahmad/pages/risk.php?section=levels" class="btn btn-sm btn-outline-primary">Open Risk Radar</a></div><div class="alert-list">
        <?php foreach (array_slice($alerts, 0, 5) as $student): ?><a href="/Ahmad/pages/risk_detail.php?id=<?= (int) $student['id'] ?>" class="alert-item"><span class="risk-dot <?= e(risk_class($student['risk'])) ?>"></span><div><strong><?= e($student['name']) ?></strong><small><?= e($student['matric_no']) ?> · GPA <?= number_format((float) $student['latest_gpa'], 2) ?> · <?= e($student['risk']) ?><?= $student['review_flags'] ? ' · ' . e(implode(', ', $student['review_flags'])) : '' ?></small></div><span class="chevron">›</span></a><?php endforeach; ?>
        <?php if (!$alerts): ?><p class="risk-empty-state">No students currently meet the review triggers.</p><?php endif; ?>
    </div></div></div>
    <div class="col-xl-5">
        <section class="glass-card advisor-followup-dashboard">
            <div class="section-heading"><div><p class="eyebrow">Intervention tracking</p><h3>Follow-ups to act on</h3></div><a class="admin-panel-link" href="/Ahmad/pages/risk.php?section=interventions">Open tracking</a></div>
            <?php if ($advisorFollowups): ?><div class="advisor-followup-list">
                <?php foreach (array_slice($advisorFollowups, 0, 4) as $followup): $urgency = followup_urgency($followup['follow_up_date']); ?>
                    <div class="advisor-followup-item"><div><strong><?= e($followup['student_name']) ?></strong><small><?= e($followup['matric_no']) ?> · <?= $followup['follow_up_date'] ? e(date('d M Y', strtotime($followup['follow_up_date']))) : 'No date set' ?></small></div><span class="followup-count followup-count-<?= e(strtolower(str_replace(' ', '-', $urgency))) ?>"><?= e($urgency) ?></span><a class="btn btn-sm btn-primary" href="/Ahmad/pages/risk.php?section=interventions&amp;student_id=<?= (int) $followup['student_id'] ?>#intervention-form">Log update</a></div>
                <?php endforeach; ?>
            </div><?php else: ?><p class="followup-empty-state">No pending follow-ups are due this week.</p><?php endif; ?>
        </section>
        <div class="glass-card journey-map mt-4"><p class="eyebrow">Milestone model</p><h3>Student Academic Pathway</h3><div class="milestones"><span class="complete"><strong>Completed</strong><small>Previous semester records</small></span><span class="active"><strong>In progress</strong><small>Current performance review</small></span><span class="awaiting"><strong>Awaiting</strong><small>Next advisor follow-up</small></span></div></div>
    </div>
</div>
<?php endif; ?>
<?php include __DIR__ . '/includes/footer.php'; ?>
