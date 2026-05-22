# Requirements Document

## Introduction

The School Student Portal is a web application that provides students, teachers, and administrators with a centralized platform to manage academic activities. Built with HTML, CSS, PHP (backed by a MySQL database via XAMPP), and JavaScript, the portal enables students to view grades, attendance, schedules, and announcements, while teachers can post grades and assignments, and administrators can manage users and school-wide data.

## Glossary

- **Portal**: The School Student Portal web application.
- **Student**: A registered user with the "student" role who can view their own academic data.
- **Teacher**: A registered user with the "teacher" role who can manage grades and assignments for their classes.
- **Admin**: A registered user with the "admin" role who has full access to manage users, classes, and school-wide settings.
- **Session**: An authenticated PHP session that persists a user's login state across pages.
- **Grade**: A numeric or letter score assigned to a Student for a specific Assignment or subject.
- **Assignment**: A task or assessment created by a Teacher and associated with a specific class.
- **Announcement**: A school-wide or class-specific message posted by a Teacher or Admin.
- **Attendance_Record**: A record indicating whether a Student was present, absent, or late on a given date.
- **Dashboard**: The main landing page shown to a user after login, tailored to their role.
- **Authenticator**: The PHP component responsible for verifying user credentials and managing sessions.
- **Database**: The MySQL database hosted via XAMPP that stores all persistent application data.
- **Validator**: The server-side PHP component responsible for validating all user-submitted input.

---

## Requirements

### Requirement 1: User Authentication

**User Story:** As a user (student, teacher, or admin), I want to log in with my credentials, so that I can securely access my role-specific portal features.

#### Acceptance Criteria

1. THE Portal SHALL provide a login page as the default entry point for unauthenticated users.
2. WHEN a user submits a username and password, THE Authenticator SHALL verify the credentials against the Database.
3. WHEN credentials are valid, THE Authenticator SHALL create a Session and redirect the user to their role-specific Dashboard.
4. IF submitted credentials do not match any Database record, THEN THE Authenticator SHALL display an error message on the login page without revealing which field is incorrect.
5. WHILE a valid Session exists, THE Portal SHALL allow the user to navigate protected pages without re-entering credentials.
6. WHEN a user clicks "Logout", THE Authenticator SHALL destroy the Session and redirect the user to the login page.
7. IF an unauthenticated user attempts to access a protected page, THEN THE Portal SHALL redirect the user to the login page.
8. THE Authenticator SHALL store passwords in the Database using a one-way cryptographic hash (bcrypt).

---

### Requirement 2: Role-Based Access Control

**User Story:** As an admin, I want each user role to see only the features relevant to them, so that students, teachers, and admins cannot access unauthorized functionality.

#### Acceptance Criteria

1. WHEN a Student is authenticated, THE Portal SHALL display only student-facing features: Dashboard, Grades, Attendance, Schedule, and Announcements.
2. WHEN a Teacher is authenticated, THE Portal SHALL display teacher-facing features: Dashboard, Grade Management, Assignment Management, Attendance Marking, and Announcements.
3. WHEN an Admin is authenticated, THE Portal SHALL display admin-facing features: Dashboard, User Management, Class Management, and Announcements.
4. IF a Student attempts to access a Teacher or Admin page, THEN THE Portal SHALL return an HTTP 403 response and display an "Access Denied" message.
5. IF a Teacher attempts to access an Admin page, THEN THE Portal SHALL return an HTTP 403 response and display an "Access Denied" message.

---

### Requirement 3: Student Dashboard

**User Story:** As a student, I want a personalized dashboard after login, so that I can quickly see my upcoming schedule, recent grades, and school announcements.

#### Acceptance Criteria

1. WHEN a Student logs in, THE Dashboard SHALL display the student's full name and current date.
2. THE Dashboard SHALL display the three most recent Announcements visible to the student.
3. THE Dashboard SHALL display the student's class schedule for the current day.
4. THE Dashboard SHALL display the student's five most recently posted Grades.
5. WHEN new data is available, THE Dashboard SHALL reflect updated Grades and Announcements without requiring a full page reload via JavaScript-driven fetch.

---

### Requirement 4: Grade Viewing

**User Story:** As a student, I want to view all my grades organized by subject, so that I can track my academic performance.

#### Acceptance Criteria

1. WHEN a Student navigates to the Grades page, THE Portal SHALL retrieve and display all Grades associated with that Student from the Database.
2. THE Portal SHALL organize Grades by subject, showing the Assignment name, score, maximum score, and date posted for each entry.
3. THE Portal SHALL calculate and display the average grade per subject.
4. IF no Grades exist for a subject, THEN THE Portal SHALL display a "No grades recorded yet" message for that subject.
5. WHEN a Student selects a subject filter, THE Portal SHALL display only the Grades belonging to the selected subject.

---

### Requirement 5: Attendance Viewing

**User Story:** As a student, I want to view my attendance record, so that I can monitor my presence and absences throughout the term.

#### Acceptance Criteria

1. WHEN a Student navigates to the Attendance page, THE Portal SHALL retrieve and display all Attendance_Records for that Student from the Database.
2. THE Portal SHALL display each Attendance_Record with the date, subject, and status (Present, Absent, or Late).
3. THE Portal SHALL calculate and display the overall attendance percentage for the student.
4. IF a Student's attendance percentage falls below 75%, THEN THE Portal SHALL display a warning message indicating low attendance.
5. WHEN a Student selects a date range filter, THE Portal SHALL display only the Attendance_Records within the selected range.

