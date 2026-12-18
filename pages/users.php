<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_role(['Admin']);
verify_csrf_token();

$formErrors = [];
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$userSections = ['system-users', 'create-user', 'student-links', 'advisor-assignments'];
$userSubsection = (string) ($_GET['section'] ?? $_POST['section'] ?? 'system-users');
if (!in_array($userSubsection, $userSections, true)) $userSubsection = 'system-users';
$formData = ['name' => '', 'username' => '', 'role' => 'Academic Advisor', 'student_id' => '', 'password' => '', 'new_student' => false, 'matric_no' => '', 'email' => '', 'phone' => '', 'programme' => '', 'faculty' => '', 'program_id' => '', 'faculty_id' => '', 'intake_year' => date('Y'), 'advisor_name' => 'Unassigned', 'advisor_user_id' => '0'];
$advisorOptions = db()->query("SELECT id, name FROM users WHERE role = 'Academic Advisor' ORDER BY name")->fetchAll();
$facultyOptions = academic_faculties();
$programOptions = academic_programs();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['action'] ?? '') === 'delete') {
        $deleteId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        if ($deleteId !== false && $deleteId > 0 && $deleteId !== (int) current_user()['id']) {
            $stmt = db()->prepare('DELETE FROM users WHERE id = ?');
            $stmt->execute([$deleteId]);
        }
        redirect('/Ahmad/pages/users.php?section=system-users');
    }

    if (($_POST['action'] ?? '') === 'assign_advisor') {
        $studentId = filter_var($_POST['student_id'] ?? null, FILTER_VALIDATE_INT);
        $advisorId = filter_var($_POST['advisor_user_id'] ?? 0, FILTER_VALIDATE_INT);
        $pdo = db();
        try {
            if ($studentId === false || $studentId < 1) throw new DomainException('Choose a valid student profile.');
            $studentStmt = $pdo->prepare('SELECT id FROM students WHERE id = ?');
            $studentStmt->execute([$studentId]);
            if (!$studentStmt->fetchColumn()) throw new DomainException('That student profile could not be found. Refresh the page and try again.');

            $pdo->beginTransaction();
            if ($advisorId === 0) {
                $remove = $pdo->prepare('DELETE FROM advisor_student_assignments WHERE student_id = ?');
                $remove->execute([$studentId]);
                $legacyName = $pdo->prepare("UPDATE students SET advisor_name = 'Unassigned' WHERE id = ?");
                $legacyName->execute([$studentId]);
                $message = 'Advisor assignment removed.';
            } else {
                $advisorStmt = $pdo->prepare("SELECT name FROM users WHERE id = ? AND role = 'Academic Advisor'");
                $advisorStmt->execute([$advisorId]);
                $advisorName = $advisorStmt->fetchColumn();
                if (!$advisorName) throw new DomainException('Choose an active Academic Advisor account.');

                $assign = $pdo->prepare('INSERT INTO advisor_student_assignments (student_id, advisor_user_id, assigned_by) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE advisor_user_id = VALUES(advisor_user_id), assigned_at = CURRENT_TIMESTAMP, assigned_by = VALUES(assigned_by)');
                $assign->execute([$studentId, $advisorId, (int) current_user()['id']]);
                $legacyName = $pdo->prepare('UPDATE students SET advisor_name = ? WHERE id = ?');
                $legacyName->execute([$advisorName, $studentId]);
                $message = 'Student assigned to ' . $advisorName . '.';
            }
            $pdo->commit();
            $_SESSION['flash'] = ['type' => 'success', 'message' => $message];
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $_SESSION['flash'] = ['type' => 'warning', 'message' => $error instanceof DomainException ? $error->getMessage() : 'The advisor assignment could not be saved. Check the selected accounts and try again.'];
        }
        redirect('/Ahmad/pages/users.php?section=advisor-assignments');
    }

    $id = (int) ($_POST['id'] ?? 0);
    $formData = [
        'name' => trim($_POST['name'] ?? ''), 'username' => trim($_POST['username'] ?? ''),
        'role' => trim($_POST['role'] ?? ''), 'student_id' => trim($_POST['student_id'] ?? ''),
        'password' => (string) ($_POST['password'] ?? ''), 'new_student' => ($_POST['student_id'] ?? '') === 'new',
        'matric_no' => strtoupper(trim($_POST['matric_no'] ?? '')), 'email' => trim($_POST['student_email'] ?? ''),
        'phone' => trim($_POST['student_phone'] ?? ''), 'programme' => '',
        'faculty' => '', 'program_id' => trim($_POST['program_id'] ?? ''), 'faculty_id' => trim($_POST['faculty_id'] ?? ''), 'intake_year' => trim($_POST['intake_year'] ?? date('Y')),
        'advisor_user_id' => trim($_POST['advisor_user_id'] ?? '0'), 'advisor_name' => 'Unassigned',
    ];
    $allowedRoles = ['Admin', 'Academic Advisor', 'Student'];
    if ($formData['name'] === '') $formErrors[] = 'Enter the account holder’s name.';
    if ($formData['username'] === '') $formErrors[] = 'Enter a username.';
    if (!in_array($formData['role'], $allowedRoles, true)) $formErrors[] = 'Choose a valid account role.';
    if (!$id && $formData['password'] === '') $formErrors[] = 'Set a password for the new login account.';
    if ($formData['role'] === 'Student') {
        if ($formData['student_id'] === '' && !$formData['new_student']) $formErrors[] = 'Choose an existing student profile or create one below.';
        if ($formData['new_student']) {
            if ($formData['matric_no'] === '') $formErrors[] = 'Enter the student’s matric number.';
            if (!filter_var($formData['email'], FILTER_VALIDATE_EMAIL)) $formErrors[] = 'Enter a valid student email address.';
            $newFacultyId = filter_var($formData['faculty_id'], FILTER_VALIDATE_INT);
            $newProgramId = filter_var($formData['program_id'], FILTER_VALIDATE_INT);
            if ($newFacultyId === false || $newFacultyId < 1) $formErrors[] = 'Select the student’s faculty.';
            if ($newProgramId === false || $newProgramId < 1) $formErrors[] = 'Select the student’s programme.';
            if ($newFacultyId !== false && $newProgramId !== false && $newFacultyId > 0 && $newProgramId > 0) {
                $profileStmt = db()->prepare('SELECT p.program_name, f.faculty_name FROM programs p JOIN faculties f ON f.id = p.faculty_id WHERE p.id = ? AND p.faculty_id = ?');
                $profileStmt->execute([$newProgramId, $newFacultyId]);
                $academicProfile = $profileStmt->fetch();
                if (!$academicProfile) $formErrors[] = 'Choose a programme belonging to the selected faculty.';
                else { $formData['programme'] = $academicProfile['program_name']; $formData['faculty'] = $academicProfile['faculty_name']; }
            }
            $year = filter_var($formData['intake_year'], FILTER_VALIDATE_INT);
            if ($year === false || $year < 1900 || $year > ((int) date('Y') + 1)) $formErrors[] = 'Intake year must be between 1900 and next year.';
            $newStudentAdvisorId = filter_var($formData['advisor_user_id'], FILTER_VALIDATE_INT);
            if ($newStudentAdvisorId === false || $newStudentAdvisorId < 0) {
                $formErrors[] = 'Choose a valid advisor assignment.';
            } elseif ($newStudentAdvisorId > 0) {
                $advisorCheck = db()->prepare("SELECT name FROM users WHERE id = ? AND role = 'Academic Advisor'");
                $advisorCheck->execute([$newStudentAdvisorId]);
                $matchedAdvisorName = $advisorCheck->fetchColumn();
                if (!$matchedAdvisorName) $formErrors[] = 'Choose an active Academic Advisor account.';
                else $formData['advisor_name'] = (string) $matchedAdvisorName;
            }
        }
    }

    if (!$formErrors) {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $studentId = null;
            if ($formData['role'] === 'Student') {
                if ($formData['new_student']) {
                    $duplicate = $pdo->prepare('SELECT COUNT(*) FROM students WHERE matric_no = ?');
                    $duplicate->execute([$formData['matric_no']]);
                    if ((int) $duplicate->fetchColumn() > 0) throw new DomainException('That matric number already belongs to a student profile. Choose the existing profile instead.');
                    $studentInsert = $pdo->prepare('INSERT INTO students (matric_no, name, email, phone, programme, faculty, program_id, faculty_id, intake_year, advisor_name, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'Active\')');
                    $studentInsert->execute([$formData['matric_no'], $formData['name'], $formData['email'], $formData['phone'], $formData['programme'], $formData['faculty'], (int) $formData['program_id'], (int) $formData['faculty_id'], (int) $formData['intake_year'], $formData['advisor_name']]);
                    $studentId = (int) $pdo->lastInsertId();
                    if ((int) $formData['advisor_user_id'] > 0) {
                        $assignStudent = $pdo->prepare('INSERT INTO advisor_student_assignments (student_id, advisor_user_id, assigned_by) VALUES (?, ?, ?)');
                        $assignStudent->execute([$studentId, (int) $formData['advisor_user_id'], (int) current_user()['id']]);
                    }
                } else {
                    $studentId = filter_var($formData['student_id'], FILTER_VALIDATE_INT);
                    $exists = $pdo->prepare('SELECT COUNT(*) FROM students WHERE id = ?');
                    $exists->execute([$studentId]);
                    if (!$studentId || (int) $exists->fetchColumn() === 0) throw new DomainException('The selected student profile could not be found. Refresh the page and try again.');
                    $linked = $pdo->prepare('SELECT COUNT(*) FROM users WHERE student_id = ? AND id <> ?');
                    $linked->execute([$studentId, $id]);
                    if ((int) $linked->fetchColumn() > 0) throw new DomainException('That student profile is already linked to another login account.');
                }
            }

            if ($id) {
                if ($formData['password'] !== '') {
                    if (strlen($formData['password']) < 12) throw new DomainException('Passwords must contain at least 12 characters.');
                    if (strlen($formData['password']) > 72) throw new DomainException('Passwords must not exceed 72 bytes.');
                    $passwordHash = password_hash($formData['password'], PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare('UPDATE users SET name=?, username=?, password_hash=?, role=?, student_id=? WHERE id=?');
                    $stmt->execute([$formData['name'], $formData['username'], $passwordHash, $formData['role'], $studentId, $id]);
                } else {
                    $stmt = $pdo->prepare('UPDATE users SET name=?, username=?, role=?, student_id=? WHERE id=?');
                    $stmt->execute([$formData['name'], $formData['username'], $formData['role'], $studentId, $id]);
                }
            } else {
                if (strlen($formData['password']) < 12) throw new DomainException('Passwords must contain at least 12 characters.');
                if (strlen($formData['password']) > 72) throw new DomainException('Passwords must not exceed 72 bytes.');
                $passwordHash = password_hash($formData['password'], PASSWORD_DEFAULT);
                $stmt = $pdo->prepare('INSERT INTO users (name, username, password_hash, role, student_id) VALUES (?, ?, ?, ?, ?)');
                $stmt->execute([$formData['name'], $formData['username'], $passwordHash, $formData['role'], $studentId]);
            }
            $pdo->commit();
            $_SESSION['flash'] = ['type' => 'success', 'message' => $formData['role'] === 'Student' ? 'Student login and linked profile saved successfully.' : 'User account saved successfully.'];
            redirect('/Ahmad/pages/users.php?section=' . ($formData['role'] === 'Student' ? 'student-links' : 'system-users'));
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $formErrors[] = $error instanceof DomainException ? $error->getMessage() : ($error->getCode() === '23000' ? 'That username is already in use. Choose another username.' : 'The account could not be saved. Check the details and try again.');
        }
    }
}

