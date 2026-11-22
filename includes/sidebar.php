<?php
$role = current_user()['role'] ?? 'Visitor';
$studentId = current_student_id();
$recordSection = $recordSection ?? ($_GET['section'] ?? 'add-records');
$courseSection = $courseSection ?? ($_GET['section'] ?? 'catalogue');
$userSubsection = $userSubsection ?? ($_GET['section'] ?? 'system-users');
$studentSubsection = $studentSubsection ?? ($_GET['section'] ?? 'directory');
$analyticsSection = $analyticsSection ?? ($_GET['section'] ?? 'overview');
$riskSection = $riskSection ?? ($_GET['section'] ?? 'levels');
$reportSection = $reportSection ?? ($_GET['section'] ?? 'academic-summary');
$settingsSection = $settingsSection ?? ($_GET['section'] ?? 'account');
$customNavIcons = [
    'dashboard' => 'nav-home.png',
    'analytics' => 'nav-analytics.png',
    'risk' => 'nav-risk.png',
    'reports' => 'nav-reports.png',
    'settings' => 'nav-settings.png',
    'logout' => 'nav-signout.png',
    'advisor-students' => 'nav-students-profile.svg',
];
$navIcon = static function (string $name) use ($customNavIcons): string {
    if (isset($customNavIcons[$name])) {
        return '<span class="nav-icon nav-icon-image" aria-hidden="true"><img src="/Ahmad/assets/' . e($customNavIcons[$name]) . '?v=20261117-sidebar-icons" alt=""></span>';
    }
    return '<span class="nav-icon nav-icon-' . e($name) . '" aria-hidden="true"></span>';
};
$navItems = match ($role) {
    'Admin' => [
        ['id' => 'dashboard', 'href' => '/Ahmad/index.php', 'icon' => 'dashboard', 'label' => 'Dashboard'],
        ['id' => 'students', 'href' => '/Ahmad/pages/students.php', 'icon' => 'students', 'label' => 'Manage Students'],
        ['id' => 'records', 'href' => '/Ahmad/pages/records.php', 'icon' => 'records', 'label' => 'Manage Records'],
        ['id' => 'courses', 'href' => '/Ahmad/pages/courses.php', 'icon' => 'records', 'label' => 'Manage Courses'],
        ['id' => 'users', 'href' => '/Ahmad/pages/users.php', 'icon' => 'users', 'label' => 'Manage Users'],
        ['id' => 'analytics', 'href' => '/Ahmad/pages/analytics.php', 'icon' => 'analytics', 'label' => 'Analytics'],
        ['id' => 'risk', 'href' => '/Ahmad/pages/risk.php', 'icon' => 'risk', 'label' => 'Risk Radar'],
        ['id' => 'reports', 'href' => '/Ahmad/pages/reports.php', 'icon' => 'reports', 'label' => 'Reports'],
        ['id' => 'settings', 'href' => '/Ahmad/pages/settings.php', 'icon' => 'settings', 'label' => 'Settings'],
    ],
    'Academic Advisor' => [
        ['id' => 'dashboard', 'href' => '/Ahmad/index.php', 'icon' => 'dashboard', 'label' => 'Dashboard'],
        ['id' => 'students', 'href' => '/Ahmad/pages/students.php', 'icon' => 'students', 'label' => 'Students'],
        ['id' => 'analytics', 'href' => '/Ahmad/pages/analytics.php', 'icon' => 'analytics', 'label' => 'Analytics'],
        ['id' => 'risk', 'href' => '/Ahmad/pages/risk.php', 'icon' => 'risk', 'label' => 'Risk Radar'],
        ['id' => 'reports', 'href' => '/Ahmad/pages/reports.php', 'icon' => 'reports', 'label' => 'Reports'],
        ['id' => 'settings', 'href' => '/Ahmad/pages/settings.php', 'icon' => 'settings', 'label' => 'Settings'],
    ],
    'Student' => [
        ['id' => 'dashboard', 'href' => '/Ahmad/pages/student_dashboard.php', 'icon' => 'dashboard', 'label' => 'Dashboard'],
        ['id' => 'students', 'href' => '/Ahmad/pages/student_profile.php?id=' . (int) $studentId, 'icon' => 'journey', 'label' => 'My Journey'],
        ['id' => 'records', 'href' => '/Ahmad/pages/transcript.php?id=' . (int) $studentId, 'icon' => 'records', 'label' => 'Transcript'],
        ['id' => 'risk', 'href' => '/Ahmad/pages/risk_detail.php?id=' . (int) $studentId, 'icon' => 'risk', 'label' => 'Risk Status'],
        ['id' => 'settings', 'href' => '/Ahmad/pages/settings.php', 'icon' => 'settings', 'label' => 'Settings'],
    ],
    default => [],
};
?>
<aside class="sidebar" id="sidebar">
    <a class="brand" href="<?= e(role_home()) ?>">
        <img class="brand-logo" src="/Ahmad/assets/uthm-logo.png" alt="Universiti Tun Hussein Onn Malaysia">
    </a>
    <div class="journey-card">
        <span class="nav-icon nav-icon-command large" aria-hidden="true"></span>
        <p>Academic performance, reviewed with context.</p>
    </div>
    <?php if ($role !== 'Student'): ?>
        <form class="sidebar-search" action="/Ahmad/pages/students.php" method="get">
            <input type="search" name="search" placeholder="Find student">
        </form>
    <?php else: ?>
        <div class="sidebar-search"><input type="text" value="Student Portal" readonly></div>
    <?php endif; ?>
    <nav class="nav-menu">
        <?php foreach ($navItems as $item): ?>
            <?php if ($role === 'Admin' && $item['id'] === 'records'): ?>
                <details class="nav-group" name="sidebar-navigation" <?= $activePage === 'records' ? 'open' : '' ?>>
                    <summary class="nav-group-toggle">
                        <span class="nav-icon nav-icon-records" aria-hidden="true"></span>
                        <span>Manage Records</span>
                        <span class="nav-group-caret" aria-hidden="true"></span>
                    </summary>
                    <div class="nav-submenu">
                        <a href="/Ahmad/pages/records.php?section=course-grades" class="<?= $recordSection === 'course-grades' ? 'active' : '' ?>" <?= $recordSection === 'course-grades' ? 'aria-current="page"' : '' ?>>Course Grades</a>
                        <a href="/Ahmad/pages/records.php?section=gpa-history" class="<?= $recordSection === 'gpa-history' ? 'active' : '' ?>" <?= $recordSection === 'gpa-history' ? 'aria-current="page"' : '' ?>>GPA History Records</a>
                        <a href="/Ahmad/pages/records.php?section=add-records" class="<?= $recordSection === 'add-records' ? 'active' : '' ?>" <?= $recordSection === 'add-records' ? 'aria-current="page"' : '' ?>>Add Sem Results and Grades</a>
                    </div>
                </details>
            <?php elseif ($role === 'Admin' && $item['id'] === 'courses'): ?>
                <details class="nav-group" name="sidebar-navigation" <?= $activePage === 'courses' ? 'open' : '' ?>>
                    <summary class="nav-group-toggle"><span class="nav-icon nav-icon-records" aria-hidden="true"></span><span>Manage Courses</span><span class="nav-group-caret" aria-hidden="true"></span></summary>
                    <div class="nav-submenu">
                        <a href="/Ahmad/pages/courses.php?section=catalogue" class="<?= $courseSection === 'catalogue' ? 'active' : '' ?>" <?= $courseSection === 'catalogue' ? 'aria-current="page"' : '' ?>>Course Catalogue</a>
                        <a href="/Ahmad/pages/courses.php?section=add-course" class="<?= $courseSection === 'add-course' ? 'active' : '' ?>" <?= $courseSection === 'add-course' ? 'aria-current="page"' : '' ?>>Add Course</a>
                    </div>
                </details>
            <?php elseif ($role === 'Admin' && $item['id'] === 'users'): ?>
                <details class="nav-group" name="sidebar-navigation" <?= $activePage === 'users' ? 'open' : '' ?>>
                    <summary class="nav-group-toggle">
                        <span class="nav-icon nav-icon-users" aria-hidden="true"></span>
                        <span>Manage Users</span>
                        <span class="nav-group-caret" aria-hidden="true"></span>
                    </summary>
                    <div class="nav-submenu">
                        <a href="/Ahmad/pages/users.php?section=system-users" class="<?= $userSubsection === 'system-users' ? 'active' : '' ?>" <?= $userSubsection === 'system-users' ? 'aria-current="page"' : '' ?>>System Users</a>
                        <a href="/Ahmad/pages/users.php?section=create-user" class="<?= $userSubsection === 'create-user' ? 'active' : '' ?>" <?= $userSubsection === 'create-user' ? 'aria-current="page"' : '' ?>>Create User</a>
                        <a href="/Ahmad/pages/users.php?section=student-links" class="<?= $userSubsection === 'student-links' ? 'active' : '' ?>" <?= $userSubsection === 'student-links' ? 'aria-current="page"' : '' ?>>Student Links</a>
                        <a href="/Ahmad/pages/users.php?section=advisor-assignments" class="<?= $userSubsection === 'advisor-assignments' ? 'active' : '' ?>" <?= $userSubsection === 'advisor-assignments' ? 'aria-current="page"' : '' ?>>Advisor Assignments</a>
                    </div>
                </details>
            <?php elseif ($role === 'Admin' && $item['id'] === 'students'): ?>
                <details class="nav-group" name="sidebar-navigation" <?= $activePage === 'students' ? 'open' : '' ?>>
                    <summary class="nav-group-toggle"><span class="nav-icon nav-icon-students" aria-hidden="true"></span><span>Manage Students</span><span class="nav-group-caret" aria-hidden="true"></span></summary>
                    <div class="nav-submenu">
                        <a href="/Ahmad/pages/students.php?section=directory" class="<?= $studentSubsection === 'directory' ? 'active' : '' ?>" <?= $studentSubsection === 'directory' ? 'aria-current="page"' : '' ?>>Student Directory</a>
                        <a href="/Ahmad/pages/student_form.php" class="<?= $studentSubsection === 'add-student' ? 'active' : '' ?>" <?= $studentSubsection === 'add-student' ? 'aria-current="page"' : '' ?>>Add Student</a>
                    </div>
                </details>
            <?php elseif ($role === 'Academic Advisor' && $item['id'] === 'students'): ?>
                <details class="nav-group" name="sidebar-navigation" <?= in_array($activePage, ['students', 'records'], true) ? 'open' : '' ?>>
                    <summary class="nav-group-toggle"><span class="nav-icon nav-icon-students" aria-hidden="true"></span><span>Students</span><span class="nav-group-caret" aria-hidden="true"></span></summary>
                    <div class="nav-submenu">
                        <a href="/Ahmad/pages/students.php?section=directory" class="<?= $activePage === 'students' ? 'active' : '' ?>" <?= $activePage === 'students' ? 'aria-current="page"' : '' ?>>Student Directory</a>
                        <a href="/Ahmad/pages/records.php" class="<?= $activePage === 'records' ? 'active' : '' ?>" <?= $activePage === 'records' ? 'aria-current="page"' : '' ?>>Records</a>
                    </div>
                </details>
            <?php elseif (in_array($role, ['Admin', 'Academic Advisor'], true) && $item['id'] === 'analytics'): ?>
                <details class="nav-group" name="sidebar-navigation" <?= $activePage === 'analytics' ? 'open' : '' ?>>
                    <summary class="nav-group-toggle"><?= $navIcon('analytics') ?><span>Analytics</span><span class="nav-group-caret" aria-hidden="true"></span></summary>
                    <div class="nav-submenu">
                        <a href="/Ahmad/pages/analytics.php?section=overview" class="<?= $analyticsSection === 'overview' ? 'active' : '' ?>" <?= $analyticsSection === 'overview' ? 'aria-current="page"' : '' ?>>Overview</a>
                        <a href="/Ahmad/pages/analytics.php?section=trends" class="<?= $analyticsSection === 'trends' ? 'active' : '' ?>" <?= $analyticsSection === 'trends' ? 'aria-current="page"' : '' ?>>Performance Trends</a>
                    </div>
                </details>
            <?php elseif (in_array($role, ['Admin', 'Academic Advisor'], true) && $item['id'] === 'risk'): ?>
                <details class="nav-group" name="sidebar-navigation" <?= $activePage === 'risk' ? 'open' : '' ?>>
                    <summary class="nav-group-toggle"><?= $navIcon('risk') ?><span>Risk Radar</span><span class="nav-group-caret" aria-hidden="true"></span></summary>
                    <div class="nav-submenu">
                        <a href="/Ahmad/pages/risk.php?section=levels" class="<?= $riskSection === 'levels' ? 'active' : '' ?>" <?= $riskSection === 'levels' ? 'aria-current="page"' : '' ?>>Risk Levels</a>
                        <a href="/Ahmad/pages/risk.php?section=analysis" class="<?= $riskSection === 'analysis' ? 'active' : '' ?>" <?= $riskSection === 'analysis' ? 'aria-current="page"' : '' ?>>Risk Analysis</a>
                        <?php if ($role === 'Academic Advisor'): ?>
                            <a href="/Ahmad/pages/risk.php?section=interventions" class="<?= $riskSection === 'interventions' ? 'active' : '' ?>" <?= $riskSection === 'interventions' ? 'aria-current="page"' : '' ?>>Intervention Tracking</a>
                        <?php endif; ?>
                    </div>
                </details>
            <?php elseif (in_array($role, ['Admin', 'Academic Advisor'], true) && $item['id'] === 'reports'): ?>
                <details class="nav-group" name="sidebar-navigation" <?= $activePage === 'reports' ? 'open' : '' ?>>
                    <summary class="nav-group-toggle"><?= $navIcon('reports') ?><span>Reports</span><span class="nav-group-caret" aria-hidden="true"></span></summary>
                    <div class="nav-submenu">
                        <a href="/Ahmad/pages/reports.php?section=intervention" class="<?= $reportSection === 'intervention' ? 'active' : '' ?>" <?= $reportSection === 'intervention' ? 'aria-current="page"' : '' ?>>Intervention Report</a>
                        <a href="/Ahmad/pages/reports.php?section=academic-summary" class="<?= $reportSection === 'academic-summary' ? 'active' : '' ?>" <?= $reportSection === 'academic-summary' ? 'aria-current="page"' : '' ?>>Academic Summary</a>
                    </div>
                </details>
            <?php elseif ($item['id'] === 'settings'): ?>
                <details class="nav-group" name="sidebar-navigation" <?= $activePage === 'settings' ? 'open' : '' ?>>
                    <summary class="nav-group-toggle"><?= $navIcon('settings') ?><span>Settings</span><span class="nav-group-caret" aria-hidden="true"></span></summary>
                    <div class="nav-submenu">
                        <a href="/Ahmad/pages/settings.php?section=account" class="<?= $settingsSection === 'account' ? 'active' : '' ?>" <?= $settingsSection === 'account' ? 'aria-current="page"' : '' ?>>Account</a>
                        <a href="/Ahmad/pages/settings.php?section=preferences" class="<?= $settingsSection === 'preferences' ? 'active' : '' ?>" <?= $settingsSection === 'preferences' ? 'aria-current="page"' : '' ?>>Preferences</a>
                        <?php if ($role === 'Admin'): ?><a href="/Ahmad/pages/settings.php?section=risk-thresholds" class="<?= $settingsSection === 'risk-thresholds' ? 'active' : '' ?>" <?= $settingsSection === 'risk-thresholds' ? 'aria-current="page"' : '' ?>>Risk Thresholds</a><?php endif; ?>
                    </div>
                </details>
            <?php else: ?>
                <a href="<?= e($item['href']) ?>" class="<?= $activePage === $item['id'] ? 'active' : '' ?>">
                    <?= $navIcon($role === 'Academic Advisor' && $item['id'] === 'students' ? 'advisor-students' : $item['icon']) ?>
                    <span><?= e($item['label']) ?></span>
                </a>
            <?php endif; ?>
        <?php endforeach; ?>
    </nav>
    <div class="sidebar-footer">
        <form method="post" action="/Ahmad/logout.php" class="logout-form"><?= csrf_field() ?><button class="logout-link" type="submit"><?= $navIcon('logout') ?> Sign out</button></form>
    </div>
</aside>
