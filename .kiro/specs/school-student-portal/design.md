# Design Document: School Student Portal

## Overview

The School Student Portal is a multi-role web application that centralizes academic management for students, teachers, and administrators. It is built with a classic LAMP-style stack: HTML/CSS for structure and presentation, PHP for server-side logic and session management, MySQL (via XAMPP) as the relational database, and JavaScript for client-side interactivity and animations.

The portal follows a server-rendered architecture where PHP generates HTML pages on each request. JavaScript is used progressively — it enhances the experience with animations, transitions, and selective AJAX fetches (e.g., dashboard data refresh) but the application remains fully functional without it.

### Key Design Decisions

- **Server-rendered pages with progressive JS enhancement**: Keeps the architecture simple and PHP-centric while still delivering a polished UI.
- **Role-based routing via PHP session checks**: Every protected page checks the session role at the top of the file, returning 403 if unauthorized.
- **Prepared statements throughout**: All database interaction uses PDO with parameterized queries to prevent SQL injection.
- **bcrypt password hashing**: PHP's `password_hash()` / `password_verify()` functions are used exclusively.
- **CSRF tokens on all state-changing forms**: A per-session token is generated and validated server-side.

---

## Architecture

```mermaid
graph TD
    Browser["Browser (HTML/CSS/JS)"]
    PHP["PHP Application Layer"]
    DB["MySQL Database (XAMPP)"]

    Browser -->|HTTP Request| PHP
    PHP -->|PDO / Prepared Statements| DB
    DB -->|Result Sets| PHP
    PHP -->|HTML Response| Browser
    Browser -->|AJAX fetch (dashboard refresh)| PHP
```

### Directory Structure

```
school-student-portal/
├── index.php                  # Login page (default entry point)
├── logout.php                 # Session destruction + redirect
├── config/
│   └── db.php                 # PDO connection singleton
├── includes/
│   ├── auth.php               # Session helpers, role guards
│   ├── csrf.php               # CSRF token generation & validation
│   └── validator.php          # Input sanitization & validation helpers
├── student/
│   ├── dashboard.php
│   ├── grades.php
│   ├── attendance.php
│   ├── schedule.php
│   └── announcements.php
├── teacher/
│   ├── dashboard.php
│   ├── grades.php
│   ├── attendance.php
│   └── announcements.php
├── admin/
│   ├── dashboard.php
│   └── users.php
├── api/
│   └── dashboard_data.php     # JSON endpoint for JS dashboard refresh
├── assets/
│   ├── css/
│   │   ├── main.css
│   │   └── animations.css
│   └── js/
│       ├── transitions.js     # Page fade-in, nav hover, modal animations
│       └── dashboard.js       # Fetch-based dashboard data refresh
└── templates/
    ├── header.php
    ├── nav.php
    └── footer.php
```

### Request Lifecycle

1. Browser sends HTTP request to a PHP page.
2. PHP page includes `auth.php` which checks `$_SESSION['user_id']` and `$_SESSION['role']`.
3. If unauthenticated → redirect to `index.php`.
4. If wrong role → return HTTP 403 with "Access Denied" page.
5. PHP queries the database via PDO prepared statements.
6. PHP renders the HTML response, embedding CSRF tokens in forms.
7. Browser receives HTML; JavaScript applies entrance animations and registers event listeners.

---

## Components and Interfaces

### 1. Authenticator (`includes/auth.php`)

Responsible for login, logout, session management, and role guards.

**Functions:**

```php
// Verify credentials, create session, return bool
function login(string $username, string $password): bool

// Destroy session and redirect to login
function logout(): void

// Redirect to login if no valid session exists
function require_auth(): void

// Redirect to 403 page if session role is not in $allowed_roles
function require_role(array $allowed_roles): void

// Return current user's role from session
function current_role(): string

// Return current user's ID from session
function current_user_id(): int
```

### 2. Validator (`includes/validator.php`)

Sanitizes and validates all user input before database use.

**Functions:**

```php
// Strip tags, trim whitespace; returns sanitized string
function sanitize(string $input): string

// Returns true if all $required_keys are non-empty in $data
function validate_required(array $data, array $required_keys): bool

// Returns the missing field names
function missing_fields(array $data, array $required_keys): array

// Returns true if score <= max_score
function validate_score(float $score, float $max_score): bool
```

### 3. CSRF Helper (`includes/csrf.php`)

```php
// Generate token, store in session, return token string
function csrf_token(): string

// Validate POST token against session token; die/redirect on failure
function csrf_verify(): void
```

### 4. Database Connection (`config/db.php`)

Returns a singleton PDO instance configured for the XAMPP MySQL server.