$edit = null;
$editId = (int) ($_GET['edit'] ?? ($_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['id'] ?? 0) : 0));
if ($editId > 0) {
    $stmt = db()->prepare('SELECT * FROM users WHERE id = ?');
    $stmt->execute([$editId]);
    $edit = $stmt->fetch();
    $userSubsection = 'create-user';
    if ($edit && $_SERVER['REQUEST_METHOD'] !== 'POST') {
        $formData['name'] = $edit['name'];
        $formData['username'] = $edit['username'];
        $formData['role'] = $edit['role'];
        $formData['student_id'] = $edit['student_id'] === null ? '' : (string) $edit['student_id'];
    }
}

$users = db()->query('SELECT u.*, s.matric_no, s.name AS linked_student_name, s.programme AS linked_student_programme, s.faculty AS linked_student_faculty FROM users u LEFT JOIN students s ON s.id = u.student_id ORDER BY u.role, u.name')->fetchAll();
$roleFilter = trim((string) ($_GET['role'] ?? ''));
if (in_array($roleFilter, ['Admin', 'Academic Advisor', 'Student'], true)) {
    $users = array_values(array_filter($users, static fn (array $user): bool => $user['role'] === $roleFilter));
}
$students = db()->query('SELECT id, matric_no, name FROM students ORDER BY name')->fetchAll();
$advisors = db()->query("SELECT id, name FROM users WHERE role = 'Academic Advisor' ORDER BY name")->fetchAll();
$advisorAssignments = db()->query('SELECT s.id, s.matric_no, s.name, s.programme, s.faculty, s.advisor_name, asa.advisor_user_id, u.name AS assigned_advisor_name FROM students s LEFT JOIN advisor_student_assignments asa ON asa.student_id = s.id LEFT JOIN users u ON u.id = asa.advisor_user_id ORDER BY asa.advisor_user_id IS NOT NULL, s.name')->fetchAll();
$assignedStudentCount = count(array_filter($advisorAssignments, static fn (array $student): bool => $student['advisor_user_id'] !== null));
$unassignedStudentCount = count($advisorAssignments) - $assignedStudentCount;
$studentUsers = array_values(array_filter($users, static fn (array $user): bool => $user['role'] === 'Student'));

