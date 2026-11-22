# Requirements Coverage

This document maps the proposal and Chapter 3 methodology requirements to the implemented Student Management System.

## Functional Requirements

| Requirement | Covered By |
| --- | --- |
| Store and manage student academic records | `students`, `semester_results`, `course_grades`, `risk_assessments` tables |
| Maintain course grades and semester GPA records | `pages/records.php`, `course_grades`, `semester_results` |
| Bulk upload historical semester and course records | Standardized semester-summary and course-grade CSV imports in `pages/records.php`; invalid files roll back |
| Validate student IDs and grade ranges | Matric-number lookup, GPA/CGPA 0.00-4.00 checks, positive credit validation, and letter-grade mapping to 0.00-4.00 in `pages/records.php` |
| Advisor and admin access to academic information | Role-based navigation plus advisor-to-student assignment checks in `includes/functions.php`; advisor views are limited to assigned students |
| Analyze academic performance trends over time | `pages/analytics.php`, dashboard charts, student dashboard |
| GPA trends | `index.php`, `pages/analytics.php`, `pages/student_dashboard.php`, `pages/student_profile.php` |
| Performance variability | Coefficient of variation of each student's semester GPA history in `performance_regression()`; cohort CV chart in `pages/analytics.php` |
| Course failure frequency | Derived from `course_grades.grade_point` rows in `course_grade_failure_metrics()` and semester-level analytics/report queries; grade-detail coverage is shown |
| Threshold-based risk classification and longitudinal indicators | `risk_label()`, `risk_review_flags()`, and `performance_regression()` in `includes/functions.php`; slope and CGPA determine the category while CV/failure thresholds independently add students to the review queue |
| Dashboards, reports, and visualizations | `index.php`, `pages/reports.php`, chart rendering in `js/app.js`; Admin dashboard includes an early-review queue and course-grade detail coverage |
| Academic monitoring and decision-making | Early-review queue, risk radar, advisor-entered interventions and Admin view-only intervention reports |
| Centralized student performance access | Sidebar navigation and role dashboards |

## Role Coverage

| Role | Implemented Capabilities |
| --- | --- |
| Admin | Login/logout, manage users, students, semester records and courses; configure risk thresholds; view the system-wide early-review queue and intervention reports; save dated risk-assessment snapshots |
| Academic Advisor | Login/logout, view assigned students and their records, view assigned-cohort analytics, monitor risk radar, record interventions, receive in-app due/overdue/unscheduled follow-up reminders, start a preselected intervention from flagged students and risk details, generate/print reports |
| Student | Login/logout, view own dashboard, academic journey, transcript, GPA trend, and risk status only |

## Core Modules

| Module | Files |
| --- | --- |
| Authentication & User Management | `login.php`, `logout.php`, `pages/users.php` |
| Dashboard | `index.php`, `pages/student_dashboard.php` |
| Student Management | `pages/students.php`, `pages/student_form.php`, `pages/student_profile.php` |
| Academic Records Management | `pages/records.php`, `pages/transcript.php` |
| Analytics Module | `pages/analytics.php`, `js/app.js` |
| Risk Assessment Module | `pages/risk.php`, `pages/risk_detail.php`, `pages/settings.php?section=risk-thresholds`, `risk_configuration`, `risk_assessments`, `includes/functions.php` |
| Reporting & Visualization | `pages/reports.php`, printable report UI |
| Profile & Settings | `pages/settings.php` |

## Non-Functional Requirements

| Requirement | Implementation |
| --- | --- |
| Web-based browser access | PHP pages served through XAMPP Apache |
| User-friendly navigation | Role-based sidebar, topbar, clear module labels |
| Scalable for future enhancements | Modular `includes`, separate pages, relational schema |
| Reliable and accurate processing | Prepared SQL statements, centralized risk function |
| Responsive stakeholder access | Local responsive CSS grid and collapsible sidebar |
| Structured relational academic data | MySQL schema in `database/schema.sql` |
| Encryption, 99.5% uptime, and sub-two-second processing targets | Not established by this local XAMPP prototype; these need deployment configuration, monitoring, and measured performance evidence |

## Adopted Risk Classification Model

The system uses the selected threshold-matrix approach. Admin can configure the minimum number of semesters, severe slope, CGPA threshold, CV review trigger, and failure review cutoffs in Settings → Risk Thresholds. Initial defaults classify students from current CGPA and linear-regression slope; students below the configured semester minimum remain Inconclusive.

| Condition, after the minimum-history check, using initial defaults | Classification |
| --- | --- |
| Slope is at or below -0.50, at any CGPA | High Risk |
| Slope is negative and current CGPA is below 2.50 | High Risk |
| Slope is negative, or current CGPA is below 2.50, and neither High Risk rule applies | Medium Risk |
| Slope is zero or positive and current CGPA is at least 2.50 | Low Risk |

Failure frequency and GPA variability are additional early-review triggers. They add a student to the review queue without changing the slope-based category. Variability is the coefficient of variation (population standard deviation divided by mean semester GPA, expressed as a percentage); its initial trigger is CV ≥ 25% with at least three semesters. Failures are derived from raw course-grade rows with grade point 0.00 (F); the initial triggers are an F in the latest semester or F grades in at least two semesters. Missing course-grade detail is shown explicitly and is not treated as zero failures. Admin can save a dated snapshot of each student's risk level, slope, CV, failure count, review flags, and course-grade coverage. Snapshot history is separate from the live calculation, which updates as academic data or thresholds change.

The Chapter 4 report should be revised to describe this matrix, the coefficient-of-variation calculation, configurable cutoffs, F-grade derivation, and the separation between risk category and early-review flags. The report's “risk statuses are updated in the database” postcondition is implemented through the Admin-triggered assessment snapshot action. These are implementation decisions and defaults; the report must be updated to match them before submission.

Advisor intervention tracking is advisor-entered and limited to assigned students. Each submission appends a dated contact, discussion, support, follow-up, and case-status history. Admins have a read-only monitoring view in Reports.

Advisors see pending follow-ups that are overdue, due today, due within seven days, or missing a date on the dashboard and in Risk Radar → Intervention Tracking. Student actions open the advisor form with that assigned student selected; saving a new entry records the follow-up outcome and next planned date in the history.

## UI/UX Requirements

| Requirement | Implementation |
| --- | --- |
| Academic journey theme | Milestones, pathway cards, journey timeline |
| Performance health metaphor | Academic Pulse cards, GPA indicators, risk signals |
| Learning analytics metaphor | Academic Pulse, Performance Momentum, Learning Trajectory, Risk Radar cards |
| Dashboard | Shared role dashboards with responsive metrics and analytics sections |
| Modern navigation | Collapsible sidebar with local custom icons |
| Student profile timeline | `pages/student_profile.php` |
| Admin advisor assignment workflow | `pages/users.php?section=advisor-assignments`, backed by `advisor_student_assignments` |
| Analytics visualizations | GPA trend, risk distribution, failure frequency, variability |
| Color palette | Warm paper surfaces, ink-blue navigation, and copper accents in `css/editorial.css` |
