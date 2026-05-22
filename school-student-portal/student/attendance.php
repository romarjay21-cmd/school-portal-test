<?php
/**
 * Student Attendance Page
 *
 * Displays all attendance records for the authenticated student.  Supports
 * optional GET parameters `date_from` and `date_to` (YYYY-MM-DD) to filter
 * records by date range.  Calculates and displays the overall attendance
 * percentage (present / total × 100) and shows a low-attendance warning when
 * the percentage falls below 75%.
 *
 * Requirements: 5.1, 5.2, 5.3, 5.4, 5.5
 */

// ── Bootstrap ────────────────────────────────────────────────────────────────

define('ROOT', dirname(__DIR__));

require_once ROOT . '/includes/auth.php';   // starts session, provides helpers
require_once ROOT . '/config/db.php';

// Requirement 1.7 — redirect unauthenticated users to login
require_auth();

// Requirement 2.4 — return 403 for non-student roles
require_role(['student']);

// ── Input ─────────────────────────────────────────────────────────────────────

$student_id = current_user_id();
$db         = get_db();

// Requirement 5.5 — optional date range filter via GET parameters.
// Validate that the supplied values are real calendar dates.
$date_from = null;
$date_to   = null;

if (!empty($_GET['date_from'])) {
    $parsed = DateTime::createFromFormat('Y-m-d', $_GET['date_from']);
    if ($parsed !== false && $parsed->format('Y-m-d') === $_GET['date_from']) {
        $date_from = $_GET['date_from'];
    }
}

if (!empty($_GET['date_to'])) {
    $parsed = DateTime::createFromFormat('Y-m-d', $_GET['date_to']);
    if ($parsed !== false && $parsed->format('Y-m-d') === $_GET['date_to']) {
        $date_to = $_GET['date_to'];
    }
}

// ── Data queries ─────────────────────────────────────────────────────────────

// Build the attendance query, optionally constrained by date range.
// Requirements 5.1, 5.2, 5.5
$sql = "SELECT ar.id,
               ar.date,
               ar.status,
               c.name AS class_name
          FROM attendance_records ar
          JOIN classes            c  ON c.id = ar.class_id
         WHERE ar.student_id = :sid";

$params = [':sid' => $student_id];

if ($date_from !== null) {
    $sql .= " AND ar.date >= :date_from";
    $params[':date_from'] = $date_from;
}

if ($date_to !== null) {
    $sql .= " AND ar.date <= :date_to";
    $params[':date_to'] = $date_to;
}

$sql .= " ORDER BY ar.date DESC, c.name ASC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$records = $stmt->fetchAll();

// ── Attendance percentage calculation ─────────────────────────────────────────

// Requirement 5.3 — percentage = (count of 'present' records / total) × 100.
// 'late' records count as NOT present.
$total_records   = count($records);
$present_count   = 0;

foreach ($records as $record) {
    if ($record['status'] === 'present') {
        $present_count++;
    }
}

$attendance_pct = ($total_records > 0)
    ? ($present_count / $total_records) * 100
    : null;

// Requirement 5.4 — low-attendance warning when percentage < 75%.
$show_warning = ($attendance_pct !== null && $attendance_pct < 75.0);

// ── Page render ───────────────────────────────────────────────────────────────

$page_title = 'My Attendance';
require_once ROOT . '/templates/header.php';
require_once ROOT . '/templates/nav.php';
?>