$pageTitle = $edit ? 'Edit User' : match ($userSubsection) {
    'create-user' => 'Create User',
    'student-links' => 'Student Links',
    'advisor-assignments' => 'Advisor Assignments',
    default => 'System Users',
};
$activePage = 'users';
include __DIR__ . '/../includes/header.php';
?>
<?php if ($flash): ?><div class="alert alert-<?= e(in_array($flash['type'] ?? '', ['success', 'warning', 'danger'], true) ? $flash['type'] : 'info') ?>" role="status"><?= e($flash['message']) ?></div><?php endif; ?>
<?php if ($userSubsection === 'advisor-assignments'): ?>
    <section class="report-kpi-grid advisor-assignment-kpis" aria-label="Advisor assignment totals">
        <article class="report-kpi"><img src="/Ahmad/assets/nav-students-profile.svg" alt="" aria-hidden="true"><span>Assigned students</span><strong><?= $assignedStudentCount ?></strong></article>
        <article class="report-kpi report-kpi-risk"><img src="/Ahmad/assets/nav-students-profile.svg" alt="" aria-hidden="true"><span>Unassigned students</span><strong><?= $unassignedStudentCount ?></strong></article>
    </section>
    <?php if (!$advisors): ?><div class="alert alert-warning" role="status">Create an Academic Advisor account in Manage Users before assigning student profiles.</div><?php endif; ?>
    <section class="glass-card table-card user-management-panel" aria-label="Advisor assignments">
        <div class="table-responsive">
            <table class="table modern-table align-middle user-management-table advisor-assignment-table">
                <thead><tr><th>Student</th><th>Programme / faculty</th><th>Current advisor</th><th>Assign advisor</th></tr></thead>
                <tbody>
                <?php foreach ($advisorAssignments as $student): ?>
                    <tr>
                        <td><strong><?= e($student['name']) ?></strong><small><?= e($student['matric_no']) ?></small></td>
                        <td><?= e($student['programme']) ?><small><?= e($student['faculty']) ?></small></td>
                        <td><?php if ($student['advisor_user_id'] !== null): ?><span class="user-link-status linked"><?= e($student['assigned_advisor_name'] ?? 'Advisor account unavailable') ?></span><?php else: ?><span class="user-link-status unlinked">Unassigned</span><small>Current legacy value: <?= e($student['advisor_name']) ?></small><?php endif; ?></td>
                        <td>
                            <form method="post" class="advisor-assignment-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="assign_advisor">
                                <input type="hidden" name="student_id" value="<?= (int) $student['id'] ?>">
                                <select class="form-select" name="advisor_user_id" aria-label="Advisor for <?= e($student['name']) ?>">
                                    <option value="0">Unassigned</option>
                                    <?php foreach ($advisors as $advisor): ?><option value="<?= (int) $advisor['id'] ?>" <?= (int) ($student['advisor_user_id'] ?? 0) === (int) $advisor['id'] ? 'selected' : '' ?>><?= e($advisor['name']) ?></option><?php endforeach; ?>
                                </select>
                                <button class="btn btn-primary" type="submit">Save</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php if (!$advisorAssignments): ?><p class="user-empty-state">Create student profiles before assigning advisors.</p><?php endif; ?>
        </div>
    </section>
