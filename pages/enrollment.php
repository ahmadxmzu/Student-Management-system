<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_role(['Admin', 'Student']);
verify_csrf_token();

$isAdmin = current_user()['role'] === 'Admin';
$studentId = $isAdmin ? 0 : (int) (current_student_id() ?? 0);
$errors = [];
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

if (!$isAdmin && $studentId < 1) {
    http_response_code(403);
    exit('Your account is not linked to a student profile. Contact an administrator.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    if ($isAdmin && $action === 'create_offering') {
        $courseId = filter_var($_POST['course_id'] ?? null, FILTER_VALIDATE_INT);
        $sessionLabel = trim((string) ($_POST['session_label'] ?? ''));
        $semesterNo = filter_var($_POST['semester_no'] ?? null, FILTER_VALIDATE_INT);
        $section = filter_var($_POST['section_label'] ?? null, FILTER_VALIDATE_INT);
        if ($courseId === false || $courseId < 1) $errors[] = 'Select a course.';
        if (!preg_match('/^\d{4}\/\d{4}-[1-3]$/', $sessionLabel)) $errors[] = 'Enter the session as YYYY/YYYY-term, for example 2026/2027-1.';
        if ($semesterNo === false || $semesterNo < 1 || $semesterNo > 3) $errors[] = 'Semester must be 1, 2, or 3.';
        if ($section === false || $section < 1 || $section > 99) $errors[] = 'Section number must be between 1 and 99.';

        if (!$errors) {
            $courseCheck = db()->prepare("SELECT id FROM courses WHERE id = ? AND status = 'Active'");
            $courseCheck->execute([$courseId]);
            if (!$courseCheck->fetchColumn()) $errors[] = 'Choose an active course from the catalogue.';
        }
        if (!$errors) {
            try {
                $pdo = db();
                $pdo->beginTransaction();
                $sessionStmt = $pdo->prepare('INSERT INTO academic_sessions (session_label) VALUES (?) ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)');
                $sessionStmt->execute([$sessionLabel]);
                $sessionId = (int) $pdo->lastInsertId();
                $semesterStmt = $pdo->prepare('INSERT INTO academic_semesters (session_id, semester_no) VALUES (?, ?) ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)');
                $semesterStmt->execute([$sessionId, $semesterNo]);
                $semesterId = (int) $pdo->lastInsertId();
                $offeringStmt = $pdo->prepare("INSERT INTO course_offerings (course_id, semester_id, section_label, status, created_by) VALUES (?, ?, ?, 'Open', ?)");
                $offeringStmt->execute([$courseId, $semesterId, (string) $section, (int) current_user()['id']]);
                $pdo->commit();
                $_SESSION['flash'] = ['type' => 'success', 'message' => 'Course offering published for enrollment.'];
                redirect('/Ahmad/pages/enrollment.php');
            } catch (PDOException $error) {
                if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
                if ((string) ($error->errorInfo[0] ?? '') === '23000') {
                    $errors[] = 'That course section is already listed for this session and semester.';
                } else {
                    throw $error;
                }
            }
        }
    } elseif ($isAdmin && $action === 'toggle_offering') {
        $offeringId = filter_var($_POST['offering_id'] ?? null, FILTER_VALIDATE_INT);
        $status = (string) ($_POST['status'] ?? '');
        if ($offeringId === false || $offeringId < 1 || !in_array($status, ['Open', 'Closed'], true)) {
            $errors[] = 'Choose a valid offering and status.';
        } else {
            $stmt = db()->prepare('UPDATE course_offerings SET status = ? WHERE id = ?');
            $stmt->execute([$status, $offeringId]);
            $_SESSION['flash'] = ['type' => 'success', 'message' => 'Offering status updated.'];
            redirect('/Ahmad/pages/enrollment.php');
        }
    } elseif (!$isAdmin && in_array($action, ['enroll', 'drop'], true)) {
        $offeringId = filter_var($_POST['offering_id'] ?? null, FILTER_VALIDATE_INT);
        if ($offeringId === false || $offeringId < 1) {
            $errors[] = 'Choose a valid course offering.';
        } else {
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $offeringStmt = $pdo->prepare('SELECT o.id, o.status, c.program_id, c.status AS course_status, c.course_code FROM course_offerings o JOIN courses c ON c.id = o.course_id WHERE o.id = ? FOR UPDATE');
                $offeringStmt->execute([$offeringId]);
                $offering = $offeringStmt->fetch();
                $studentStmt = $pdo->prepare('SELECT program_id, status FROM students WHERE id = ?');
                $studentStmt->execute([$studentId]);
                $student = $studentStmt->fetch();
                if (!$offering || !$student) {
                    $errors[] = 'The selected course or student profile could not be found.';
                } elseif ($student['status'] === 'Graduated' || $student['status'] === 'Deferred') {
                    $errors[] = 'Your student status does not allow course enrollment.';
                } elseif ($offering['program_id'] !== null && (int) $offering['program_id'] !== (int) $student['program_id']) {
                    $errors[] = 'This course is not assigned to your programme.';
                } elseif ($offering['course_status'] !== 'Active') {
                    $errors[] = 'This course is no longer active.';
                } elseif ($offering['status'] !== 'Open') {
                    $errors[] = 'Enrollment and course changes are closed for this offering.';
                } elseif ($action === 'enroll') {
                    $save = $pdo->prepare("INSERT INTO course_enrollments (student_id, offering_id, status, enrolled_at, dropped_at) VALUES (?, ?, 'Enrolled', CURRENT_TIMESTAMP, NULL) ON DUPLICATE KEY UPDATE status = 'Enrolled', enrolled_at = CURRENT_TIMESTAMP, dropped_at = NULL");
                    $save->execute([$studentId, $offeringId]);
                    $pdo->commit();
                    $_SESSION['flash'] = ['type' => 'success', 'message' => 'You are enrolled in ' . $offering['course_code'] . '.'];
                    redirect('/Ahmad/pages/enrollment.php?term_id=' . (int) ($_POST['term_id'] ?? 0));
                } else {
                    $drop = $pdo->prepare("UPDATE course_enrollments SET status = 'Dropped', dropped_at = CURRENT_TIMESTAMP WHERE student_id = ? AND offering_id = ? AND status = 'Enrolled'");
                    $drop->execute([$studentId, $offeringId]);
                    if ($drop->rowCount() < 1) $errors[] = 'You are not currently enrolled in this offering.';
                    else {
                        $pdo->commit();
                        $_SESSION['flash'] = ['type' => 'success', 'message' => 'Course dropped successfully.'];
                        redirect('/Ahmad/pages/enrollment.php?term_id=' . (int) ($_POST['term_id'] ?? 0));
                    }
                }
                if ($pdo->inTransaction()) $pdo->rollBack();
            } catch (Throwable $error) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $error;
            }
        }
    }
}

