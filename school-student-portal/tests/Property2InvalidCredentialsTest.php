<?php

/**
 * Property 2: Invalid credentials are rejected
 *
 * For any username/password pair where the password does not match the stored
 * hash, login() should return false and no session should be created.
 *
 * This test covers three distinct invalid-credential scenarios:
 *   (a) Correct username, wrong password (password mismatch)
 *   (b) Non-existent username (user not in DB)
 *   (c) Correct username and password but with a deliberately mutated password
 *       (single character changed) to ensure even near-matches are rejected
 *
 * Validates: Requirements 1.4
 * Tag: Feature: school-student-portal, Property 2: Invalid credentials are rejected
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/auth.php';

class Property2InvalidCredentialsTest extends TestCase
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
     * Format: "pbt2_" + 12 random hex characters.
     */
    private function generateUsername(): string
    {
        return 'pbt2_' . bin2hex(random_bytes(6));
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
     * Generate a wrong password that is guaranteed to differ from $correctPassword.
     *
     * Strategy: generate a fresh random password and verify it differs. In the
     * astronomically unlikely event of a collision, regenerate.
     */
    private function generateWrongPassword(string $correctPassword): string
    {
        do {
            $wrong = $this->generatePassword();
        } while ($wrong === $correctPassword);

        return $wrong;
    }

    /**
     * Mutate a password by flipping one character so it is guaranteed to differ
     * from the original while remaining a plausible-looking string.
     *
     * This simulates a "near-miss" attack (e.g., one character off).
     */
    private function mutatePasword(string $password): string
    {
        $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*';
        $pos   = random_int(0, strlen($password) - 1);
        $original = $password[$pos];

        // Pick a different character at the chosen position
        do {
            $replacement = $chars[random_int(0, strlen($chars) - 1)];
        } while ($replacement === $original);

        return substr_replace($password, $replacement, $pos, 1);
    }

    /**
     * Insert a test user into the database with a bcrypt-hashed password.
     * The user is marked 'active' so that only the password mismatch causes rejection.
     *
     * @param string $username
     * @param string $plainPassword
     * @param string $role  One of 'student', 'teacher', 'admin'
     */
    private function insertTestUser(string $username, string $plainPassword, string $role = 'student'): void
    {
        $hash = password_hash($plainPassword, PASSWORD_BCRYPT);

        $stmt = $this->db->prepare(
            'INSERT INTO users (username, password_hash, full_name, role, status)
             VALUES (:username, :password_hash, :full_name, :role, :status)'
        );
        $stmt->execute([
            ':username'      => $username,
            ':password_hash' => $hash,
            ':full_name'     => 'PBT2 Test User',
            ':role'          => $role,
            ':status'        => 'active',
        ]);

        // Track for cleanup
        $this->insertedUsernames[] = $username;
    }

    /**
     * Assert that no session was created (neither user_id nor role is set).
     */
    private function assertNoSessionCreated(int $iteration, string $scenario): void
    {
        $this->assertEmpty(
            $_SESSION['user_id'] ?? null,
            sprintf(
                'Iteration %d (%s): $_SESSION[\'user_id\'] must NOT be set after a failed login.',
                $iteration,
                $scenario
            )
        );

        $this->assertEmpty(
            $_SESSION['role'] ?? null,
            sprintf(
                'Iteration %d (%s): $_SESSION[\'role\'] must NOT be set after a failed login.',
                $iteration,
                $scenario
            )
        );
    }

    // -------------------------------------------------------------------------
    // Property 2: Invalid credentials are rejected (100+ iterations)
    // -------------------------------------------------------------------------

    /**
     * Property 2: Invalid credentials are rejected
     *
     * Runs 100 iterations. Each iteration exercises three scenarios:
     *
     *   Scenario A — Correct username, completely wrong password
     *     1. Generate a random username and correct password.
     *     2. Insert an active user with the correct password hash.
     *     3. Generate a different random password (guaranteed ≠ correct).
     *     4. Call login() with the correct username but the wrong password.
     *        - Assert login() returns false.
     *        - Assert no session keys are set.
     *
     *   Scenario B — Non-existent username
     *     1. Generate a username that was never inserted into the DB.
     *     2. Call login() with that username and any password.
     *        - Assert login() returns false.
     *        - Assert no session keys are set.
     *
     *   Scenario C — Correct username, mutated (near-miss) password
     *     1. Reuse the user from Scenario A.
     *     2. Mutate the correct password by changing exactly one character.
     *     3. Call login() with the correct username but the mutated password.
     *        - Assert login() returns false.
     *        - Assert no session keys are set.
     *
     * Validates: Requirements 1.4
     * Tag: Feature: school-student-portal, Property 2: Invalid credentials are rejected
     */
    public function testInvalidCredentialsAreRejected(): void
    {
        $iterations = 100;
        $roles = ['student', 'teacher', 'admin'];

        for ($i = 0; $i < $iterations; $i++) {
            $username      = $this->generateUsername();
            $correctPw     = $this->generatePassword();
            $role          = $roles[array_rand($roles)];

            // Insert the user so Scenarios A and C have a real DB record to hit
            $this->insertTestUser($username, $correctPw, $role);

            // ------------------------------------------------------------------
            // Scenario A: Correct username, completely wrong password
            // ------------------------------------------------------------------
            if (session_status() === PHP_SESSION_NONE) {
                session_start();
            }
            $_SESSION = [];

            $wrongPw     = $this->generateWrongPassword($correctPw);
            $loginResult = login($username, $wrongPw);

            $this->assertFalse(
                $loginResult,
                sprintf(
                    'Iteration %d (Scenario A): login() must return false for a wrong password. ' .
                    'Username: %s',
                    $i + 1,
                    $username
                )
            );
            $this->assertNoSessionCreated($i + 1, 'Scenario A — wrong password');

            // ------------------------------------------------------------------
            // Scenario B: Non-existent username
            // ------------------------------------------------------------------
            if (session_status() === PHP_SESSION_NONE) {
                session_start();
            }
            $_SESSION = [];

            $nonExistentUsername = $this->generateUsername(); // never inserted
            $anyPassword         = $this->generatePassword();
            $loginResult         = login($nonExistentUsername, $anyPassword);

            $this->assertFalse(
                $loginResult,
                sprintf(
                    'Iteration %d (Scenario B): login() must return false for a non-existent username. ' .
                    'Username: %s',
                    $i + 1,
                    $nonExistentUsername
                )
            );
            $this->assertNoSessionCreated($i + 1, 'Scenario B — non-existent username');

            // ------------------------------------------------------------------
            // Scenario C: Correct username, mutated (near-miss) password
            // ------------------------------------------------------------------
            if (session_status() === PHP_SESSION_NONE) {
                session_start();
            }
            $_SESSION = [];

            $mutatedPw   = $this->mutatePasword($correctPw);
            $loginResult = login($username, $mutatedPw);

            $this->assertFalse(
                $loginResult,
                sprintf(
                    'Iteration %d (Scenario C): login() must return false for a near-miss (mutated) password. ' .
                    'Username: %s',
                    $i + 1,
                    $username
                )
            );
            $this->assertNoSessionCreated($i + 1, 'Scenario C — mutated password');

            // Clean up this iteration's user immediately
            $stmt = $this->db->prepare('DELETE FROM users WHERE username = :username');
            $stmt->execute([':username' => $username]);
            $this->insertedUsernames = array_filter(
                $this->insertedUsernames,
                fn($u) => $u !== $username
            );
        }

        // Confirm all 100 iterations ran
        $this->addToAssertionCount(1);
    }
}
