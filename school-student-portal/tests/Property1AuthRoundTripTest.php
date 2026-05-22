<?php

/**
 * Property 1: Authentication round-trip
 *
 * For any valid username and correct password, calling login() should return
 * true and establish a session; subsequently destroying that session should
 * leave no valid session so that require_auth() would redirect rather than pass.
 *
 * Since logout() and require_auth() call header() and exit() — which cannot be
 * invoked in a test context — this test validates the underlying logic directly:
 *   - login() returns true and sets $_SESSION['user_id'] and $_SESSION['role']
 *   - After session destruction (simulating logout()), $_SESSION['user_id'] is gone
 *   - The guard condition used by require_auth() (empty($_SESSION['user_id']))
 *     evaluates to true, confirming a redirect would occur
 *
 * Validates: Requirements 1.2, 1.3, 1.6
 * Tag: Feature: school-student-portal, Property 1: Authentication round-trip
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/auth.php';

class Property1AuthRoundTripTest extends TestCase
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
     * Format: "pbt1_" + 12 random hex characters.
     */
    private function generateUsername(): string
    {
        return 'pbt1_' . bin2hex(random_bytes(6));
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
     * Insert a test user into the database with a bcrypt-hashed password.
     * The user is marked 'active' so login() will accept it.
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
            ':full_name'     => 'PBT Test User',
            ':role'          => $role,
            ':status'        => 'active',
        ]);

        // Track for cleanup
        $this->insertedUsernames[] = $username;
    }

    /**
     * Simulate what logout() does — clear the session and destroy it — without
     * triggering the header()/exit() side-effects that are incompatible with
     * the test runner.
     */
    private function simulateLogout(): void
    {
        // Replicate the body of logout() up to (but not including) header()/exit()
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }

        session_destroy();
    }

    /**
     * Return true if require_auth() would redirect (i.e., no valid session).
     *
     * require_auth() redirects when empty($_SESSION['user_id']) is true.
     * We test this condition directly to avoid triggering header()/exit().
     */
    private function requireAuthWouldRedirect(): bool
    {
        return empty($_SESSION['user_id']);
    }

    // -------------------------------------------------------------------------
    // Property 1: Authentication round-trip (100 iterations)
    // -------------------------------------------------------------------------

    /**
     * Property 1: Authentication round-trip
     *
     * Runs 100 iterations. Each iteration:
     *   1. Generates a random username and password.
     *   2. Inserts an active user with a bcrypt-hashed password into the DB.
     *   3. Calls login() with the correct credentials.
     *      - Asserts login() returns true.
     *      - Asserts $_SESSION['user_id'] is set (session established).
     *      - Asserts $_SESSION['role'] is set.
     *   4. Simulates logout() (session destruction without header()/exit()).
     *      - Asserts $_SESSION['user_id'] is no longer set.
     *   5. Asserts that require_auth() would redirect (session is invalid).
     *   6. Cleans up the inserted user.
     *
     * Validates: Requirements 1.2, 1.3, 1.6
     * Tag: Feature: school-student-portal, Property 1: Authentication round-trip
     */
    public function testAuthenticationRoundTrip(): void
    {
        $iterations = 100;
        $roles = ['student', 'teacher', 'admin'];

        for ($i = 0; $i < $iterations; $i++) {
            $username = $this->generateUsername();
            $password = $this->generatePassword();
            $role     = $roles[array_rand($roles)];

            // --- Step 1: Insert the user ---
            $this->insertTestUser($username, $password, $role);

            // --- Step 2: Ensure session is clean before login ---
            // Re-start session if it was destroyed in the previous iteration
            if (session_status() === PHP_SESSION_NONE) {
                session_start();
            }
            $_SESSION = [];

            // --- Step 3: Login with correct credentials ---
            $loginResult = login($username, $password);

            $this->assertTrue(
                $loginResult,
                sprintf(
                    'Iteration %d: login() should return true for valid credentials. ' .
                    'Username: %s',
                    $i + 1,
                    $username
                )
            );

            $this->assertNotEmpty(
                $_SESSION['user_id'] ?? null,
                sprintf(
                    'Iteration %d: $_SESSION[\'user_id\'] should be set after successful login. ' .
                    'Username: %s',
                    $i + 1,
                    $username
                )
            );

            $this->assertNotEmpty(
                $_SESSION['role'] ?? null,
                sprintf(
                    'Iteration %d: $_SESSION[\'role\'] should be set after successful login. ' .
                    'Username: %s, Role: %s',
                    $i + 1,
                    $username,
                    $role
                )
            );

            $this->assertSame(
                $role,
                $_SESSION['role'] ?? null,
                sprintf(
                    'Iteration %d: $_SESSION[\'role\'] should match the user\'s role. ' .
                    'Expected: %s, Got: %s',
                    $i + 1,
                    $role,
                    $_SESSION['role'] ?? 'null'
                )
            );

            // --- Step 4: Simulate logout (session destruction) ---
            $this->simulateLogout();

            $this->assertEmpty(
                $_SESSION['user_id'] ?? null,
                sprintf(
                    'Iteration %d: $_SESSION[\'user_id\'] should be cleared after logout. ' .
                    'Username: %s',
                    $i + 1,
                    $username
                )
            );

            // --- Step 5: Confirm require_auth() would redirect ---
            $wouldRedirect = $this->requireAuthWouldRedirect();

            $this->assertTrue(
                $wouldRedirect,
                sprintf(
                    'Iteration %d: require_auth() should redirect after logout ' .
                    '(empty($_SESSION[\'user_id\']) must be true). Username: %s',
                    $i + 1,
                    $username
                )
            );

            // --- Step 6: Clean up this iteration's user immediately ---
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
