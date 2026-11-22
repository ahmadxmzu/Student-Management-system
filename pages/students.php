<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_role(['Admin', 'Academic Advisor']);
verify_csrf_token();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['action'] ?? '') === 'delete_student') {
    require_role(['Admin']);
    $deleteId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
    if ($deleteId !== false && $deleteId > 0) {
        $stmt = db()->prepare('DELETE FROM students WHERE id = ?');
        $stmt->execute([$deleteId]);
    }
    redirect('/Ahmad/pages/students.php?section=directory');
}

$studentSubsection = 'directory';
$pageTitle = 'Student Directory';
$activePage = 'students';
$search = trim($_GET['search'] ?? '');
$programme = trim($_GET['programme'] ?? '');
$students = fetch_students_with_risk($search ?: null, $programme ?: null);
if (current_user()['role'] === 'Academic Advisor') {
    $programmeStmt = db()->prepare('SELECT DISTINCT s.programme FROM students s JOIN advisor_student_assignments asa ON asa.student_id = s.id WHERE asa.advisor_user_id = ? ORDER BY s.programme');
    $programmeStmt->execute([(int) current_user()['id']]);
    $programmes = $programmeStmt->fetchAll();
} else {
    $programmes = db()->query('SELECT DISTINCT programme FROM students ORDER BY programme')->fetchAll();
}

include __DIR__ . '/../includes/header.php';
?>
<div class="section-heading mb-4">
    <div>
        <p class="eyebrow">Student records</p>
        <h2>Student Management</h2>
    </div>
    <?php if (current_user()['role'] === 'Admin'): ?>
        <a href="/Ahmad/pages/student_form.php" class="btn btn-add"><span class="btn-glyph">+</span> Add Student</a>
    <?php endif; ?>
</div>

<form class="glass-card filter-bar student-filter-form" method="get">
    <input type="hidden" name="section" value="directory">
    <div class="row g-3 align-items-end">
        <div class="col-md-6">
            <label class="form-label">Search student</label>
            <input type="search" name="search" value="<?= e($search) ?>" class="form-control" placeholder="Name, matric number, or email">
        </div>
        <div class="col-md-4">
            <label class="form-label">Programme</label>
            <select name="programme" class="form-select">
                <option value="">All programmes</option>
                <?php foreach ($programmes as $row): ?>
                    <option value="<?= e($row['programme']) ?>" <?= $programme === $row['programme'] ? 'selected' : '' ?>><?= e($row['programme']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2 d-grid">
            <button class="btn btn-filter-students">Filter</button>
        </div>
    </div>
</form>

<div class="glass-card table-card mt-4">
    <div class="table-responsive">
        <table class="table align-middle modern-table">
            <thead>
            <tr>
                <th>Student</th>
                <th>Programme</th>
                <th>GPA Health</th>
                <th>Risk Signal</th>
                <th>Status</th>
                <th class="text-end">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($students as $student): ?>
                <tr>
                    <td>
                        <div class="student-cell">
                            <span class="avatar"><?= e(substr($student['name'], 0, 1)) ?></span>
                            <div>
                                <strong><?= e($student['name']) ?></strong>
                                <small><?= e($student['matric_no']) ?> · <?= e($student['email']) ?></small>
                            </div>
                        </div>
                    </td>
                    <td><span class="programme-name"><?= e($student['programme']) ?></span></td>
                    <td>
                        <div class="progress slim">
                            <div class="progress-bar bg-<?= e(risk_class($student['risk'])) ?>" style="width: <?= min(100, ((float) $student['latest_gpa'] / 4) * 100) ?>%"></div>
                        </div>
                        <small>CGPA <?= number_format((float) $student['latest_cgpa'], 2) ?> · m <?= number_format((float) $student['regression']['slope'], 3) ?></small>
                    </td>
                    <td>
                        <span class="status-badge bg-<?= e(risk_class($student['risk'])) ?>">
                            <span class="risk-dot <?= e(risk_class($student['risk'])) ?>"></span><?= e($student['risk']) ?>
                        </span>
                    </td>
                    <td><?= e($student['status']) ?></td>
                    <td class="text-end">
                        <div class="action-group">
                            <a class="btn btn-sm btn-view" href="/Ahmad/pages/student_profile.php?id=<?= (int) $student['id'] ?>">Profile</a>
                            <?php if (current_user()['role'] === 'Admin'): ?>
                                <a class="btn btn-sm btn-edit" href="/Ahmad/pages/student_form.php?id=<?= (int) $student['id'] ?>">Edit</a>
                                <form method="post" class="inline-action-form" onsubmit="return confirm('Delete this student and all related records?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete_student"><input type="hidden" name="id" value="<?= (int) $student['id'] ?>"><button class="btn btn-sm btn-delete">Delete</button></form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
