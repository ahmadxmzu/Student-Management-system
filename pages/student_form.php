<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_role(['Admin']);
verify_csrf_token();

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$facultyOptions = academic_faculties();
$programmeOptions = academic_programs();
$defaultProgram = $programmeOptions[0] ?? null;
$student = [
    'matric_no' => '', 'name' => '', 'email' => '', 'phone' => '', 'programme' => '',
    'faculty' => '', 'program_id' => (string) ($defaultProgram['id'] ?? ''), 'faculty_id' => (string) ($defaultProgram['faculty_id'] ?? ''), 'intake_year' => date('Y'),
    'advisor_name' => 'Unassigned', 'advisor_user_id' => '0', 'status' => 'Active',
];
$advisorOptions = db()->query("SELECT id, name FROM users WHERE role = 'Academic Advisor' ORDER BY name")->fetchAll();

if ($id) {
    $stmt = db()->prepare('SELECT * FROM students WHERE id = ?');
    $stmt->execute([$id]);
    $student = $stmt->fetch() ?: $student;
    $assignmentStmt = db()->prepare('SELECT advisor_user_id FROM advisor_student_assignments WHERE student_id = ?');
    $assignmentStmt->execute([$id]);
    $student['advisor_user_id'] = (string) ($assignmentStmt->fetchColumn() ?: 0);
}

$formErrors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $student = [
        'matric_no' => strtoupper(trim($_POST['matric_no'] ?? '')),
        'name' => trim($_POST['name'] ?? ''),
        'email' => trim($_POST['email'] ?? ''),
        'phone' => trim($_POST['phone'] ?? ''),
        'programme' => '',
        'faculty' => '',
        'program_id' => trim($_POST['program_id'] ?? ''),
        'faculty_id' => trim($_POST['faculty_id'] ?? ''),
        'intake_year' => trim($_POST['intake_year'] ?? ''),
        'advisor_user_id' => trim($_POST['advisor_user_id'] ?? '0'),
        'advisor_name' => 'Unassigned',
        'status' => trim($_POST['status'] ?? ''),
    ];
    $advisorUserId = filter_var($student['advisor_user_id'], FILTER_VALIDATE_INT);
    if ($advisorUserId === false || $advisorUserId < 0) $formErrors[] = 'Choose a valid advisor assignment.';
    elseif ($advisorUserId > 0) {
        $advisorStmt = db()->prepare("SELECT name FROM users WHERE id = ? AND role = 'Academic Advisor'");
        $advisorStmt->execute([$advisorUserId]);
        $advisorName = $advisorStmt->fetchColumn();
        if (!$advisorName) $formErrors[] = 'Choose an active Academic Advisor account.';
        else $student['advisor_name'] = (string) $advisorName;
    }
    $year = filter_var($student['intake_year'], FILTER_VALIDATE_INT);
    if ($student['matric_no'] === '') $formErrors[] = 'Enter the student matric number.';
    if ($student['name'] === '') $formErrors[] = 'Enter the student’s full name.';
    if (!filter_var($student['email'], FILTER_VALIDATE_EMAIL)) $formErrors[] = 'Enter a valid email address, such as name@uthm.edu.my.';
    $facultyId = filter_var($student['faculty_id'], FILTER_VALIDATE_INT);
    $programId = filter_var($student['program_id'], FILTER_VALIDATE_INT);
    if ($facultyId === false || $facultyId < 1) $formErrors[] = 'Select a faculty.';
    if ($programId === false || $programId < 1) $formErrors[] = 'Select a programme.';
    if ($facultyId !== false && $programId !== false && $facultyId > 0 && $programId > 0) {
        $programStmt = db()->prepare('SELECT p.program_name, f.faculty_name FROM programs p JOIN faculties f ON f.id = p.faculty_id WHERE p.id = ? AND p.faculty_id = ?');
        $programStmt->execute([$programId, $facultyId]);
        $academicProfile = $programStmt->fetch();
        if (!$academicProfile) $formErrors[] = 'Choose a programme belonging to the selected faculty.';
        else { $student['programme'] = $academicProfile['program_name']; $student['faculty'] = $academicProfile['faculty_name']; }
    }
    if ($year === false || $year < 1900 || $year > ((int) date('Y') + 1)) $formErrors[] = 'Intake year must be between 1900 and next year.';
    if (!in_array($student['status'], ['Active', 'Probation', 'Graduated', 'Deferred'], true)) $formErrors[] = 'Select a valid student status.';

    if (!$formErrors) {
        $duplicate = db()->prepare('SELECT COUNT(*) FROM students WHERE matric_no = ? AND id <> ?');
        $duplicate->execute([$student['matric_no'], $id]);
        if ((int) $duplicate->fetchColumn() > 0) $formErrors[] = 'That matric number is already assigned to another student.';
    }

    if (!$formErrors) {
        $data = [$student['matric_no'], $student['name'], $student['email'], $student['phone'], $student['programme'], $student['faculty'], $programId, $facultyId, $year, $student['advisor_name'], $student['status']];
        $pdo = db();
        try {
            $pdo->beginTransaction();
            if ($id) {
                $data[] = $id;
                $stmt = $pdo->prepare('UPDATE students SET matric_no=?, name=?, email=?, phone=?, programme=?, faculty=?, program_id=?, faculty_id=?, intake_year=?, advisor_name=?, status=? WHERE id=?');
                $stmt->execute($data);
            } else {
                $stmt = $pdo->prepare('INSERT INTO students (matric_no, name, email, phone, programme, faculty, program_id, faculty_id, intake_year, advisor_name, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $stmt->execute($data);
                $id = (int) $pdo->lastInsertId();
            }
            if ($advisorUserId > 0) {
                $assignmentStmt = $pdo->prepare('INSERT INTO advisor_student_assignments (student_id, advisor_user_id, assigned_by) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE advisor_user_id = VALUES(advisor_user_id), assigned_at = CURRENT_TIMESTAMP, assigned_by = VALUES(assigned_by)');
                $assignmentStmt->execute([$id, $advisorUserId, (int) current_user()['id']]);
            } else {
                $assignmentStmt = $pdo->prepare('DELETE FROM advisor_student_assignments WHERE student_id = ?');
                $assignmentStmt->execute([$id]);
            }
            $pdo->commit();
            redirect('/Ahmad/pages/student_profile.php?id=' . $id);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $formErrors[] = $error->getCode() === '23000'
                ? 'That matric number is already in use. Check the number and try again.'
                : 'The student record could not be saved. Please check the details and try again.';
        }
    }
}

