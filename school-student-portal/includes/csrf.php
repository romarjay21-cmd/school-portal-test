<?php

/**
 * CSRF Helper
 *
 * Provides CSRF token generation and verification for all state-changing forms.
 * Requirements: 11.3, 11.4
 */

/**
 * Generate a cryptographically random CSRF token, store it in the session,
 * and return it for embedding in HTML forms.
 *
 * Starts the session if it is not already active.
 *
 * @return string The CSRF token (64-character hex string)
 */
function csrf_token(): string
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $token = bin2hex(random_bytes(32));
    $_SESSION['csrf_token'] = $token;

    return $token;
}

/**
 * Verify the CSRF token submitted via POST against the token stored in the session.
 *
 * Uses hash_equals() for timing-safe comparison to prevent timing attacks.
 * On mismatch or missing token, sets a session error message and redirects
 * to the referring page (or index.php as a fallback). Does not exit directly.
 *
 * @return void
 */
function csrf_verify(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $post_token    = $_POST['csrf_token'] ?? '';
    $session_token = $_SESSION['csrf_token'] ?? '';

    // Reject if either token is empty or they do not match
    if (
        $post_token === ''
        || $session_token === ''
        || !hash_equals($session_token, $post_token)
    ) {
        $_SESSION['error'] = 'Invalid request';
        $redirect = $_SERVER['HTTP_REFERER'] ?? 'index.php';
        header('Location: ' . $redirect);
        exit();
    }
}
