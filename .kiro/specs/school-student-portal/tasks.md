# Implementation Plan: School Student Portal

## Overview

Implement a multi-role school portal using PHP (server-rendered), MySQL via XAMPP, HTML/CSS for structure and styling, and JavaScript for progressive enhancement. Tasks are ordered to build foundational infrastructure first, then role-specific features, and finally wire everything together with animations and security hardening.

## Tasks

- [x] 1. Set up project structure, database, and configuration
  - Create the full directory structure as defined in the design (`config/`, `includes/`, `student/`, `teacher/`, `admin/`, `api/`, `assets/css/`, `assets/js/`, `templates/`)
  - Write `config/db.php` implementing the `get_db()` PDO singleton with `ERRMODE_EXCEPTION`, `FETCH_ASSOC`, and `EMULATE_PREPARES => false`
  - Write the MySQL schema SQL file creating all eight tables: `users`, `classes`, `enrollments`, `assignments`, `grades`, `attendance_records`, `announcements`, `schedule_slots` with all constraints, foreign keys, and unique indexes as defined in the data models
  - Insert seed data: at least one admin, one teacher, and two students with bcrypt-hashed passwords
  - _Requirements: 1.8, 10.1_

- [x] 2. Implement core security helpers
  - [x] 2.1 Implement `includes/validator.php` with `sanitize()`, `validate_required()`, `missing_fields()`, and `validate_score()`
    - `sanitize()` must strip HTML tags and trim whitespace
    - `validate_score()` must return `false` when score > max_score
    - _Requirements: 11.1, 11.2, 8.3_

  - [x] 2.2 Write property test for input sanitization (Property 9)
    - **Property 9: Input sanitization completeness**
    - Generate random strings with HTML tags, script tags, and leading/trailing whitespace; assert `sanitize()` output contains no tags and no surrounding whitespace
    - **Validates: Requirements 11.1**

  - [x] 2.3 Write property test for score validation (Property 4)
    - **Property 4: Score validation invariant**
    - Generate random (score, max_score) pairs where score > max_score; assert `validate_score()` returns `false`
    - **Validates: Requirements 8.3**

  - [x] 2.4 Write unit tests for `ValidatorTest`
    - Test `sanitize()` with HTML, `<script>` tags, and whitespace-only strings
    - Test `validate_required()` with all fields present, one missing, and all missing
    - Test `validate_score()` at boundary values: score = max_score (valid), score = max_score + 0.01 (invalid), score = 0 (valid)
    - _Requirements: 11.1, 11.2, 8.3_

  - [x] 2.5 Implement `includes/csrf.php` with `csrf_token()` and `csrf_verify()`
    - `csrf_token()` generates a token, stores it in `$_SESSION['csrf_token']`, and returns it
    - `csrf_verify()` compares POST token to session token; redirects with error on mismatch
    - _Requirements: 11.3, 11.4_

  - [x] 2.6 Write property test for CSRF token validation (Property 8)
    - **Property 8: CSRF token validation**
    - Generate random form payloads with mismatched or missing CSRF tokens; assert all are rejected and no DB mutation occurs
    - **Validates: Requirements 11.3, 11.4**

  - [x] 2.7 Write unit tests for `CsrfTest`
    - Test `csrf_token()` stores token in session and returns a non-empty string
    - Test `csrf_verify()` passes with matching token and fails with mismatched/missing token
    - _Requirements: 11.3, 11.4_

