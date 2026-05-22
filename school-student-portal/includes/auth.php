<?php
/**
 * Authentication helpers: login, logout, session guards, and role checks.
 *
 * Requires config/db.php to be available for get_db().
 */

require_once __DIR__ . '/../config/db.php';

// Start session if not already active.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Verify credentials against the database, create a session on success.
 *
 * Fetches the user record by username, verifies the password with
 * password_verify(), and confirms the account status is 'active'.
 * Sets $_SESSION['user_id'] and $_SESSION['role'] on success.
 *
 * @param string $username
 * @param string $password  Plain-text password supplied by the user.
 * @return bool             True on successful authentication, false otherwise.
 */
function login(string $username, string $password): bool
{
    $db = get_db();

    $stmt = $db->prepare(
        'SELECT id, password_hash, role, status FROM users WHERE username = :username LIMIT 1'
    );
    $stmt->execute([':username' => $username]);
    $user = $stmt->fetch();

    if ($user === false) {
        // No matching username — return false without revealing which field failed.
        return false;
    }

    if (!password_verify($password, $user['password_hash'])) {
        return false;
    }

    if ($user['status'] !== 'active') {
        return false;
    }

    // Regenerate session ID to prevent session fixation attacks.
    session_regenerate_id(true);

    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['role']    = $user['role'];

    return true;
}

/**
 * Destroy the current session and redirect the user to the login page.
 *
 * @param string $login_url  URL to redirect to after logout. Defaults to index.php
 *                           relative to the project root.
 * @return void
 */
function logout(string $login_url = ''): void
{
    // Clear all session variables.
    $_SESSION = [];

    // Destroy the session cookie if one exists.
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

    // Redirect to the login page.
    header('Location: ' . ($login_url ?: '/index.php'));
    exit();
}

/**
 * Redirect to the login page if no valid session exists.
 *
 * A valid session requires $_SESSION['user_id'] to be set.
 *
 * @return void
 */
function require_auth(): void
{
    if (empty($_SESSION['user_id'])) {
        // Build a path-relative redirect so it works in any subdirectory.
        $script_dir = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
        $login_url  = ($script_dir === '' || $script_dir === '.') ? '/index.php' : $script_dir . '/index.php';
        header('Location: ' . $login_url);
        exit();
    }
}

/**
 * Return an HTTP 403 response and include the 403 error page if the
 * current session's role is not in the list of allowed roles.
 *
 * @param string[] $allowed_roles  Roles that are permitted to access the page.
 * @return void
 */
function require_role(array $allowed_roles): void
{
    $role = current_role();

    if (!in_array($role, $allowed_roles, true)) {
        http_response_code(403);
        include __DIR__ . '/../403.php';
        exit();
    }
}

/**
 * Return the current user's role from the session.
 *
 * @return string  The role string, or an empty string if not set.
 */
function current_role(): string
{
    return $_SESSION['role'] ?? '';
}

/**
 * Return the current user's ID from the session.
 *
 * @return int  The user ID, or 0 if not set.
 */
function current_user_id(): int
{
    return (int) ($_SESSION['user_id'] ?? 0);
}