<?php elseif ($userSubsection === 'create-user'): ?>
    <section class="glass-card user-management-panel" aria-label="User account form">
        <?php if ($formErrors): ?><div class="form-feedback" role="alert"><strong>Account not saved.</strong><ul><?php foreach ($formErrors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
        <form method="post" class="user-form">
            <?= csrf_field() ?>
            <input type="hidden" name="section" value="create-user">
            <input type="hidden" name="id" value="<?= e((string) ($edit['id'] ?? 0)) ?>">
            <div class="user-form-field"><label class="form-label">Full Name</label><input name="name" class="form-control" value="<?= e($formData['name']) ?>" required></div>
            <div class="user-form-field"><label class="form-label">Username</label><input name="username" class="form-control" value="<?= e($formData['username']) ?>" required></div>
            <div class="user-form-field"><label class="form-label">Password <?= $edit ? '(leave blank to keep)' : '' ?></label><input name="password" type="password" class="form-control" autocomplete="new-password" minlength="12" maxlength="72" <?= $edit ? '' : 'required' ?>></div>
            <div class="user-form-field"><label class="form-label">Role</label><select name="role" id="accountRole" class="form-select" required><?php foreach (['Admin', 'Academic Advisor', 'Student'] as $role): ?><option value="<?= e($role) ?>" <?= $formData['role'] === $role ? 'selected' : '' ?>><?= e($role) ?></option><?php endforeach; ?></select></div>
            <div class="user-form-field" id="studentLinkField" <?= $formData['role'] === 'Student' ? '' : 'hidden' ?>>
                <label class="form-label">Linked Student Account</label>
                <select name="student_id" id="studentProfileSelect" class="form-select"><option value="">Not a student user</option><?php foreach ($students as $student): ?><option value="<?= (int) $student['id'] ?>" <?= $formData['student_id'] === (string) $student['id'] ? 'selected' : '' ?>><?= e($student['name']) ?> (<?= e($student['matric_no']) ?>)</option><?php endforeach; ?><option value="new" <?= $formData['new_student'] ? 'selected' : '' ?>>Create a new student profile and link it</option></select>
                <small>Select an existing profile, or create a new one here. Student logins must have a linked profile.</small>
            </div>
            <fieldset class="user-student-fields" id="newStudentFields" <?= $formData['new_student'] ? '' : 'hidden' ?>>
                <legend>New student profile</legend>
                <div class="user-student-form">
                    <div class="user-form-field"><label class="form-label">Matric number</label><input name="matric_no" class="form-control" value="<?= e($formData['matric_no']) ?>"></div>
                    <div class="user-form-field"><label class="form-label">Student email</label><input type="email" name="student_email" class="form-control" value="<?= e($formData['email']) ?>"></div>
                    <div class="user-form-field"><label class="form-label">Phone (optional)</label><input name="student_phone" class="form-control" value="<?= e($formData['phone']) ?>"></div>
                    <div class="user-form-field"><label class="form-label">Faculty</label><select name="faculty_id" class="form-select" data-faculty-select><option value="">Select faculty</option><?php foreach ($facultyOptions as $faculty): ?><option value="<?= (int) $faculty['id'] ?>" <?= (string) $formData['faculty_id'] === (string) $faculty['id'] ? 'selected' : '' ?>><?= e($faculty['faculty_name']) ?></option><?php endforeach; ?></select></div>
                    <div class="user-form-field"><label class="form-label">Programme</label><select name="program_id" class="form-select" data-program-select><option value="">Select programme</option><?php foreach ($programOptions as $program): ?><option value="<?= (int) $program['id'] ?>" data-faculty-id="<?= (int) $program['faculty_id'] ?>" <?= (string) $formData['program_id'] === (string) $program['id'] ? 'selected' : '' ?>><?= e($program['program_name']) ?></option><?php endforeach; ?></select></div>
                    <div class="user-form-field"><label class="form-label">Intake year</label><input type="number" min="1900" max="<?= (int) date('Y') + 1 ?>" name="intake_year" class="form-control" value="<?= e((string) $formData['intake_year']) ?>"></div>
                    <div class="user-form-field"><label class="form-label">Assigned advisor</label><select name="advisor_user_id" class="form-select"><option value="0">Unassigned</option><?php foreach ($advisorOptions as $advisor): ?><option value="<?= (int) $advisor['id'] ?>" <?= (string) $formData['advisor_user_id'] === (string) $advisor['id'] ? 'selected' : '' ?>><?= e($advisor['name']) ?></option><?php endforeach; ?></select></div>
                </div>
            </fieldset>
            <div class="user-form-actions">
                <button class="btn btn-primary btn-strong-action"><?= $edit ? 'Update' : 'Create' ?></button>
                <?php if ($edit): ?><a href="/Ahmad/pages/users.php?section=create-user" class="btn btn-light">Cancel Edit</a><?php endif; ?>
            </div>
        </form>
    </section>
<?php else: ?>
    <?php $studentLinksView = $userSubsection === 'student-links'; $visibleUsers = $studentLinksView ? $studentUsers : $users; ?>
    <section class="glass-card table-card user-management-panel" aria-label="User accounts">
        <?php if (!$studentLinksView): ?>
        <div class="section-heading">
            <a class="btn btn-primary" href="/Ahmad/pages/users.php?section=create-user">Create</a>
            <form method="get" class="user-role-filter"><input type="hidden" name="section" value="system-users"><label class="visually-hidden" for="userRoleFilter">Filter by role</label><select id="userRoleFilter" name="role" class="form-select"><option value="">All roles</option><?php foreach (['Admin', 'Academic Advisor', 'Student'] as $roleOption): ?><option value="<?= e($roleOption) ?>" <?= ($_GET['role'] ?? '') === $roleOption ? 'selected' : '' ?>><?= e($roleOption) ?></option><?php endforeach; ?></select><button class="btn btn-light">Apply</button></form>
        </div>
        <?php endif; ?>
        <div class="table-responsive">
            <table class="table modern-table align-middle user-management-table">
                <?php if ($studentLinksView): ?>
                    <thead><tr><th>Student user</th><th>Username</th><th>Linked profile</th><th>Programme / faculty</th><th class="table-actions">Action</th></tr></thead>
                <?php else: ?>
                    <thead><tr><th>Account</th><th>Username</th><th>Role</th><th>Linked student</th><th class="table-actions">Actions</th></tr></thead>
                <?php endif; ?>
                <tbody>
                <?php foreach ($visibleUsers as $user): ?>
                    <tr>
                        <td><strong><?= e($user['name']) ?></strong><small>Account #<?= (int) $user['id'] ?></small></td>
                        <?php if ($studentLinksView): ?>
                            <td><?= e($user['username']) ?></td>
                            <td><?php if ($user['student_id'] !== null): ?><strong><?= e($user['linked_student_name'] ?? 'Linked profile') ?></strong><small><?= e($user['matric_no'] ?? '') ?></small><?php else: ?><span class="user-link-status unlinked">Not linked</span><?php endif; ?></td>
                            <td><?= $user['student_id'] !== null ? '<strong>' . e($user['linked_student_programme'] ?? 'Not recorded') . '</strong><small>' . e($user['linked_student_faculty'] ?? '') . '</small>' : '—' ?></td>
                            <td class="table-actions"><a class="btn btn-sm btn-edit" href="/Ahmad/pages/users.php?section=create-user&amp;edit=<?= (int) $user['id'] ?>"><?= $user['student_id'] === null ? 'Link Profile' : 'Edit Link' ?></a></td>
                        <?php else: ?>
                            <td><?= e($user['username']) ?></td>
                            <td><span class="role-text role-<?= e(strtolower(str_replace(' ', '-', $user['role']))) ?>"><?= e($user['role']) ?></span></td>
                            <td><?= $user['student_id'] !== null ? '<strong>' . e($user['linked_student_name'] ?? 'Student profile') . '</strong><small>' . e($user['matric_no'] ?? '') . '</small>' : '—' ?></td>
                            <td class="table-actions"><div class="action-group"><a class="btn btn-sm btn-edit" href="/Ahmad/pages/users.php?section=create-user&amp;edit=<?= (int) $user['id'] ?>">Edit</a><?php if ((int) $user['id'] !== (int) current_user()['id']): ?><form method="post" class="inline-action-form" onsubmit="return confirm('Delete this user?')"><?= csrf_field() ?><input type="hidden" name="section" value="system-users"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $user['id'] ?>"><button class="btn btn-sm btn-delete">Delete</button></form><?php endif; ?></div></td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php if (!$visibleUsers): ?><p class="user-empty-state"><?= $studentLinksView ? 'No student login accounts have been created yet.' : 'No system users have been created yet.' ?></p><?php endif; ?>
        </div>
    </section>
<?php endif; ?>
<script>
(() => {
    const role = document.getElementById('accountRole');
    const linkField = document.getElementById('studentLinkField');
    const studentSelect = document.getElementById('studentProfileSelect');
    const newFields = document.getElementById('newStudentFields');
    if (!role || !linkField || !studentSelect || !newFields) return;
    const sync = () => {
        const isStudent = role.value === 'Student';
        linkField.hidden = !isStudent;
        newFields.hidden = !isStudent || studentSelect.value !== 'new';
        studentSelect.required = isStudent;
        newFields.querySelectorAll('input').forEach((input) => {
            input.required = !newFields.hidden && input.name !== 'student_phone';
        });
    };
    role.addEventListener('change', sync);
    studentSelect.addEventListener('change', sync);
    sync();
})();
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