- [x] 3. Implement authentication
  - [x] 3.1 Implement `includes/auth.php` with `login()`, `logout()`, `require_auth()`, `require_role()`, `current_role()`, and `current_user_id()`
    - `login()` uses PDO prepared statement to fetch user by username, calls `password_verify()`, checks `status = 'active'`, sets `$_SESSION['user_id']` and `$_SESSION['role']` on success
    - `logout()` calls `session_destroy()` and redirects to `index.php`
    - `require_auth()` redirects to `index.php` if no valid session
    - `require_role()` returns HTTP 403 if session role is not in the allowed array
    - _Requirements: 1.2, 1.3, 1.4, 1.6, 1.7, 1.8, 2.4, 2.5, 10.5, 10.6_

  - [x] 3.2 Write property test for authentication round-trip (Property 1)
    - **Property 1: Authentication round-trip**
    - Insert random valid user, call `login()` with correct credentials, assert session exists, call `logout()`, assert session is destroyed and `require_auth()` would redirect
    - **Validates: Requirements 1.2, 1.3, 1.6**

  - [x] 3.3 Write property test for invalid credentials rejection (Property 2)
    - **Property 2: Invalid credentials are rejected**
    - Generate random username/password pairs where the password does not match the stored hash; assert `login()` returns `false` and no session is created
    - **Validates: Requirements 1.4**

  - [x] 3.4 Write property test for role guard enforcement (Property 3)
    - **Property 3: Role guard enforcement**
    - Generate random role assignments and target role sets that exclude the user's role; assert `require_role()` results in HTTP 403
    - **Validates: Requirements 2.4, 2.5**

  - [x] 3.5 Write property test for deactivated user login rejection (Property 10)
    - **Property 10: Deactivated user login rejection**
    - Set a user's status to 'inactive', attempt login with correct credentials; assert `login()` returns `false` and no session is created
    - **Validates: Requirements 10.5, 10.6**

  - [x] 3.6 Write unit tests for `AuthTest`
    - Test `login()` with correct credentials (active user), wrong password, inactive account
    - Test `require_role()` with matching and non-matching roles
    - _Requirements: 1.2, 1.3, 1.4, 10.5, 10.6_

  - [x] 3.7 Build the login page (`index.php`)
    - HTML form with username and password fields, CSRF token hidden input, and submit button
    - PHP processes POST: calls `login()`, redirects to role-specific dashboard on success, displays generic error on failure
    - Session cookie configured with `HttpOnly` and `Secure` flags via `session_set_cookie_params()`
    - _Requirements: 1.1, 1.2, 1.3, 1.4, 1.5, 11.5_

  - [x] 3.8 Build `logout.php`
    - Calls `logout()` from `auth.php` and redirects to `index.php`
    - _Requirements: 1.6_

- [x] 4. Checkpoint — Ensure all tests pass
  - Ensure all tests pass, ask the user if questions arise.

- [x] 5. Build shared templates and navigation
  - [x] 5.1 Create `templates/header.php`, `templates/nav.php`, and `templates/footer.php`
    - `header.php` outputs the HTML `<head>` with links to `main.css` and `animations.css`
    - `nav.php` renders role-appropriate navigation links based on `current_role()`; student nav shows Dashboard, Grades, Attendance, Schedule, Announcements; teacher nav shows Dashboard, Grade Management, Attendance Marking, Announcements; admin nav shows Dashboard, User Management, Announcements
    - `footer.php` closes the HTML document and includes `transitions.js`
    - _Requirements: 2.1, 2.2, 2.3_

  - [x] 5.2 Write `assets/css/main.css`
    - Base styles: reset, typography, layout grid, form elements, tables, buttons, error/success message styles, 403 page styles
    - _Requirements: 12.1, 12.2, 12.3, 12.4_

  - [x] 5.3 Write `assets/css/animations.css`
    - Define `.fade-in` keyframe animation for page entrance
    - Define nav hover highlight transition (≤150ms)
    - Define `.modal-open` scale-and-fade keyframe for modal dialogs
    - Define `.slide-down` keyframe for form feedback messages
    - Use `@media (prefers-reduced-motion: no-preference)` guard so transitions are skipped when the browser/OS disables them
    - _Requirements: 12.1, 12.2, 12.3, 12.4, 12.5_

