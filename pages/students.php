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
$facultyId = filter_var($_GET['faculty_id'] ?? '', FILTER_VALIDATE_INT) ?: null;
$programId = filter_var($_GET['program_id'] ?? '', FILTER_VALIDATE_INT) ?: null;
$sessionId = filter_var($_GET['session_id'] ?? '', FILTER_VALIDATE_INT) ?: null;
$semesterNo = filter_var($_GET['semester_no'] ?? '', FILTER_VALIDATE_INT) ?: null;
$students = fetch_students_with_risk($search ?: null, null, $facultyId, $programId, $sessionId, $semesterNo);
$faculties = academic_faculties();
$programmes = academic_programs();
$sessions = academic_sessions();
$semesters = db()->query('SELECT DISTINCT semester_no FROM academic_semesters ORDER BY semester_no')->fetchAll();

include __DIR__ . '/../includes/header.php';
?>
<?php if (current_user()['role'] === 'Admin'): ?>
    <div class="d-flex justify-content-end mb-3"><a href="/Ahmad/pages/student_form.php" class="btn btn-add"><span class="btn-glyph">+</span> Add Student</a></div>
<?php endif; ?>

<form class="glass-card filter-bar student-filter-form" method="get">
    <input type="hidden" name="section" value="directory">
    <div class="student-filter-field student-filter-search">
        <label for="studentSearch" class="form-label">Search student</label>
        <div class="student-search-control"><input id="studentSearch" type="search" name="search" value="<?= e($search) ?>" class="form-control" placeholder="Name or matric number"><button type="submit" class="btn btn-search-students">Search</button></div>
    </div>
    <div class="student-filter-field">
        <label for="studentFaculty" class="form-label">Faculty</label>
        <select id="studentFaculty" name="faculty_id" class="form-select"><option value="">All faculties</option><?php foreach ($faculties as $row): ?><option value="<?= (int) $row['id'] ?>" <?= $facultyId === (int) $row['id'] ? 'selected' : '' ?>><?= e($row['faculty_name']) ?></option><?php endforeach; ?></select>
    </div>
    <div class="student-filter-field">
        <label for="studentProgram" class="form-label">Programme</label>
        <select id="studentProgram" name="program_id" class="form-select" data-program-filter>
            <option value="">All programmes</option>
            <?php foreach ($programmes as $row): ?>
                <option value="<?= (int) $row['id'] ?>" data-faculty-id="<?= (int) $row['faculty_id'] ?>" <?= $programId === (int) $row['id'] ? 'selected' : '' ?>><?= e($row['program_name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="student-filter-field">
        <label for="studentSession" class="form-label">Session</label>
        <select id="studentSession" name="session_id" class="form-select"><option value="">All sessions</option><?php foreach ($sessions as $row): ?><option value="<?= (int) $row['id'] ?>" <?= $sessionId === (int) $row['id'] ? 'selected' : '' ?>><?= e($row['session_label']) ?></option><?php endforeach; ?></select>
    </div>
    <div class="student-filter-field student-filter-semester">
        <label for="studentSemester" class="form-label">Semester</label>
        <select id="studentSemester" name="semester_no" class="form-select"><option value="">All</option><?php foreach ($semesters as $row): ?><option value="<?= (int) $row['semester_no'] ?>" <?= $semesterNo === (int) $row['semester_no'] ? 'selected' : '' ?>><?= (int) $row['semester_no'] ?></option><?php endforeach; ?></select>
    </div>
    <button class="btn btn-filter-students">Filter</button>
</form>

<div class="glass-card table-card mt-4">
    <div class="table-responsive">
        <table class="table align-middle modern-table">
            <thead>
            <tr>
                <th>Student</th>
                <th>Programme / faculty</th>
                <th>Latest term</th>
                <th>Latest GPA / CGPA</th>
                <th>Risk level</th>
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
                    <td><?= e($student['programme']) ?><small><?= e($student['faculty']) ?></small></td>
                    <td><?= $student['latest_session_label'] ? e($student['latest_session_label']) . ' · Sem ' . (int) $student['latest_semester_no'] : 'No results yet' ?></td>
                    <td><?= gpa_health_markup((float) $student['latest_gpa'], 'Latest GPA') ?><small>CGPA <?= number_format((float) $student['latest_cgpa'], 2) ?></small></td>
                    <td>
                        <span class="risk-plain-label risk-plain-label-<?= e(risk_class($student['risk'])) ?>">
                            <?= risk_icon_markup($student['risk']) ?><span><?= e($student['risk']) ?></span>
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
