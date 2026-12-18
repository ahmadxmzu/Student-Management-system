<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_role(['Admin']);
verify_csrf_token();

$sections = ['catalogue', 'add-course'];
$courseSection = (string) ($_GET['section'] ?? $_POST['section'] ?? 'catalogue');
if (!in_array($courseSection, $sections, true)) $courseSection = 'catalogue';
$errors = [];
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$formData = ['course_code' => '', 'course_name' => '', 'credit_hours' => '3', 'faculty_id' => '', 'program_id' => '', 'status' => 'Active'];
$facultyOptions = academic_faculties();
$allProgramOptions = academic_programs();
$editId = (int) ($_GET['edit'] ?? $_POST['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? 'save');
    if ($action === 'delete') {
        $deleteId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        if ($deleteId === false || $deleteId < 1) {
            $_SESSION['flash'] = ['type' => 'warning', 'message' => 'Choose a valid course to remove.'];
        } else {
            $stmt = db()->prepare('DELETE FROM courses WHERE id = ?');
            $stmt->execute([$deleteId]);
            $_SESSION['flash'] = ['type' => 'success', 'message' => $stmt->rowCount() ? 'Course removed from the catalogue.' : 'That course was not found.'];
        }
        redirect('/Ahmad/pages/courses.php?section=catalogue');
    }

    $formData = [
        'course_code' => strtoupper(trim((string) ($_POST['course_code'] ?? ''))),
        'course_name' => trim((string) ($_POST['course_name'] ?? '')),
        'credit_hours' => trim((string) ($_POST['credit_hours'] ?? '')),
        'faculty_id' => trim((string) ($_POST['faculty_id'] ?? '')),
        'program_id' => trim((string) ($_POST['program_id'] ?? '')),
        'status' => trim((string) ($_POST['status'] ?? 'Active')),
    ];
    $credits = filter_var($formData['credit_hours'], FILTER_VALIDATE_INT);
    if ($formData['course_code'] === '') $errors[] = 'Enter a course code.';
    if (strlen($formData['course_code']) > 20) $errors[] = 'Course code must be 20 characters or fewer.';
    if ($formData['course_name'] === '') $errors[] = 'Enter a course name.';
    if (strlen($formData['course_name']) > 160) $errors[] = 'Course name must be 160 characters or fewer.';
    if ($credits === false || $credits < 1 || $credits > 99) $errors[] = 'Credit hours must be a whole number from 1 to 99.';
    $facultyId = filter_var($formData['faculty_id'], FILTER_VALIDATE_INT);
    $programId = filter_var($formData['program_id'], FILTER_VALIDATE_INT);
    $programName = '';
    if ($facultyId === false || $facultyId < 1) $errors[] = 'Select a faculty.';
    if ($programId === false || $programId < 1) $errors[] = 'Select a programme.';
    if ($facultyId !== false && $programId !== false && $facultyId > 0 && $programId > 0) {
        $programStmt = db()->prepare('SELECT program_name FROM programs WHERE id = ? AND faculty_id = ?');
        $programStmt->execute([$programId, $facultyId]);
        $programName = (string) ($programStmt->fetchColumn() ?: '');
        if ($programName === '') $errors[] = 'Choose a programme belonging to the selected faculty.';
    }
    if (!in_array($formData['status'], ['Active', 'Inactive'], true)) $errors[] = 'Choose Active or Inactive for the course status.';

    if (!$errors) {
        $duplicate = db()->prepare('SELECT COUNT(*) FROM courses WHERE course_code = ? AND id <> ?');
        $duplicate->execute([$formData['course_code'], $editId]);
        if ((int) $duplicate->fetchColumn() > 0) $errors[] = 'That course code is already in the catalogue.';
    }

    if (!$errors) {
        $values = [$formData['course_code'], $formData['course_name'], $credits, $programName, $programId, $formData['status']];
        if ($editId > 0) {
            $values[] = $editId;
            $stmt = db()->prepare('UPDATE courses SET course_code = ?, course_name = ?, credit_hours = ?, programme = ?, program_id = ?, status = ? WHERE id = ?');
            $stmt->execute($values);
            $_SESSION['flash'] = ['type' => 'success', 'message' => 'Course details updated.'];
        } else {
            $stmt = db()->prepare('INSERT INTO courses (course_code, course_name, credit_hours, programme, program_id, status) VALUES (?, ?, ?, ?, ?, ?)');
            $stmt->execute($values);
            $_SESSION['flash'] = ['type' => 'success', 'message' => 'Course added to the catalogue.'];
        }
        redirect('/Ahmad/pages/courses.php?section=catalogue');
    }
    $courseSection = 'add-course';
}

$edit = null;
if ($editId > 0) {
    $stmt = db()->prepare('SELECT * FROM courses WHERE id = ?');
    $stmt->execute([$editId]);
    $edit = $stmt->fetch();
    if ($edit) {
        $courseSection = 'add-course';
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $formData = [
                'course_code' => $edit['course_code'],
                'course_name' => $edit['course_name'],
                'credit_hours' => (string) $edit['credit_hours'],
                'faculty_id' => '',
                'program_id' => (string) ($edit['program_id'] ?? ''),
                'status' => $edit['status'],
            ];
            if (!empty($edit['program_id'])) {
                $facultyStmt = db()->prepare('SELECT faculty_id FROM programs WHERE id = ?');
                $facultyStmt->execute([(int) $edit['program_id']]);
                $formData['faculty_id'] = (string) ($facultyStmt->fetchColumn() ?: '');
            }
        }
    } elseif ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        $errors[] = 'The selected course could not be found.';
        $editId = 0;
    }
}

