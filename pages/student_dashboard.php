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

$resultsStmt = db()->prepare('SELECT * FROM semester_results WHERE student_id = ? ORDER BY semester_no');
$resultsStmt->execute([$id]);
$results = $resultsStmt->fetchAll();
$latest = end($results) ?: ['gpa' => 0, 'cgpa' => 0, 'failed_courses' => 0, 'semester_no' => 0];
$previous = count($results) > 1 ? $results[count($results) - 2] : $latest;
$regression = performance_regression((int) $id);
$failureMetrics = course_grade_failure_metrics((int) $id);
$risk = risk_label((float) $latest['cgpa'], (float) $regression['slope'], count($results));
$momentum = (float) $latest['gpa'] - (float) $previous['gpa'];
$completedCredits = array_sum(array_map(fn ($row) => (int) $row['credit_hours'], $results));
$averageGpa = count($results) ? array_sum(array_map(fn ($row) => (float) $row['gpa'], $results)) / count($results) : 0;
$bestSemester = null;
foreach ($results as $row) {
    if (!$bestSemester || (float) $row['gpa'] > (float) $bestSemester['gpa']) {
        $bestSemester = $row;
    }
}
$studentGuidance = match ($risk) {
    'High Risk' => 'Your latest performance needs urgent attention. Review failed courses, strengthen weak subjects, and seek academic support early.',
    'Medium Risk' => 'Your progress needs steady monitoring. Keep track of GPA changes and focus on courses that may affect your CGPA.',
    'Inconclusive' => 'A risk level needs at least three recorded semesters. Your current results are available while more history is collected.',
    default => 'Your academic progress is stable. Continue maintaining consistent study habits and monitor each semester result.',
};
$personalNote = $momentum >= 0
    ? 'Your latest GPA improved or stayed stable compared with the previous semester.'
    : 'Your latest GPA dropped compared with the previous semester. Review your recent course performance.';

$pageTitle = 'Student Dashboard';
$activePage = 'dashboard';
include __DIR__ . '/../includes/header.php';
?>
<div class="row g-4 mb-4 student-dashboard-kpis">
    <div class="col-md-6 col-xl-3">
        <div class="metric-card glass-card">
            <span class="metric-icon icon-score"><i></i></span>
            <p>My GPA</p>
            <h3><?= number_format((float) $latest['gpa'], 2) ?></h3>
            <small>Latest GPA · CGPA <?= number_format((float) $latest['cgpa'], 2) ?></small>
        </div>
    </div>
    <div class="col-md-6 col-xl-3">
        <div class="metric-card glass-card">
            <span class="metric-icon icon-trend-up"><i></i></span>
            <p>My GPA Change</p>
            <h3><?= $momentum >= 0 ? '+' : '' ?><?= number_format($momentum, 2) ?></h3>
            <small>Change from previous semester</small>
        </div>
    </div>
    <div class="col-md-6 col-xl-3">
        <div class="metric-card glass-card">
            <span class="metric-icon icon-semester"><i></i></span>
            <p>My Semesters</p>
            <h3><?= count($results) ?> Terms</h3>
            <small><?= (int) $completedCredits ?> completed credit hours</small>
        </div>
    </div>
    <div class="col-md-6 col-xl-3">
        <div class="metric-card glass-card">
            <span class="metric-icon icon-shield"><i></i></span>
            <p>My Risk Status</p>
            <h3><?= e(str_replace(' Risk', '', $risk)) ?></h3>
            <small><?= $failureMetrics['latest_failed_courses'] === null ? 'Course grades not recorded for latest term' : (int) $failureMetrics['latest_failed_courses'] . ' F grades in latest term' ?></small>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-md-4"><div class="metric-card glass-card insight-card"><p>Academic Direction</p><h3><?= e($regression['trend']) ?></h3><small>Based on CGPA movement across semesters</small></div></div>
    <div class="col-md-4"><div class="metric-card glass-card insight-card"><p>My Average GPA</p><h3><?= number_format($averageGpa, 2) ?></h3><small>Across <?= count($results) ?> recorded semesters</small></div></div>
    <div class="col-md-4"><div class="metric-card glass-card insight-card"><p>Best Semester</p><h3><?= $bestSemester ? 'S' . (int) $bestSemester['semester_no'] : '-' ?></h3><small><?= $bestSemester ? 'GPA ' . number_format((float) $bestSemester['gpa'], 2) : 'No record yet' ?></small></div></div>
</div>

<div class="row g-4">
    <div class="col-12">
        <div class="glass-card chart-card">
            <div class="chart-card-header">
                <div>
                    <p class="eyebrow">My semester performance</p>
                    <h3>Personal GPA Trend</h3>
                    <small class="chart-subtitle">Your GPA movement across recorded semesters.</small>
                </div>
                <span class="badge bg-<?= e(risk_class($risk)) ?>"><?= e($risk) ?></span>
            </div>
            <div class="chart-canvas-shell chart-line-shell">
                <canvas id="studentGpaChart" height="220"
                    data-labels='<?= e(json_encode(array_column($results, 'semester_no'))) ?>'
                    data-values='<?= e(json_encode(array_column($results, 'gpa'))) ?>'></canvas>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mt-1">
    <div class="col-xl-7">
        <div class="glass-card">
            <div class="section-heading">
                <div>
                    <p class="eyebrow">My performance health</p>
                    <h3>Personal Risk Status</h3>
                </div>
            </div>
            <div class="risk-signal <?= e(risk_class($risk)) ?> student-risk-panel">
                <span class="signal-glyph">Pulse</span>
                <strong><?= e($risk) ?></strong>
                <small><?= e($studentGuidance) ?></small>
            </div>
            <div class="settings-row mt-2"><span>Personal note</span><strong><?= e($personalNote) ?></strong></div>
        </div>
    </div>
    <div class="col-xl-5">
        <div class="glass-card">
            <p class="eyebrow">My transcript summary</p>
            <h3><?= e($student['matric_no']) ?></h3>
            <div class="settings-row"><span>Programme</span><strong><?= e($student['programme']) ?></strong></div>
            <div class="settings-row"><span>Latest CGPA</span><strong><?= number_format((float) $latest['cgpa'], 2) ?></strong></div>
            <div class="settings-row"><span>Completed Credits</span><strong><?= (int) $completedCredits ?></strong></div>
            <div class="settings-row"><span>Status</span><strong><?= e($student['status']) ?></strong></div>
        </div>
    </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
