<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_login();
verify_csrf_token();

$settingsSection = (string) ($_GET['section'] ?? $_POST['section'] ?? 'account');
if (!in_array($settingsSection, ['account', 'preferences', 'risk-thresholds'], true) || ($settingsSection === 'risk-thresholds' && current_user()['role'] !== 'Admin')) $settingsSection = 'account';
$saved = false;
$formErrors = [];
$userId = (int) current_user()['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($settingsSection === 'risk-thresholds') {
        $submitted = [
            'minimum_semesters' => ['Minimum semesters for classification', 3, 20, true],
            'severe_slope' => ['Severe decline slope', -4, -0.01, false],
            'cgpa_threshold' => ['CGPA concern threshold', 0, 4, false],
            'cv_threshold' => ['GPA variability trigger (CV %)', 1, 200, false],
            'latest_fail_course_count' => ['Latest semester failed-course trigger', 1, 20, true],
            'repeated_fail_semesters' => ['Repeated failure semesters trigger', 1, 20, true],
        ];
        $values = [];
        foreach ($submitted as $key => [$label, $minimum, $maximum, $integer]) {
            $raw = trim((string) ($_POST[$key] ?? ''));
            if (!is_numeric($raw) || (float) $raw < $minimum || (float) $raw > $maximum || ($integer && (string) (int) $raw !== $raw)) {
                $formErrors[] = $label . ' must be between ' . $minimum . ' and ' . $maximum . ($integer ? ', using a whole number.' : '.');
                continue;
            }
            $values[$key] = $integer ? (int) $raw : (float) $raw;
        }
        if (!$formErrors) {
            $stmt = db()->prepare('UPDATE risk_configuration SET minimum_semesters = ?, severe_slope = ?, cgpa_threshold = ?, cv_threshold = ?, latest_fail_course_count = ?, repeated_fail_semesters = ?, updated_by = ? WHERE id = 1');
            $stmt->execute([$values['minimum_semesters'], $values['severe_slope'], $values['cgpa_threshold'], $values['cv_threshold'], $values['latest_fail_course_count'], $values['repeated_fail_semesters'], $userId]);
            $saved = true;
        }
    } else {
        $values = [
            isset($_POST['weekly_digest']) ? 1 : 0,
            isset($_POST['high_risk_alerts']) ? 1 : 0,
            isset($_POST['auto_report_drafts']) ? 1 : 0,
            isset($_POST['use_dark_mode']) ? 1 : 0,
            $userId,
        ];

        $stmt = db()->prepare(
            'INSERT INTO user_settings (weekly_digest, high_risk_alerts, auto_report_drafts, use_dark_mode, user_id)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                weekly_digest = VALUES(weekly_digest),
                high_risk_alerts = VALUES(high_risk_alerts),
                auto_report_drafts = VALUES(auto_report_drafts),
                use_dark_mode = VALUES(use_dark_mode)'
        );
        $stmt->execute($values);
        $saved = true;
    }
}

$thresholdSettings = $settingsSection === 'risk-thresholds' ? risk_thresholds() : [];

$stmt = db()->prepare('SELECT * FROM user_settings WHERE user_id = ?');
$stmt->execute([$userId]);
$settings = $stmt->fetch();

if (!$settings) {
    $stmt = db()->prepare('INSERT INTO user_settings (user_id) VALUES (?)');
    $stmt->execute([$userId]);
    $settings = [
        'weekly_digest' => 1,
        'high_risk_alerts' => 1,
        'auto_report_drafts' => 0,
        'use_dark_mode' => 0,
    ];
}

