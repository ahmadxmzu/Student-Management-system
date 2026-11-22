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

$resultsStmt = db()->prepare('SELECT * FROM semester_results WHERE student_id = ? ORDER BY semester_no');
$resultsStmt->execute([$id]);
$results = $resultsStmt->fetchAll();
$latest = end($results) ?: ['gpa' => 0, 'failed_courses' => 0, 'cgpa' => 0];
$regression = performance_regression((int) $id);
$failureMetrics = course_grade_failure_metrics((int) $id);
$risk = risk_label((float) $latest['cgpa'], (float) $regression['slope'], count($results));
$reviewFlags = risk_review_flags($risk, (float) $latest['cgpa'], (float) $regression['slope'], count($results), $regression['coefficient_of_variation'], $failureMetrics);
$recommendation = risk_action($risk, (float) $latest['cgpa'], (float) $regression['slope'], $regression['coefficient_of_variation'], count($results), $failureMetrics);

$pageTitle = 'Student Risk Details';
$activePage = 'risk';
include __DIR__ . '/../includes/header.php';
?>
<section class="glass-card risk-detail-hero">
    <div>
        <p class="eyebrow"><?= e($student['matric_no']) ?></p>
        <h2><?= e($student['name']) ?></h2>
        <p><?= e($student['programme']) ?></p>
        <?php if (current_user()['role'] === 'Academic Advisor'): ?><a class="btn btn-primary btn-strong-action risk-detail-intervention-link" href="/Ahmad/pages/risk.php?section=interventions&amp;student_id=<?= (int) $student['id'] ?>#intervention-form">Start student follow-up</a><?php endif; ?>
    </div>
    <div class="risk-signal <?= e(risk_class($risk)) ?>">
        <span class="signal-glyph">Pulse</span>
        <strong><?= e($risk) ?></strong>
        <small><?= count($results) ?> semesters recorded · CGPA <?= number_format((float) $latest['cgpa'], 2) ?> · m <?= number_format((float) $regression['slope'], 3) ?></small>
    </div>
</section>

<div class="row g-4 mt-1">
    <div class="col-xl-7">
        <div class="glass-card chart-card">
            <div class="section-heading"><div><p class="eyebrow">Risk journey</p><h3>CGPA Trajectory and Intervention Checkpoints</h3></div></div>
            <canvas id="studentCgpaChart" data-metric="CGPA" height="130" data-labels='<?= e(json_encode(array_column($results, 'session_label'))) ?>' data-values='<?= e(json_encode(array_column($results, 'cgpa'))) ?>'></canvas>
        </div>
    </div>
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
                <li><span class="risk-dot secondary"></span> Inconclusive: two or fewer recorded semesters.</li>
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
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
