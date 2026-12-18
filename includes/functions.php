<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

function csrf_token(): string
{
    if (empty($_SESSION['_csrf_token']) || !is_string($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

function verify_csrf_token(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        return;
    }

    $submitted = $_POST['_csrf_token'] ?? '';
    if (!is_string($submitted) || !hash_equals(csrf_token(), $submitted)) {
        http_response_code(403);
        exit('This form expired or could not be verified. Refresh the page and try again.');
    }
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function app_url(string $path = ''): string
{
    $path = ltrim($path, '/');
    return APP_BASE_PATH . ($path === '' ? '/' : '/' . $path);
}

function gpa_health_markup(float|int|null $value, string $label = 'GPA'): string
{
    if ($value === null || !is_finite((float) $value)) {
        return '<span class="gpa-health gpa-health-unavailable"><span class="gpa-health-value">—</span><span class="gpa-health-track" aria-hidden="true"><span class="gpa-health-fill"></span></span></span>';
    }

    $score = max(0.0, min(4.0, (float) $value));
    $tone = $score < 2.0 ? 'low' : ($score < 3.0 ? 'mid' : 'high');
    $width = number_format(($score / 4.0) * 100, 1, '.', '');
    $formatted = number_format($score, 2);
    return '<span class="gpa-health gpa-health-' . $tone . '" role="img" aria-label="' . e($label) . ' ' . $formatted . ' out of 4.00">'
        . '<span class="gpa-health-value">' . $formatted . '</span>'
        . '<span class="gpa-health-track" aria-hidden="true"><span class="gpa-health-fill" style="width:' . $width . '%"></span></span>'
        . '</span>';
}

function redirect(string $path): never
{
    if (str_starts_with($path, '/')) {
        if (APP_BASE_PATH !== '/Ahmad' && ($path === '/Ahmad' || str_starts_with($path, '/Ahmad/'))) {
            $path = substr($path, strlen('/Ahmad')) ?: '/';
        }
        if (APP_BASE_PATH !== '' && $path !== APP_BASE_PATH && !str_starts_with($path, APP_BASE_PATH . '/')) {
            $path = APP_BASE_PATH . $path;
        }
    }
    header('Location: ' . $path);
    exit;
}

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function require_login(): void
{
    if (!current_user()) {
        redirect('/Ahmad/login.php');
    }
}

function require_role(array $roles): void
{
    require_login();
    if (!in_array(current_user()['role'], $roles, true)) {
        http_response_code(403);
        exit('Access denied for this role.');
    }
}

function current_student_id(): ?int
{
    $studentId = current_user()['student_id'] ?? null;
    return $studentId ? (int) $studentId : null;
}

function require_student_access(int $studentId): void
{
    require_login();
    $role = current_user()['role'] ?? '';
    $allowed = $role !== 'Student' || current_student_id() === $studentId;
    if ($role === 'Academic Advisor') $allowed = advisor_has_student_access($studentId);
    if (!$allowed) {
        http_response_code(403);
        exit($role === 'Student' ? 'Students can only view their own academic journey.' : 'You do not have permission to view this student.');
    }
}

function advisor_has_student_access(int $studentId, ?int $advisorUserId = null): bool
{
    $advisorUserId ??= (int) (current_user()['id'] ?? 0);
    if ($advisorUserId < 1 || $studentId < 1) return false;
    $stmt = db()->prepare('SELECT 1 FROM advisor_student_assignments WHERE student_id = ? AND advisor_user_id = ? LIMIT 1');
    $stmt->execute([$studentId, $advisorUserId]);
    return (bool) $stmt->fetchColumn();
}

function advisor_followup_reminders(int $advisorUserId, ?int $programId = null): array
{
    if ($advisorUserId < 1) return [];
    $sql = "SELECT il.*, s.name AS student_name, s.matric_no, s.programme, s.faculty FROM intervention_log il JOIN (SELECT student_id, MAX(id) AS latest_id FROM intervention_log GROUP BY student_id) latest ON latest.latest_id = il.id JOIN students s ON s.id = il.student_id JOIN advisor_student_assignments asa ON asa.student_id = s.id AND asa.advisor_user_id = ? WHERE il.follow_up_status = 'Pending' AND il.case_status <> 'Resolved' AND (il.follow_up_date IS NULL OR il.follow_up_date <= DATE_ADD(CURRENT_DATE, INTERVAL 7 DAY))";
    $params = [$advisorUserId];
    if ($programId !== null && $programId > 0) {
        $sql .= ' AND s.program_id = ?';
        $params[] = $programId;
    }
    $sql .= ' ORDER BY CASE WHEN il.follow_up_date < CURRENT_DATE THEN 0 WHEN il.follow_up_date = CURRENT_DATE THEN 1 WHEN il.follow_up_date IS NOT NULL THEN 2 ELSE 3 END, il.follow_up_date, il.id DESC';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function followup_urgency(?string $date): string
{
    if ($date === null || $date === '') return 'Unscheduled';
    $today = date('Y-m-d');
    if ($date < $today) return 'Overdue';
    if ($date === $today) return 'Due today';
    return 'Due soon';
}

function role_home(): string
{
    if ((current_user()['role'] ?? '') === 'Student') {
        return '/Ahmad/pages/student_dashboard.php';
    }

    return '/Ahmad/index.php';
}

function risk_thresholds(): array
{
    static $thresholds = null;
    if (is_array($thresholds)) return $thresholds;

    $thresholds = [
        'minimum_semesters' => 3,
        'severe_slope' => -0.5,
        'cgpa_threshold' => 2.5,
        'cv_threshold' => 25.0,
        'latest_fail_course_count' => 1,
        'repeated_fail_semesters' => 2,
    ];

    try {
        $row = db()->query('SELECT minimum_semesters, severe_slope, cgpa_threshold, cv_threshold, latest_fail_course_count, repeated_fail_semesters FROM risk_configuration WHERE id = 1')->fetch();
        if ($row) {
            foreach ($thresholds as $key => $default) {
                $thresholds[$key] = is_float($default) ? (float) $row[$key] : (int) $row[$key];
            }
        }
    } catch (PDOException $error) {
        // Keep safe defaults while an existing installation is waiting for the migration.
        if ((string) ($error->errorInfo[0] ?? '') !== '42S02') throw $error;
    }

    return $thresholds;
}

function risk_label(float $currentCgpa, ?float $slope, int $semesterCount): string
{
    $thresholds = risk_thresholds();
    if ($semesterCount < $thresholds['minimum_semesters']) {
        return 'Inconclusive';
    }

    $m = $slope ?? 0.0;
    if ($m <= $thresholds['severe_slope'] || ($m < 0 && $currentCgpa < $thresholds['cgpa_threshold'])) {
        return 'High Risk';
    }

    if ($m < 0 || $currentCgpa < $thresholds['cgpa_threshold']) {
        return 'Medium Risk';
    }

    return 'Low Risk';
}

function course_grade_failure_metrics(int $studentId): array
{
    $stmt = db()->prepare('SELECT sr.id AS semester_result_id, sr.semester_no, cg.id AS course_grade_id, cg.grade_point FROM semester_results sr LEFT JOIN course_grades cg ON cg.semester_result_id = sr.id WHERE sr.student_id = ? ORDER BY sr.session_label, sr.semester_no, sr.id, cg.id');
    $stmt->execute([$studentId]);
    $semesters = [];
    foreach ($stmt->fetchAll() as $row) {
        $resultId = (int) $row['semester_result_id'];
        if (!isset($semesters[$resultId])) {
            $semesters[$resultId] = ['course_count' => 0, 'failed_count' => 0];
        }
        if ($row['course_grade_id'] !== null) {
            $semesters[$resultId]['course_count']++;
            if ((float) $row['grade_point'] <= 0.0) $semesters[$resultId]['failed_count']++;
        }
    }

    $totalCourses = 0;
    $totalFailures = 0;
    $coveredSemesters = 0;
    $failedSemesters = 0;
    foreach ($semesters as $semester) {
        $totalCourses += $semester['course_count'];
        $totalFailures += $semester['failed_count'];
        if ($semester['course_count'] > 0) $coveredSemesters++;
        if ($semester['failed_count'] > 0) $failedSemesters++;
    }
    $latestSemester = $semesters ? end($semesters) : null;

    return [
        'latest_failed_courses' => $latestSemester && $latestSemester['course_count'] > 0 ? (int) $latestSemester['failed_count'] : null,
        'total_failed_courses' => $totalCourses > 0 ? $totalFailures : null,
        'failed_semesters' => $failedSemesters,
        'semesters_with_course_grades' => $coveredSemesters,
        'semesters_total' => count($semesters),
        'course_grade_rows' => $totalCourses,
        'has_course_grade_data' => $totalCourses > 0,
    ];
}

function risk_review_flags(string $risk, float $currentCgpa, float $slope, int $semesterCount, ?float $coefficientOfVariation, array $failureMetrics): array
{
    $flags = [];
    $thresholds = risk_thresholds();

    if ($risk === 'High Risk') {
        $flags[] = $slope <= $thresholds['severe_slope'] ? sprintf('Severe GPA decline (slope ≤ %.2f)', $thresholds['severe_slope']) : sprintf('Declining GPA with CGPA below %.2f', $thresholds['cgpa_threshold']);
    } elseif ($risk === 'Medium Risk') {
        $flags[] = $slope < 0 && $currentCgpa >= $thresholds['cgpa_threshold'] ? 'Declining GPA trajectory' : sprintf('CGPA below %.2f', $thresholds['cgpa_threshold']);
    }

    if ($semesterCount >= $thresholds['minimum_semesters'] && $coefficientOfVariation !== null && $coefficientOfVariation >= $thresholds['cv_threshold']) {
        $flags[] = sprintf('Elevated GPA variability (CV %.1f%%)', $coefficientOfVariation);
    }
    $latestFailedCourses = $failureMetrics['latest_failed_courses'] ?? null;
    if ($latestFailedCourses !== null && $latestFailedCourses >= $thresholds['latest_fail_course_count']) {
        $flags[] = $latestFailedCourses . ' failed course' . ($latestFailedCourses === 1 ? '' : 's') . ' in the latest semester';
    }
    if ((int) ($failureMetrics['failed_semesters'] ?? 0) >= $thresholds['repeated_fail_semesters']) {
        $flags[] = 'Failures recorded in ' . (int) $failureMetrics['failed_semesters'] . ' semesters';
    }

    return array_values(array_unique($flags));
}

function risk_requires_review(string $risk, array $reviewFlags): bool
{
    return in_array($risk, ['High Risk', 'Medium Risk'], true) || count($reviewFlags) > 0;
}

function risk_action(string $risk, float $currentCgpa, float $slope, ?float $coefficientOfVariation = null, int $semesterCount = 3, array $failureMetrics = []): string
{
    if ($risk === 'Inconclusive') {
        $action = 'Awaiting at least three recorded semesters before assigning a risk level.';
    } else {
        $action = match (true) {
            $risk === 'High Risk' && $slope <= risk_thresholds()['severe_slope'] => 'Flagged Red; immediate advisor follow-up is recommended.',
            $risk === 'High Risk' => 'Flagged Red; prioritize advisor follow-up.',
            $risk === 'Medium Risk' => 'Flagged Orange; monitor and consider targeted academic support.',
            default => 'Flagged Green; continue routine monitoring.',
        };
    }

    $flags = risk_review_flags($risk, $currentCgpa, $slope, $semesterCount, $coefficientOfVariation, $failureMetrics);
    return $flags ? $action . ' Review triggers: ' . implode('; ', $flags) . '.' : $action;
}

function risk_class(string $risk): string
{
    return match ($risk) {
        'High Risk' => 'danger',
        'Medium Risk' => 'warning',
        'Low Risk' => 'success',
        default => 'secondary',
    };
}

function risk_icon_markup(string $risk): string
{
    $icon = match ($risk) {
        'High Risk' => 'high',
        'Medium Risk' => 'medium',
        'Low Risk' => 'low',
        'Inconclusive' => 'inconclusive',
        default => '',
    };
    return $icon === '' ? '' : '<img class="risk-level-icon" src="/Ahmad/assets/risk-' . $icon . '.svg" alt="" aria-hidden="true">';
}

function risk_status_pill_markup(string $risk): string
{
    $icon = risk_icon_markup($risk);
    return '<span class="badge bg-' . e(risk_class($risk)) . ' risk-analysis-status"><span class="risk-analysis-status-icon">' . $icon . '</span><span class="risk-analysis-status-text">' . e($risk) . '</span></span>';
}

function risk_legend_markup(): string
{
    $levels = ['Low Risk' => 'Low', 'Medium Risk' => 'Medium', 'High Risk' => 'High', 'Inconclusive' => 'Inconclusive'];
    $items = '';
    foreach ($levels as $risk => $label) {
        $items .= '<span>' . risk_icon_markup($risk) . '<span>' . $label . '</span></span>';
    }
    return '<div class="risk-chart-legend" aria-label="Risk levels">' . $items . '</div>';
}

function latest_student_gpa(int $studentId): float
{
    $stmt = db()->prepare('SELECT gpa FROM semester_results WHERE student_id = ? ORDER BY session_label DESC, semester_no DESC, id DESC LIMIT 1');
    $stmt->execute([$studentId]);
    return (float) ($stmt->fetchColumn() ?: 0);
}

function latest_student_cgpa(int $studentId): float
{
    $stmt = db()->prepare('SELECT cgpa FROM semester_results WHERE student_id = ? ORDER BY session_label DESC, semester_no DESC, id DESC LIMIT 1');
    $stmt->execute([$studentId]);
    return (float) ($stmt->fetchColumn() ?: 0);
}

function performance_regression(int $studentId): array
{
    $stmt = db()->prepare('SELECT semester_no, gpa, cgpa FROM semester_results WHERE student_id = ? ORDER BY session_label, semester_no, id');
    $stmt->execute([$studentId]);
    $rows = $stmt->fetchAll();
    $count = count($rows);

    if ($count === 0) {
        return ['slope' => 0.0, 'intercept' => 0.0, 'predicted_next_gpa' => 0.0, 'standard_deviation' => 0.0, 'coefficient_of_variation' => null, 'trend' => 'No Data', 'semester_count' => 0];
    }

    // Re-index each chronological academic term so semester numbers that
    // repeat in later sessions still contribute as successive observations.
    $x = range(1, $count);
    $y = array_map(fn ($row) => (float) $row['cgpa'], $rows);
    $meanX = array_sum($x) / $count;
    $meanY = array_sum($y) / $count;
    $numerator = 0.0;
    $denominator = 0.0;

    foreach ($rows as $index => $row) {
        $dx = $x[$index] - $meanX;
        $dy = $y[$index] - $meanY;
        $numerator += $dx * $dy;
        $denominator += $dx * $dx;
    }

    $slope = $denominator > 0 ? $numerator / $denominator : 0.0;
    $intercept = $meanY - ($slope * $meanX);
    $nextSemester = $count + 1;
    $predicted = max(0, min(4, $intercept + ($slope * $nextSemester)));
    $semesterGpas = array_map(fn ($row) => (float) $row['gpa'], $rows);
    $meanGpa = array_sum($semesterGpas) / $count;
    $gpaVariance = array_sum(array_map(fn ($value) => ($value - $meanGpa) ** 2, $semesterGpas)) / $count;
    $gpaStandardDeviation = sqrt($gpaVariance);
    $coefficientOfVariation = $meanGpa > 0 ? ($gpaStandardDeviation / $meanGpa) * 100 : null;
    $trend = $slope > 0 ? 'Improving' : ($slope < 0 ? 'Declining' : 'Stable');

    return [
        'slope' => round($slope, 3),
        'intercept' => round($intercept, 3),
        'predicted_next_gpa' => round($predicted, 2),
        'standard_deviation' => round($gpaStandardDeviation, 3),
        'coefficient_of_variation' => $coefficientOfVariation === null ? null : round($coefficientOfVariation, 2),
        'trend' => $trend,
        'semester_count' => $count,
    ];
}

function dashboard_metrics(): array
{
    $pdo = db();
    if ((current_user()['role'] ?? '') === 'Academic Advisor') {
        $studentQuery = $pdo->prepare('SELECT s.id FROM students s JOIN advisor_student_assignments asa ON asa.student_id = s.id WHERE asa.advisor_user_id = ? ORDER BY s.id');
        $studentQuery->execute([(int) current_user()['id']]);
        $students = $studentQuery->fetchAll();
    } else {
        $students = $pdo->query('SELECT id FROM students ORDER BY id')->fetchAll();
    }
    $total = count($students);
    $distribution = ['Low Risk' => 0, 'Medium Risk' => 0, 'High Risk' => 0, 'Inconclusive' => 0];
    $gpaTotal = 0.0;
    $studentsWithResults = 0;
    $reviewRequired = 0;

    foreach ($students as $student) {
        $studentId = (int) $student['id'];
        $regression = performance_regression($studentId);
        $cgpa = latest_student_cgpa($studentId);
        $risk = risk_label($cgpa, (float) $regression['slope'], (int) $regression['semester_count']);
        $distribution[$risk]++;
        $failureMetrics = course_grade_failure_metrics($studentId);
        $reviewFlags = risk_review_flags($risk, $cgpa, (float) $regression['slope'], (int) $regression['semester_count'], $regression['coefficient_of_variation'], $failureMetrics);
        if (risk_requires_review($risk, $reviewFlags)) $reviewRequired++;
        if ((int) $regression['semester_count'] > 0) {
            $gpaTotal += latest_student_gpa($studentId);
            $studentsWithResults++;
        }
    }
    $avg = $studentsWithResults > 0 ? $gpaTotal / $studentsWithResults : 0.0;

    return [
        'total_students' => $total,
        'average_gpa' => round($avg, 2),
        'distribution' => $distribution,
        'at_risk' => $distribution['Medium Risk'] + $distribution['High Risk'],
        'review_required' => $reviewRequired,
    ];
}

function save_risk_assessment_snapshot(): int
{
    if ((current_user()['role'] ?? '') !== 'Admin') {
        http_response_code(403);
        exit('Only administrators can save system-wide risk assessments.');
    }

    $pdo = db();
    $students = $pdo->query('SELECT id FROM students ORDER BY id')->fetchAll();
    $assessedAt = (string) $pdo->query('SELECT CURRENT_TIMESTAMP')->fetchColumn();
    $insert = $pdo->prepare('INSERT INTO risk_assessments (student_id, risk_level, gpa_snapshot, failed_courses, reason, recommendation, gpa_slope, coefficient_of_variation, semester_count, review_flags, course_grade_data_available, assessed_by, assessed_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $thresholds = risk_thresholds();
    $assessedBy = (int) current_user()['id'];
    $pdo->beginTransaction();

    try {
        foreach ($students as $student) {
            $studentId = (int) $student['id'];
            $regression = performance_regression($studentId);
            $cgpa = latest_student_cgpa($studentId);
            $risk = risk_label($cgpa, (float) $regression['slope'], (int) $regression['semester_count']);
            $failures = course_grade_failure_metrics($studentId);
            $flags = risk_review_flags($risk, $cgpa, (float) $regression['slope'], (int) $regression['semester_count'], $regression['coefficient_of_variation'], $failures);
            $recommendation = risk_action($risk, $cgpa, (float) $regression['slope'], $regression['coefficient_of_variation'], (int) $regression['semester_count'], $failures);
            $reason = $flags ? implode('; ', $flags) : 'No current review triggers';
            $insert->execute([
                $studentId,
                $risk,
                number_format($cgpa, 2, '.', ''),
                (int) ($failures['total_failed_courses'] ?? 0),
                function_exists('mb_substr') ? mb_substr($reason, 0, 255) : substr($reason, 0, 255),
                $recommendation,
                number_format((float) $regression['slope'], 3, '.', ''),
                $regression['coefficient_of_variation'] === null ? null : number_format((float) $regression['coefficient_of_variation'], 2, '.', ''),
                (int) $regression['semester_count'],
                json_encode($flags, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                (int) $failures['has_course_grade_data'],
                $assessedBy,
                $assessedAt,
            ]);
        }
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }

    return count($students);
}

function fetch_students_with_risk(?string $search = null, ?string $programme = null, ?int $facultyId = null, ?int $programId = null, ?int $sessionId = null, ?int $semesterNo = null): array
{
    $sql = 'SELECT * FROM students WHERE 1=1';
    $params = [];

    if ((current_user()['role'] ?? '') === 'Academic Advisor') {
        $sql .= ' AND EXISTS (SELECT 1 FROM advisor_student_assignments asa WHERE asa.student_id = students.id AND asa.advisor_user_id = ?)';
        $params[] = (int) current_user()['id'];
    }

    if ($search) {
        $sql .= ' AND (name LIKE ? OR matric_no LIKE ? OR email LIKE ?)';
        $term = '%' . $search . '%';
        array_push($params, $term, $term, $term);
    }

    if ($programme) {
        $sql .= ' AND programme = ?';
        $params[] = $programme;
    }

    if ($facultyId !== null && $facultyId > 0) {
        $sql .= ' AND faculty_id = ?';
        $params[] = $facultyId;
    }
    if ($programId !== null && $programId > 0) {
        $sql .= ' AND program_id = ?';
        $params[] = $programId;
    }
    if ($sessionId !== null && $sessionId > 0) {
        $sql .= ' AND EXISTS (SELECT 1 FROM semester_results sf WHERE sf.student_id = students.id AND sf.session_id = ?';
        $params[] = $sessionId;
        if ($semesterNo !== null && $semesterNo > 0) {
            $sql .= ' AND sf.semester_no = ?';
            $params[] = $semesterNo;
        }
        $sql .= ')';
    } elseif ($semesterNo !== null && $semesterNo > 0) {
        $sql .= ' AND EXISTS (SELECT 1 FROM semester_results sf WHERE sf.student_id = students.id AND sf.semester_no = ?)';
        $params[] = $semesterNo;
    }

    $sql .= ' ORDER BY name ASC';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $students = $stmt->fetchAll();

    $latestTerms = [];
    $termRows = db()->query('SELECT student_id, session_label, semester_no FROM semester_results ORDER BY student_id, session_label, semester_no, id')->fetchAll();
    foreach ($termRows as $termRow) {
        $latestTerms[(int) $termRow['student_id']] = $termRow;
    }

    foreach ($students as &$student) {
        $latestTerm = $latestTerms[(int) $student['id']] ?? null;
        $student['latest_session_label'] = $latestTerm['session_label'] ?? null;
        $student['latest_semester_no'] = $latestTerm === null ? null : (int) $latestTerm['semester_no'];
        $student['latest_gpa'] = latest_student_gpa((int) $student['id']);
        $student['latest_cgpa'] = latest_student_cgpa((int) $student['id']);
        $student['failure_metrics'] = course_grade_failure_metrics((int) $student['id']);
        $student['failed_courses'] = $student['failure_metrics']['latest_failed_courses'];
        $student['total_failed_courses'] = $student['failure_metrics']['total_failed_courses'];
        $student['failure_semesters'] = $student['failure_metrics']['failed_semesters'];
        $student['regression'] = performance_regression((int) $student['id']);
        $student['risk'] = risk_label((float) $student['latest_cgpa'], (float) $student['regression']['slope'], (int) $student['regression']['semester_count']);
        $student['review_flags'] = risk_review_flags($student['risk'], (float) $student['latest_cgpa'], (float) $student['regression']['slope'], (int) $student['regression']['semester_count'], $student['regression']['coefficient_of_variation'], $student['failure_metrics']);
        $student['requires_review'] = risk_requires_review($student['risk'], $student['review_flags']);
        $student['risk_action'] = risk_action($student['risk'], (float) $student['latest_cgpa'], (float) $student['regression']['slope'], $student['regression']['coefficient_of_variation'], (int) $student['regression']['semester_count'], $student['failure_metrics']);
    }

    return $students;
}

function academic_faculties(): array
{
    return db()->query('SELECT id, faculty_name FROM faculties ORDER BY faculty_name')->fetchAll();
}

function academic_programs(?int $facultyId = null): array
{
    if ($facultyId !== null && $facultyId > 0) {
        $stmt = db()->prepare('SELECT id, faculty_id, program_name FROM programs WHERE faculty_id = ? ORDER BY program_name');
        $stmt->execute([$facultyId]);
        return $stmt->fetchAll();
    }
    return db()->query('SELECT id, faculty_id, program_name FROM programs ORDER BY program_name')->fetchAll();
}

function academic_sessions(): array
{
    return db()->query('SELECT id, session_label FROM academic_sessions ORDER BY session_label DESC')->fetchAll();
}

function sync_academic_term(PDO $pdo, string $sessionLabel, int $semesterNo): array
{
    $session = $pdo->prepare('INSERT INTO academic_sessions (session_label) VALUES (?) ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)');
    $session->execute([$sessionLabel]);
    $sessionId = (int) $pdo->lastInsertId();
    $semester = $pdo->prepare('INSERT INTO academic_semesters (session_id, semester_no) VALUES (?, ?) ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)');
    $semester->execute([$sessionId, $semesterNo]);
    return [$sessionId, (int) $pdo->lastInsertId()];
}