$pageTitle = match ($settingsSection) { 'preferences' => 'Preferences', 'risk-thresholds' => 'Risk Thresholds', default => 'Account' };
$activePage = 'settings';
include __DIR__ . '/../includes/header.php';
?>
<?php if ($settingsSection === 'risk-thresholds'): ?>
<div class="settings-page-grid settings-preferences-view">
    <section class="glass-card settings-card settings-wide-card risk-threshold-settings">
        <p class="eyebrow">Risk model controls</p>
        <h3>System-wide thresholds</h3>
        <p class="dashboard-intro">These values affect every risk classification and early-review queue. Changes apply immediately to current views; they do not rewrite previously saved assessment snapshots.</p>
        <?php if ($saved): ?><div class="alert alert-success mt-3" role="status">Risk thresholds saved and applied.</div><?php endif; ?>
        <?php if ($formErrors): ?><div class="alert alert-danger mt-3" role="alert"><strong>Review these values:</strong><ul class="mb-0 mt-2"><?php foreach ($formErrors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
        <form method="post" class="risk-threshold-form">
            <?= csrf_field() ?><input type="hidden" name="section" value="risk-thresholds">
            <div class="settings-grid">
                <label class="form-field"><span>Minimum semesters for classification</span><input type="number" name="minimum_semesters" min="3" max="20" step="1" value="<?= (int) $thresholdSettings['minimum_semesters'] ?>" required><small>Below this count, the student remains inconclusive.</small></label>
                <label class="form-field"><span>Severe decline slope</span><input type="number" name="severe_slope" min="-4" max="-0.01" step="0.01" value="<?= e((string) $thresholdSettings['severe_slope']) ?>" required><small>At or below this slope, classify as high risk.</small></label>
                <label class="form-field"><span>CGPA concern threshold</span><input type="number" name="cgpa_threshold" min="0" max="4" step="0.01" value="<?= e((string) $thresholdSettings['cgpa_threshold']) ?>" required><small>Used with the slope matrix for medium or high risk.</small></label>
                <label class="form-field"><span>GPA variability trigger (CV %)</span><input type="number" name="cv_threshold" min="1" max="200" step="0.1" value="<?= e((string) $thresholdSettings['cv_threshold']) ?>" required><small>Creates an early-review flag after sufficient history.</small></label>
                <label class="form-field"><span>Latest semester failed-course trigger</span><input type="number" name="latest_fail_course_count" min="1" max="20" step="1" value="<?= (int) $thresholdSettings['latest_fail_course_count'] ?>" required><small>Flag when the latest semester reaches this F-course count.</small></label>
                <label class="form-field"><span>Repeated failure semesters trigger</span><input type="number" name="repeated_fail_semesters" min="1" max="20" step="1" value="<?= (int) $thresholdSettings['repeated_fail_semesters'] ?>" required><small>Flag when F grades occur in this many semesters.</small></label>
            </div>
            <div class="settings-section-divider"></div>
            <div class="settings-row"><span>Current classification defaults</span><strong><?= (int) $thresholdSettings['minimum_semesters'] ?> terms · slope ≤ <?= number_format((float) $thresholdSettings['severe_slope'], 2) ?> · CGPA &lt; <?= number_format((float) $thresholdSettings['cgpa_threshold'], 2) ?> · CV ≥ <?= number_format((float) $thresholdSettings['cv_threshold'], 1) ?>%</strong></div>
            <div class="d-flex justify-content-end mt-4"><button type="submit" class="btn btn-primary btn-strong-action">Save risk thresholds</button></div>
        </form>
    </section>
</div>
<?php elseif ($settingsSection === 'account'): ?>
<div class="settings-page-grid">
    <section class="glass-card settings-card profile-settings-card">
        <span class="settings-icon settings-icon-profile"></span>
        <p class="eyebrow">Profile Settings</p>
        <h3><?= e(current_user()['name']) ?></h3>
        <p class="text-muted"><?= e(current_user()['role']) ?></p>
        <div class="settings-row"><span>Username</span><strong><?= e(current_user()['username']) ?></strong></div>
        <div class="settings-row"><span>Access Level</span><strong><?= e(current_user()['role']) ?></strong></div>
    </section>

    <section class="glass-card settings-card">
        <span class="settings-icon settings-icon-account"></span>
        <p class="eyebrow">Account Settings</p>
        <h3>Account Access</h3>
        <div class="settings-row"><span>Session</span><strong>Active</strong></div>
        <div class="settings-row"><span>Authentication</span><strong>Role-based</strong></div>
        <div class="settings-row"><span>Linked Student</span><strong><?= e((string) (current_user()['student_id'] ?? 'Not linked')) ?></strong></div>
    </section>
</div>
<?php else: ?>
<div class="settings-page-grid settings-preferences-view">
    <section class="glass-card settings-card settings-wide-card">
        <span class="settings-icon settings-icon-bell"></span>
        <p class="eyebrow">Notification Settings</p>
        <h3><?= current_user()['role'] === 'Student' ? 'Student Workspace' : (current_user()['role'] === 'Admin' ? 'Administrator Workspace' : 'Advisor Workspace') ?></h3>
        <?php if ($saved): ?>
            <div class="alert alert-info mt-2">Preferences saved.</div>
        <?php endif; ?>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="section" value="preferences">
            <div class="settings-grid">
                <label class="setting-toggle"><span><strong>Weekly academic digest</strong><small>Summary email for academic updates.</small></span><input type="checkbox" name="weekly_digest" <?= (int) $settings['weekly_digest'] ? 'checked' : '' ?>></label>
                <label class="setting-toggle"><span><strong>High-risk alerts</strong><small>Notify when a student is flagged.</small></span><input type="checkbox" name="high_risk_alerts" <?= (int) $settings['high_risk_alerts'] ? 'checked' : '' ?>></label>
                <label class="setting-toggle"><span><strong>Auto report drafts</strong><small>Prepare draft reports after updates.</small></span><input type="checkbox" name="auto_report_drafts" <?= (int) $settings['auto_report_drafts'] ? 'checked' : '' ?>></label>
            </div>

            <div class="settings-section-divider"></div>
            <p class="eyebrow">Appearance / Theme</p>
            <div class="settings-grid">
                <label class="setting-toggle"><span><strong>Prefer dark mode</strong><small>Apply dark preference on this device.</small></span><input type="checkbox" name="use_dark_mode" <?= (int) $settings['use_dark_mode'] ? 'checked' : '' ?>></label>
            </div>

            <div class="settings-section-divider"></div>
            <p class="eyebrow">System Preferences</p>
            <div class="settings-row"><span>Dashboard density</span><strong>Comfortable</strong></div>
            <div class="settings-row"><span>Report format</span><strong>Printable PDF view</strong></div>

            <div class="d-flex justify-content-end mt-4">
                <button class="btn btn-primary btn-strong-action">Save Preferences</button>
            </div>
        </form>
    </section>
</div>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