$search = trim((string) ($_GET['search'] ?? ''));
$catalogFacultyId = filter_var($_GET['faculty_id'] ?? '', FILTER_VALIDATE_INT) ?: null;
$catalogProgramId = filter_var($_GET['program_id'] ?? '', FILTER_VALIDATE_INT) ?: null;
$courseSql = 'SELECT c.*, p.program_name AS normalized_programme, f.faculty_name AS normalized_faculty FROM courses c LEFT JOIN programs p ON p.id = c.program_id LEFT JOIN faculties f ON f.id = p.faculty_id WHERE 1=1';
$courseParams = [];
if ($search !== '') {
    $courseSql .= ' AND (c.course_code LIKE ? OR c.course_name LIKE ? OR c.programme LIKE ? OR p.program_name LIKE ? OR f.faculty_name LIKE ?)';
    $pattern = '%' . $search . '%';
    array_push($courseParams, $pattern, $pattern, $pattern, $pattern, $pattern);
}
if ($catalogFacultyId) { $courseSql .= ' AND f.id = ?'; $courseParams[] = $catalogFacultyId; }
if ($catalogProgramId) { $courseSql .= ' AND p.id = ?'; $courseParams[] = $catalogProgramId; }
$courseSql .= ' ORDER BY c.status, f.faculty_name, p.program_name, c.course_code';
$courseStmt = db()->prepare($courseSql);
$courseStmt->execute($courseParams);
$courses = $courseStmt->fetchAll();
$pageTitle = $courseSection === 'add-course' ? ($edit ? 'Edit Course' : 'Add Course') : 'Course Catalogue';
$activePage = 'courses';
include __DIR__ . '/../includes/header.php';
?>
<div class="section-heading mb-4 course-page-heading">
    <?php if ($courseSection === 'catalogue'): ?>
        <a href="/Ahmad/pages/courses.php?section=add-course" class="btn btn-add course-heading-add">Add Course</a>
    <?php else: ?><a href="/Ahmad/pages/courses.php?section=catalogue" class="btn btn-cancel-student btn-icon-back" aria-label="Back to course catalogue" title="Back to course catalogue"><img src="/Ahmad/assets/arrow-left.svg?v=20261205" alt="" aria-hidden="true"></a><?php endif; ?>
</div>

<?php if ($flash): ?><div class="alert alert-<?= e(($flash['type'] ?? '') === 'warning' ? 'warning' : 'success') ?>" role="status"><?= e($flash['message']) ?></div><?php endif; ?>
<?php if ($errors): ?><div class="form-feedback" role="alert"><strong>Course not saved.</strong><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

<?php if ($courseSection === 'add-course'): ?>
    <section class="glass-card course-management-panel" aria-labelledby="courseFormTitle">
        <div class="section-heading"><div><h3 id="courseFormTitle"><?= $edit ? 'Edit Course Details' : 'Course Details' ?></h3></div></div>
        <form method="post" class="course-management-form" autocomplete="off">
            <?= csrf_field() ?>
            <input type="hidden" name="section" value="add-course">
            <input type="hidden" name="id" value="<?= (int) $editId ?>">
            <div class="course-form-grid">
                <div class="course-form-field"><label for="courseCode" class="form-label">Course code</label><input id="courseCode" name="course_code" class="form-control" value="<?= e($formData['course_code']) ?>" maxlength="20" placeholder="e.g. BIC10103" required></div>
                <div class="course-form-field course-form-name"><label for="courseName" class="form-label">Course name</label><input id="courseName" name="course_name" class="form-control" value="<?= e($formData['course_name']) ?>" maxlength="160" placeholder="Course title" required></div>
                <div class="course-form-field"><label for="courseCredits" class="form-label">Credit hours</label><input id="courseCredits" type="number" name="credit_hours" class="form-control" value="<?= e($formData['credit_hours']) ?>" min="1" max="99" step="1" required></div>
                <div class="course-form-field"><label for="courseFaculty" class="form-label">Faculty</label><select id="courseFaculty" name="faculty_id" class="form-select" data-faculty-select required><option value="">Select a faculty</option><?php foreach ($facultyOptions as $faculty): ?><option value="<?= (int) $faculty['id'] ?>" <?= (string) $formData['faculty_id'] === (string) $faculty['id'] ? 'selected' : '' ?>><?= e($faculty['faculty_name']) ?></option><?php endforeach; ?></select></div>
                <div class="course-form-field"><label for="courseProgramme" class="form-label">Programme</label><select id="courseProgramme" name="program_id" class="form-select" data-program-select required><option value="">Select a programme</option><?php foreach ($allProgramOptions as $program): ?><option value="<?= (int) $program['id'] ?>" data-faculty-id="<?= (int) $program['faculty_id'] ?>" <?= (string) $formData['program_id'] === (string) $program['id'] ? 'selected' : '' ?>><?= e($program['program_name']) ?></option><?php endforeach; ?></select></div>
                <div class="course-form-field"><label for="courseStatus" class="form-label">Status</label><select id="courseStatus" name="status" class="form-select"><option value="Active" <?= $formData['status'] === 'Active' ? 'selected' : '' ?>>Active</option><option value="Inactive" <?= $formData['status'] === 'Inactive' ? 'selected' : '' ?>>Inactive</option></select></div>
            </div>
            <div class="course-form-actions"><a href="/Ahmad/pages/courses.php?section=catalogue" class="btn btn-cancel-student">Cancel</a><button class="btn btn-primary"><?= $edit ? 'Save Course Changes' : 'Add Course' ?></button></div>
        </form>
    </section>
