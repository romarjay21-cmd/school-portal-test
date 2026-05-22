<?php
/**
 * Teacher Attendance Marking Page
 *
 * Allows authenticated teachers to mark attendance (Present / Absent / Late)
 * for students enrolled in their classes on a chosen date.  Existing records
 * are upserted so re-submitting the same class/date pair updates rather than
 * duplicates rows.
 *
 * Requirements: 9.1, 9.2, 9.3, 9.4
 */

// ── Bootstrap ────────────────────────────────────────────────────────────────

define('ROOT', dirname(__DIR__));

require_once ROOT . '/includes/auth.php';   // starts session, provides helpers
require_once ROOT . '/includes/csrf.php';
require_once ROOT . '/config/db.php';

// Requirement 1.7 — redirect unauthenticated users to login
require_auth();

// Requirement 2.5 — return 403 for non-teacher roles
require_role(['teacher']);

// ── Shared state ─────────────────────────────────────────────────────────────

$teacher_id = current_user_id();
$db         = get_db();
$success    = '';
$error      = '';

// ── POST handler — save attendance records ────────────────────────────────────

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Requirement 11.3 / 11.4 — verify CSRF token on every state-changing POST
    csrf_verify();

    $post_class_id = isset($_POST['class_id']) ? (int) $_POST['class_id'] : 0;
    $post_date     = $_POST['attendance_date'] ?? '';

    // Validate date format (YYYY-MM-DD)
    $parsed_date = DateTime::createFromFormat('Y-m-d', $post_date);
    $date_valid  = ($parsed_date !== false && $parsed_date->format('Y-m-d') === $post_date);

    if ($post_class_id <= 0 || !$date_valid) {
        $error = 'Please select a valid class and date before saving.';
    } else {
        // Verify the class belongs to this teacher
        $check = $db->prepare(
            'SELECT id FROM classes WHERE id = :cid AND teacher_id = :tid LIMIT 1'
        );
        $check->execute([':cid' => $post_class_id, ':tid' => $teacher_id]);

        if (!$check->fetch()) {
            $error = 'Invalid class selection.';
        } else {
            // Fetch enrolled students for this class to validate submitted IDs
            $enrolled_stmt = $db->prepare(
                'SELECT e.student_id
                   FROM enrollments e
                   JOIN users       u ON u.id = e.student_id
                  WHERE e.class_id = :cid AND u.role = \'student\''
            );
            $enrolled_stmt->execute([':cid' => $post_class_id]);
            $enrolled_ids = array_column($enrolled_stmt->fetchAll(), 'student_id');

            if (empty($enrolled_ids)) {
                $error = 'No students are enrolled in this class.';
            } else {
                $attendance_data = $_POST['attendance'] ?? [];
                $valid_statuses  = ['present', 'absent', 'late'];
                $saved_count     = 0;

                try {
                    // Requirement 9.3 — upsert: INSERT … ON DUPLICATE KEY UPDATE
                    // The UNIQUE(student_id, class_id, date) constraint makes this safe.
                    $upsert = $db->prepare(
                        'INSERT INTO attendance_records (student_id, class_id, date, status)
                         VALUES (:sid, :cid, :date, :status)
                         ON DUPLICATE KEY UPDATE status = VALUES(status)'
                    );

                    foreach ($enrolled_ids as $sid) {
                        $sid = (int) $sid;
                        // Default to 'absent' if no radio was submitted for this student
                        $raw_status = $attendance_data[$sid] ?? 'absent';
                        $status     = in_array($raw_status, $valid_statuses, true)
                            ? $raw_status
                            : 'absent';

                        $upsert->execute([
                            ':sid'    => $sid,
                            ':cid'    => $post_class_id,
                            ':date'   => $post_date,
                            ':status' => $status,
                        ]);
                        $saved_count++;
                    }

                    // Requirement 9.4 — display success confirmation
                    $success = "Attendance saved for {$saved_count} student(s) on "
                        . htmlspecialchars(
                            date('F j, Y', strtotime($post_date)),
                            ENT_QUOTES,
                            'UTF-8'
                        ) . '.';
                } catch (PDOException $e) {
                    $error = 'Something went wrong while saving attendance. Please try again.';
                }
            }
        }
    }
}

// ── Data queries ─────────────────────────────────────────────────────────────

// Requirement 9.1 — fetch teacher's classes for the class selector
$classes_stmt = $db->prepare(
    'SELECT id, name, room_number
       FROM classes
      WHERE teacher_id = :tid
      ORDER BY name ASC'
);
$classes_stmt->execute([':tid' => $teacher_id]);
$classes = $classes_stmt->fetchAll();

