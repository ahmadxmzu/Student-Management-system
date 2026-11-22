<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_role(['Admin']);
verify_csrf_token();

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$student = [
    'matric_no' => '', 'name' => '', 'email' => '', 'phone' => '', 'programme' => '',
    'faculty' => 'Faculty of Computer Science and Information Technology', 'intake_year' => date('Y'),
    'advisor_name' => 'Unassigned', 'advisor_user_id' => '0', 'status' => 'Active',
];
$advisorOptions = db()->query("SELECT id, name FROM users WHERE role = 'Academic Advisor' ORDER BY name")->fetchAll();

$programmeOptions = [
    'Bachelor of Computer Science (Software Engineering) with Honours' => 'Faculty of Computer Science and Information Technology',
    'Bachelor of Computer Science (Information Security) with Honours' => 'Faculty of Computer Science and Information Technology',
    'Bachelor of Information Technology with Honours' => 'Faculty of Computer Science and Information Technology',
    'Bachelor of Multimedia Computing with Honours' => 'Faculty of Computer Science and Information Technology',
    'Bachelor of Civil Engineering with Honours' => 'Faculty of Civil Engineering and Built Environment',
    'Bachelor of Electrical Engineering with Honours' => 'Faculty of Electrical and Electronic Engineering',
    'Bachelor of Mechanical Engineering with Honours' => 'Faculty of Mechanical and Manufacturing Engineering',
    'Bachelor of Technology Management with Honours' => 'Faculty of Technology Management and Business',
];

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
        'programme' => trim($_POST['programme'] ?? ''),
        'faculty' => trim($_POST['faculty'] ?? ''),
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
    if ($student['programme'] === '') $formErrors[] = 'Select a programme.';
    elseif (!array_key_exists($student['programme'], $programmeOptions)) $formErrors[] = 'Choose a programme from the list.';
    if ($student['faculty'] === '') $formErrors[] = 'Select a faculty.';
    elseif (!in_array($student['faculty'], array_values($programmeOptions), true)) $formErrors[] = 'Choose a faculty from the list.';
    if ($year === false || $year < 1900 || $year > ((int) date('Y') + 1)) $formErrors[] = 'Intake year must be between 1900 and next year.';
    if (!in_array($student['status'], ['Active', 'Probation', 'Graduated', 'Deferred'], true)) $formErrors[] = 'Select a valid student status.';

    if (!$formErrors) {
        $duplicate = db()->prepare('SELECT COUNT(*) FROM students WHERE matric_no = ? AND id <> ?');
        $duplicate->execute([$student['matric_no'], $id]);
        if ((int) $duplicate->fetchColumn() > 0) $formErrors[] = 'That matric number is already assigned to another student.';
    }

    if (!$formErrors) {
        $data = [$student['matric_no'], $student['name'], $student['email'], $student['phone'], $student['programme'], $student['faculty'], $year, $student['advisor_name'], $student['status']];
        $pdo = db();
        try {
            $pdo->beginTransaction();
            if ($id) {
                $data[] = $id;
                $stmt = $pdo->prepare('UPDATE students SET matric_no=?, name=?, email=?, phone=?, programme=?, faculty=?, intake_year=?, advisor_name=?, status=? WHERE id=?');
                $stmt->execute($data);
            } else {
                $stmt = $pdo->prepare('INSERT INTO students (matric_no, name, email, phone, programme, faculty, intake_year, advisor_name, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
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
            <div class="section-heading">
                <div>
                    <p class="eyebrow">Student journey profile</p>
                    <h2><?= $id ? 'Edit Student' : 'Add New Student' ?></h2>
                </div>
            </div>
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
                    <select name="programme" class="form-select" required>
                        <?php foreach ($programmeOptions as $programme => $faculty): ?>
                            <option value="<?= e($programme) ?>" data-faculty="<?= e($faculty) ?>" <?= $student['programme'] === $programme ? 'selected' : '' ?>><?= e($programme) ?></option>
                        <?php endforeach; ?>
                        <?php if ($student['programme'] && !array_key_exists($student['programme'], $programmeOptions)): ?>
                            <option value="<?= e($student['programme']) ?>" selected><?= e($student['programme']) ?></option>
                        <?php endif; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Faculty</label>
                    <select name="faculty" class="form-select" required>
                        <?php foreach (array_unique(array_values($programmeOptions)) as $faculty): ?>
                            <option value="<?= e($faculty) ?>" <?= $student['faculty'] === $faculty ? 'selected' : '' ?>><?= e($faculty) ?></option>
                        <?php endforeach; ?>
                        <?php if ($student['faculty'] && !in_array($student['faculty'], $programmeOptions, true)): ?>
                            <option value="<?= e($student['faculty']) ?>" selected><?= e($student['faculty']) ?></option>
                        <?php endif; ?>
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
