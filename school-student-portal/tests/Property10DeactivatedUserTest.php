<?php

/**
 * Property 10: Deactivated user login rejection
 *
 * For any user account with status = 'inactive', a login attempt with correct
 * credentials should be rejected (login() returns false) and no session should
 * be created.
 *
 * This test inserts users with status='inactive' and verifies that even when
 * the username and password are correct, the Authenticator refuses to create
 * a session because the account is deactivated.
 *
 * Validates: Requirements 10.5, 10.6
 * Tag: Feature: school-student-portal, Property 10: Deactivated user login rejection
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/auth.php';

class Property10DeactivatedUserTest extends TestCase
{
    /** @var \PDO */
    private \PDO $db;

    /** @var list<string> Usernames inserted during the test run, for cleanup */
    private array $insertedUsernames = [];

    /**
     * Set up a clean session environment and grab the DB connection before each test.
     */
    protected function setUp(): void
    {
        // Ensure a session is active so login() can write to $_SESSION
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        // Clear any leftover session data from a previous iteration
        $_SESSION = [];

        $this->db = get_db();
        $this->insertedUsernames = [];
    }

    /**
     * Remove all test users inserted during the test run.
     */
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
     * Generate a random username that is unlikely to collide with real data.
     * Format: "pbt10_" + 12 random hex characters.
     */
    private function generateUsername(): string
    {
        return 'pbt10_' . bin2hex(random_bytes(6));
    }

    /**
     * Generate a random plain-text password (16–32 printable ASCII characters).
     */
    private function generatePassword(): string
    {
        $length = random_int(16, 32);
        $chars  = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*';
        $password = '';
        for ($i = 0; $i < $length; $i++) {
            $password .= $chars[random_int(0, strlen($chars) - 1)];
        }
        return $password;
    }

    /**
     * Insert a test user into the database with a bcrypt-hashed password and
     * status='inactive', simulating a deactivated account.
     *
     * @param string $username
     * @param string $plainPassword
     * @param string $role  One of 'student', 'teacher', 'admin'
     */
    private function insertInactiveTestUser(string $username, string $plainPassword, string $role = 'student'): void
    {
        $hash = password_hash($plainPassword, PASSWORD_BCRYPT);

        $stmt = $this->db->prepare(
            'INSERT INTO users (username, password_hash, full_name, role, status)
             VALUES (:username, :password_hash, :full_name, :role, :status)'
        );
        $stmt->execute([
            ':username'      => $username,
            ':password_hash' => $hash,
            ':full_name'     => 'PBT10 Inactive Test User',
            ':role'          => $role,
            ':status'        => 'inactive',
        ]);

        // Track for cleanup
        $this->insertedUsernames[] = $username;
    }

    /**
     * Assert that no session was created (neither user_id nor role is set).
     */
    private function assertNoSessionCreated(int $iteration): void
    {
        $this->assertEmpty(
            $_SESSION['user_id'] ?? null,
            sprintf(
                'Iteration %d: $_SESSION[\'user_id\'] must NOT be set after a failed login ' .
                'for an inactive account.',
                $iteration
            )
        );

        $this->assertEmpty(
            $_SESSION['role'] ?? null,
            sprintf(
                'Iteration %d: $_SESSION[\'role\'] must NOT be set after a failed login ' .
                'for an inactive account.',
                $iteration
            )
        );
    }

    // -------------------------------------------------------------------------
    // Property 10: Deactivated user login rejection (100 iterations)
    // -------------------------------------------------------------------------

    /**
     * Property 10: Deactivated user login rejection
     *
     * Runs 100 iterations. Each iteration:
     *   1. Generates a random username, password, and role.
     *   2. Inserts a user with status='inactive' and a bcrypt-hashed password.
     *   3. Calls login() with the correct credentials (username + plain password).
     *      - Asserts login() returns false (deactivated account must be rejected).
     *      - Asserts $_SESSION['user_id'] is NOT set (no session created).
     *      - Asserts $_SESSION['role'] is NOT set (no session created).
     *   4. Cleans up the inserted user.
     *
     * Validates: Requirements 10.5, 10.6
     * Tag: Feature: school-student-portal, Property 10: Deactivated user login rejection
     */
    public function testDeactivatedUserLoginIsRejected(): void
    {
        $iterations = 100;
        $roles = ['student', 'teacher', 'admin'];

        for ($i = 0; $i < $iterations; $i++) {
            $username = $this->generateUsername();
            $password = $this->generatePassword();
            $role     = $roles[array_rand($roles)];

            // --- Step 1: Insert an inactive user with correct credentials ---
            $this->insertInactiveTestUser($username, $password, $role);

            // --- Step 2: Ensure session is clean before login attempt ---
            if (session_status() === PHP_SESSION_NONE) {
                session_start();
            }
            $_SESSION = [];

            // --- Step 3: Attempt login with correct credentials ---
            $loginResult = login($username, $password);

            $this->assertFalse(
                $loginResult,
                sprintf(
                    'Iteration %d: login() must return false for an inactive account ' .
                    'even when credentials are correct. Username: %s, Role: %s',
                    $i + 1,
                    $username,
                    $role
                )
            );

            // --- Step 4: Assert no session was created ---
            $this->assertNoSessionCreated($i + 1);

            // --- Step 5: Clean up this iteration's user immediately ---
            $stmt = $this->db->prepare('DELETE FROM users WHERE username = :username');
            $stmt->execute([':username' => $username]);
            // Remove from the tracked list so tearDown() doesn't try again
            $this->insertedUsernames = array_filter(
                $this->insertedUsernames,
                fn($u) => $u !== $username
            );
        }

        // Confirm all 100 iterations ran
        $this->addToAssertionCount(1);
    }
}
