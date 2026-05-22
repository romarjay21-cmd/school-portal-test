<?php

/**
 * Unit tests for auth.php
 *
 * Covers specific, concrete examples for:
 *   - login() with correct credentials (active user) → returns true, session set
 *   - login() with wrong password → returns false, no session
 *   - login() with inactive account (correct credentials) → returns false, no session
 *   - require_role() with matching role → guard condition is false (passes through)
 *   - require_role() with non-matching role → guard condition is true (403 would fire)
 *
 * Validates: Requirements 1.2, 1.3, 1.4, 10.5, 10.6
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/auth.php';

class AuthTest extends TestCase
{
    /** @var \PDO */
    private \PDO $db;

    /** @var list<string> Usernames inserted during the test run, for cleanup */
    private array $insertedUsernames = [];

    // -------------------------------------------------------------------------
    // Fixtures
    // -------------------------------------------------------------------------

    protected function setUp(): void
    {
        // Ensure a session is active so login() can write to $_SESSION
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        // Clear any leftover session data from a previous test
        $_SESSION = [];

        $this->db = get_db();
        $this->insertedUsernames = [];
    }

    protected function tearDown(): void
    {
        if (!empty($this->insertedUsernames)) {
            $placeholders = implode(',', array_fill(0, count($this->insertedUsernames), '?'));
            $stmt = $this->db->prepare(
                "DELETE FROM users WHERE username IN ({$placeholders})"
            );
            $stmt->execute($this->insertedUsernames);
        }

        // Leave the session clean for the next test
        $_SESSION = [];
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * Insert a test user with the given status and return the plain-text password.
     *
     * @param string $username
     * @param string $plainPassword
     * @param string $role    One of 'student', 'teacher', 'admin'
     * @param string $status  'active' or 'inactive'
     */
    private function insertUser(
        string $username,
        string $plainPassword,
        string $role = 'student',
        string $status = 'active'
    ): void {
        $hash = password_hash($plainPassword, PASSWORD_BCRYPT);

        $stmt = $this->db->prepare(
            'INSERT INTO users (username, password_hash, full_name, role, status)
             VALUES (:username, :password_hash, :full_name, :role, :status)'
        );
        $stmt->execute([
            ':username'      => $username,
            ':password_hash' => $hash,
            ':full_name'     => 'Auth Unit Test User',
            ':role'          => $role,
            ':status'        => $status,
        ]);

        $this->insertedUsernames[] = $username;
    }

    /**
     * Assert that no session was created (neither user_id nor role is set).
     */
    private function assertNoSession(): void
    {
        $this->assertEmpty(
            $_SESSION['user_id'] ?? null,
            '$_SESSION[\'user_id\'] must NOT be set after a failed login.'
        );
        $this->assertEmpty(
            $_SESSION['role'] ?? null,
            '$_SESSION[\'role\'] must NOT be set after a failed login.'
        );
    }

    /**
     * Return true if require_role() would issue a 403 for the current session.
     *
     * Replicates the guard condition inside require_role() without triggering
     * the http_response_code() / include() / exit() side-effects that are
     * incompatible with the test runner.
     *
     * @param list<string> $allowedRoles
     */
    private function requireRoleWould403(array $allowedRoles): bool
    {
        return !in_array(current_role(), $allowedRoles, true);
    }

    // -------------------------------------------------------------------------
    // login() — correct credentials, active user
    // -------------------------------------------------------------------------

    /**
     * login() returns true and sets session for a student with correct credentials.
     *
     * Validates: Requirements 1.2, 1.3
     */
    public function testLoginSucceedsForActiveStudentWithCorrectCredentials(): void
    {
        $username = 'auth_unit_student_' . bin2hex(random_bytes(4));
        $password = 'CorrectPassword123!';
        $this->insertUser($username, $password, 'student', 'active');

        $result = login($username, $password);

        $this->assertTrue($result, 'login() must return true for an active student with correct credentials.');
        $this->assertNotEmpty($_SESSION['user_id'] ?? null, '$_SESSION[\'user_id\'] must be set after successful login.');
        $this->assertSame('student', $_SESSION['role'] ?? null, '$_SESSION[\'role\'] must be "student".');
    }

    /**
     * login() returns true and sets session for a teacher with correct credentials.
     *
     * Validates: Requirements 1.2, 1.3
     */
    public function testLoginSucceedsForActiveTeacherWithCorrectCredentials(): void
    {
        $username = 'auth_unit_teacher_' . bin2hex(random_bytes(4));
        $password = 'TeacherPass!99';
        $this->insertUser($username, $password, 'teacher', 'active');

        $result = login($username, $password);

        $this->assertTrue($result, 'login() must return true for an active teacher with correct credentials.');
        $this->assertNotEmpty($_SESSION['user_id'] ?? null, '$_SESSION[\'user_id\'] must be set after successful login.');
        $this->assertSame('teacher', $_SESSION['role'] ?? null, '$_SESSION[\'role\'] must be "teacher".');
    }

    /**
     * login() returns true and sets session for an admin with correct credentials.
     *
     * Validates: Requirements 1.2, 1.3
     */
    public function testLoginSucceedsForActiveAdminWithCorrectCredentials(): void
    {
        $username = 'auth_unit_admin_' . bin2hex(random_bytes(4));
        $password = 'AdminSecure@2024';
        $this->insertUser($username, $password, 'admin', 'active');

        $result = login($username, $password);

        $this->assertTrue($result, 'login() must return true for an active admin with correct credentials.');
        $this->assertNotEmpty($_SESSION['user_id'] ?? null, '$_SESSION[\'user_id\'] must be set after successful login.');
        $this->assertSame('admin', $_SESSION['role'] ?? null, '$_SESSION[\'role\'] must be "admin".');
    }

    // -------------------------------------------------------------------------
    // login() — wrong password
    // -------------------------------------------------------------------------

    /**
     * login() returns false and creates no session when the password is wrong.
     *
     * Validates: Requirements 1.4
     */
    public function testLoginFailsWithWrongPassword(): void
    {
        $username = 'auth_unit_wrongpw_' . bin2hex(random_bytes(4));
        $password = 'CorrectPassword123!';
        $this->insertUser($username, $password, 'student', 'active');

        $result = login($username, 'WrongPassword999!');

        $this->assertFalse($result, 'login() must return false when the password is incorrect.');
        $this->assertNoSession();
    }

    /**
     * login() returns false and creates no session for a non-existent username.
     *
     * Validates: Requirements 1.4
     */
    public function testLoginFailsForNonExistentUsername(): void
    {
        // This username is never inserted into the DB
        $result = login('auth_unit_ghost_' . bin2hex(random_bytes(8)), 'AnyPassword!');

        $this->assertFalse($result, 'login() must return false for a username that does not exist.');
        $this->assertNoSession();
    }

    /**
     * login() returns false when the password differs by a single character (near-miss).
     *
     * Validates: Requirements 1.4
     */
    public function testLoginFailsWithNearMissPassword(): void
    {
        $username = 'auth_unit_nearmiss_' . bin2hex(random_bytes(4));
        $password = 'ExactPassword!42';
        $this->insertUser($username, $password, 'student', 'active');

        // Change the last character to produce a near-miss
        $nearMiss = substr($password, 0, -1) . 'X';

        $result = login($username, $nearMiss);

        $this->assertFalse($result, 'login() must return false for a near-miss (one character off) password.');
        $this->assertNoSession();
    }

    // -------------------------------------------------------------------------
    // login() — inactive account
    // -------------------------------------------------------------------------

    /**
     * login() returns false and creates no session for an inactive student account,
     * even when the credentials are correct.
     *
     * Validates: Requirements 10.5, 10.6
     */
    public function testLoginFailsForInactiveStudentAccount(): void
    {
        $username = 'auth_unit_inactive_s_' . bin2hex(random_bytes(4));
        $password = 'CorrectPassword123!';
        $this->insertUser($username, $password, 'student', 'inactive');

        $result = login($username, $password);

        $this->assertFalse($result, 'login() must return false for an inactive student account.');
        $this->assertNoSession();
    }

    /**
     * login() returns false and creates no session for an inactive teacher account,
     * even when the credentials are correct.
     *
     * Validates: Requirements 10.5, 10.6
     */
    public function testLoginFailsForInactiveTeacherAccount(): void
    {
        $username = 'auth_unit_inactive_t_' . bin2hex(random_bytes(4));
        $password = 'TeacherPass!99';
        $this->insertUser($username, $password, 'teacher', 'inactive');

        $result = login($username, $password);

        $this->assertFalse($result, 'login() must return false for an inactive teacher account.');
        $this->assertNoSession();
    }

    /**
     * login() returns false and creates no session for an inactive admin account,
     * even when the credentials are correct.
     *
     * Validates: Requirements 10.5, 10.6
     */
    public function testLoginFailsForInactiveAdminAccount(): void
    {
        $username = 'auth_unit_inactive_a_' . bin2hex(random_bytes(4));
        $password = 'AdminSecure@2024';
        $this->insertUser($username, $password, 'admin', 'inactive');

        $result = login($username, $password);

        $this->assertFalse($result, 'login() must return false for an inactive admin account.');
        $this->assertNoSession();
    }

    // -------------------------------------------------------------------------
    // require_role() — matching role (passes through)
    // -------------------------------------------------------------------------

    /**
     * require_role() does NOT trigger a 403 when the session role is in the allowed list.
     *
     * A student accessing a student-only page should pass through.
     *
     * Validates: Requirements 1.2, 1.3
     */
    public function testRequireRolePassesWhenRoleMatches(): void
    {
        $_SESSION['role'] = 'student';

        $would403 = $this->requireRoleWould403(['student']);

        $this->assertFalse(
            $would403,
            'require_role() must NOT trigger a 403 when the session role is in the allowed list.'
        );
    }

    /**
     * require_role() does NOT trigger a 403 when the session role is one of several allowed roles.
     *
     * A teacher accessing a page open to both teachers and admins should pass through.
     *
     * Validates: Requirements 1.2, 1.3
     */
    public function testRequireRolePassesWhenRoleIsOneOfMultipleAllowed(): void
    {
        $_SESSION['role'] = 'teacher';

        $would403 = $this->requireRoleWould403(['teacher', 'admin']);

        $this->assertFalse(
            $would403,
            'require_role() must NOT trigger a 403 when the session role is one of several allowed roles.'
        );
    }

    /**
     * require_role() does NOT trigger a 403 when all three roles are allowed.
     *
     * Validates: Requirements 1.2, 1.3
     */
    public function testRequireRolePassesWhenAllRolesAreAllowed(): void
    {
        $_SESSION['role'] = 'admin';

        $would403 = $this->requireRoleWould403(['student', 'teacher', 'admin']);

        $this->assertFalse(
            $would403,
            'require_role() must NOT trigger a 403 when all roles are in the allowed list.'
        );
    }

    // -------------------------------------------------------------------------
    // require_role() — non-matching role (403 guard fires)
    // -------------------------------------------------------------------------

    /**
     * require_role() triggers a 403 when a student tries to access a teacher-only page.
     *
     * Validates: Requirements 2.4
     */
    public function testRequireRoleTriggers403WhenStudentAccessesTeacherPage(): void
    {
        $_SESSION['role'] = 'student';

        $would403 = $this->requireRoleWould403(['teacher']);

        $this->assertTrue(
            $would403,
            'require_role() must trigger a 403 when a student tries to access a teacher-only page.'
        );
    }

    /**
     * require_role() triggers a 403 when a student tries to access an admin-only page.
     *
     * Validates: Requirements 2.4
     */
    public function testRequireRoleTriggers403WhenStudentAccessesAdminPage(): void
    {
        $_SESSION['role'] = 'student';

        $would403 = $this->requireRoleWould403(['admin']);

        $this->assertTrue(
            $would403,
            'require_role() must trigger a 403 when a student tries to access an admin-only page.'
        );
    }

    /**
     * require_role() triggers a 403 when a teacher tries to access an admin-only page.
     *
     * Validates: Requirements 2.5
     */
    public function testRequireRoleTriggers403WhenTeacherAccessesAdminPage(): void
    {
        $_SESSION['role'] = 'teacher';

        $would403 = $this->requireRoleWould403(['admin']);

        $this->assertTrue(
            $would403,
            'require_role() must trigger a 403 when a teacher tries to access an admin-only page.'
        );
    }

    /**
     * require_role() triggers a 403 when a student tries to access a page for teachers and admins.
     *
     * Validates: Requirements 2.4
     */
    public function testRequireRoleTriggers403WhenStudentAccessesTeacherOrAdminPage(): void
    {
        $_SESSION['role'] = 'student';

        $would403 = $this->requireRoleWould403(['teacher', 'admin']);

        $this->assertTrue(
            $would403,
            'require_role() must trigger a 403 when a student tries to access a teacher/admin page.'
        );
    }

    /**
     * require_role() triggers a 403 when the session has no role set (unauthenticated).
     *
     * Validates: Requirements 2.4, 2.5
     */
    public function testRequireRoleTriggers403WhenNoRoleInSession(): void
    {
        // No role set — simulates an unauthenticated or partially-initialised session
        unset($_SESSION['role']);

        $would403 = $this->requireRoleWould403(['student']);

        $this->assertTrue(
            $would403,
            'require_role() must trigger a 403 when no role is present in the session.'
        );
    }
}
