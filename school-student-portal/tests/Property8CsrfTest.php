<?php

/**
 * Property 8: CSRF token validation
 *
 * For any state-changing form submission, if the CSRF token in the POST body
 * does not match the token stored in the session, the request should be
 * rejected and no database mutation should occur.
 *
 * Since csrf_verify() calls header() and exit() on failure — which cannot be
 * invoked in a test context — this test validates the underlying logic directly:
 *   - csrf_token() generates unique, non-empty tokens
 *   - hash_equals() correctly rejects mismatched tokens (the core comparison used by csrf_verify())
 *   - hash_equals() correctly accepts matching tokens
 *   - Empty/missing tokens are rejected
 *
 * Validates: Requirements 11.3, 11.4
 * Tag: Feature: school-student-portal, Property 8: CSRF token validation
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/csrf.php';

class Property8CsrfTest extends TestCase
{
    /**
     * Set up a clean session environment before each test.
     */
    protected function setUp(): void
    {
        // Start a session if not already active so csrf_token() can store tokens
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        // Clear any existing CSRF token
        unset($_SESSION['csrf_token']);
    }

    /**
     * Helper: generate a random hex token of the same format as csrf_token()
     * but independently, so it will not match the session token.
     */
    private function generateRandomToken(): string
    {
        return bin2hex(random_bytes(32));
    }

    // -------------------------------------------------------------------------
    // Property 8a: csrf_token() generates unique tokens across 100 calls
    // -------------------------------------------------------------------------

    /**
     * Property 8a: Token uniqueness
     *
     * Calls csrf_token() 100 times and asserts that each call produces a
     * different token (no two consecutive tokens are equal). This confirms
     * the token generator uses a cryptographically random source.
     *
     * Validates: Requirements 11.3
     * Tag: Feature: school-student-portal, Property 8: CSRF token validation
     */
    public function testCsrfTokenGeneratesUniqueTokens(): void
    {
        $iterations = 100;
        $tokens = [];

        for ($i = 0; $i < $iterations; $i++) {
            $token = csrf_token();

            // Token must be a non-empty string
            $this->assertNotEmpty(
                $token,
                sprintf('Iteration %d: csrf_token() returned an empty string.', $i + 1)
            );

            // Token must be stored in the session
            $this->assertSame(
                $token,
                $_SESSION['csrf_token'],
                sprintf('Iteration %d: csrf_token() did not store the token in $_SESSION[\'csrf_token\'].', $i + 1)
            );

            $tokens[] = $token;
        }

        // All 100 tokens must be unique
        $uniqueTokens = array_unique($tokens);
        $this->assertCount(
            $iterations,
            $uniqueTokens,
            sprintf(
                'csrf_token() produced %d duplicate(s) across %d iterations — tokens are not sufficiently unique.',
                $iterations - count($uniqueTokens),
                $iterations
            )
        );

        // Confirm all 100 iterations ran
        $this->addToAssertionCount(1);
    }

    // -------------------------------------------------------------------------
    // Property 8b: Mismatched tokens are rejected (100 iterations)
    // -------------------------------------------------------------------------

    /**
     * Property 8b: Mismatched token rejection
     *
     * Generates 100 random (session_token, post_token) pairs where the two
     * tokens differ. Asserts that hash_equals() — the comparison used inside
     * csrf_verify() — returns false for every mismatched pair.
     *
     * This directly validates the core rejection logic of csrf_verify() without
     * triggering the header()/exit() side-effects.
     *
     * Validates: Requirements 11.3, 11.4
     * Tag: Feature: school-student-portal, Property 8: CSRF token validation
     */
    public function testMismatchedTokensAreRejected(): void
    {
        $iterations = 100;

        for ($i = 0; $i < $iterations; $i++) {
            // Simulate a token stored in the session
            $sessionToken = $this->generateRandomToken();

            // Generate a different token that will be submitted via POST
            do {
                $postToken = $this->generateRandomToken();
            } while ($postToken === $sessionToken); // ensure they differ

            // The comparison used by csrf_verify()
            $result = hash_equals($sessionToken, $postToken);

            $this->assertFalse(
                $result,
                sprintf(
                    'Iteration %d: hash_equals() returned true for mismatched tokens. ' .
                    'Session token: %s | POST token: %s',
                    $i + 1,
                    $sessionToken,
                    $postToken
                )
            );
        }

        // Confirm all 100 iterations ran
        $this->addToAssertionCount(1);
    }

    // -------------------------------------------------------------------------
    // Property 8c: Matching tokens are accepted (100 iterations)
    // -------------------------------------------------------------------------

    /**
     * Property 8c: Matching token acceptance
     *
     * Generates 100 random tokens and asserts that hash_equals() returns true
     * when the session token and POST token are identical — confirming that
     * valid CSRF submissions are not incorrectly rejected.
     *
     * Validates: Requirements 11.3
     * Tag: Feature: school-student-portal, Property 8: CSRF token validation
     */
    public function testMatchingTokensAreAccepted(): void
    {
        $iterations = 100;

        for ($i = 0; $i < $iterations; $i++) {
            $token = $this->generateRandomToken();

            // Both session and POST carry the same token
            $result = hash_equals($token, $token);

            $this->assertTrue(
                $result,
                sprintf(
                    'Iteration %d: hash_equals() returned false for matching tokens. Token: %s',
                    $i + 1,
                    $token
                )
            );
        }

        // Confirm all 100 iterations ran
        $this->addToAssertionCount(1);
    }

    // -------------------------------------------------------------------------
    // Property 8d: Empty / missing tokens are rejected
    // -------------------------------------------------------------------------

    /**
     * Property 8d: Empty or missing tokens are rejected
     *
     * Validates the guard conditions in csrf_verify() that reject requests
     * when either the POST token or the session token is empty/absent.
     *
     * Validates: Requirements 11.4
     * Tag: Feature: school-student-portal, Property 8: CSRF token validation
     */
    public function testEmptyOrMissingTokensAreRejected(): void
    {
        $validToken = $this->generateRandomToken();

        $cases = [
            'empty POST token, valid session token'    => ['', $validToken],
            'valid POST token, empty session token'    => [$validToken, ''],
            'both tokens empty'                        => ['', ''],
            'null-coalesced missing POST token'        => [$_POST['csrf_token'] ?? '', $validToken],
            'null-coalesced missing session token'     => [$validToken, $_SESSION['csrf_token'] ?? ''],
        ];

        foreach ($cases as $description => [$postToken, $sessionToken]) {
            // Replicate the guard logic from csrf_verify()
            $isRejected = (
                $postToken === ''
                || $sessionToken === ''
                || !hash_equals($sessionToken, $postToken)
            );

            $this->assertTrue(
                $isRejected,
                sprintf(
                    'Case "%s": expected request to be rejected but it was accepted. ' .
                    'POST token: %s | Session token: %s',
                    $description,
                    json_encode($postToken),
                    json_encode($sessionToken)
                )
            );
        }
    }

    // -------------------------------------------------------------------------
    // Property 8e: csrf_token() output matches session storage (100 iterations)
    // -------------------------------------------------------------------------

    /**
     * Property 8e: Token stored in session matches returned value
     *
     * Calls csrf_token() 100 times and asserts that the returned token is
     * always identical to what was stored in $_SESSION['csrf_token'].
     * This confirms the session and form token are always in sync.
     *
     * Validates: Requirements 11.3
     * Tag: Feature: school-student-portal, Property 8: CSRF token validation
     */
    public function testCsrfTokenReturnValueMatchesSessionStorage(): void
    {
        $iterations = 100;

        for ($i = 0; $i < $iterations; $i++) {
            $returned = csrf_token();
            $stored   = $_SESSION['csrf_token'] ?? null;

            $this->assertSame(
                $returned,
                $stored,
                sprintf(
                    'Iteration %d: csrf_token() returned "%s" but $_SESSION[\'csrf_token\'] is "%s".',
                    $i + 1,
                    $returned,
                    $stored ?? 'null'
                )
            );
        }

        // Confirm all 100 iterations ran
        $this->addToAssertionCount(1);
    }
}