<?php else: ?>
    <form method="get" class="glass-card course-search-form course-filter-form">
        <input type="hidden" name="section" value="catalogue">
        <div class="course-filter-grid">
            <div class="course-filter-search"><label class="visually-hidden" for="courseSearch">Search courses</label><input id="courseSearch" type="search" name="search" class="form-control" value="<?= e($search) ?>" placeholder="Search courses"></div>
            <div><label class="form-label" for="courseFacultyFilter">Faculty</label><select id="courseFacultyFilter" name="faculty_id" class="form-select" onchange="document.getElementById('courseProgramFilter').value=''; this.form.requestSubmit()"><option value="">All faculties</option><?php foreach ($facultyOptions as $faculty): ?><option value="<?= (int) $faculty['id'] ?>" <?= $catalogFacultyId === (int) $faculty['id'] ? 'selected' : '' ?>><?= e($faculty['faculty_name']) ?></option><?php endforeach; ?></select></div>
            <div><label class="form-label" for="courseProgramFilter">Programme</label><select id="courseProgramFilter" name="program_id" class="form-select" data-program-filter onchange="this.form.requestSubmit()"><option value="">All programmes</option><?php foreach ($allProgramOptions as $program): ?><option value="<?= (int) $program['id'] ?>" data-faculty-id="<?= (int) $program['faculty_id'] ?>" <?= $catalogProgramId === (int) $program['id'] ? 'selected' : '' ?>><?= e($program['program_name']) ?></option><?php endforeach; ?></select></div>
            <?php if ($search !== '' || $catalogFacultyId || $catalogProgramId): ?><a href="/Ahmad/pages/courses.php?section=catalogue" class="btn btn-light course-filter-reset">Reset</a><?php endif; ?>
        </div>
    </form>
    <section class="glass-card table-card course-catalogue-table">
        <?php if ($courses): ?>
            <div class="table-responsive"><table class="table modern-table align-middle"><thead><tr><th>Code</th><th>Course</th><th>Faculty</th><th>Programme</th><th>Credits</th><th>Status</th><th class="table-actions">Actions</th></tr></thead><tbody>
                <?php foreach ($courses as $course): ?>
                    <tr><td><strong class="course-code-label"><?= e($course['course_code']) ?></strong></td><td><?= e($course['course_name']) ?></td><td><?= e($course['normalized_faculty'] ?? 'Not assigned') ?></td><td><?= e($course['normalized_programme'] ?? $course['programme'] ?? 'Not assigned') ?></td><td class="table-number"><?= (int) $course['credit_hours'] ?></td><td class="course-status-text"><?= e($course['status']) ?></td><td class="table-actions"><div class="action-group"><a class="btn btn-sm btn-edit" href="/Ahmad/pages/courses.php?section=add-course&amp;edit=<?= (int) $course['id'] ?>">Edit</a><form method="post" onsubmit="return confirm('Remove this course from the catalogue?')"><?= csrf_field() ?><input type="hidden" name="section" value="catalogue"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $course['id'] ?>"><button class="btn btn-sm btn-delete">Delete</button></form></div></td></tr>
                <?php endforeach; ?>
            </tbody></table></div>
        <?php else: ?><p class="course-empty-state"><?= $search !== '' ? 'No courses match that search.' : 'The catalogue is empty. Add a course to establish standard course details for future grade entry.' ?></p><?php endif; ?>
    </section>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