- [x] 6. Implement student-facing pages
  - [x] 6.1 Build `student/dashboard.php`
    - Call `require_auth()` and `require_role(['student'])` at the top
    - Query and display student's full name and current date
    - Query and display the 3 most recent announcements visible to the student
    - Query and display today's schedule entries
    - Query and display the 5 most recently posted grades
    - Include `assets/js/dashboard.js` script tag
    - _Requirements: 3.1, 3.2, 3.3, 3.4_

  - [x] 6.2 Build `api/dashboard_data.php` JSON endpoint
    - Call `require_auth()` and `require_role(['student'])` at the top
    - Return JSON with `announcements` (3 most recent) and `recent_grades` (5 most recent) for the authenticated student
    - Set `Content-Type: application/json` header
    - _Requirements: 3.5_

  - [x] 6.3 Write `assets/js/dashboard.js`
    - On `DOMContentLoaded`, fetch `/api/dashboard_data.php`
    - Update announcements and grades DOM sections with returned JSON
    - On fetch error, leave server-rendered content in place (silent degradation)
    - _Requirements: 3.5_

  - [x] 6.4 Build `student/grades.php`
    - Call `require_auth()` and `require_role(['student'])` at the top
    - Query all grades for the student, grouped by class/subject
    - Display assignment name, score, max score, and date posted per entry
    - Calculate and display average grade per subject
    - Implement subject filter via GET parameter
    - Display "No grades recorded yet" when no grades exist for a subject
    - _Requirements: 4.1, 4.2, 4.3, 4.4, 4.5_

  - [x] 6.5 Write property test for grade average correctness (Property 6)
    - **Property 6: Grade average correctness**
    - Generate random sets of (score, max_score) pairs; assert the computed average equals the arithmetic mean of (score/max_score) × 100 for each set
    - **Validates: Requirements 4.3**

  - [x] 6.6 Write unit tests for `GradeCalculationTest`
    - Test average with a single grade, multiple grades, all-zero scores, and perfect scores
    - _Requirements: 4.3_

  - [x] 6.7 Build `student/attendance.php`
    - Call `require_auth()` and `require_role(['student'])` at the top
    - Query all attendance records for the student
    - Display date, subject, and status per record
    - Calculate and display overall attendance percentage
    - Display low-attendance warning if percentage < 75%
    - Implement date range filter via GET parameters
    - _Requirements: 5.1, 5.2, 5.3, 5.4, 5.5_

  - [x] 6.8 Write property test for attendance percentage correctness (Property 7)
    - **Property 7: Attendance percentage correctness**
    - Generate random attendance record sets; assert percentage = (present count / total) × 100 and warning appears if and only if percentage < 75%
    - **Validates: Requirements 5.3, 5.4**

  - [x] 6.9 Write unit tests for `AttendanceCalculationTest`
    - Test percentage with all present, all absent, mixed, and the exact 75% boundary
    - _Requirements: 5.3, 5.4_

  - [x] 6.10 Build `student/schedule.php`
    - Call `require_auth()` and `require_role(['student'])` at the top
    - Query the student's schedule slots joined with class and teacher data
    - Render a weekly grid (Monday–Friday) with subject, teacher name, room number, and time slot per cell
    - Display "No schedule assigned" when no slots exist
    - _Requirements: 6.1, 6.2, 6.3, 6.4_

  - [x] 6.11 Build `student/announcements.php`
    - Call `require_auth()` and `require_role(['student'])` at the top
    - Query all active announcements for the student's classes plus school-wide announcements, ordered by `posted_at DESC`
    - Display title, body, author name, and posted date per announcement
    - Display "No announcements at this time" when none exist
    - _Requirements: 7.1, 7.2, 7.3, 7.5_

- [x] 7. Checkpoint — Ensure all tests pass
  - Ensure all tests pass, ask the user if questions arise.

- [-] 8. Implement teacher-facing pages
  - [x] 8.1 Build `teacher/grades.php` (Grade Management)
    - Call `require_auth()` and `require_role(['teacher'])` at the top
    - Display list of teacher's classes and enrolled students
    - Render form to add a new grade (student, assignment name, score, max score) with CSRF token
    - On POST: call `csrf_verify()`, call `validate_required()` and `validate_score()`, insert grade via prepared statement, display success or inline error
    - Render edit form for existing grades with CSRF token; on POST update the grade record
    - Render delete button with confirmation dialog; on confirmed POST delete the grade record
    - _Requirements: 8.1, 8.2, 8.3, 8.4, 8.5_

  - [ ] 8.2 Build `teacher/attendance.php` (Attendance Marking)
    - Call `require_auth()` and `require_role(['teacher'])` at the top
    - Display class selector and date picker
    - On selection, display enrolled students with Present/Absent/Late radio buttons and CSRF token
    - On POST: call `csrf_verify()`, upsert each attendance record using `INSERT ... ON DUPLICATE KEY UPDATE`
    - Display success confirmation after save
    - _Requirements: 9.1, 9.2, 9.3, 9.4_

  - [~] 8.3 Write property test for attendance upsert idempotence (Property 5)
    - **Property 5: Attendance upsert idempotence**
    - Submit the same (student, class, date) attendance record twice with different statuses; assert exactly one row exists in `attendance_records` reflecting the most recent status
    - **Validates: Requirements 9.3**

  - [~] 8.4 Build `teacher/announcements.php`
    - Call `require_auth()` and `require_role(['teacher'])` at the top
    - Render form to create an announcement (title, body, audience: school/class, optional class selector) with CSRF token
    - On POST: call `csrf_verify()`, validate required fields, insert announcement, display success confirmation
    - Display list of teacher's own announcements with archive option
    - _Requirements: 7.4_

  - [~] 8.5 Build `teacher/dashboard.php`
    - Call `require_auth()` and `require_role(['teacher'])` at the top
    - Display teacher's full name and current date
    - Display summary of teacher's classes and today's schedule
    - Display recent announcements
    - _Requirements: 2.2_

