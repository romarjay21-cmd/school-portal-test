<?php

/**
 * Property 5: Attendance upsert idempotence
 *
 * For any student, class, and date, submitting an attendance record twice
 * (with potentially different statuses) should result in exactly one record
 * in the attendance_records table reflecting the most recent status —
 * never a duplicate row.
 *
 * The upsert SQL used by teacher/attendance.php:
 *   INSERT INTO attendance_records (student_id, class_id, date, status)
 *   VALUES (:sid, :cid, :date, :status)
 *   ON DUPLICATE KEY UPDATE status = VALUES(status)
 *
 * The UNIQUE(student_id, class_id, date) constraint on attendance_records
 * enforces that the upsert can never produce a duplicate row.
 *
 * Validates: Requirements 9.3
 * Tag: Feature: school-student-portal, Property 5: Attendance upsert idempotence
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../config/db.php';

class Property5AttendanceUpsertTest extends TestCase
{
    /** @var \PDO */
    private \PDO $db;

    /** @var list<int> Student user IDs inserted during the test run, for cleanup */
    private array $insertedStudentIds = [];

    /** @var list<int> Teacher user IDs inserted during the test run, for cleanup */
    private array $insertedTeacherIds = [];

    /** @var list<int> Class IDs inserted during the test run, for cleanup */
    private array $insertedClassIds = [];

    /** Valid attendance statuses as defined in the schema. */
    private const STATUSES = ['present', 'absent', 'late'];

    /**
     * Grab the DB connection before each test.
     */
    protected function setUp(): void
    {
        $this->db = get_db();
        $this->insertedStudentIds = [];
        $this->insertedTeacherIds = [];
        $this->insertedClassIds   = [];
    }

    /**
     * Remove all test data inserted during the test run.
     * Order matters: attendance_records → enrollments → classes → users.
     */
    protected function tearDown(): void
    {
        // Remove attendance records for test students
        if (!empty($this->insertedStudentIds)) {
            $placeholders = implode(',', array_fill(0, count($this->insertedStudentIds), '?'));
            $stmt = $this->db->prepare(
                "DELETE FROM attendance_records WHERE student_id IN ({$placeholders})"
            );
            $stmt->execute($this->insertedStudentIds);

            // Remove enrollments
            $stmt = $this->db->prepare(
                "DELETE FROM enrollments WHERE student_id IN ({$placeholders})"
            );
            $stmt->execute($this->insertedStudentIds);
        }

        // Remove test classes
        if (!empty($this->insertedClassIds)) {
            $placeholders = implode(',', array_fill(0, count($this->insertedClassIds), '?'));
            $stmt = $this->db->prepare(
                "DELETE FROM classes WHERE id IN ({$placeholders})"
            );
            $stmt->execute($this->insertedClassIds);
        }

        // Remove test users (students + teachers)
        $allUserIds = array_merge($this->insertedStudentIds, $this->insertedTeacherIds);
        if (!empty($allUserIds)) {
            $placeholders = implode(',', array_fill(0, count($allUserIds), '?'));
            $stmt = $this->db->prepare(
                "DELETE FROM users WHERE id IN ({$placeholders})"
            );
            $stmt->execute($allUserIds);
        }
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * Insert a test teacher user and return their ID.
     */
    private function insertTestTeacher(): int
    {
        $username = 'pbt5_teacher_' . bin2hex(random_bytes(5));
        $stmt = $this->db->prepare(
            'INSERT INTO users (username, password_hash, full_name, role, status)
             VALUES (:username, :password_hash, :full_name, :role, :status)'
        );
        $stmt->execute([
            ':username'      => $username,
            ':password_hash' => password_hash('test_pass', PASSWORD_BCRYPT),
            ':full_name'     => 'PBT5 Teacher',
            ':role'          => 'teacher',
            ':status'        => 'active',
        ]);
        $id = (int) $this->db->lastInsertId();
        $this->insertedTeacherIds[] = $id;
        return $id;
    }

    /**
     * Insert a test student user and return their ID.
     */
    private function insertTestStudent(): int
    {
        $username = 'pbt5_student_' . bin2hex(random_bytes(5));
        $stmt = $this->db->prepare(
            'INSERT INTO users (username, password_hash, full_name, role, status)
             VALUES (:username, :password_hash, :full_name, :role, :status)'
        );
        $stmt->execute([
            ':username'      => $username,
            ':password_hash' => password_hash('test_pass', PASSWORD_BCRYPT),
            ':full_name'     => 'PBT5 Student',
            ':role'          => 'student',
            ':status'        => 'active',
        ]);
        $id = (int) $this->db->lastInsertId();
        $this->insertedStudentIds[] = $id;
        return $id;
    }

    /**
     * Insert a test class belonging to the given teacher and return its ID.
     */
    private function insertTestClass(int $teacherId): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO classes (name, teacher_id, room_number)
             VALUES (:name, :teacher_id, :room_number)'
        );
        $stmt->execute([
            ':name'        => 'PBT5 Class ' . bin2hex(random_bytes(4)),
            ':teacher_id'  => $teacherId,
            ':room_number' => 'T' . random_int(100, 999),
        ]);
        $id = (int) $this->db->lastInsertId();
        $this->insertedClassIds[] = $id;
        return $id;
    }

    /**
     * Enroll a student in a class.
     */
    private function enrollStudent(int $studentId, int $classId): void
    {
        $stmt = $this->db->prepare(
            'INSERT IGNORE INTO enrollments (student_id, class_id) VALUES (:sid, :cid)'
        );
        $stmt->execute([':sid' => $studentId, ':cid' => $classId]);
    }

    /**
     * Generate a random date string (YYYY-MM-DD) within the past 5 years.
     * Avoids today's date to prevent collisions with seed data.
     */
    private function generateRandomDate(): string
    {
        $daysAgo = random_int(1, 365 * 5);
        return date('Y-m-d', strtotime("-{$daysAgo} days"));
    }

    /**
     * Pick a random status from the valid set.
     */
    private function randomStatus(): string
    {
        return self::STATUSES[random_int(0, 2)];
    }

    /**
     * Pick a random status that is different from the given one.
     */
    private function differentStatus(string $current): string
    {
        $others = array_values(array_filter(self::STATUSES, fn($s) => $s !== $current));
        return $others[random_int(0, count($others) - 1)];
    }

    /**
     * Execute the upsert SQL exactly as teacher/attendance.php does.
     */
    private function upsertAttendance(int $studentId, int $classId, string $date, string $status): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO attendance_records (student_id, class_id, date, status)
             VALUES (:sid, :cid, :date, :status)
             ON DUPLICATE KEY UPDATE status = VALUES(status)'
        );
        $stmt->execute([
            ':sid'    => $studentId,
            ':cid'    => $classId,
            ':date'   => $date,
            ':status' => $status,
        ]);
    }

    /**
     * Count rows in attendance_records for the given (student, class, date) tuple.
     */
    private function countAttendanceRows(int $studentId, int $classId, string $date): int
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM attendance_records
              WHERE student_id = :sid AND class_id = :cid AND date = :date'
        );
        $stmt->execute([':sid' => $studentId, ':cid' => $classId, ':date' => $date]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Fetch the status stored for the given (student, class, date) tuple.
     * Returns null if no row exists.
     */
    private function fetchAttendanceStatus(int $studentId, int $classId, string $date): ?string
    {
        $stmt = $this->db->prepare(
            'SELECT status FROM attendance_records
              WHERE student_id = :sid AND class_id = :cid AND date = :date
              LIMIT 1'
        );
        $stmt->execute([':sid' => $studentId, ':cid' => $classId, ':date' => $date]);
        $result = $stmt->fetchColumn();
        return ($result !== false) ? (string) $result : null;
    }

    // -------------------------------------------------------------------------
    // Property 5: Attendance upsert idempotence (100 iterations)
    // -------------------------------------------------------------------------

    /**
     * Property 5: Attendance upsert idempotence
     *
     * Runs 100 iterations. Each iteration:
     *   1. Creates a fresh teacher, student, and class in the DB.
     *   2. Generates a random (student, class, date) tuple.
     *   3. Submits a first attendance record with status S1.
     *      - Asserts exactly one row exists with status S1.
     *   4. Submits the same (student, class, date) tuple again with a different status S2.
     *      - Asserts still exactly one row exists (no duplicate).
     *      - Asserts the stored status is now S2 (most recent wins).
     *   5. Cleans up the inserted data immediately.
     *
     * Validates: Requirements 9.3
     * Tag: Feature: school-student-portal, Property 5: Attendance upsert idempotence
     */
    public function testAttendanceUpsertIdempotence(): void
    {
        $iterations = 100;

        for ($i = 0; $i < $iterations; $i++) {
            // --- Step 1: Create isolated test fixtures ---
            $teacherId = $this->insertTestTeacher();
            $studentId = $this->insertTestStudent();
            $classId   = $this->insertTestClass($teacherId);
            $this->enrollStudent($studentId, $classId);

            $date    = $this->generateRandomDate();
            $status1 = $this->randomStatus();
            $status2 = $this->differentStatus($status1);

            // --- Step 2: First upsert ---
            $this->upsertAttendance($studentId, $classId, $date, $status1);

            $rowCount = $this->countAttendanceRows($studentId, $classId, $date);
            $this->assertSame(
                1,
                $rowCount,
                sprintf(
                    'Iteration %d: Expected exactly 1 row after first upsert, got %d. '
                    . '(student=%d, class=%d, date=%s, status=%s)',
                    $i + 1,
                    $rowCount,
                    $studentId,
                    $classId,
                    $date,
                    $status1
                )
            );

            $storedStatus = $this->fetchAttendanceStatus($studentId, $classId, $date);
            $this->assertSame(
                $status1,
                $storedStatus,
                sprintf(
                    'Iteration %d: After first upsert, stored status should be "%s" but got "%s".',
                    $i + 1,
                    $status1,
                    $storedStatus ?? 'null'
                )
            );

            // --- Step 3: Second upsert with a different status ---
            $this->upsertAttendance($studentId, $classId, $date, $status2);

            $rowCount = $this->countAttendanceRows($studentId, $classId, $date);
            $this->assertSame(
                1,
                $rowCount,
                sprintf(
                    'Iteration %d: Expected exactly 1 row after second upsert (no duplicate), got %d. '
                    . '(student=%d, class=%d, date=%s, first_status=%s, second_status=%s)',
                    $i + 1,
                    $rowCount,
                    $studentId,
                    $classId,
                    $date,
                    $status1,
                    $status2
                )
            );

            $storedStatus = $this->fetchAttendanceStatus($studentId, $classId, $date);
            $this->assertSame(
                $status2,
                $storedStatus,
                sprintf(
                    'Iteration %d: After second upsert, stored status should reflect the most recent '
                    . 'value "%s" but got "%s". (student=%d, class=%d, date=%s)',
                    $i + 1,
                    $status2,
                    $storedStatus ?? 'null',
                    $studentId,
                    $classId,
                    $date
                )
            );

            // --- Step 4: Clean up this iteration's data immediately ---
            $this->db->prepare(
                'DELETE FROM attendance_records WHERE student_id = :sid AND class_id = :cid AND date = :date'
            )->execute([':sid' => $studentId, ':cid' => $classId, ':date' => $date]);

            $this->db->prepare('DELETE FROM enrollments WHERE student_id = :sid AND class_id = :cid')
                ->execute([':sid' => $studentId, ':cid' => $classId]);

            $this->db->prepare('DELETE FROM classes WHERE id = :cid')
                ->execute([':cid' => $classId]);

            $this->db->prepare('DELETE FROM users WHERE id IN (:sid, :tid)')
                ->execute([':sid' => $studentId, ':tid' => $teacherId]);

            // Remove from tracked lists so tearDown() doesn't double-delete
            $this->insertedStudentIds = array_values(
                array_filter($this->insertedStudentIds, fn($id) => $id !== $studentId)
            );
            $this->insertedTeacherIds = array_values(
                array_filter($this->insertedTeacherIds, fn($id) => $id !== $teacherId)
            );
            $this->insertedClassIds = array_values(
                array_filter($this->insertedClassIds, fn($id) => $id !== $classId)
            );
        }

        // Confirm all 100 iterations ran
        $this->addToAssertionCount(1);
    }

    /**
     * Property 5 (same status): Upserting the same status twice still yields exactly one row.
     *
     * Runs 100 iterations where both submissions use the same status.
     * The row count must remain 1 and the status must be unchanged.
     *
     * Validates: Requirements 9.3
     * Tag: Feature: school-student-portal, Property 5: Attendance upsert idempotence
     */
    public function testAttendanceUpsertIdempotenceWithSameStatus(): void
    {
        $iterations = 100;

        for ($i = 0; $i < $iterations; $i++) {
            $teacherId = $this->insertTestTeacher();
            $studentId = $this->insertTestStudent();
            $classId   = $this->insertTestClass($teacherId);
            $this->enrollStudent($studentId, $classId);

            $date   = $this->generateRandomDate();
            $status = $this->randomStatus();

            // First upsert
            $this->upsertAttendance($studentId, $classId, $date, $status);

            // Second upsert with the same status
            $this->upsertAttendance($studentId, $classId, $date, $status);

            $rowCount = $this->countAttendanceRows($studentId, $classId, $date);
            $this->assertSame(
                1,
                $rowCount,
                sprintf(
                    'Iteration %d: Expected exactly 1 row after two identical upserts, got %d. '
                    . '(student=%d, class=%d, date=%s, status=%s)',
                    $i + 1,
                    $rowCount,
                    $studentId,
                    $classId,
                    $date,
                    $status
                )
            );

            $storedStatus = $this->fetchAttendanceStatus($studentId, $classId, $date);
            $this->assertSame(
                $status,
                $storedStatus,
                sprintf(
                    'Iteration %d: Status should remain "%s" after two identical upserts, got "%s".',
                    $i + 1,
                    $status,
                    $storedStatus ?? 'null'
                )
            );

            // Clean up
            $this->db->prepare(
                'DELETE FROM attendance_records WHERE student_id = :sid AND class_id = :cid AND date = :date'
            )->execute([':sid' => $studentId, ':cid' => $classId, ':date' => $date]);

            $this->db->prepare('DELETE FROM enrollments WHERE student_id = :sid AND class_id = :cid')
                ->execute([':sid' => $studentId, ':cid' => $classId]);

            $this->db->prepare('DELETE FROM classes WHERE id = :cid')
                ->execute([':cid' => $classId]);

            $this->db->prepare('DELETE FROM users WHERE id IN (:sid, :tid)')
                ->execute([':sid' => $studentId, ':tid' => $teacherId]);

            $this->insertedStudentIds = array_values(
                array_filter($this->insertedStudentIds, fn($id) => $id !== $studentId)
            );
            $this->insertedTeacherIds = array_values(
                array_filter($this->insertedTeacherIds, fn($id) => $id !== $teacherId)
            );
            $this->insertedClassIds = array_values(
                array_filter($this->insertedClassIds, fn($id) => $id !== $classId)
            );
        }

        $this->addToAssertionCount(1);
    }

    /**
     * Property 5 (all status transitions): Verify all 6 possible status transitions
     * each produce exactly one row with the updated status.
     *
     * Validates: Requirements 9.3
     * Tag: Feature: school-student-portal, Property 5: Attendance upsert idempotence
     */
    public function testAttendanceUpsertAllStatusTransitions(): void
    {
        // All ordered pairs of distinct statuses
        $transitions = [
            ['present', 'absent'],
            ['present', 'late'],
            ['absent',  'present'],
            ['absent',  'late'],
            ['late',    'present'],
            ['late',    'absent'],
        ];

        foreach ($transitions as [$from, $to]) {
            $teacherId = $this->insertTestTeacher();
            $studentId = $this->insertTestStudent();
            $classId   = $this->insertTestClass($teacherId);
            $this->enrollStudent($studentId, $classId);

            $date = $this->generateRandomDate();

            $this->upsertAttendance($studentId, $classId, $date, $from);
            $this->upsertAttendance($studentId, $classId, $date, $to);

            $rowCount = $this->countAttendanceRows($studentId, $classId, $date);
            $this->assertSame(
                1,
                $rowCount,
                sprintf(
                    'Transition %s→%s: Expected exactly 1 row, got %d.',
                    $from,
                    $to,
                    $rowCount
                )
            );

            $storedStatus = $this->fetchAttendanceStatus($studentId, $classId, $date);
            $this->assertSame(
                $to,
                $storedStatus,
                sprintf(
                    'Transition %s→%s: Expected stored status "%s" but got "%s".',
                    $from,
                    $to,
                    $to,
                    $storedStatus ?? 'null'
                )
            );

            // Clean up
            $this->db->prepare(
                'DELETE FROM attendance_records WHERE student_id = :sid AND class_id = :cid AND date = :date'
            )->execute([':sid' => $studentId, ':cid' => $classId, ':date' => $date]);

            $this->db->prepare('DELETE FROM enrollments WHERE student_id = :sid AND class_id = :cid')
                ->execute([':sid' => $studentId, ':cid' => $classId]);

            $this->db->prepare('DELETE FROM classes WHERE id = :cid')
                ->execute([':cid' => $classId]);

            $this->db->prepare('DELETE FROM users WHERE id IN (:sid, :tid)')
                ->execute([':sid' => $studentId, ':tid' => $teacherId]);

            $this->insertedStudentIds = array_values(
                array_filter($this->insertedStudentIds, fn($id) => $id !== $studentId)
            );
            $this->insertedTeacherIds = array_values(
                array_filter($this->insertedTeacherIds, fn($id) => $id !== $teacherId)
            );
            $this->insertedClassIds = array_values(
                array_filter($this->insertedClassIds, fn($id) => $id !== $classId)
            );
        }

        $this->addToAssertionCount(1);
    }
}
