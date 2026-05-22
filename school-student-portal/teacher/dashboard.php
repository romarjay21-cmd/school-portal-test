<?php
/**
 * Teacher Dashboard
 *
 * Displays the teacher's personalised dashboard: full name, current date,
 * a summary of their assigned classes, today's teaching schedule, and
 * recent active announcements.
 *
 * Requirements: 2.2
 */

// ── Bootstrap ────────────────────────────────────────────────────────────────

define('ROOT', dirname(__DIR__));

require_once ROOT . '/includes/auth.php';   // starts session, provides helpers
require_once ROOT . '/config/db.php';

// Requirement 1.7 — redirect unauthenticated users to login
require_auth();

// Requirement 2.5 — return 403 for non-teacher roles
require_role(['teacher']);

// ── Data queries ─────────────────────────────────────────────────────────────

$teacher_id = current_user_id();
$db         = get_db();

// 1. Teacher full name (Requirement 2.2)
$stmt = $db->prepare(
    'SELECT full_name FROM users WHERE id = :id LIMIT 1'
);
$stmt->execute([':id' => $teacher_id]);
$teacher   = $stmt->fetch();
$full_name = $teacher ? htmlspecialchars($teacher['full_name'], ENT_QUOTES, 'UTF-8') : 'Teacher';

// 2. Teacher's classes with enrolled student counts
$stmt = $db->prepare(
    "SELECT c.id,
            c.name,
            c.room_number,
            COUNT(e.student_id) AS student_count
       FROM classes c
       LEFT JOIN enrollments e ON e.class_id = c.id
      WHERE c.teacher_id = :tid
      GROUP BY c.id, c.name, c.room_number
      ORDER BY c.name ASC"
);
$stmt->execute([':tid' => $teacher_id]);
$classes = $stmt->fetchAll();

// 3. Today's teaching schedule for the teacher's classes
$today_name = date('l');   // e.g. "Monday"

$stmt = $db->prepare(
    "SELECT ss.start_time,
            ss.end_time,
            c.id          AS class_id,
            c.name        AS class_name,
            c.room_number,
            COUNT(e.student_id) AS student_count
       FROM schedule_slots ss
       JOIN classes     c  ON c.id = ss.class_id
       LEFT JOIN enrollments e ON e.class_id = c.id
      WHERE ss.day_of_week = :day
        AND c.teacher_id   = :tid
      GROUP BY ss.id, ss.start_time, ss.end_time, c.id, c.name, c.room_number
      ORDER BY ss.start_time ASC"
);
$stmt->execute([':day' => $today_name, ':tid' => $teacher_id]);
$schedule = $stmt->fetchAll();

// 4. Three most recent active announcements (school-wide OR authored by this teacher)
$stmt = $db->prepare(
    "SELECT a.id,
            a.title,
            a.body,
            a.audience,
            a.posted_at,
            u.full_name AS author_name
       FROM announcements a
       JOIN users u ON u.id = a.author_id
      WHERE a.active_status = 'active'
        AND (
              a.audience = 'school'
              OR a.author_id = :tid
            )
      ORDER BY a.posted_at DESC
      LIMIT 3"
);
$stmt->execute([':tid' => $teacher_id]);
$announcements = $stmt->fetchAll();

// ── Page render ───────────────────────────────────────────────────────────────

$page_title = 'Teacher Dashboard';
require_once ROOT . '/templates/header.php';
require_once ROOT . '/templates/nav.php';
?>

