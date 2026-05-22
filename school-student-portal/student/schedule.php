<?php
/**
 * Student Schedule Page
 *
 * Displays the authenticated student's full weekly timetable organised in a
 * Monday–Friday grid.  Each cell shows the subject name, teacher name, room
 * number, and time slot for that schedule entry.  Displays a "No schedule
 * assigned" message when the student has no schedule slots.
 *
 * Requirements: 6.1, 6.2, 6.3, 6.4
 */

// ── Bootstrap ────────────────────────────────────────────────────────────────

define('ROOT', dirname(__DIR__));

require_once ROOT . '/includes/auth.php';   // starts session, provides helpers
require_once ROOT . '/config/db.php';

// Requirement 1.7 — redirect unauthenticated users to login
require_auth();

// Requirement 2.4 — return 403 for non-student roles
require_role(['student']);

// ── Data query ────────────────────────────────────────────────────────────────

$student_id = current_user_id();
$db         = get_db();

// Requirement 6.1 — retrieve the student's full weekly timetable.
// JOIN schedule_slots → classes → users (teacher) → enrollments (filter by student).
// Requirement 6.2 — each row carries subject name, teacher name, room number,
// day_of_week, start_time, and end_time.
$stmt = $db->prepare(
    "SELECT ss.day_of_week,
            ss.start_time,
            ss.end_time,
            c.name        AS subject_name,
            c.room_number,
            t.full_name   AS teacher_name
       FROM schedule_slots ss
       JOIN classes        c  ON c.id         = ss.class_id
       JOIN users          t  ON t.id         = c.teacher_id
       JOIN enrollments    e  ON e.class_id   = ss.class_id
                             AND e.student_id = :sid
      ORDER BY FIELD(ss.day_of_week,
                     'Monday','Tuesday','Wednesday','Thursday','Friday'),
               ss.start_time ASC"
);
$stmt->execute([':sid' => $student_id]);
$all_slots = $stmt->fetchAll();

// ── Organise slots by day ─────────────────────────────────────────────────────

// Requirement 6.3 — grid layout by day of the week (Monday through Friday).
$days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];

$slots_by_day = array_fill_keys($days, []);

foreach ($all_slots as $slot) {
    $day = $slot['day_of_week'];
    if (isset($slots_by_day[$day])) {
        $slots_by_day[$day][] = $slot;
    }
}

$has_schedule = !empty($all_slots);

// ── Page render ───────────────────────────────────────────────────────────────

$page_title = 'My Schedule';
require_once ROOT . '/templates/header.php';
require_once ROOT . '/templates/nav.php';
?>

<main class="main-content" id="main-content">

    <section class="page-header" aria-label="Page header">
        <h1 class="page-title">My Schedule</h1>
        <p class="page-subtitle">Your weekly class timetable, Monday through Friday.</p>
    </section>

    <?php if (!$has_schedule): ?>
        <!-- Requirement 6.4 — no schedule message -->
        <div class="card">
            <div class="card-body">
                <p class="empty-state">No schedule assigned.</p>
            </div>
        </div>
    <?php else: ?>
        <!-- Requirement 6.3 — weekly grid layout -->
        <section aria-label="Weekly schedule grid">
            <div class="schedule-grid" role="grid" aria-label="Weekly timetable">
                <?php foreach ($days as $day): ?>
                    <div class="schedule-day" role="gridcell" aria-label="<?= htmlspecialchars($day, ENT_QUOTES, 'UTF-8') ?>">
                        <div class="schedule-day__header" aria-hidden="true">
                            <?= htmlspecialchars($day, ENT_QUOTES, 'UTF-8') ?>
                        </div>
                        <div class="schedule-day__slots">
                            <?php if (empty($slots_by_day[$day])): ?>
                                <p class="schedule-slot__time" style="text-align:center; padding: var(--space-2) 0;">
                                    No classes
                                </p>
                            <?php else: ?>
                                <?php foreach ($slots_by_day[$day] as $slot): ?>
                                    <?php
                                        // Format times as H:i (e.g. 09:00) for display.
                                        $start = date('g:i A', strtotime($slot['start_time']));
                                        $end   = date('g:i A', strtotime($slot['end_time']));
                                    ?>
                                    <!-- Requirement 6.2 — subject, teacher, room, time slot -->
                                    <article
                                        class="schedule-slot"
                                        aria-label="<?= htmlspecialchars(
                                            $slot['subject_name'] . ', ' . $start . ' to ' . $end,
                                            ENT_QUOTES, 'UTF-8'
                                        ) ?>"
                                    >
                                        <p class="schedule-slot__subject">
                                            <?= htmlspecialchars($slot['subject_name'], ENT_QUOTES, 'UTF-8') ?>
                                        </p>
                                        <p class="schedule-slot__time">
                                            <time datetime="<?= htmlspecialchars($slot['start_time'], ENT_QUOTES, 'UTF-8') ?>">
                                                <?= htmlspecialchars($start, ENT_QUOTES, 'UTF-8') ?>
                                            </time>
                                            &ndash;
                                            <time datetime="<?= htmlspecialchars($slot['end_time'], ENT_QUOTES, 'UTF-8') ?>">
                                                <?= htmlspecialchars($end, ENT_QUOTES, 'UTF-8') ?>
                                            </time>
                                        </p>
                                        <p class="schedule-slot__room">
                                            Room: <?= htmlspecialchars($slot['room_number'], ENT_QUOTES, 'UTF-8') ?>
                                        </p>
                                        <p class="schedule-slot__time">
                                            <?= htmlspecialchars($slot['teacher_name'], ENT_QUOTES, 'UTF-8') ?>
                                        </p>
                                    </article>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

</main>

<?php require_once ROOT . '/templates/footer.php'; ?>
