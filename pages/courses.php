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
$formData = ['course_code' => '', 'course_name' => '', 'credit_hours' => '3', 'programme' => '', 'status' => 'Active'];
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
        'programme' => trim((string) ($_POST['programme'] ?? '')),
        'status' => trim((string) ($_POST['status'] ?? 'Active')),
    ];
    $credits = filter_var($formData['credit_hours'], FILTER_VALIDATE_INT);
    if ($formData['course_code'] === '') $errors[] = 'Enter a course code.';
    if (strlen($formData['course_code']) > 20) $errors[] = 'Course code must be 20 characters or fewer.';
    if ($formData['course_name'] === '') $errors[] = 'Enter a course name.';
    if (strlen($formData['course_name']) > 160) $errors[] = 'Course name must be 160 characters or fewer.';
    if ($credits === false || $credits < 1 || $credits > 99) $errors[] = 'Credit hours must be a whole number from 1 to 99.';
    if (strlen($formData['programme']) > 160) $errors[] = 'Programme must be 160 characters or fewer.';
    if (!in_array($formData['status'], ['Active', 'Inactive'], true)) $errors[] = 'Choose Active or Inactive for the course status.';

    if (!$errors) {
        $duplicate = db()->prepare('SELECT COUNT(*) FROM courses WHERE course_code = ? AND id <> ?');
        $duplicate->execute([$formData['course_code'], $editId]);
        if ((int) $duplicate->fetchColumn() > 0) $errors[] = 'That course code is already in the catalogue.';
    }

    if (!$errors) {
        $values = [$formData['course_code'], $formData['course_name'], $credits, $formData['programme'] ?: null, $formData['status']];
        if ($editId > 0) {
            $values[] = $editId;
            $stmt = db()->prepare('UPDATE courses SET course_code = ?, course_name = ?, credit_hours = ?, programme = ?, status = ? WHERE id = ?');
            $stmt->execute($values);
            $_SESSION['flash'] = ['type' => 'success', 'message' => 'Course details updated.'];
        } else {
            $stmt = db()->prepare('INSERT INTO courses (course_code, course_name, credit_hours, programme, status) VALUES (?, ?, ?, ?, ?)');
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
                'programme' => (string) ($edit['programme'] ?? ''),
                'status' => $edit['status'],
            ];
        }
    } elseif ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        $errors[] = 'The selected course could not be found.';
        $editId = 0;
    }
}

$search = trim((string) ($_GET['search'] ?? ''));
if ($search !== '') {
    $stmt = db()->prepare('SELECT * FROM courses WHERE course_code LIKE ? OR course_name LIKE ? OR programme LIKE ? ORDER BY status, course_code');
    $pattern = '%' . $search . '%';
    $stmt->execute([$pattern, $pattern, $pattern]);
    $courses = $stmt->fetchAll();
} else {
    $courses = db()->query('SELECT * FROM courses ORDER BY status, course_code')->fetchAll();
}
$courseCount = (int) db()->query('SELECT COUNT(*) FROM courses')->fetchColumn();
$activeCount = (int) db()->query("SELECT COUNT(*) FROM courses WHERE status = 'Active'")->fetchColumn();
$pageTitle = $courseSection === 'add-course' ? ($edit ? 'Edit Course' : 'Add Course') : 'Course Catalogue';
$activePage = 'courses';
include __DIR__ . '/../includes/header.php';
?>
<div class="section-heading mb-4 course-page-heading">
    <div><p class="eyebrow">Academic structure</p><h2><?= e($pageTitle) ?></h2><p class="dashboard-intro">Maintain the standard course details used when recording semester grades.</p></div>
    <?php if ($courseSection === 'catalogue'): ?><a href="/Ahmad/pages/courses.php?section=add-course" class="btn btn-add"><span class="btn-glyph">+</span> Add Course</a><?php else: ?><a href="/Ahmad/pages/courses.php?section=catalogue" class="btn btn-cancel-student">Back to Catalogue</a><?php endif; ?>
</div>

<?php if ($flash): ?><div class="alert alert-<?= e(($flash['type'] ?? '') === 'warning' ? 'warning' : 'success') ?>" role="status"><?= e($flash['message']) ?></div><?php endif; ?>
<?php if ($errors): ?><div class="form-feedback" role="alert"><strong>Course not saved.</strong><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

