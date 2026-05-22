<?php
/**
 * Student Dashboard
 *
 * Displays the student's personalised dashboard: full name, current date,
 * recent announcements, today's schedule, and the five most recently posted
 * grades.  JavaScript in dashboard.js can refresh announcements and grades
 * without a full page reload (progressive enhancement).
 *
 * Requirements: 3.1, 3.2, 3.3, 3.4
 */

// ── Bootstrap ────────────────────────────────────────────────────────────────

define('ROOT', dirname(__DIR__));

require_once ROOT . '/includes/auth.php';   // starts session, provides helpers
require_once ROOT . '/config/db.php';

// Requirement 1.7 — redirect unauthenticated users to login
require_auth();

// Requirement 2.4 — return 403 for non-student roles
require_role(['student']);

// ── Data queries ─────────────────────────────────────────────────────────────

$student_id = current_user_id();
$db         = get_db();

// 1. Student full name (Requirement 3.1)
$stmt = $db->prepare(
    'SELECT full_name FROM users WHERE id = :id LIMIT 1'
);
$stmt->execute([':id' => $student_id]);
$student = $stmt->fetch();
$full_name = $student ? htmlspecialchars($student['full_name'], ENT_QUOTES, 'UTF-8') : 'Student';

// 2. Three most recent active announcements visible to this student
//    (school-wide OR targeted at one of the student's enrolled classes)
//    Requirement 3.2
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
              OR (
                   a.audience = 'class'
                   AND a.class_id IN (
                         SELECT class_id
                           FROM enrollments
                          WHERE student_id = :sid
                       )
                 )
            )
      ORDER BY a.posted_at DESC
      LIMIT 3"
);
$stmt->execute([':sid' => $student_id]);
$announcements = $stmt->fetchAll();

// 3. Today's schedule slots for the student's enrolled classes
//    Requirement 3.3
//    PHP's date('l') returns the full English day name, e.g. "Monday".
$today_name = date('l');   // e.g. "Monday"

$stmt = $db->prepare(
    "SELECT ss.start_time,
            ss.end_time,
            c.name        AS class_name,
            c.room_number,
            u.full_name   AS teacher_name
       FROM schedule_slots ss
       JOIN classes     c  ON c.id  = ss.class_id
       JOIN users       u  ON u.id  = c.teacher_id
       JOIN enrollments e  ON e.class_id = ss.class_id
                           AND e.student_id = :sid
      WHERE ss.day_of_week = :day
      ORDER BY ss.start_time ASC"
);
$stmt->execute([':sid' => $student_id, ':day' => $today_name]);
$schedule = $stmt->fetchAll();

// 4. Five most recently posted grades for this student
//    Requirement 3.4
$stmt = $db->prepare(
    "SELECT g.score,
            g.posted_at,
            a.name       AS assignment_name,
            a.max_score,
            c.name       AS class_name
       FROM grades      g
       JOIN assignments a ON a.id = g.assignment_id
       JOIN classes     c ON c.id = a.class_id
      WHERE g.student_id = :sid
      ORDER BY g.posted_at DESC
      LIMIT 5"
);
$stmt->execute([':sid' => $student_id]);
$recent_grades = $stmt->fetchAll();

// ── Page render ───────────────────────────────────────────────────────────────

$page_title = 'Dashboard';
require_once ROOT . '/templates/header.php';
require_once ROOT . '/templates/nav.php';
?>

<main class="main-content" id="main-content">

    <!-- Welcome banner — Requirement 3.1 -->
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

        <!-- ── Announcements card — Requirement 3.2 ──────────────────────── -->
        <section class="card" aria-labelledby="announcements-heading" id="announcements-section">
            <div class="card-header">
                <h2 class="card-header__title" id="announcements-heading">Recent Announcements</h2>
                <a href="<?= htmlspecialchars(BASE_URL . 'student/announcements.php', ENT_QUOTES, 'UTF-8') ?>"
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

        <!-- ── Today's schedule card — Requirement 3.3 ──────────────────── -->
        <section class="card" aria-labelledby="schedule-heading">
            <div class="card-header">
                <h2 class="card-header__title" id="schedule-heading">
                    Today's Schedule
                    <small style="font-weight: var(--font-normal); color: var(--color-text-muted);">
                        &mdash; <?= htmlspecialchars($today_name, ENT_QUOTES, 'UTF-8') ?>
                    </small>
                </h2>
                <a href="<?= htmlspecialchars(BASE_URL . 'student/schedule.php', ENT_QUOTES, 'UTF-8') ?>"
                   class="btn btn-ghost btn-sm">Full schedule</a>
            </div>
            <div class="card-body">
                <?php if (empty($schedule)): ?>
                    <p class="empty-state">No classes scheduled for today.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table--hover" aria-label="Today's schedule">
                            <thead>
                                <tr>
                                    <th scope="col">Time</th>
                                    <th scope="col">Subject</th>
                                    <th scope="col">Teacher</th>
                                    <th scope="col">Room</th>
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
                                        <td><?= htmlspecialchars($slot['teacher_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars($slot['room_number'] ?? '—', ENT_QUOTES, 'UTF-8') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <!-- ── Recent grades card — Requirement 3.4 ─────────────────────── -->
        <section class="card" aria-labelledby="grades-heading" id="grades-section">
            <div class="card-header">
                <h2 class="card-header__title" id="grades-heading">Recent Grades</h2>
                <a href="<?= htmlspecialchars(BASE_URL . 'student/grades.php', ENT_QUOTES, 'UTF-8') ?>"
                   class="btn btn-ghost btn-sm">View all</a>
            </div>
            <div class="card-body" id="grades-list">
                <?php if (empty($recent_grades)): ?>
                    <p class="empty-state">No grades posted yet.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table--hover" aria-label="Recent grades">
                            <thead>
                                <tr>
                                    <th scope="col">Subject</th>
                                    <th scope="col">Assignment</th>
                                    <th scope="col">Score</th>
                                    <th scope="col">Date</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_grades as $grade): ?>
                                    <?php
                                        $pct = ($grade['max_score'] > 0)
                                            ? round(($grade['score'] / $grade['max_score']) * 100)
                                            : 0;
                                        $badge_class = $pct >= 75 ? 'badge-active' : ($pct >= 50 ? 'badge-warning' : 'badge-inactive');
                                    ?>
                                    <tr>
                                        <td><?= htmlspecialchars($grade['class_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars($grade['assignment_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td>
                                            <span class="badge <?= $badge_class ?>">
                                                <?= htmlspecialchars($grade['score'], ENT_QUOTES, 'UTF-8') ?>
                                                /
                                                <?= htmlspecialchars($grade['max_score'], ENT_QUOTES, 'UTF-8') ?>
                                                (<?= $pct ?>%)
                                            </span>
                                        </td>
                                        <td>
                                            <time datetime="<?= htmlspecialchars($grade['posted_at'], ENT_QUOTES, 'UTF-8') ?>">
                                                <?= htmlspecialchars(
                                                        date('M j, Y', strtotime($grade['posted_at'])),
                                                        ENT_QUOTES, 'UTF-8'
                                                    ) ?>
                                            </time>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </section>

    </div><!-- /.dashboard-grid -->

</main>

<?php require_once ROOT . '/templates/footer.php'; ?>

<!-- dashboard.js — progressive enhancement for live data refresh (Requirement 3.5) -->
<script src="<?= htmlspecialchars(BASE_URL . 'assets/js/dashboard.js', ENT_QUOTES, 'UTF-8') ?>"></script>
