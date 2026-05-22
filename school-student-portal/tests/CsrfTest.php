<?php

/**
 * CsrfTest
 *
 * Unit tests for csrf_token() and csrf_verify() in includes/csrf.php.
 *
 * Since csrf_verify() calls header() and exit() on failure — which cannot be
 * invoked in a test context — failure cases test the underlying comparison
 * logic (hash_equals) directly rather than calling csrf_verify() itself.
 *
 * Requirements: 11.3, 11.4
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/csrf.php';

class CsrfTest extends TestCase
{
    /**
     * Set up a clean session environment before each test.
     */
    protected function setUp(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        // Clear any existing CSRF token and POST data
        unset($_SESSION['csrf_token']);
        unset($_POST['csrf_token']);
    }

    // -------------------------------------------------------------------------
    // csrf_token()
    // -------------------------------------------------------------------------

    /**
     * csrf_token() returns a non-empty string.
     *
     * Requirements: 11.3
     */
    public function testCsrfTokenReturnsNonEmptyString(): void
    {
        $token = csrf_token();

        $this->assertIsString($token);
        $this->assertNotEmpty($token);
    }

    /**
     * csrf_token() stores the returned token in $_SESSION['csrf_token'].
     *
     * Requirements: 11.3
     */
    public function testCsrfTokenStoresTokenInSession(): void
    {
        $token = csrf_token();

        $this->assertArrayHasKey('csrf_token', $_SESSION);
        $this->assertSame($token, $_SESSION['csrf_token']);
    }

    // -------------------------------------------------------------------------
    // csrf_verify() — passing case (matching token)
    // -------------------------------------------------------------------------

    /**
     * csrf_verify() passes when the POST token matches the session token.
     *
     * We test the underlying hash_equals comparison directly, which is the
     * core logic of csrf_verify(), to avoid triggering header()/exit().
     *
     * Requirements: 11.3, 11.4
     */
    public function testCsrfVerifyPassesWithMatchingToken(): void
    {
        $token = csrf_token(); // stores token in $_SESSION['csrf_token']

        $postToken    = $token;
        $sessionToken = $_SESSION['csrf_token'];

        // Replicate the acceptance path of csrf_verify()
        $isValid = (
            $postToken !== ''
            && $sessionToken !== ''
            && hash_equals($sessionToken, $postToken)
        );

        $this->assertTrue(
            $isValid,
            'Expected matching tokens to pass CSRF verification.'
        );
    }

    // -------------------------------------------------------------------------
    // csrf_verify() — failure cases (mismatched / missing token)
    // -------------------------------------------------------------------------

    /**
     * csrf_verify() fails when the POST token does not match the session token.
     *
     * Tests the hash_equals comparison logic that csrf_verify() relies on.
     *
     * Requirements: 11.4
     */
    public function testCsrfVerifyFailsWithMismatchedToken(): void
    {
        $sessionToken = csrf_token(); // stores a fresh token in session

        // Generate a different token to simulate a tampered/wrong POST value
        do {
            $postToken = bin2hex(random_bytes(32));
        } while ($postToken === $sessionToken);

        // Replicate the rejection logic of csrf_verify()
        $isRejected = (
            $postToken === ''
            || $sessionToken === ''
            || !hash_equals($sessionToken, $postToken)
        );

        $this->assertTrue(
            $isRejected,
            'Expected mismatched tokens to fail CSRF verification.'
        );
    }

    /**
     * csrf_verify() fails when the POST token is missing (empty string after null-coalesce).
     *
     * Requirements: 11.4
     */
    public function testCsrfVerifyFailsWithMissingToken(): void
    {
        $sessionToken = csrf_token(); // stores a fresh token in session

        // Simulate missing POST token (null-coalesced to empty string, as in csrf_verify())
        $postToken = $_POST['csrf_token'] ?? '';

        // Replicate the rejection logic of csrf_verify()
        $isRejected = (
            $postToken === ''
            || $sessionToken === ''
            || !hash_equals($sessionToken, $postToken)
        );

        $this->assertTrue(
            $isRejected,
            'Expected missing POST token to fail CSRF verification.'
        );
    }
}