```php
function get_db(): PDO
```

PDO is configured with:
- `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`
- `PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC`
- `PDO::ATTR_EMULATE_PREPARES => false`

### 5. JavaScript Modules

**`assets/js/transitions.js`**
- Applies `.fade-in` class to `<main>` on `DOMContentLoaded` (page entrance animation).
- Registers `mouseenter`/`mouseleave` handlers on nav items for highlight transitions.
- Exports `openModal(id)` and `closeModal(id)` functions that toggle `.modal-open` class (scale-and-fade CSS animation).
- Exports `showMessage(element, type)` that adds `.slide-down` class to feedback messages.

**`assets/js/dashboard.js`**
- On load, calls `fetch('/api/dashboard_data.php')` to retrieve fresh grades and announcements as JSON.
- Updates the DOM without a full page reload.
- Gracefully handles fetch errors by leaving the server-rendered content in place.

### 6. API Endpoint (`api/dashboard_data.php`)

Returns JSON for the authenticated student's dashboard:

```json
{
  "announcements": [{ "title": "...", "body": "...", "author": "...", "posted_at": "..." }],
  "recent_grades": [{ "subject": "...", "assignment": "...", "score": 90, "max_score": 100, "posted_at": "..." }]
}
```

---

## Data Models

### Entity-Relationship Overview

```mermaid
erDiagram
    USERS {
        int id PK
        varchar username UK
        varchar password_hash
        varchar full_name
        enum role
        enum status
        timestamp created_at
    }
    CLASSES {
        int id PK
        varchar name
        int teacher_id FK
        varchar room_number
    }
    ENROLLMENTS {
        int id PK
        int student_id FK
        int class_id FK
    }
    ASSIGNMENTS {
        int id PK
        int class_id FK
        varchar name
        float max_score
        timestamp created_at
    }
    GRADES {
        int id PK
        int student_id FK
        int assignment_id FK
        float score
        timestamp posted_at
    }
    ATTENDANCE_RECORDS {
        int id PK
        int student_id FK
        int class_id FK
        date date
        enum status
    }
    ANNOUNCEMENTS {
        int id PK
        int author_id FK
        varchar title
        text body
        enum audience
        int class_id FK
        timestamp posted_at
        enum active_status
    }
    SCHEDULE_SLOTS {
        int id PK
        int class_id FK
        enum day_of_week
        time start_time
        time end_time
    }

    USERS ||--o{ CLASSES : "teaches"
    USERS ||--o{ ENROLLMENTS : "enrolled_in"
    CLASSES ||--o{ ENROLLMENTS : "has"
    CLASSES ||--o{ ASSIGNMENTS : "has"
    ASSIGNMENTS ||--o{ GRADES : "has"
    USERS ||--o{ GRADES : "receives"
    USERS ||--o{ ATTENDANCE_RECORDS : "has"
    CLASSES ||--o{ ATTENDANCE_RECORDS : "for"
    USERS ||--o{ ANNOUNCEMENTS : "authors"
    CLASSES ||--o{ ANNOUNCEMENTS : "targeted_at"
    CLASSES ||--o{ SCHEDULE_SLOTS : "has"
```

### Table Definitions

**`users`**
| Column | Type | Notes |
|---|---|---|
| id | INT AUTO_INCREMENT PK | |
| username | VARCHAR(50) UNIQUE NOT NULL | |
| password_hash | VARCHAR(255) NOT NULL | bcrypt |
| full_name | VARCHAR(100) NOT NULL | |
| role | ENUM('student','teacher','admin') NOT NULL | |
| status | ENUM('active','inactive') DEFAULT 'active' | |
| created_at | TIMESTAMP DEFAULT CURRENT_TIMESTAMP | |

**`classes`**
| Column | Type | Notes |
|---|---|---|
| id | INT AUTO_INCREMENT PK | |
| name | VARCHAR(100) NOT NULL | |
| teacher_id | INT FK → users.id | |
| room_number | VARCHAR(20) | |

**`enrollments`**
| Column | Type | Notes |
|---|---|---|
| id | INT AUTO_INCREMENT PK | |
| student_id | INT FK → users.id | |
| class_id | INT FK → classes.id | |
| UNIQUE(student_id, class_id) | | Prevents duplicate enrollment |

**`assignments`**
| Column | Type | Notes |
|---|---|---|
| id | INT AUTO_INCREMENT PK | |
| class_id | INT FK → classes.id | |
| name | VARCHAR(150) NOT NULL | |
| max_score | FLOAT NOT NULL | |
| created_at | TIMESTAMP DEFAULT CURRENT_TIMESTAMP | |

