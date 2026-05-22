-- School Student Portal — Database Schema & Seed Data
-- Run this file against a MySQL server (XAMPP) to initialise the database.

CREATE DATABASE IF NOT EXISTS school_portal
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE school_portal;

-- ─────────────────────────────────────────────
-- TABLE: users
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS users (
    id            INT          AUTO_INCREMENT PRIMARY KEY,
    username      VARCHAR(50)  NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    full_name     VARCHAR(100) NOT NULL,
    role          ENUM('student','teacher','admin') NOT NULL,
    status        ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────────
-- TABLE: classes
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS classes (
    id          INT          AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100) NOT NULL,
    teacher_id  INT          NOT NULL,
    room_number VARCHAR(20)  DEFAULT NULL,
    CONSTRAINT fk_classes_teacher FOREIGN KEY (teacher_id) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────────
-- TABLE: enrollments
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS enrollments (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    class_id   INT NOT NULL,
    CONSTRAINT fk_enrollments_student FOREIGN KEY (student_id) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_enrollments_class FOREIGN KEY (class_id) REFERENCES classes (id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    UNIQUE KEY uq_enrollment (student_id, class_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────────
-- TABLE: assignments
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS assignments (
    id         INT          AUTO_INCREMENT PRIMARY KEY,
    class_id   INT          NOT NULL,
    name       VARCHAR(150) NOT NULL,
    max_score  FLOAT        NOT NULL,
    created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_assignments_class FOREIGN KEY (class_id) REFERENCES classes (id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────────
-- TABLE: grades
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS grades (
    id            INT       AUTO_INCREMENT PRIMARY KEY,
    student_id    INT       NOT NULL,
    assignment_id INT       NOT NULL,
    score         FLOAT     NOT NULL,
    posted_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_grades_student FOREIGN KEY (student_id) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_grades_assignment FOREIGN KEY (assignment_id) REFERENCES assignments (id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    UNIQUE KEY uq_grade (student_id, assignment_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────────
-- TABLE: attendance_records
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS attendance_records (
    id         INT  AUTO_INCREMENT PRIMARY KEY,
    student_id INT  NOT NULL,
    class_id   INT  NOT NULL,
    date       DATE NOT NULL,
    status     ENUM('present','absent','late') NOT NULL,
    CONSTRAINT fk_attendance_student FOREIGN KEY (student_id) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_attendance_class FOREIGN KEY (class_id) REFERENCES classes (id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    UNIQUE KEY uq_attendance (student_id, class_id, date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────────
-- TABLE: announcements
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS announcements (
    id            INT          AUTO_INCREMENT PRIMARY KEY,
    author_id     INT          NOT NULL,
    title         VARCHAR(200) NOT NULL,
    body          TEXT         NOT NULL,
    audience      ENUM('school','class') NOT NULL,
    class_id      INT          DEFAULT NULL,
    posted_at     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    active_status ENUM('active','archived') NOT NULL DEFAULT 'active',
    CONSTRAINT fk_announcements_author FOREIGN KEY (author_id) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_announcements_class FOREIGN KEY (class_id) REFERENCES classes (id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────────
-- TABLE: schedule_slots
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS schedule_slots (
    id          INT  AUTO_INCREMENT PRIMARY KEY,
    class_id    INT  NOT NULL,
    day_of_week ENUM('Monday','Tuesday','Wednesday','Thursday','Friday') NOT NULL,
    start_time  TIME NOT NULL,
    end_time    TIME NOT NULL,
    CONSTRAINT fk_schedule_class FOREIGN KEY (class_id) REFERENCES classes (id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ═════════════════════════════════════════════
-- SEED DATA
-- Passwords were generated with PHP:
--   password_hash('admin123',   PASSWORD_BCRYPT)  → $2y$10$...
--   password_hash('teacher123', PASSWORD_BCRYPT)  → $2y$10$...
--   password_hash('student123', PASSWORD_BCRYPT)  → $2y$10$...
-- ═════════════════════════════════════════════

-- Users
-- admin123
INSERT INTO users (username, password_hash, full_name, role, status) VALUES
('admin',    '$2y$10$UIr63WKNRl3qDfC1giycouBvZePwsSzIO7wxs9Whf0FY/5dp8kvVa', 'Admin User',      'admin',   'active');

-- teacher123
INSERT INTO users (username, password_hash, full_name, role, status) VALUES
('teacher1', '$2y$10$P548x5bF/oe4lZQlW/7dN./22LB9wzGPh43.WNqn2d.X8YMzRgpTu', 'Jane Smith',       'teacher', 'active');

-- student123
INSERT INTO users (username, password_hash, full_name, role, status) VALUES
('student1', '$2y$10$aQvNixt3HPkCpcH//A/9Cu/tRJkjd.jYbVUEb1iVpZCcDPDUviABe', 'Alice Johnson',    'student', 'active'),
('student2', '$2y$10$aQvNixt3HPkCpcH//A/9Cu/tRJkjd.jYbVUEb1iVpZCcDPDUviABe', 'Bob Williams',     'student', 'active');

-- Classes (teacher_id = 2 → Jane Smith)
INSERT INTO classes (name, teacher_id, room_number) VALUES
('Mathematics 101', 2, 'A101'),
('English Literature', 2, 'B205');

-- Enrollments (student_id 3 & 4 → Alice & Bob; class_id 1 & 2)
INSERT INTO enrollments (student_id, class_id) VALUES
(3, 1),
(3, 2),
(4, 1),
(4, 2);

-- Assignments
INSERT INTO assignments (class_id, name, max_score) VALUES
(1, 'Algebra Quiz 1',       100),
(1, 'Geometry Test',        100),
(2, 'Essay: Shakespeare',   50),
(2, 'Poetry Analysis',      50);

-- Grades (student_id 3 = Alice, student_id 4 = Bob)
INSERT INTO grades (student_id, assignment_id, score) VALUES
(3, 1, 88),
(3, 2, 92),
(3, 3, 45),
(3, 4, 47),
(4, 1, 75),
(4, 2, 80),
(4, 3, 38),
(4, 4, 42);

-- Attendance records
INSERT INTO attendance_records (student_id, class_id, date, status) VALUES
(3, 1, CURDATE() - INTERVAL 4 DAY, 'present'),
(3, 1, CURDATE() - INTERVAL 3 DAY, 'present'),
(3, 1, CURDATE() - INTERVAL 2 DAY, 'absent'),
(3, 1, CURDATE() - INTERVAL 1 DAY, 'present'),
(4, 1, CURDATE() - INTERVAL 4 DAY, 'present'),
(4, 1, CURDATE() - INTERVAL 3 DAY, 'late'),
(4, 1, CURDATE() - INTERVAL 2 DAY, 'present'),
(4, 1, CURDATE() - INTERVAL 1 DAY, 'absent');

-- Announcements (author_id 1 = admin, author_id 2 = teacher)
INSERT INTO announcements (author_id, title, body, audience, class_id, active_status) VALUES
(1, 'Welcome to the New Term',
    'Welcome back, everyone! We hope you had a restful break. This term promises to be exciting.',
    'school', NULL, 'active'),
(2, 'Mathematics 101 — First Quiz',
    'The first algebra quiz will be held next Monday. Please review chapters 1–3.',
    'class', 1, 'active'),
(2, 'Essay Submission Reminder',
    'Remember to submit your Shakespeare essay by Friday. Late submissions will be penalised.',
    'class', 2, 'active');

-- Schedule slots
INSERT INTO schedule_slots (class_id, day_of_week, start_time, end_time) VALUES
(1, 'Monday',    '08:00:00', '09:30:00'),
(1, 'Wednesday', '08:00:00', '09:30:00'),
(1, 'Friday',    '08:00:00', '09:30:00'),
(2, 'Tuesday',   '10:00:00', '11:30:00'),
(2, 'Thursday',  '10:00:00', '11:30:00');
