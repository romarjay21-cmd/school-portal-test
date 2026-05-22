<?php
/**
 * Teacher Grade Management Page
 *
 * Allows authenticated teachers to add, edit, and delete grades for students
 * enrolled in their classes.  All state-changing operations are protected by
 * CSRF tokens and validated with the shared validator helpers.
 *
 * Requirements: 8.1, 8.2, 8.3, 8.4, 8.5
 */

// ── Bootstrap ────────────────────────────────────────────────────────────────

define('ROOT', dirname(__DIR__));

require_once ROOT . '/includes/auth.php';       // starts session, provides helpers
require_once ROOT . '/includes/csrf.php';
require_once ROOT . '/includes/validator.php';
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

// ── POST handler ─────────────────────────────────────────────────────────────

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // All state-changing POSTs must carry a valid CSRF token.
    csrf_verify();

    $action = $_POST['action'] ?? '';

    // ── ADD grade ────────────────────────────────────────────────────────────
    if ($action === 'add') {
        $required = ['student_id', 'assignment_name', 'score', 'max_score', 'class_id'];

        if (!validate_required($_POST, $required)) {
            $missing = missing_fields($_POST, $required);
            $error   = 'Please fill in all required fields: ' . implode(', ', $missing) . '.';
        } else {
            $student_id_post  = (int) $_POST['student_id'];
            $assignment_name  = sanitize($_POST['assignment_name']);
            $score            = (float) $_POST['score'];
            $max_score        = (float) $_POST['max_score'];
            $class_id_post    = (int) $_POST['class_id'];

            // Requirement 8.3 — score must not exceed max_score
            if (!validate_score($score, $max_score)) {
                $error = 'Score cannot exceed the maximum score.';
            } elseif ($score < 0 || $max_score <= 0) {
                $error = 'Score must be non-negative and maximum score must be greater than zero.';
            } elseif ($assignment_name === '') {
                $error = 'Assignment name cannot be empty.';
            } else {
                // Verify the class belongs to this teacher and the student is enrolled.
                $check = $db->prepare(
                    'SELECT c.id FROM classes c
                       JOIN enrollments e ON e.class_id = c.id
                      WHERE c.id = :cid AND c.teacher_id = :tid AND e.student_id = :sid
                      LIMIT 1'
                );
                $check->execute([
                    ':cid' => $class_id_post,
                    ':tid' => $teacher_id,
                    ':sid' => $student_id_post,
                ]);

                if (!$check->fetch()) {
                    $error = 'Invalid student or class selection.';
                } else {
                    try {
                        // Insert or create the assignment first, then the grade.
                        // We create a new assignment row for each add-grade action
                        // (one assignment per submission).
                        $ins_assign = $db->prepare(
                            'INSERT INTO assignments (class_id, name, max_score)
                             VALUES (:cid, :name, :max)'
                        );
                        $ins_assign->execute([
                            ':cid'  => $class_id_post,
                            ':name' => $assignment_name,
                            ':max'  => $max_score,
                        ]);
                        $assignment_id = (int) $db->lastInsertId();

                        $ins_grade = $db->prepare(
                            'INSERT INTO grades (student_id, assignment_id, score)
                             VALUES (:sid, :aid, :score)'
                        );
                        $ins_grade->execute([
                            ':sid'   => $student_id_post,
                            ':aid'   => $assignment_id,
                            ':score' => $score,
                        ]);

                        $success = 'Grade added successfully.';
                    } catch (PDOException $e) {
                        if ($e->getCode() === '23000') {
                            $error = 'A grade for this student and assignment already exists.';
                        } else {
                            $error = 'Something went wrong, please try again.';
                        }
                    }
                }
            }
        }
    }

    // ── EDIT grade ───────────────────────────────────────────────────────────
    elseif ($action === 'edit') {
        $required = ['grade_id', 'score', 'max_score'];

        if (!validate_required($_POST, $required)) {
            $error = 'Please fill in all required fields.';
        } else {
            $grade_id  = (int) $_POST['grade_id'];
            $score     = (float) $_POST['score'];
            $max_score = (float) $_POST['max_score'];

            // Requirement 8.3 — score must not exceed max_score
            if (!validate_score($score, $max_score)) {
                $error = 'Score cannot exceed the maximum score.';
            } elseif ($score < 0 || $max_score <= 0) {
                $error = 'Score must be non-negative and maximum score must be greater than zero.';
            } else {
                // Verify the grade belongs to a class owned by this teacher.
                $check = $db->prepare(
                    'SELECT g.id FROM grades g
                       JOIN assignments a ON a.id = g.assignment_id
                       JOIN classes     c ON c.id = a.class_id
                      WHERE g.id = :gid AND c.teacher_id = :tid
                      LIMIT 1'
                );
                $check->execute([':gid' => $grade_id, ':tid' => $teacher_id]);

                if (!$check->fetch()) {
                    $error = 'Grade not found or access denied.';
                } else {
                    try {
                        // Update both the grade score and the assignment max_score.
                        $upd_grade = $db->prepare(
                            'UPDATE grades SET score = :score WHERE id = :gid'
                        );
                        $upd_grade->execute([':score' => $score, ':gid' => $grade_id]);

                        // Also update the assignment's max_score so it stays consistent.
                        $upd_assign = $db->prepare(
                            'UPDATE assignments a
                               JOIN grades g ON g.assignment_id = a.id
                                SET a.max_score = :max
                              WHERE g.id = :gid'
                        );
                        $upd_assign->execute([':max' => $max_score, ':gid' => $grade_id]);

                        $success = 'Grade updated successfully.';
                    } catch (PDOException $e) {
                        $error = 'Something went wrong, please try again.';
                    }
                }
            }
        }
    }

    // ── DELETE grade ─────────────────────────────────────────────────────────
    elseif ($action === 'delete') {
        $grade_id = isset($_POST['grade_id']) ? (int) $_POST['grade_id'] : 0;

        if ($grade_id <= 0) {
            $error = 'Invalid grade ID.';
        } else {
            // Verify ownership before deleting.
            $check = $db->prepare(
                'SELECT g.id FROM grades g
                   JOIN assignments a ON a.id = g.assignment_id
                   JOIN classes     c ON c.id = a.class_id
                  WHERE g.id = :gid AND c.teacher_id = :tid
                  LIMIT 1'
            );
            $check->execute([':gid' => $grade_id, ':tid' => $teacher_id]);

            if (!$check->fetch()) {
                $error = 'Grade not found or access denied.';
            } else {
                try {
                    $del = $db->prepare('DELETE FROM grades WHERE id = :gid');
                    $del->execute([':gid' => $grade_id]);
                    $success = 'Grade deleted successfully.';
                } catch (PDOException $e) {
                    $error = 'Something went wrong, please try again.';
                }
            }
        }
    }
}