// Determine the selected class and date (from POST on save, or GET for browsing)
$selected_class_id = 0;
$selected_date     = date('Y-m-d'); // default to today

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $selected_class_id = isset($_POST['class_id']) ? (int) $_POST['class_id'] : 0;
    $parsed            = DateTime::createFromFormat('Y-m-d', $_POST['attendance_date'] ?? '');
    if ($parsed !== false && $parsed->format('Y-m-d') === ($_POST['attendance_date'] ?? '')) {
        $selected_date = $_POST['attendance_date'];
    }
} elseif (!empty($_GET['class_id']) && !empty($_GET['attendance_date'])) {
    $selected_class_id = (int) $_GET['class_id'];
    $parsed            = DateTime::createFromFormat('Y-m-d', $_GET['attendance_date']);
    if ($parsed !== false && $parsed->format('Y-m-d') === $_GET['attendance_date']) {
        $selected_date = $_GET['attendance_date'];
    }
}

// Requirement 9.1 — fetch enrolled students for the selected class
$students = [];
if ($selected_class_id > 0) {
    $students_stmt = $db->prepare(
        'SELECT u.id, u.full_name
           FROM enrollments e
           JOIN users       u ON u.id = e.student_id
          WHERE e.class_id = :cid AND u.role = \'student\'
          ORDER BY u.full_name ASC'
    );
    $students_stmt->execute([':cid' => $selected_class_id]);
    $students = $students_stmt->fetchAll();
}

// Load any existing attendance records for the selected class + date so the
// form can pre-populate the radio buttons (supports re-marking / editing).
$existing_records = [];
if ($selected_class_id > 0 && !empty($selected_date)) {
    $existing_stmt = $db->prepare(
        'SELECT student_id, status
           FROM attendance_records
          WHERE class_id = :cid AND date = :date'
    );
    $existing_stmt->execute([':cid' => $selected_class_id, ':date' => $selected_date]);
    foreach ($existing_stmt->fetchAll() as $row) {
        $existing_records[(int) $row['student_id']] = $row['status'];
    }
}

// ── Page render ───────────────────────────────────────────────────────────────

$page_title = 'Attendance Marking';
require_once ROOT . '/templates/header.php';
require_once ROOT . '/templates/nav.php';
?>