<?php if ($courseSection === 'add-course'): ?>
    <section class="glass-card course-management-panel" aria-labelledby="courseFormTitle">
        <div class="section-heading"><div><p class="eyebrow"><?= $edit ? 'Update catalogue entry' : 'New catalogue entry' ?></p><h3 id="courseFormTitle"><?= $edit ? 'Edit Course Details' : 'Course Details' ?></h3><p>Use one catalogue entry per course code. Historical grade records remain attached to their semester.</p></div></div>
        <form method="post" class="course-management-form" autocomplete="off">
            <?= csrf_field() ?>
            <input type="hidden" name="section" value="add-course">
            <input type="hidden" name="id" value="<?= (int) $editId ?>">
            <div class="course-form-grid">
                <div class="course-form-field"><label for="courseCode" class="form-label">Course code</label><input id="courseCode" name="course_code" class="form-control" value="<?= e($formData['course_code']) ?>" maxlength="20" placeholder="e.g. BIC10103" required></div>
                <div class="course-form-field course-form-name"><label for="courseName" class="form-label">Course name</label><input id="courseName" name="course_name" class="form-control" value="<?= e($formData['course_name']) ?>" maxlength="160" placeholder="Course title" required></div>
                <div class="course-form-field"><label for="courseCredits" class="form-label">Credit hours</label><input id="courseCredits" type="number" name="credit_hours" class="form-control" value="<?= e($formData['credit_hours']) ?>" min="1" max="99" step="1" required></div>
                <div class="course-form-field"><label for="courseProgramme" class="form-label">Programme <span class="form-optional">Optional</span></label><input id="courseProgramme" name="programme" class="form-control" value="<?= e($formData['programme']) ?>" maxlength="160" placeholder="Applies to all programmes if blank"></div>
                <div class="course-form-field"><label for="courseStatus" class="form-label">Status</label><select id="courseStatus" name="status" class="form-select"><option value="Active" <?= $formData['status'] === 'Active' ? 'selected' : '' ?>>Active</option><option value="Inactive" <?= $formData['status'] === 'Inactive' ? 'selected' : '' ?>>Inactive</option></select></div>
            </div>
            <div class="course-form-actions"><a href="/Ahmad/pages/courses.php?section=catalogue" class="btn btn-cancel-student">Cancel</a><button class="btn btn-primary"><?= $edit ? 'Save Course Changes' : 'Add Course' ?></button></div>
        </form>
    </section>
<?php else: ?>
    <div class="course-catalogue-summary">
        <div><span>Courses listed</span><strong><?= count($courses) ?><?php if ($search !== ''): ?> <small>of <?= $courseCount ?></small><?php endif; ?></strong></div>
        <div><span>Active courses</span><strong><?= $activeCount ?></strong></div>
    </div>
    <form method="get" class="glass-card course-search-form">
        <input type="hidden" name="section" value="catalogue">
        <label for="courseSearch" class="form-label">Find a course</label>
        <div class="course-search-controls"><input id="courseSearch" type="search" name="search" class="form-control" value="<?= e($search) ?>" placeholder="Course code, title, or programme"><button class="btn btn-filter-students">Search</button><?php if ($search !== ''): ?><a class="btn btn-cancel-student" href="/Ahmad/pages/courses.php?section=catalogue">Clear</a><?php endif; ?></div>
    </form>
    <section class="glass-card table-card course-catalogue-table">
        <div class="course-table-heading"><div><p class="eyebrow">Course register</p><h3>Catalogue</h3></div><span><?= count($courses) ?> <?= count($courses) === 1 ? 'course' : 'courses' ?></span></div>
        <?php if ($courses): ?>
            <div class="table-responsive"><table class="table modern-table align-middle"><thead><tr><th>Code</th><th>Course</th><th>Programme</th><th>Credits</th><th>Status</th><th class="text-end">Actions</th></tr></thead><tbody>
                <?php foreach ($courses as $course): ?>
                    <tr><td><strong class="course-code-label"><?= e($course['course_code']) ?></strong></td><td><?= e($course['course_name']) ?></td><td><?= e($course['programme'] ?: 'All programmes') ?></td><td><?= (int) $course['credit_hours'] ?></td><td><span class="course-status <?= $course['status'] === 'Active' ? 'is-active' : 'is-inactive' ?>"><?= e($course['status']) ?></span></td><td class="text-end"><div class="action-group"><a class="btn btn-sm btn-edit" href="/Ahmad/pages/courses.php?section=add-course&amp;edit=<?= (int) $course['id'] ?>">Edit</a><form method="post" onsubmit="return confirm('Remove this course from the catalogue?')"><?= csrf_field() ?><input type="hidden" name="section" value="catalogue"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $course['id'] ?>"><button class="btn btn-sm btn-delete">Delete</button></form></div></td></tr>
                <?php endforeach; ?>
            </tbody></table></div>
        <?php else: ?><p class="course-empty-state"><?= $search !== '' ? 'No courses match that search.' : 'The catalogue is empty. Add a course to establish standard course details for future grade entry.' ?></p><?php endif; ?>
    </section>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