<main class="main-content" id="main-content">

    <section class="page-header" aria-label="Page header">
        <h1 class="page-title">My Attendance</h1>
        <p class="page-subtitle">View your attendance records and overall attendance rate.</p>
    </section>

    <!-- ── Low-attendance warning — Requirement 5.4 ──────────────────────── -->
    <?php if ($show_warning): ?>
        <div class="attendance-warning" role="alert" aria-live="polite">
            <strong>Low Attendance Warning:</strong>
            Your attendance is
            <?= htmlspecialchars(number_format($attendance_pct, 1), ENT_QUOTES, 'UTF-8') ?>%,
            which is below the required 75%. Please contact your teacher or administrator.
        </div>
    <?php endif; ?>

    <!-- ── Attendance summary — Requirement 5.3 ──────────────────────────── -->
    <?php if ($attendance_pct !== null): ?>
        <section class="attendance-summary card" aria-label="Attendance summary" style="margin-bottom: var(--space-6);">
            <div class="card-body">
                <p class="attendance-summary__label">Overall Attendance</p>
                <p class="attendance-summary__percentage">
                    <?= htmlspecialchars(number_format($attendance_pct, 1), ENT_QUOTES, 'UTF-8') ?>%
                </p>
                <p class="attendance-summary__detail">
                    <?= htmlspecialchars((string) $present_count, ENT_QUOTES, 'UTF-8') ?> present
                    out of
                    <?= htmlspecialchars((string) $total_records, ENT_QUOTES, 'UTF-8') ?> total records
                </p>
            </div>
        </section>
    <?php endif; ?>

    <!-- ── Date range filter form — Requirement 5.5 ──────────────────────── -->
    <section class="card" aria-label="Date range filter" style="margin-bottom: var(--space-6);">
        <div class="card-body">
            <form method="get" action="" class="filter-form" role="search" aria-label="Filter attendance by date range">
                <div class="filter-form__controls">
                    <div class="filter-form__field">
                        <label for="date-from" class="form-label">From:</label>
                        <input
                            type="date"
                            id="date-from"
                            name="date_from"
                            class="form-control"
                            value="<?= htmlspecialchars($date_from ?? '', ENT_QUOTES, 'UTF-8') ?>"
                            aria-label="Start date for attendance filter"
                        >
                    </div>
                    <div class="filter-form__field">
                        <label for="date-to" class="form-label">To:</label>
                        <input
                            type="date"
                            id="date-to"
                            name="date_to"
                            class="form-control"
                            value="<?= htmlspecialchars($date_to ?? '', ENT_QUOTES, 'UTF-8') ?>"
                            aria-label="End date for attendance filter"
                        >
                    </div>
                    <button type="submit" class="btn btn-primary">Apply</button>
                    <?php if ($date_from !== null || $date_to !== null): ?>
                        <a href="<?= htmlspecialchars(BASE_URL . 'student/attendance.php', ENT_QUOTES, 'UTF-8') ?>"
                           class="btn btn-secondary">Clear filter</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </section>

    <!-- ── Attendance records table — Requirements 5.1, 5.2 ──────────────── -->
    <section class="card" aria-label="Attendance records">
        <div class="card-header">
            <h2 class="card-header__title">Attendance Records</h2>
        </div>
        <div class="card-body">
            <?php if (empty($records)): ?>
                <!-- Requirement 5.1 — no records message -->
                <p class="empty-state">No attendance records found.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table
                        class="table table--striped table--hover"
                        aria-label="Attendance records"
                    >
                        <thead>
                            <tr>
                                <th scope="col">Date</th>
                                <th scope="col">Subject</th>
                                <th scope="col">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($records as $record): ?>
                                <?php
                                    // Choose badge class based on status.
                                    switch ($record['status']) {
                                        case 'present':
                                            $status_badge = 'badge-active';
                                            $status_label = 'Present';
                                            break;
                                        case 'absent':
                                            $status_badge = 'badge-inactive';
                                            $status_label = 'Absent';
                                            break;
                                        case 'late':
                                            $status_badge = 'badge-warning';
                                            $status_label = 'Late';
                                            break;
                                        default:
                                            $status_badge = '';
                                            $status_label = htmlspecialchars(ucfirst($record['status']), ENT_QUOTES, 'UTF-8');
                                    }
                                ?>
                                <tr>
                                    <td>
                                        <time datetime="<?= htmlspecialchars($record['date'], ENT_QUOTES, 'UTF-8') ?>">
                                            <?= htmlspecialchars(
                                                    date('M j, Y', strtotime($record['date'])),
                                                    ENT_QUOTES, 'UTF-8'
                                                ) ?>
                                        </time>
                                    </td>
                                    <td><?= htmlspecialchars($record['class_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td>
                                        <span class="badge <?= htmlspecialchars($status_badge, ENT_QUOTES, 'UTF-8') ?>">
                                            <?= htmlspecialchars($status_label, ENT_QUOTES, 'UTF-8') ?>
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

</main>

<?php require_once ROOT . '/templates/footer.php'; ?>
