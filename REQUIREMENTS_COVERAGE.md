# Requirements Coverage

This document maps the proposal and Chapter 3 methodology requirements to the implemented Student Management System.

This is a source-level coverage review, not a live database or deployment test. The original project report was not present in the workspace, so report-specific wording and thresholds must be checked against the submitted report before claiming exact textual alignment.

## Current Coverage Review

| Requirement area | Current status | Evidence and remaining caveat |
| --- | --- | --- |
| Store and manage academic records | Met in application flow | Admin entry, editing, deletion, and CSV imports cover semester summaries and course grades. Existing databases need the academic-term-integrity migration to add the matching database constraint. |
| Monitor performance and trends | Met in application logic | Student, advisor, and admin pages provide semester history and GPA/CGPA trend views. Latest-result lookups now sort by session and semester. |
| View assigned students | Met in application logic | Advisor student, records, analytics, risk, intervention, and report queries are scoped to assigned students. |
| Identify and flag at-risk students | Met against the adopted model | Configurable CGPA/slope thresholds classify risk; variability and F-grade triggers add review flags without changing the category. The exact model still needs to be compared with the original report. |
| Analyze regression and variability | Met in application logic | Regression uses chronological term observations; variability uses coefficient of variation. Results depend on complete, correctly entered semester history. |
| Summarize course failure frequency | Met when course-grade detail exists | F grades are derived from course-grade rows; missing course-grade coverage is represented separately from zero failures. |
| Advisor intervention workflow | Implemented as an additional workflow | Advisors record outreach, discussion, support, case state, and follow-up for assigned students; admins have read-only reporting. |
| Security, uptime, and response-time targets | Not established locally | Encryption, 99.5% uptime, and sub-two-second response targets require deployment setup and measured evidence. |

## Functional Requirements

| Requirement | Covered By |
| --- | --- |
| Store and manage student academic records | `students`, `semester_results`, `course_grades`, `risk_assessments` tables |
| Maintain course grades and semester GPA records | `pages/records.php`, `course_grades`, `semester_results` |
| Bulk upload historical semester and course records | Previewed semester-summary and course-grade CSV imports in `pages/records.php`; imports validate session plus semester, and invalid files roll back |
| Validate student IDs and grade ranges | Matric-number lookup, GPA/CGPA 0.00-4.00 checks, positive credit validation, and letter-grade mapping to 0.00-4.00 in `pages/records.php` |
| Preserve repeated semester numbers across academic sessions | Entry/import validation and `uq_semester_results_student_term` identify a term by student, session, and semester |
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
| Student | Login/logout, view own dashboard, register/drop eligible course offerings, view course performance by term, transcript, and risk status |

## Core Modules

| Module | Files |
| --- | --- |
| Authentication & User Management | `login.php`, `logout.php`, `pages/users.php` |
| Dashboard | `index.php`, `pages/student_dashboard.php` |
| Student Management | `pages/students.php`, `pages/student_form.php`, `pages/student_profile.php` |
| Academic Records Management | `pages/records.php`, `pages/transcript.php` |
| Course Registration | `pages/enrollment.php`, `course_offerings`, `course_enrollments` (additional module beyond the report's monitoring scope) |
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

Academic term identity is session plus semester number. Record entry, CSV imports, latest-result lookups, and trend calculations use chronological session/semester order so semester numbers can repeat in later sessions without being confused. Course-grade CSVs include the session to attach grades to the correct semester summary.

Advisor intervention tracking is advisor-entered and limited to assigned students. Each submission appends a dated contact, discussion, support, follow-up, and case-status history. Admins have a read-only monitoring view in Reports.

Advisors see pending follow-ups that are overdue, due today, due within seven days, or missing a date on the dashboard and in Risk Radar → Intervention Tracking. Student actions open the advisor form with that assigned student selected; saving a new entry records the follow-up outcome and next planned date in the history.

## UI/UX Requirements

| Requirement | Implementation |
| --- | --- |
| Student academic progress | Dashboard GPA context, Course Performance by term, transcript, and Risk Status trajectory/history |
| Performance health metaphor | Academic Pulse cards, GPA indicators, risk signals |
| Learning analytics metaphor | Academic Pulse, Performance Momentum, Learning Trajectory, Risk Radar cards |
| Dashboard | Shared role dashboards with responsive metrics and analytics sections |
| Modern navigation | Collapsible sidebar with local custom icons |
| Student profile timeline | `pages/student_profile.php` |
| Admin advisor assignment workflow | `pages/users.php?section=advisor-assignments`, backed by `advisor_student_assignments` |
| Analytics visualizations | GPA trend, risk distribution, failure frequency, variability |
| Color palette | Warm paper surfaces, ink-blue navigation, and copper accents in `css/editorial.css` |

## Verification and Remaining Work

The application now enforces semester-summary uniqueness by student, session, and semester. Existing databases must apply `database/migrations/20261206_academic_term_integrity.sql` after checking its duplicate-term preflight query. The original project report was not available during this source audit, so this mapping should still be checked against the report's exact wording. Encryption at rest, 99.5% uptime, and sub-two-second response targets remain deployment and measurement requirements; the local prototype does not establish them.