<main class="main-content" id="main-content">

    <section class="page-header" aria-label="Page header">
        <h1 class="page-title">Attendance Marking</h1>
        <p class="page-subtitle">Select a class and date, then mark each student's attendance status.</p>
    </section>

    <?php if ($success !== ''): ?>
        <div class="alert alert-success slide-down" role="alert" id="feedback-message">
            <?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?>
        </div>
        <script>
            if (typeof showMessage === 'function') {
                showMessage(document.getElementById('feedback-message'), 'success');
            }
        </script>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
        <div class="alert alert-error slide-down" role="alert" id="feedback-message">
            <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
        </div>
        <script>
            if (typeof showMessage === 'function') {
                showMessage(document.getElementById('feedback-message'), 'error');
            }
        </script>
    <?php endif; ?>

    <!-- ── Class & Date Selector — Requirement 9.1 ───────────────────────── -->
    <section class="card" style="margin-bottom: var(--space-8);" aria-labelledby="selector-heading">
        <div class="card-header">
            <h2 class="card-header__title" id="selector-heading">Select Class &amp; Date</h2>
        </div>
        <div class="card-body">
            <?php if (empty($classes)): ?>
                <p class="empty-state">You have no classes assigned. Contact an administrator.</p>
            <?php else: ?>
                <form
                    method="get"
                    action=""
                    class="form"
                    aria-label="Select class and date to view students"
                >
                    <div class="form-row">
                        <!-- Class selector -->
                        <div class="form-group">
                            <label for="class-id" class="form-label form-label--required">Class</label>
                            <select
                                id="class-id"
                                name="class_id"
                                class="form-control"
                                required
                                aria-required="true"
                            >
                                <option value="">— Select a class —</option>
                                <?php foreach ($classes as $class): ?>
                                    <option
                                        value="<?= htmlspecialchars((string) $class['id'], ENT_QUOTES, 'UTF-8') ?>"
                                        <?= ($selected_class_id === (int) $class['id']) ? 'selected' : '' ?>
                                    >
                                        <?= htmlspecialchars($class['name'], ENT_QUOTES, 'UTF-8') ?>
                                        <?php if ($class['room_number']): ?>
                                            (Room <?= htmlspecialchars($class['room_number'], ENT_QUOTES, 'UTF-8') ?>)
                                        <?php endif; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Date picker -->
                        <div class="form-group">
                            <label for="attendance-date" class="form-label form-label--required">Date</label>
                            <input
                                type="date"
                                id="attendance-date"
                                name="attendance_date"
                                class="form-control"
                                value="<?= htmlspecialchars($selected_date, ENT_QUOTES, 'UTF-8') ?>"
                                max="<?= htmlspecialchars(date('Y-m-d'), ENT_QUOTES, 'UTF-8') ?>"
                                required
                                aria-required="true"
                            >
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-secondary">Load Students</button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </section>

    <!-- ── Attendance Form — Requirements 9.1, 9.2, 9.3 ─────────────────── -->
    <?php if ($selected_class_id > 0 && !empty($students)): ?>
        <?php
            // Find the selected class name for display
            $selected_class_name = '';
            foreach ($classes as $class) {
                if ((int) $class['id'] === $selected_class_id) {
                    $selected_class_name = $class['name'];
                    break;
                }
            }
        ?>
        <section class="card" aria-labelledby="attendance-form-heading">
            <div class="card-header">
                <h2 class="card-header__title" id="attendance-form-heading">
                    Mark Attendance —
                    <?= htmlspecialchars($selected_class_name, ENT_QUOTES, 'UTF-8') ?>,
                    <time datetime="<?= htmlspecialchars($selected_date, ENT_QUOTES, 'UTF-8') ?>">
                        <?= htmlspecialchars(date('F j, Y', strtotime($selected_date)), ENT_QUOTES, 'UTF-8') ?>
                    </time>
                </h2>
                <?php if (!empty($existing_records)): ?>
                    <span class="badge badge-info" title="Attendance was already recorded for this session">
                        Previously saved — editing
                    </span>
                <?php endif; ?>
            </div>
            <div class="card-body" style="padding: 0;">
                <form
                    method="post"
                    action=""
                    class="form"
                    aria-label="Mark attendance for <?= htmlspecialchars($selected_class_name, ENT_QUOTES, 'UTF-8') ?>"
                >
                    <!-- CSRF token — Requirement 11.3 -->
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                    <!-- Pass class and date through the POST so the handler knows the context -->
                    <input type="hidden" name="class_id" value="<?= htmlspecialchars((string) $selected_class_id, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="attendance_date" value="<?= htmlspecialchars($selected_date, ENT_QUOTES, 'UTF-8') ?>">

                    <div class="table-responsive">
                        <table
                            class="table table--striped"
                            aria-label="Attendance roster for <?= htmlspecialchars($selected_class_name, ENT_QUOTES, 'UTF-8') ?>"
                        >
                            <thead>
                                <tr>
                                    <th scope="col">Student</th>
                                    <th scope="col" style="text-align: center;">Present</th>
                                    <th scope="col" style="text-align: center;">Absent</th>
                                    <th scope="col" style="text-align: center;">Late</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($students as $student):
                                    $sid            = (int) $student['id'];
                                    $current_status = $existing_records[$sid] ?? 'present';
                                    $safe_name      = htmlspecialchars($student['full_name'], ENT_QUOTES, 'UTF-8');
                                ?>
                                    <tr>
                                        <td><?= $safe_name ?></td>

                                        <!-- Present radio -->
                                        <td style="text-align: center;">
                                            <label
                                                for="att-present-<?= $sid ?>"
                                                class="sr-only"
                                            >
                                                <?= $safe_name ?> — Present
                                            </label>
                                            <input
                                                type="radio"
                                                id="att-present-<?= $sid ?>"
                                                name="attendance[<?= $sid ?>]"
                                                value="present"
                                                <?= ($current_status === 'present') ? 'checked' : '' ?>
                                                aria-label="<?= $safe_name ?> — Present"
                                            >
                                        </td>

                                        <!-- Absent radio -->
                                        <td style="text-align: center;">
                                            <label
                                                for="att-absent-<?= $sid ?>"
                                                class="sr-only"
                                            >
                                                <?= $safe_name ?> — Absent
                                            </label>
                                            <input
                                                type="radio"
                                                id="att-absent-<?= $sid ?>"
                                                name="attendance[<?= $sid ?>]"
                                                value="absent"
                                                <?= ($current_status === 'absent') ? 'checked' : '' ?>
                                                aria-label="<?= $safe_name ?> — Absent"
                                            >
                                        </td>

                                        <!-- Late radio -->
                                        <td style="text-align: center;">
                                            <label
                                                for="att-late-<?= $sid ?>"
                                                class="sr-only"
                                            >
                                                <?= $safe_name ?> — Late
                                            </label>
                                            <input
                                                type="radio"
                                                id="att-late-<?= $sid ?>"
                                                name="attendance[<?= $sid ?>]"
                                                value="late"
                                                <?= ($current_status === 'late') ? 'checked' : '' ?>
                                                aria-label="<?= $safe_name ?> — Late"
                                            >
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="form-actions" style="padding: var(--space-4) var(--space-6);">
                        <button type="submit" class="btn btn-primary">Save Attendance</button>
                        <a
                            href="<?= htmlspecialchars(BASE_URL . 'teacher/attendance.php', ENT_QUOTES, 'UTF-8') ?>"
                            class="btn btn-secondary"
                        >
                            Cancel
                        </a>
                    </div>
                </form>
            </div>
        </section>

    <?php elseif ($selected_class_id > 0 && empty($students)): ?>
        <section class="card" aria-label="No students enrolled">
            <div class="card-body">
                <p class="empty-state">No students are enrolled in this class.</p>
            </div>
        </section>
    <?php endif; ?>

<?php require_once ROOT . '/templates/footer.php'; ?>