$selectedTermId = filter_var($_GET['term_id'] ?? '', FILTER_VALIDATE_INT);
if ($selectedTermId === false || $selectedTermId < 1) $selectedTermId = null;
$courseSearch = trim((string) ($_GET['course_search'] ?? ''));
$courseSearch = function_exists('mb_substr') ? mb_substr($courseSearch, 0, 100) : substr($courseSearch, 0, 100);
$pageTitle = $isAdmin ? 'Course Offerings' : 'Course Registration';
$activePage = 'enrollment';

if ($isAdmin) {
    $catalogueCourses = db()->query("SELECT c.id, c.course_code, c.course_name FROM courses c WHERE c.status = 'Active' ORDER BY c.course_code")->fetchAll();
    $offeringRows = db()->query('SELECT o.id, o.section_label, o.status, c.course_code, c.course_name, c.credit_hours, p.program_name, s.session_label, sem.semester_no, (SELECT COUNT(*) FROM course_enrollments ce WHERE ce.offering_id = o.id AND ce.status = \'Enrolled\') AS enrolled_count FROM course_offerings o JOIN courses c ON c.id = o.course_id JOIN academic_semesters sem ON sem.id = o.semester_id JOIN academic_sessions s ON s.id = sem.session_id LEFT JOIN programs p ON p.id = c.program_id ORDER BY s.session_label DESC, sem.semester_no DESC, c.course_code, o.section_label')->fetchAll();
} else {
    $studentQuery = db()->prepare('SELECT id, program_id, status FROM students WHERE id = ?');
    $studentQuery->execute([$studentId]);
    $studentProfile = $studentQuery->fetch();
    if (!$studentProfile) {
        http_response_code(403);
        exit('Your student profile could not be found.');
    }
    $termQuery = db()->prepare("SELECT DISTINCT sem.id AS term_id, s.session_label, sem.semester_no FROM course_offerings o JOIN academic_semesters sem ON sem.id = o.semester_id JOIN academic_sessions s ON s.id = sem.session_id JOIN courses c ON c.id = o.course_id WHERE (c.program_id = ? OR c.program_id IS NULL) ORDER BY s.session_label DESC, sem.semester_no DESC");
    $termQuery->execute([(int) $studentProfile['program_id']]);
    $terms = $termQuery->fetchAll();
    $validTermIds = array_map(static fn(array $term): int => (int) $term['term_id'], $terms);
    if ($selectedTermId === null || !in_array($selectedTermId, $validTermIds, true)) $selectedTermId = $validTermIds[0] ?? null;
    $offeringRows = [];
    if ($selectedTermId !== null) {
        $offerQuery = db()->prepare("SELECT o.id, o.section_label, o.status, c.course_code, c.course_name, c.credit_hours, p.program_name, ce.status AS enrollment_status FROM course_offerings o JOIN courses c ON c.id = o.course_id LEFT JOIN programs p ON p.id = c.program_id LEFT JOIN course_enrollments ce ON ce.offering_id = o.id AND ce.student_id = ? WHERE o.semester_id = ? AND (c.program_id = ? OR c.program_id IS NULL) AND (? = '' OR c.course_code LIKE ? OR c.course_name LIKE ?) ORDER BY c.course_code, o.section_label");
        $searchLike = '%' . $courseSearch . '%';
        $offerQuery->execute([$studentId, $selectedTermId, (int) $studentProfile['program_id'], $courseSearch, $searchLike, $searchLike]);
        $offeringRows = $offerQuery->fetchAll();
    }
}