**`grades`**
| Column | Type | Notes |
|---|---|---|
| id | INT AUTO_INCREMENT PK | |
| student_id | INT FK → users.id | |
| assignment_id | INT FK → assignments.id | |
| score | FLOAT NOT NULL | |
| posted_at | TIMESTAMP DEFAULT CURRENT_TIMESTAMP | |
| UNIQUE(student_id, assignment_id) | | One grade per student per assignment |

**`attendance_records`**
| Column | Type | Notes |
|---|---|---|
| id | INT AUTO_INCREMENT PK | |
| student_id | INT FK → users.id | |
| class_id | INT FK → classes.id | |
| date | DATE NOT NULL | |
| status | ENUM('present','absent','late') NOT NULL | |
| UNIQUE(student_id, class_id, date) | | Prevents duplicate records |

**`announcements`**
| Column | Type | Notes |
|---|---|---|
| id | INT AUTO_INCREMENT PK | |
| author_id | INT FK → users.id | |
| title | VARCHAR(200) NOT NULL | |
| body | TEXT NOT NULL | |
| audience | ENUM('school','class') NOT NULL | |
| class_id | INT FK → classes.id NULLABLE | NULL = school-wide |
| posted_at | TIMESTAMP DEFAULT CURRENT_TIMESTAMP | |
| active_status | ENUM('active','archived') DEFAULT 'active' | |

**`schedule_slots`**
| Column | Type | Notes |
|---|---|---|
| id | INT AUTO_INCREMENT PK | |
| class_id | INT FK → classes.id | |
| day_of_week | ENUM('Monday','Tuesday','Wednesday','Thursday','Friday') | |
| start_time | TIME NOT NULL | |
| end_time | TIME NOT NULL | |

---

## Correctness Properties

*A property is a characteristic or behavior that should hold true across all valid executions of a system — essentially, a formal statement about what the system should do. Properties serve as the bridge between human-readable specifications and machine-verifiable correctness guarantees.*

### Property 1: Authentication round-trip

*For any* valid username and correct password, calling `login()` should return `true` and establish a session; subsequently calling `logout()` should destroy that session so that `require_auth()` would redirect rather than pass.

**Validates: Requirements 1.2, 1.3, 1.6**

### Property 2: Invalid credentials are rejected

*For any* username/password pair where the password does not match the stored hash, `login()` should return `false` and no session should be created.

**Validates: Requirements 1.4**

### Property 3: Role guard enforcement

*For any* authenticated session with role R, calling `require_role()` with a set of roles that does not include R should result in an HTTP 403 response, regardless of which page is requested.

**Validates: Requirements 2.4, 2.5**

### Property 4: Score validation invariant

*For any* grade submission where score > max_score, `validate_score()` should return `false` and the grade should not be persisted to the database.

**Validates: Requirements 8.3**

### Property 5: Attendance upsert idempotence

*For any* student, class, and date, submitting an attendance record twice (with potentially different statuses) should result in exactly one record in the database reflecting the most recent status — never a duplicate row.

**Validates: Requirements 9.3**

### Property 6: Grade average correctness

*For any* non-empty set of grades for a subject, the displayed average should equal the arithmetic mean of all scores divided by their respective max scores, expressed as a percentage.

**Validates: Requirements 4.3**

### Property 7: Attendance percentage correctness

*For any* student's attendance records, the displayed attendance percentage should equal (count of 'present' records / total records) × 100, and the low-attendance warning should appear if and only if this value is below 75%.

**Validates: Requirements 5.3, 5.4**

### Property 8: CSRF token validation

*For any* state-changing form submission, if the CSRF token in the POST body does not match the token stored in the session, the request should be rejected and no database mutation should occur.

**Validates: Requirements 11.3, 11.4**

### Property 9: Input sanitization completeness

*For any* user-supplied string input, after passing through `sanitize()`, the result should contain no HTML tags and no leading/trailing whitespace.

**Validates: Requirements 11.1**

### Property 10: Deactivated user login rejection

*For any* user account with status = 'inactive', a login attempt with correct credentials should be rejected and no session should be created.

**Validates: Requirements 10.5, 10.6**

---

## Error Handling

### Authentication Errors
- Invalid credentials → generic error message ("Invalid username or password") without revealing which field failed.
- Inactive account → specific message "Account is inactive".
- Session expired → silent redirect to login page.

### Authorization Errors
- Wrong role → HTTP 403 response with a styled "Access Denied" page that includes a link back to the user's own dashboard.

### Validation Errors
- Missing required fields → field-level inline error messages highlighting the specific empty field.
- Score exceeds max → inline error on the score field.
- Duplicate username → inline error on the username field.
- Invalid CSRF token → generic "Invalid request" error; log the event server-side.