- [~] 9. Implement admin-facing pages
  - [~] 9.1 Build `admin/users.php` (User Management)
    - Call `require_auth()` and `require_role(['admin'])` at the top
    - Display paginated list of all users with name, role, and status
    - Render form to create a new user (name, username, role, temporary password) with CSRF token; on POST: call `csrf_verify()`, validate required fields, check username uniqueness, hash password with `password_hash()`, insert user, display success or "Username already taken" error
    - Render edit form for name and role with CSRF token; on POST update user record
    - Render deactivate button with CSRF token; on POST set `status = 'inactive'`
    - _Requirements: 10.1, 10.2, 10.3, 10.4, 10.5_

  - [~] 9.2 Build `admin/dashboard.php`
    - Call `require_auth()` and `require_role(['admin'])` at the top
    - Display admin's full name and current date
    - Display summary counts: total users, total classes, recent announcements
    - _Requirements: 2.3_

- [~] 10. Checkpoint — Ensure all tests pass
  - Ensure all tests pass, ask the user if questions arise.

- [~] 11. Implement JavaScript animations and transitions
  - [~] 11.1 Write `assets/js/transitions.js`
    - On `DOMContentLoaded`, add `.fade-in` class to `<main>` to trigger page entrance animation
    - Register `mouseenter`/`mouseleave` handlers on all nav items for highlight transitions
    - Implement `openModal(id)` that adds `.modal-open` class to the element with the given id
    - Implement `closeModal(id)` that removes `.modal-open` class
    - Implement `showMessage(element, type)` that adds `.slide-down` class to the feedback message element
    - _Requirements: 12.1, 12.2, 12.3, 12.4, 12.5_

  - [~] 11.2 Wire modal dialogs into grade delete and attendance confirmation flows
    - Update `teacher/grades.php` delete button to call `openModal()` instead of a native browser confirm
    - Render a modal HTML element with confirm/cancel buttons; confirm submits the delete form, cancel calls `closeModal()`
    - _Requirements: 12.3, 8.5_

  - [~] 11.3 Wire `showMessage()` into all form success/error feedback
    - Update all PHP pages that render inline error or success messages to include the CSS class targeted by `showMessage()`
    - Call `showMessage()` from an inline `<script>` block when the PHP page detects a POST result
    - _Requirements: 12.4_

- [~] 12. Implement global error handling and 403 page
  - Create a styled `403.php` page that displays "Access Denied" with a link back to the user's own dashboard (determined by `current_role()`)
  - Update `require_role()` in `auth.php` to include the 403 page via `include` after setting the HTTP response code
  - Add a top-level PDO exception handler in each page that catches exceptions, logs details to a server-side log file, and displays a generic "Something went wrong, please try again" message
  - _Requirements: 2.4, 2.5, 1.7_

- [~] 13. Final checkpoint — Ensure all tests pass
  - Ensure all tests pass, ask the user if questions arise.

## Notes

- Tasks marked with `*` are optional and can be skipped for a faster MVP
- Each task references specific requirements for traceability
- Checkpoints ensure incremental validation at key milestones
- Property tests validate universal correctness properties (Properties 1–10 from the design)
- Unit tests validate specific examples and edge cases
- All DB interaction must use PDO prepared statements — never string-interpolated queries
- CSRF tokens are required on every state-changing form (POST)
- JavaScript is a progressive enhancement layer; all pages must be fully functional without it

## Task Dependency Graph

```json
{
  "waves": [
    {
      "id": 0,
      "tasks": ["1", "2.1"]
    },
    {
      "id": 1,
      "tasks": ["2.2", "2.3", "2.4", "2.5", "3.1"]
    },
    {
      "id": 2,
      "tasks": ["2.6", "2.7", "3.2", "3.3", "3.4", "3.5", "3.6", "3.7", "3.8"]
    },
    {
      "id": 3,
      "tasks": ["5.1", "5.2", "5.3"]
    },
    {
      "id": 4,
      "tasks": ["6.1", "6.2", "6.3", "6.4", "6.7", "6.10", "6.11", "8.1", "8.2", "8.3", "8.4", "8.5", "9.1", "9.2"]
    },
    {
      "id": 5,
      "tasks": ["6.5", "6.6", "6.8", "6.9", "11.1"]
    },
    {
      "id": 6,
      "tasks": ["11.2", "11.3", "12"]
    }
  ]
}
```