// ── Data queries ─────────────────────────────────────────────────────────────

// Requirement 8.1 — list teacher's classes with enrolled students
$stmt = $db->prepare(
    'SELECT c.id AS class_id, c.name AS class_name, c.room_number,
            u.id AS student_id, u.full_name AS student_name
       FROM classes     c
       JOIN enrollments e ON e.class_id   = c.id
       JOIN users       u ON u.id         = e.student_id
      WHERE c.teacher_id = :tid
        AND u.role       = \'student\'
      ORDER BY c.name ASC, u.full_name ASC'
);
$stmt->execute([':tid' => $teacher_id]);
$rows = $stmt->fetchAll();

// Build a nested structure: classes → students
$classes = [];
foreach ($rows as $row) {
    $cid = $row['class_id'];
    if (!isset($classes[$cid])) {
        $classes[$cid] = [
            'id'          => $cid,
            'name'        => $row['class_name'],
            'room_number' => $row['room_number'],
            'students'    => [],
        ];
    }
    $classes[$cid]['students'][] = [
        'id'   => $row['student_id'],
        'name' => $row['student_name'],
    ];
}

// Flat list of all students across teacher's classes (for the add form dropdown)
$all_students = [];
$seen_students = [];
foreach ($rows as $row) {
    if (!isset($seen_students[$row['student_id']])) {
        $all_students[] = [
            'id'       => $row['student_id'],
            'name'     => $row['student_name'],
            'class_id' => $row['class_id'],
        ];
        $seen_students[$row['student_id']] = true;
    }
}

