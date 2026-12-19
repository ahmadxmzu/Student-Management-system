# Student Management System

This is a PHP/MySQL FYP-ready prototype for monitoring student academic performance, GPA trends, semester progress, and risk levels using Bootstrap 5 and Chart.js.

## Technology Stack

- PHP 8+
- MySQL / MariaDB
- HTML, CSS, JavaScript
- Bootstrap 5
- Bootstrap Icons
- Chart.js

## Setup

1. Start Apache and MySQL in XAMPP.
2. Open phpMyAdmin or the MySQL console.
3. Import `database/schema.sql`.
4. Visit `http://localhost/Ahmad/login.php` in XAMPP. The app detects its install path; on Hostinger, place the project files directly in `public_html` and open the domain root.

For deployment, copy `.env.example` to `.env` in the project root and set the database and site values for that environment. The application reads `.env` directly; values already configured by the hosting provider take precedence. Keep `.env` private and never commit it.

For an existing database, apply any pending migrations in date order. Apply `database/migrations/20261125_academic_dimensions.sql` before `database/migrations/20261205_course_enrollment.sql`, then apply later migrations by date. The course-enrollment migration adds admin-managed course offerings and student add/drop enrollment. The academic-term-integrity migration enforces one semester summary per student, session, and semester; check its preflight query and resolve any duplicate terms before applying it. The assignment migration links students to a matching advisor account by name; Admin can assign any unmatched students in Manage Users → Advisor Assignments. The risk-controls migration adds Admin-editable thresholds and dated risk-assessment snapshots. Fresh imports of `database/schema.sql` include the current tables and constraints.

See [SECURITY_DEPLOYMENT.md](SECURITY_DEPLOYMENT.md) before using non-demo accounts or deploying outside the local development machine.

## Sample Accounts

The schema includes demonstration accounts for local development only. Change their passwords immediately and remove or replace them before using real student data; do not rely on the seeded credentials in a deployed environment.

## Folder Structure

```text
/assets
  uthm-academic-journey.svg
/config
  database.php
/css
  style.css
/database
  schema.sql
/includes
  footer.php
  functions.php
  header.php
  sidebar.php
/js
  app.js
/pages
  analytics.php
  records.php
  reports.php
  risk.php
  risk_detail.php
  settings.php
  student_dashboard.php
  student_form.php
  student_profile.php
  students.php
  transcript.php
  users.php
index.php
login.php
logout.php
```

## Implemented Modules

- User authentication with session management and role-based access control.
- Three role dashboards:
  - Admin manages students, academic records, and users.
  - Academic Advisor monitors students, analytics, risk radar, and reports.
  - Student views only their own dashboard, Course Performance, transcript, and Risk Status; Course Registration lets them search, enroll in, and drop eligible offerings.
- Student management with add, edit, delete, search, filter, and profile pages.
- Admin-managed advisor assignments; advisor dashboards, records, risk views, interventions, and reports are scoped to each advisor’s assigned students.
- Academic records with semester result add/edit/delete, course grade add/edit/delete, GPA history, and transcript view.
- Course enrollment: Admin publishes catalogue courses for a session, semester, and section; students can enroll in and drop offerings assigned to their programme while registration is open.
- Analytics center with GPA trend, failure frequency, performance variability, and linear-regression risk classification using slope `m` and current CGPA.
- Risk assessment using Admin-configurable linear regression slope and current CGPA thresholds (initial defaults shown):
  - High Risk: `m < 0` and CGPA `< 2.50`, or severe drop `m <= -0.50`.
  - Medium Risk: `m < 0` or CGPA `< 2.50`, unless a High Risk condition applies.
  - Low Risk: positive/stable slope and CGPA `>= 2.50`.
  - Early-review queue initially flags GPA coefficient of variation `>= 25%` with at least three semesters, any latest-semester F grade, or F grades in at least two semesters; Admin can adjust these triggers, and they do not alter the slope-based risk category.
- Admin risk controls in Settings, a system-wide early-review queue on the dashboard, course-grade coverage checks, and dated assessment snapshots with the current risk indicators and review flags.
- Variability uses the coefficient of variation of a student's semester GPAs. Failure frequency is counted from course-grade rows with grade point `0.00` (F), and screens report course-grade coverage so missing detail is not mistaken for zero failures.
- Advisors enter intervention follow-ups for assigned students; due, overdue, and unscheduled items appear in an in-app reminder queue on the dashboard and in Risk Radar. Advisors can start a preselected follow-up directly from a flagged student or risk profile. Admins can view intervention summaries and histories in Reports but cannot submit intervention entries.
- Reporting module with printable dashboard reports, student reports, risk reports, and statistical summaries.
- Settings UI for profile, notification, system preferences, and Admin-managed risk thresholds.

## Design Notes

The interface uses an editorial academic direction with warm paper surfaces, ink-blue navigation, copper accents, restrained borders, serif display headings, and responsive two-column metric layouts. The public interactive preview is available at `http://localhost/Ahmad/demo.php`. Privacy and terms pages are available from the sign-in screen and page footer.
