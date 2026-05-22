<?php
/**
 * 403 Access Denied page.
 *
 * Displayed when require_role() determines the current user's role is not
 * permitted to access the requested resource.  Sets HTTP 403 if not already
 * set, then renders a styled "Access Denied" page with a link back to the
 * user's own dashboard (or to the login page if not authenticated).
 *
 * Requirements: 2.4, 2.5
 */

// ROOT may already be defined by the page that included this file via
// require_role().  If not (e.g. direct access), define it here.
if (!defined('ROOT')) {
    define('ROOT', __DIR__);
}

// Include auth helpers so we can call current_role() to build the back-link.
// Guard against double-inclusion in case auth.php already loaded this file.
if (!function_exists('current_role')) {
    require_once ROOT . '/includes/auth.php';
}

// Set 403 status code only if headers have not been sent yet and the response
// code is not already 403 (require_role() sets it before including this file).
if (!headers_sent() && http_response_code() !== 403) {
    http_response_code(403);
}

// Determine the back-link destination based on the current user's role.
$role = current_role();

$dashboard_links = [
    'student' => '/student/dashboard.php',
    'teacher' => '/teacher/dashboard.php',
    'admin'   => '/admin/dashboard.php',
];

if (isset($dashboard_links[$role])) {
    $back_href  = htmlspecialchars($dashboard_links[$role], ENT_QUOTES, 'UTF-8');
    $back_label = 'Go to my Dashboard';
} else {
    // Not logged in or unknown role — send to login page.
    $back_href  = '/index.php';
    $back_label = 'Go to Login';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>403 Access Denied — School Student Portal</title>
    <link rel="stylesheet" href="/assets/css/main.css">
    <link rel="stylesheet" href="/assets/css/animations.css">
</head>
<body>
<main class="error-page" id="main-content">
    <div class="error-page__inner">

        <!-- Large 403 status code -->
        <p class="error-page__code" aria-hidden="true">403</p>

        <!-- Heading -->
        <h1 class="error-page__title">Access Denied</h1>

        <!-- Explanation -->
        <p class="error-page__message">
            You don't have permission to view this page.
            <?php if ($role !== ''): ?>
                Your current role (<strong><?= htmlspecialchars($role, ENT_QUOTES, 'UTF-8') ?></strong>)
                is not authorised to access this resource.
            <?php else: ?>
                Please log in with an account that has the required permissions.
            <?php endif; ?>
        </p>

        <!-- Back link -->
        <a href="<?= $back_href ?>" class="btn btn-primary">
            <?= htmlspecialchars($back_label, ENT_QUOTES, 'UTF-8') ?>
        </a>

    </div>
</main>
</body>
</html>