// Existing grades for all of this teacher's classes
$grades_stmt = $db->prepare(
    'SELECT g.id        AS grade_id,
            g.score,
            g.posted_at,
            a.id        AS assignment_id,
            a.name      AS assignment_name,
            a.max_score,
            a.class_id,
            c.name      AS class_name,
            u.id        AS student_id,
            u.full_name AS student_name
       FROM grades      g
       JOIN assignments a ON a.id       = g.assignment_id
       JOIN classes     c ON c.id       = a.class_id
       JOIN users       u ON u.id       = g.student_id
      WHERE c.teacher_id = :tid
      ORDER BY c.name ASC, u.full_name ASC, g.posted_at DESC'
);
$grades_stmt->execute([':tid' => $teacher_id]);
$all_grades = $grades_stmt->fetchAll();

// ── Page render ───────────────────────────────────────────────────────────────

$page_title = 'Grade Management';
require_once ROOT . '/templates/header.php';
require_once ROOT . '/templates/nav.php';
?>

<main class="main-content" id="main-content">

    <section class="page-header" aria-label="Page header">
        <h1 class="page-title">Grade Management</h1>
        <p class="page-subtitle">Add, edit, and delete grades for students in your classes.</p>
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

    <!-- ── Classes & Enrolled Students — Requirement 8.1 ─────────────────── -->
    <section class="card" style="margin-bottom: var(--space-8);" aria-labelledby="classes-heading">
        <div class="card-header">
            <h2 class="card-header__title" id="classes-heading">Your Classes &amp; Students</h2>
        </div>
        <div class="card-body">
            <?php if (empty($classes)): ?>
                <p class="empty-state">You have no classes assigned.</p>
            <?php else: ?>
                <div class="grid-2">
                    <?php foreach ($classes as $class): ?>
                        <div class="card" style="border: 1px solid var(--color-border);">
                            <div class="card-header">
                                <h3 class="card-header__title">
                                    <?= htmlspecialchars($class['name'], ENT_QUOTES, 'UTF-8') ?>
                                </h3>
                                <?php if ($class['room_number']): ?>
                                    <span class="badge badge-info">
                                        Room <?= htmlspecialchars($class['room_number'], ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                            <div class="card-body" style="padding: var(--space-4);">
                                <?php if (empty($class['students'])): ?>
                                    <p class="empty-state" style="font-size: var(--text-sm);">No students enrolled.</p>
                                <?php else: ?>
                                    <ul style="list-style: none; display: flex; flex-direction: column; gap: var(--space-1);">
                                        <?php foreach ($class['students'] as $student): ?>
                                            <li style="font-size: var(--text-sm); color: var(--color-text);">
                                                <?= htmlspecialchars($student['name'], ENT_QUOTES, 'UTF-8') ?>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- ── Add Grade Form — Requirements 8.2, 8.3 ────────────────────────── -->
    <section class="card" style="margin-bottom: var(--space-8);" aria-labelledby="add-grade-heading">
        <div class="card-header">
            <h2 class="card-header__title" id="add-grade-heading">Add New Grade</h2>
        </div>
        <div class="card-body">
            <?php if (empty($classes)): ?>
                <p class="empty-state">You must have at least one class with enrolled students to add grades.</p>
            <?php else: ?>
                <form method="post" action="" class="form" aria-label="Add new grade">
                    <input type="hidden" name="action" value="add">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">

                    <div class="form-row">
                        <!-- Class selector -->
                        <div class="form-group">
                            <label for="add-class-id" class="form-label form-label--required">Class</label>
                            <select
                                id="add-class-id"
                                name="class_id"
                                class="form-control"
                                required
                                aria-required="true"
                            >
                                <option value="">— Select a class —</option>
                                <?php foreach ($classes as $class): ?>
                                    <option value="<?= htmlspecialchars((string) $class['id'], ENT_QUOTES, 'UTF-8') ?>">
                                        <?= htmlspecialchars($class['name'], ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Student selector -->
                        <div class="form-group">
                            <label for="add-student-id" class="form-label form-label--required">Student</label>
                            <select
                                id="add-student-id"
                                name="student_id"
                                class="form-control"
                                required
                                aria-required="true"
                            >
                                <option value="">— Select a student —</option>
                                <?php foreach ($rows as $row): ?>
                                    <option
                                        value="<?= htmlspecialchars((string) $row['student_id'], ENT_QUOTES, 'UTF-8') ?>"
                                        data-class="<?= htmlspecialchars((string) $row['class_id'], ENT_QUOTES, 'UTF-8') ?>"
                                    >
                                        <?= htmlspecialchars($row['student_name'], ENT_QUOTES, 'UTF-8') ?>
                                        (<?= htmlspecialchars($row['class_name'], ENT_QUOTES, 'UTF-8') ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="add-assignment-name" class="form-label form-label--required">Assignment Name</label>
                        <input
                            type="text"
                            id="add-assignment-name"
                            name="assignment_name"
                            class="form-control"
                            placeholder="e.g. Algebra Quiz 1"
                            maxlength="150"
                            required
                            aria-required="true"
                        >
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="add-score" class="form-label form-label--required">Score</label>
                            <input
                                type="number"
                                id="add-score"
                                name="score"
                                class="form-control"
                                placeholder="e.g. 85"
                                min="0"
                                step="0.01"
                                required
                                aria-required="true"
                            >
                        </div>

                        <div class="form-group">
                            <label for="add-max-score" class="form-label form-label--required">Max Score</label>
                            <input
                                type="number"
                                id="add-max-score"
                                name="max_score"
                                class="form-control"
                                placeholder="e.g. 100"
                                min="0.01"
                                step="0.01"
                                required
                                aria-required="true"
                            >
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">Add Grade</button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </section>

    <!-- ── Existing Grades — Requirements 8.4, 8.5 ───────────────────────── -->
    <section class="card" aria-labelledby="grades-list-heading">
        <div class="card-header">
            <h2 class="card-header__title" id="grades-list-heading">Existing Grades</h2>
        </div>
        <div class="card-body" style="padding: 0;">
            <?php if (empty($all_grades)): ?>
                <p class="empty-state" style="padding: var(--space-6);">No grades have been recorded yet.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table--striped table--hover" aria-label="Existing grades">
                        <thead>
                            <tr>
                                <th scope="col">Student</th>
                                <th scope="col">Class</th>
                                <th scope="col">Assignment</th>
                                <th scope="col">Score</th>
                                <th scope="col">Max Score</th>
                                <th scope="col">Date Posted</th>
                                <th scope="col">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($all_grades as $grade): ?>
                                <tr>
                                    <td><?= htmlspecialchars($grade['student_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars($grade['class_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars($grade['assignment_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars((string) $grade['score'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars((string) $grade['max_score'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td>
                                        <time datetime="<?= htmlspecialchars($grade['posted_at'], ENT_QUOTES, 'UTF-8') ?>">
                                            <?= htmlspecialchars(
                                                date('M j, Y', strtotime($grade['posted_at'])),
                                                ENT_QUOTES, 'UTF-8'
                                            ) ?>
                                        </time>
                                    </td>
                                    <td>
                                        <div class="form-actions" style="gap: var(--space-2);">
                                            <!-- Edit button opens inline edit modal -->
                                            <button
                                                type="button"
                                                class="btn btn-secondary btn-sm"
                                                onclick="openModal('edit-modal-<?= (int) $grade['grade_id'] ?>')"
                                                aria-label="Edit grade for <?= htmlspecialchars($grade['student_name'], ENT_QUOTES, 'UTF-8') ?>"
                                            >
                                                Edit
                                            </button>

                                            <!-- Delete button opens confirmation modal -->
                                            <button
                                                type="button"
                                                class="btn btn-danger btn-sm"
                                                onclick="openModal('delete-modal-<?= (int) $grade['grade_id'] ?>')"
                                                aria-label="Delete grade for <?= htmlspecialchars($grade['student_name'], ENT_QUOTES, 'UTF-8') ?>"
                                            >
                                                Delete
                                            </button>
                                        </div>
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

<!-- ── Edit Modals — Requirement 8.4 ─────────────────────────────────────── -->
<?php foreach ($all_grades as $grade): ?>
    <div
        class="modal-overlay"
        id="edit-modal-<?= (int) $grade['grade_id'] ?>"
        role="dialog"
        aria-modal="true"
        aria-labelledby="edit-modal-title-<?= (int) $grade['grade_id'] ?>"
    >
        <div class="modal">
            <div class="modal-header">
                <h3 class="modal-header__title" id="edit-modal-title-<?= (int) $grade['grade_id'] ?>">
                    Edit Grade
                </h3>
                <button
                    type="button"
                    class="modal-close"
                    onclick="closeModal('edit-modal-<?= (int) $grade['grade_id'] ?>')"
                    aria-label="Close edit dialog"
                >
                    &times;
                </button>
            </div>

            <form method="post" action="">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="grade_id" value="<?= (int) $grade['grade_id'] ?>">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">

                <div class="modal-body">
                    <p style="margin-bottom: var(--space-4); font-size: var(--text-sm); color: var(--color-text-muted);">
                        Editing grade for
                        <strong><?= htmlspecialchars($grade['student_name'], ENT_QUOTES, 'UTF-8') ?></strong>
                        — <?= htmlspecialchars($grade['assignment_name'], ENT_QUOTES, 'UTF-8') ?>
                    </p>

                    <div class="form-row">
                        <div class="form-group">
                            <label
                                for="edit-score-<?= (int) $grade['grade_id'] ?>"
                                class="form-label form-label--required"
                            >
                                Score
                            </label>
                            <input
                                type="number"
                                id="edit-score-<?= (int) $grade['grade_id'] ?>"
                                name="score"
                                class="form-control"
                                value="<?= htmlspecialchars((string) $grade['score'], ENT_QUOTES, 'UTF-8') ?>"
                                min="0"
                                step="0.01"
                                required
                                aria-required="true"
                            >
                        </div>

                        <div class="form-group">
                            <label
                                for="edit-max-score-<?= (int) $grade['grade_id'] ?>"
                                class="form-label form-label--required"
                            >
                                Max Score
                            </label>
                            <input
                                type="number"
                                id="edit-max-score-<?= (int) $grade['grade_id'] ?>"
                                name="max_score"
                                class="form-control"
                                value="<?= htmlspecialchars((string) $grade['max_score'], ENT_QUOTES, 'UTF-8') ?>"
                                min="0.01"
                                step="0.01"
                                required
                                aria-required="true"
                            >
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button
                        type="button"
                        class="btn btn-secondary"
                        onclick="closeModal('edit-modal-<?= (int) $grade['grade_id'] ?>')"
                    >
                        Cancel
                    </button>
                    <button type="submit" class="btn btn-primary">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
<?php endforeach; ?>

<!-- ── Delete Confirmation Modals — Requirement 8.5 ──────────────────────── -->
<?php foreach ($all_grades as $grade): ?>
    <div
        class="modal-overlay"
        id="delete-modal-<?= (int) $grade['grade_id'] ?>"
        role="dialog"
        aria-modal="true"
        aria-labelledby="delete-modal-title-<?= (int) $grade['grade_id'] ?>"
    >
        <div class="modal">
            <div class="modal-header">
                <h3 class="modal-header__title" id="delete-modal-title-<?= (int) $grade['grade_id'] ?>">
                    Confirm Deletion
                </h3>
                <button
                    type="button"
                    class="modal-close"
                    onclick="closeModal('delete-modal-<?= (int) $grade['grade_id'] ?>')"
                    aria-label="Close delete confirmation dialog"
                >
                    &times;
                </button>
            </div>

            <div class="modal-body">
                <p>
                    Are you sure you want to delete the grade for
                    <strong><?= htmlspecialchars($grade['student_name'], ENT_QUOTES, 'UTF-8') ?></strong>
                    on assignment
                    <strong><?= htmlspecialchars($grade['assignment_name'], ENT_QUOTES, 'UTF-8') ?></strong>?
                    This action cannot be undone.
                </p>
            </div>

            <!-- Hidden delete form — submitted when teacher confirms -->
            <form
                id="delete-form-<?= (int) $grade['grade_id'] ?>"
                method="post"
                action=""
                style="display: none;"
            >
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="grade_id" value="<?= (int) $grade['grade_id'] ?>">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
            </form>

            <div class="modal-footer">
                <button
                    type="button"
                    class="btn btn-secondary"
                    onclick="closeModal('delete-modal-<?= (int) $grade['grade_id'] ?>')"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    class="btn btn-danger"
                    onclick="document.getElementById('delete-form-<?= (int) $grade['grade_id'] ?>').submit()"
                >
                    Delete Grade
                </button>
            </div>
        </div>
    </div>
<?php endforeach; ?>

<?php require_once ROOT . '/templates/footer.php'; ?>