### Database Errors
- PDO exceptions are caught at the application level; a generic "Something went wrong, please try again" message is shown to the user.
- Detailed error information is written to a server-side log file, never exposed in the HTTP response.

### JavaScript / Fetch Errors
- If the dashboard AJAX fetch fails, the server-rendered content remains visible and no error is shown to the user (silent degradation).
- If the browser does not support CSS transitions, all content and messages display normally without animation (progressive enhancement).

---

## Testing Strategy

### Unit Tests (PHPUnit)

Focus on pure logic components that have no external dependencies:

- **`ValidatorTest`**: Test `sanitize()` with HTML tags, scripts, whitespace. Test `validate_required()` with missing/present fields. Test `validate_score()` with boundary values (score = max, score > max, score = 0).
- **`CsrfTest`**: Test that `csrf_token()` generates a token and stores it in session. Test that `csrf_verify()` passes with matching token and fails with mismatched/missing token.
- **`AuthTest`**: Test `login()` with correct credentials, wrong password, inactive account. Test `require_role()` with matching and non-matching roles.
- **`GradeCalculationTest`**: Test average grade calculation with various score sets including edge cases (single grade, all zeros, perfect scores).
- **`AttendanceCalculationTest`**: Test attendance percentage calculation and the 75% threshold warning logic.

### Property-Based Tests (PHPUnit + eris or similar)

Each property test runs a minimum of 100 iterations with randomly generated inputs.

**Property 1 — Authentication round-trip**
- Generate random valid username/password pairs, insert into DB, call `login()`, assert session exists, call `logout()`, assert session destroyed.
- Tag: `Feature: school-student-portal, Property 1: Authentication round-trip`

**Property 2 — Invalid credentials rejected**
- Generate random username/password pairs where the password is deliberately wrong. Assert `login()` returns `false` and no session is created.
- Tag: `Feature: school-student-portal, Property 2: Invalid credentials are rejected`

**Property 3 — Role guard enforcement**
- Generate random role assignments and random target role sets that exclude the user's role. Assert HTTP 403 is returned.
- Tag: `Feature: school-student-portal, Property 3: Role guard enforcement`

**Property 4 — Score validation invariant**
- Generate random (score, max_score) pairs where score > max_score. Assert `validate_score()` returns `false` and no DB insert occurs.
- Tag: `Feature: school-student-portal, Property 4: Score validation invariant`

**Property 5 — Attendance upsert idempotence**
- Generate random (student, class, date, status) tuples and submit the same record twice with different statuses. Assert exactly one row exists in `attendance_records`.
- Tag: `Feature: school-student-portal, Property 5: Attendance upsert idempotence`

**Property 6 — Grade average correctness**
- Generate random sets of (score, max_score) pairs. Assert the computed average matches the arithmetic formula.
- Tag: `Feature: school-student-portal, Property 6: Grade average correctness`

**Property 7 — Attendance percentage correctness**
- Generate random attendance record sets. Assert percentage formula is correct and warning appears iff percentage < 75%.
- Tag: `Feature: school-student-portal, Property 7: Attendance percentage correctness`

**Property 8 — CSRF token validation**
- Generate random form payloads with mismatched or missing CSRF tokens. Assert all are rejected and no DB mutation occurs.
- Tag: `Feature: school-student-portal, Property 8: CSRF token validation`

**Property 9 — Input sanitization completeness**
- Generate random strings containing HTML tags, script tags, and whitespace. Assert `sanitize()` output contains no tags and no leading/trailing whitespace.
- Tag: `Feature: school-student-portal, Property 9: Input sanitization completeness`

**Property 10 — Deactivated user login rejection**
- Generate random user accounts, set status to 'inactive', attempt login with correct credentials. Assert `login()` returns `false` and no session is created.
- Tag: `Feature: school-student-portal, Property 10: Deactivated user login rejection`

### Integration Tests

- **Login flow**: Submit login form with valid credentials → assert redirect to correct dashboard.
- **Grade CRUD**: Create, read, update, delete a grade via teacher interface → assert DB state after each operation.
- **Attendance marking**: Mark attendance for a class → assert records saved; re-mark → assert upsert behavior.
- **User management**: Admin creates user, edits role, deactivates → assert DB state and login behavior.
- **Announcement visibility**: Teacher posts announcement → assert it appears for enrolled students.

### Browser / UI Tests (Manual or Selenium)

- Verify fade-in transition on page load.
- Verify nav hover highlight within 150ms.
- Verify modal open/close scale-and-fade animation.
- Verify form error/success message slide-down animation.
- Verify graceful degradation in a browser with transitions disabled.
