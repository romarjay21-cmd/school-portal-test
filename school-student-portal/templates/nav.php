<?php
/**
 * Role-appropriate navigation template.
 *
 * Renders navigation links based on the current user's role as returned by
 * current_role().  Includes a logout link for all authenticated roles.
 *
 * Requires auth.php to have been included (and session started) before this
 * template is rendered.
 *
 * Requirements: 2.1, 2.2, 2.3
 */

// BASE_URL must already be defined by header.php (included before nav.php).
if (!defined('BASE_URL')) {
    define('BASE_URL', '');
}

$role = current_role();

// Build the nav link list for the current role.
// Each entry: ['label' => string, 'href' => string]
$nav_links = [];

switch ($role) {
    case 'student':
        // Requirement 2.1 — student-facing features
        $nav_links = [
            ['label' => 'Dashboard',     'href' => BASE_URL . 'student/dashboard.php'],
            ['label' => 'Grades',        'href' => BASE_URL . 'student/grades.php'],
            ['label' => 'Attendance',    'href' => BASE_URL . 'student/attendance.php'],
            ['label' => 'Schedule',      'href' => BASE_URL . 'student/schedule.php'],
            ['label' => 'Announcements', 'href' => BASE_URL . 'student/announcements.php'],
        ];
        break;

    case 'teacher':
        // Requirement 2.2 — teacher-facing features
        $nav_links = [
            ['label' => 'Dashboard',          'href' => BASE_URL . 'teacher/dashboard.php'],
            ['label' => 'Grade Management',   'href' => BASE_URL . 'teacher/grades.php'],
            ['label' => 'Attendance Marking', 'href' => BASE_URL . 'teacher/attendance.php'],
            ['label' => 'Announcements',      'href' => BASE_URL . 'teacher/announcements.php'],
        ];
        break;

    case 'admin':
        // Requirement 2.3 — admin-facing features
        $nav_links = [
            ['label' => 'Dashboard',       'href' => BASE_URL . 'admin/dashboard.php'],
            ['label' => 'User Management', 'href' => BASE_URL . 'admin/users.php'],
            ['label' => 'Announcements',   'href' => BASE_URL . 'admin/announcements.php'],
        ];
        break;

    default:
        // Unauthenticated or unknown role — render no role-specific links.
        $nav_links = [];
        break;
}

// Determine the active page for aria-current support.
$current_script = basename($_SERVER['SCRIPT_FILENAME'] ?? '');
$current_dir    = basename(dirname($_SERVER['SCRIPT_FILENAME'] ?? ''));
?>
<nav class="site-nav" aria-label="Main navigation">
    <div class="nav-brand">
        <span class="nav-brand__text">School Portal</span>
    </div>

    <ul class="nav-links" role="list">
        <?php foreach ($nav_links as $link):
            $href_parts   = explode('/', $link['href']);
            $link_file    = end($href_parts);
            $link_dir     = count($href_parts) >= 2 ? $href_parts[count($href_parts) - 2] : '';
            $is_active    = ($link_file === $current_script && $link_dir === $current_dir);
        ?>
        <li class="nav-links__item">
            <a
                href="<?= htmlspecialchars($link['href'], ENT_QUOTES, 'UTF-8') ?>"
                class="nav-links__anchor<?= $is_active ? ' nav-links__anchor--active' : '' ?>"
                <?= $is_active ? 'aria-current="page"' : '' ?>
            >
                <?= htmlspecialchars($link['label'], ENT_QUOTES, 'UTF-8') ?>
            </a>
        </li>
        <?php endforeach; ?>
    </ul>

    <div class="nav-actions">
        <a href="<?= htmlspecialchars(BASE_URL . 'logout.php', ENT_QUOTES, 'UTF-8') ?>" class="nav-logout">
            Logout
        </a>
    </div>
</nav>