include __DIR__ . '/../includes/header.php';
?>
<?php if ($flash): ?><div class="alert alert-<?= e(($flash['type'] ?? '') === 'warning' ? 'warning' : 'success') ?>" role="status"><?= e($flash['message']) ?></div><?php endif; ?>
<?php if ($errors): ?><div class="form-feedback" role="alert"><strong>Could not update enrollment.</strong><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

<?php if ($isAdmin): ?>
    <section class="glass-card enrollment-panel" aria-labelledby="publishOfferingTitle">
        <div class="section-heading"><h3 id="publishOfferingTitle">Publish a course offering</h3></div>
        <?php if ($catalogueCourses): ?>
            <form method="post" class="enrollment-form">
                <?= csrf_field() ?><input type="hidden" name="action" value="create_offering">
                <div class="enrollment-form-grid">
                    <div><label class="form-label" for="offeringCourse">Course</label><select class="form-select" id="offeringCourse" name="course_id" required><option value="">Select a course</option><?php foreach ($catalogueCourses as $course): ?><option value="<?= (int) $course['id'] ?>"><?= e($course['course_code'] . ' · ' . $course['course_name']) ?></option><?php endforeach; ?></select></div>
                    <div><label class="form-label" for="offeringSession">Session</label><input class="form-control" id="offeringSession" name="session_label" placeholder="2026/2027-1" pattern="\d{4}/\d{4}-[1-3]" required></div>
                    <div><label class="form-label" for="offeringSemester">Semester</label><select class="form-select" id="offeringSemester" name="semester_no" required><option value="">Select</option><?php for ($semester = 1; $semester <= 3; $semester++): ?><option value="<?= $semester ?>">Semester <?= $semester ?></option><?php endfor; ?></select></div>
                    <div><label class="form-label" for="offeringSection">Section</label><input class="form-control" id="offeringSection" name="section_label" type="number" min="1" max="99" step="1" value="1" required></div>
                </div>
                <div class="enrollment-form-actions"><button class="btn btn-primary">Publish offering</button></div>
            </form>
        <?php else: ?><p class="enrollment-empty">Add an active course to the catalogue before publishing an offering.</p><?php endif; ?>
    </section>
    <section class="glass-card table-card enrollment-table-card" aria-labelledby="offeringListTitle">
        <div class="section-heading"><h3 id="offeringListTitle">Published offerings</h3></div>
        <?php if ($offeringRows): ?><div class="table-responsive"><table class="table modern-table align-middle enrollment-table"><thead><tr><th>Course</th><th>Programme</th><th>Session / semester</th><th>Section</th><th>Enrolled</th><th>Status</th><th>Action</th></tr></thead><tbody>
            <?php foreach ($offeringRows as $offering): ?><tr><td><strong><?= e($offering['course_code']) ?></strong><small><?= e($offering['course_name']) ?></small></td><td><?= e($offering['program_name'] ?? 'All programmes') ?></td><td><?= e($offering['session_label']) ?> · Sem <?= (int) $offering['semester_no'] ?></td><td><?= e($offering['section_label']) ?></td><td><?= (int) $offering['enrolled_count'] ?></td><td><?= e($offering['status']) ?></td><td><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_offering"><input type="hidden" name="offering_id" value="<?= (int) $offering['id'] ?>"><input type="hidden" name="status" value="<?= $offering['status'] === 'Open' ? 'Closed' : 'Open' ?>"><button class="btn btn-sm <?= $offering['status'] === 'Open' ? 'btn-light' : 'btn-primary' ?>"><?= $offering['status'] === 'Open' ? 'Close' : 'Reopen' ?></button></form></td></tr><?php endforeach; ?>
        </tbody></table></div><?php else: ?><p class="enrollment-empty">No course offerings have been published.</p><?php endif; ?>
    </section>
