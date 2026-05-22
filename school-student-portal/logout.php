<?php
/**
 * Logout endpoint — destroys the current session and redirects to the login page.
 *
 * Works whether the app is hosted at the web root (http://localhost/)
 * or in a subdirectory (http://localhost/school-student-portal/).
 *
 * Requirements: 1.6
 */

require_once __DIR__ . '/includes/auth.php';

// Build the URL to index.php relative to this file's location in the server.
// dirname($_SERVER['SCRIPT_NAME']) gives the directory of logout.php,
// which is the project root — so index.php is right next to it.
$script_dir = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
$login_url  = ($script_dir === '' || $script_dir === '.') ? '/index.php' : $script_dir . '/index.php';

logout($login_url);