---

### Requirement 6: Class Schedule Viewing

**User Story:** As a student, I want to view my weekly class schedule, so that I know when and where each class takes place.

#### Acceptance Criteria

1. WHEN a Student navigates to the Schedule page, THE Portal SHALL retrieve and display the student's full weekly timetable from the Database.
2. THE Portal SHALL display each schedule entry with the subject name, teacher name, room number, and time slot.
3. THE Portal SHALL organize the schedule in a grid layout by day of the week (Monday through Friday) and time slot.
4. IF no schedule is assigned to the student, THEN THE Portal SHALL display a "No schedule assigned" message.

---

### Requirement 7: Announcements

**User Story:** As a student, I want to read school and class announcements, so that I stay informed about important events and updates.

#### Acceptance Criteria

1. WHEN a Student navigates to the Announcements page, THE Portal SHALL retrieve and display all active Announcements visible to the student's class or school-wide from the Database.
2. THE Portal SHALL display each Announcement with its title, body text, author name, and posted date.
3. THE Portal SHALL sort Announcements in descending order by posted date.
4. WHEN a Teacher or Admin creates an Announcement, THE Portal SHALL make it visible to the intended audience immediately upon saving.
5. IF no Announcements exist, THEN THE Portal SHALL display a "No announcements at this time" message.

---

### Requirement 8: Teacher Grade Management

**User Story:** As a teacher, I want to create, edit, and delete grades for students in my classes, so that I can maintain accurate academic records.

#### Acceptance Criteria

1. WHEN a Teacher navigates to Grade Management, THE Portal SHALL display a list of the teacher's assigned classes and their enrolled students.
2. WHEN a Teacher submits a new Grade entry with a student ID, assignment name, score, and maximum score, THE Validator SHALL confirm all fields are present and that score does not exceed maximum score before THE Portal saves the Grade to the Database.
3. IF the score exceeds the maximum score, THEN THE Validator SHALL reject the submission and display a descriptive error message.
4. WHEN a Teacher edits an existing Grade, THE Portal SHALL update the Grade record in the Database and display a success confirmation.
5. WHEN a Teacher deletes a Grade, THE Portal SHALL remove the Grade record from the Database after the teacher confirms the deletion in a confirmation dialog.

---

### Requirement 9: Teacher Attendance Marking

**User Story:** As a teacher, I want to mark attendance for students in my classes, so that accurate attendance records are maintained.

#### Acceptance Criteria

1. WHEN a Teacher navigates to Attendance Marking, THE Portal SHALL display the list of students enrolled in the selected class for the selected date.
2. WHEN a Teacher submits attendance for a class session, THE Portal SHALL save an Attendance_Record for each student with the status (Present, Absent, or Late) to the Database.
3. IF an Attendance_Record already exists for a student on the selected date and class, THEN THE Portal SHALL update the existing record rather than creating a duplicate.
4. WHEN attendance is successfully saved, THE Portal SHALL display a success confirmation message.

---

### Requirement 10: Admin User Management

**User Story:** As an admin, I want to create, edit, and deactivate user accounts, so that I can control who has access to the portal.

#### Acceptance Criteria

1. WHEN an Admin navigates to User Management, THE Portal SHALL display a paginated list of all users with their name, role, and account status.
2. WHEN an Admin creates a new user with a name, username, role, and temporary password, THE Validator SHALL confirm all required fields are present and that the username is unique before THE Portal saves the user to the Database.
3. IF the username already exists in the Database, THEN THE Validator SHALL reject the submission and display a "Username already taken" error message.
4. WHEN an Admin edits a user's name or role, THE Portal SHALL update the user record in the Database and display a success confirmation.
5. WHEN an Admin deactivates a user account, THE Portal SHALL set the account status to inactive in the Database, preventing that user from logging in.
6. IF a deactivated user attempts to log in, THEN THE Authenticator SHALL reject the login and display an "Account is inactive" message.

---

### Requirement 11: Input Validation and Security

**User Story:** As an admin, I want all user inputs to be validated and sanitized, so that the portal is protected against common web vulnerabilities.

#### Acceptance Criteria

1. THE Validator SHALL sanitize all user-supplied input before it is used in Database queries, using prepared statements with parameterized queries.
2. THE Validator SHALL reject any form submission where required fields are empty and display a field-level error message identifying the missing field.
3. THE Portal SHALL include CSRF tokens in all state-changing HTML forms and THE Validator SHALL verify the token on submission.
4. IF a CSRF token is missing or invalid, THEN THE Validator SHALL reject the request and display a "Invalid request" error message.
5. THE Portal SHALL set the session cookie with the HttpOnly and Secure flags.

---

### Requirement 12: UI Animations and Transitions

**User Story:** As a student or teacher, I want smooth visual transitions when navigating the portal, so that the experience feels polished and responsive.

#### Acceptance Criteria

1. WHEN a user navigates between pages, THE Portal SHALL apply a CSS fade-in transition to the main content area using JavaScript.
2. WHEN a user hovers over a navigation menu item, THE Portal SHALL apply a CSS highlight transition within 150ms.
3. WHEN a modal dialog opens or closes, THE Portal SHALL animate the dialog with a CSS scale-and-fade transition.
4. WHEN a form submission returns an error or success message, THE Portal SHALL animate the message into view using a CSS slide-down transition.
5. WHERE a user's browser does not support CSS transitions, THE Portal SHALL display all content and messages without animation, maintaining full functionality.