<?php else: ?>
    <section class="glass-card enrollment-panel" aria-labelledby="studentOfferingsTitle">
        <div class="section-heading"><h3 id="studentOfferingsTitle">Available courses</h3></div>
        <?php if ($terms): ?><form method="get" class="enrollment-term-filter enrollment-catalogue-search"><div><label for="enrollmentTerm" class="form-label">Session / semester</label><select class="form-select" id="enrollmentTerm" name="term_id" onchange="this.form.submit()"><?php foreach ($terms as $term): ?><option value="<?= (int) $term['term_id'] ?>" <?= $selectedTermId === (int) $term['term_id'] ? 'selected' : '' ?>><?= e($term['session_label']) ?> · Semester <?= (int) $term['semester_no'] ?></option><?php endforeach; ?></select></div><div><label for="courseSearch" class="form-label">Search courses</label><input class="form-control" type="search" id="courseSearch" name="course_search" value="<?= e($courseSearch) ?>" placeholder="Course code or name"></div><button class="btn btn-primary" type="submit">Search</button><?php if ($courseSearch !== ''): ?><a class="btn btn-light" href="/Ahmad/pages/enrollment.php?term_id=<?= (int) $selectedTermId ?>">Clear</a><?php endif; ?></form><?php endif; ?>
        <?php if ($offeringRows): ?><div class="table-responsive"><table class="table modern-table align-middle enrollment-table"><thead><tr><th>Course</th><th>Credits</th><th>Section</th><th>Offering status</th><th>My status</th><th>Action</th></tr></thead><tbody>
            <?php foreach ($offeringRows as $offering): ?><tr><td><strong><?= e($offering['course_code']) ?></strong><small><?= e($offering['course_name']) ?></small></td><td><?= (int) $offering['credit_hours'] ?></td><td><?= e($offering['section_label']) ?></td><td><?= e($offering['status']) ?></td><td><?= e($offering['enrollment_status'] ?? 'Not enrolled') ?></td><td>
                <?php if ($offering['status'] === 'Open' && $offering['enrollment_status'] !== 'Enrolled'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="enroll"><input type="hidden" name="offering_id" value="<?= (int) $offering['id'] ?>"><input type="hidden" name="term_id" value="<?= (int) $selectedTermId ?>"><button class="btn btn-sm btn-primary">Enroll</button></form>
                <?php elseif ($offering['status'] === 'Open' && $offering['enrollment_status'] === 'Enrolled'): ?><form method="post" onsubmit="return confirm('Drop this course?')"><?= csrf_field() ?><input type="hidden" name="action" value="drop"><input type="hidden" name="offering_id" value="<?= (int) $offering['id'] ?>"><input type="hidden" name="term_id" value="<?= (int) $selectedTermId ?>"><button class="btn btn-sm btn-light">Drop</button></form>
                <?php else: ?><span class="enrollment-locked">Closed</span><?php endif; ?>
            </td></tr><?php endforeach; ?>
        </tbody></table></div><?php elseif (!$terms): ?><p class="enrollment-empty">There are no course offerings for your programme yet.</p><?php else: ?><p class="enrollment-empty"><?= $courseSearch !== '' ? 'No courses match your search in this session and semester.' : 'No offerings are available for this session and semester.' ?></p><?php endif; ?>
    </section>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