<main class="main-content" id="main-content">

    <!-- Welcome banner — Requirement 2.2 -->
    <section class="welcome-banner" aria-label="Welcome">
        <div class="welcome-banner__inner">
            <h1 class="page-title">Welcome back, <?= $full_name ?>!</h1>
            <p class="page-subtitle">
                <time datetime="<?= date('Y-m-d') ?>">
                    <?= htmlspecialchars(date('l, F j, Y'), ENT_QUOTES, 'UTF-8') ?>
                </time>
            </p>
        </div>
    </section>

    <!-- Dashboard grid -->
    <div class="dashboard-grid" style="margin-top: var(--space-8);">

        <!-- ── My Classes summary card ───────────────────────────────────── -->
        <section class="card" aria-labelledby="classes-heading">
            <div class="card-header">
                <h2 class="card-header__title" id="classes-heading">My Classes</h2>
                <a href="<?= htmlspecialchars(BASE_URL . 'teacher/grades.php', ENT_QUOTES, 'UTF-8') ?>"
                   class="btn btn-ghost btn-sm">Grade Management</a>
            </div>
            <div class="card-body">
                <?php if (empty($classes)): ?>
                    <p class="empty-state">No classes assigned yet.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table--hover" aria-label="My classes">
                            <thead>
                                <tr>
                                    <th scope="col">Class Name</th>
                                    <th scope="col">Room</th>
                                    <th scope="col">Students</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($classes as $class): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($class['name'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars($class['room_number'] ?? '—', ENT_QUOTES, 'UTF-8') ?></td>
                                        <td>
                                            <span class="badge badge-active">
                                                <?= (int) $class['student_count'] ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <!-- ── Today's schedule card ─────────────────────────────────────── -->
        <section class="card" aria-labelledby="schedule-heading">
            <div class="card-header">
                <h2 class="card-header__title" id="schedule-heading">
                    Today's Schedule
                    <small style="font-weight: var(--font-normal); color: var(--color-text-muted);">
                        &mdash; <?= htmlspecialchars($today_name, ENT_QUOTES, 'UTF-8') ?>
                    </small>
                </h2>
                <a href="<?= htmlspecialchars(BASE_URL . 'teacher/attendance.php', ENT_QUOTES, 'UTF-8') ?>"
                   class="btn btn-ghost btn-sm">Mark Attendance</a>
            </div>
            <div class="card-body">
                <?php if (empty($schedule)): ?>
                    <p class="empty-state">No classes scheduled for today.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table--hover" aria-label="Today's teaching schedule">
                            <thead>
                                <tr>
                                    <th scope="col">Time</th>
                                    <th scope="col">Class</th>
                                    <th scope="col">Room</th>
                                    <th scope="col">Students</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($schedule as $slot): ?>
                                    <tr>
                                        <td>
                                            <?= htmlspecialchars(
                                                    date('g:i A', strtotime($slot['start_time'])),
                                                    ENT_QUOTES, 'UTF-8'
                                                ) ?>
                                            &ndash;
                                            <?= htmlspecialchars(
                                                    date('g:i A', strtotime($slot['end_time'])),
                                                    ENT_QUOTES, 'UTF-8'
                                                ) ?>
                                        </td>
                                        <td><?= htmlspecialchars($slot['class_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars($slot['room_number'] ?? '—', ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= (int) $slot['student_count'] ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <!-- ── Recent announcements card ─────────────────────────────────── -->
        <section class="card" aria-labelledby="announcements-heading" id="announcements-section">
            <div class="card-header">
                <h2 class="card-header__title" id="announcements-heading">Recent Announcements</h2>
                <a href="<?= htmlspecialchars(BASE_URL . 'teacher/announcements.php', ENT_QUOTES, 'UTF-8') ?>"
                   class="btn btn-ghost btn-sm">View all</a>
            </div>
            <div class="card-body" id="announcements-list">
                <?php if (empty($announcements)): ?>
                    <p class="empty-state">No announcements at this time.</p>
                <?php else: ?>
                    <?php foreach ($announcements as $ann): ?>
                        <article class="announcement-card">
                            <h3 class="announcement-card__title">
                                <?= htmlspecialchars($ann['title'], ENT_QUOTES, 'UTF-8') ?>
                            </h3>
                            <p class="announcement-card__meta">
                                By <?= htmlspecialchars($ann['author_name'], ENT_QUOTES, 'UTF-8') ?>
                                &middot;
                                <time datetime="<?= htmlspecialchars($ann['posted_at'], ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars(
                                            date('M j, Y', strtotime($ann['posted_at'])),
                                            ENT_QUOTES, 'UTF-8'
                                        ) ?>
                                </time>
                                <?php if ($ann['audience'] === 'class'): ?>
                                    &middot; <span class="badge badge-info">Class</span>
                                <?php else: ?>
                                    &middot; <span class="badge badge-active">School-wide</span>
                                <?php endif; ?>
                            </p>
                            <p class="announcement-card__body">
                                <?= htmlspecialchars($ann['body'], ENT_QUOTES, 'UTF-8') ?>
                            </p>
                        </article>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </section>

    </div><!-- /.dashboard-grid -->

</main>

<?php require_once ROOT . '/templates/footer.php'; ?>