$pageTitle = $id ? 'Edit Student' : 'Add Student';
$activePage = 'students';
$studentSubsection = 'add-student';
include __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center">
    <div class="col-xl-9">
        <div class="glass-card student-profile-panel">
            <?php if ($formErrors): ?>
                <div class="form-feedback" role="alert"><strong>We couldn’t save this student yet.</strong><ul><?php foreach ($formErrors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div>
            <?php endif; ?>
            <form method="post" class="student-profile-form">
                <?= csrf_field() ?>
                <div class="col-md-4">
                    <label class="form-label">Matric No.</label>
                    <input name="matric_no" class="form-control" value="<?= e($student['matric_no']) ?>" required>
                </div>
                <div class="col-md-8">
                    <label class="form-label">Full Name</label>
                    <input name="name" class="form-control" value="<?= e($student['name']) ?>" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Email</label>
                    <input type="email" name="email" class="form-control" value="<?= e($student['email']) ?>" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Phone</label>
                    <input name="phone" class="form-control" value="<?= e($student['phone']) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Programme</label>
                    <select name="program_id" class="form-select" data-program-select required>
                        <option value="">Select a programme</option>
                        <?php foreach ($programmeOptions as $programme): ?>
                            <option value="<?= (int) $programme['id'] ?>" data-faculty-id="<?= (int) $programme['faculty_id'] ?>" <?= (string) ($student['program_id'] ?? '') === (string) $programme['id'] ? 'selected' : '' ?>><?= e($programme['program_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Faculty</label>
                    <select name="faculty_id" class="form-select" data-faculty-select required>
                        <option value="">Select a faculty</option>
                        <?php foreach ($facultyOptions as $faculty): ?>
                            <option value="<?= (int) $faculty['id'] ?>" <?= (string) ($student['faculty_id'] ?? '') === (string) $faculty['id'] ? 'selected' : '' ?>><?= e($faculty['faculty_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Intake Year</label>
                    <input type="number" name="intake_year" class="form-control" value="<?= e((string) $student['intake_year']) ?>" required>
                </div>
                    <div class="col-md-4">
                        <label class="form-label">Assigned Advisor</label>
                        <select name="advisor_user_id" class="form-select">
                            <option value="0">Unassigned</option>
                            <?php foreach ($advisorOptions as $advisor): ?><option value="<?= (int) $advisor['id'] ?>" <?= (string) ($student['advisor_user_id'] ?? '0') === (string) $advisor['id'] ? 'selected' : '' ?>><?= e($advisor['name']) ?></option><?php endforeach; ?>
                        </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <?php foreach (['Active', 'Probation', 'Graduated', 'Deferred'] as $status): ?>
                            <option <?= $student['status'] === $status ? 'selected' : '' ?>><?= e($status) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="student-profile-actions">
                    <a href="/Ahmad/pages/students.php?section=directory" class="btn btn-cancel-student">Cancel</a>
                    <button class="btn btn-primary">Save Student</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
