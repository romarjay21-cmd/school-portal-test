<?php
/**
 * Student Grades Page
 *
 * Displays all grades for the authenticated student, organised by subject
 * (class).  Supports an optional GET parameter `subject` (class_id) to
 * filter the view to a single subject.  Calculates and displays the
 * arithmetic-mean average per subject as a percentage.
 *
 * Requirements: 4.1, 4.2, 4.3, 4.4, 4.5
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

// Requirement 4.5 — optional subject (class_id) filter via GET parameter
$filter_class_id = null;
if (isset($_GET['subject']) && ctype_digit((string) $_GET['subject'])) {
    $filter_class_id = (int) $_GET['subject'];
}

// ── Data queries ─────────────────────────────────────────────────────────────

// 1. All classes the student is enrolled in — used to populate the filter
//    dropdown and to iterate subjects when no filter is active.
//    Requirement 4.1, 4.5
$stmt = $db->prepare(
    "SELECT c.id, c.name
       FROM classes     c
       JOIN enrollments e ON e.class_id   = c.id
                         AND e.student_id = :sid
      ORDER BY c.name ASC"
);
$stmt->execute([':sid' => $student_id]);
$enrolled_classes = $stmt->fetchAll();

// 2. Grades for the student, optionally filtered by class.
//    Each row carries enough data to group by class and render the table.
//    Requirement 4.1, 4.2, 4.5
if ($filter_class_id !== null) {
    $stmt = $db->prepare(
        "SELECT g.score,
                g.posted_at,
                a.name      AS assignment_name,
                a.max_score,
                c.id        AS class_id,
                c.name      AS class_name
           FROM grades      g
           JOIN assignments a ON a.id       = g.assignment_id
           JOIN classes     c ON c.id       = a.class_id
          WHERE g.student_id = :sid
            AND c.id         = :cid
          ORDER BY c.name ASC, g.posted_at DESC"
    );
    $stmt->execute([':sid' => $student_id, ':cid' => $filter_class_id]);
} else {
    $stmt = $db->prepare(
        "SELECT g.score,
                g.posted_at,
                a.name      AS assignment_name,
                a.max_score,
                c.id        AS class_id,
                c.name      AS class_name
           FROM grades      g
           JOIN assignments a ON a.id       = g.assignment_id
           JOIN classes     c ON c.id       = a.class_id
          WHERE g.student_id = :sid
          ORDER BY c.name ASC, g.posted_at DESC"
    );
    $stmt->execute([':sid' => $student_id]);
}
$all_grades = $stmt->fetchAll();

// 3. Group grades by class_id for rendering.
//    Requirement 4.2, 4.3
$grades_by_class = [];
foreach ($all_grades as $row) {
    $cid = $row['class_id'];
    if (!isset($grades_by_class[$cid])) {
        $grades_by_class[$cid] = [
            'class_name' => $row['class_name'],
            'grades'     => [],
        ];
    }
    $grades_by_class[$cid]['grades'][] = $row;
}

// 4. Determine which classes to display.
//    When a filter is active, show only that class (even if no grades exist).
//    When no filter is active, show all enrolled classes.
if ($filter_class_id !== null) {
    // Build a display list containing just the filtered class.
    $display_classes = [];
    foreach ($enrolled_classes as $ec) {
        if ((int) $ec['id'] === $filter_class_id) {
            $display_classes[] = $ec;
            break;
        }
    }
    // If the class_id is not one the student is enrolled in, show nothing.
} else {
    $display_classes = $enrolled_classes;
}

// ── Page render ───────────────────────────────────────────────────────────────

$page_title = 'My Grades';
require_once ROOT . '/templates/header.php';
require_once ROOT . '/templates/nav.php';
?>

<main class="main-content" id="main-content">

    <section class="page-header" aria-label="Page header">
        <h1 class="page-title">My Grades</h1>
        <p class="page-subtitle">View your grades organised by subject.</p>
    </section>

    <!-- ── Subject filter form — Requirement 4.5 ──────────────────────────── -->
    <section class="card" aria-label="Subject filter" style="margin-bottom: var(--space-6);">
        <div class="card-body">
            <form method="get" action="" class="filter-form" role="search" aria-label="Filter grades by subject">
                <label for="subject-select" class="form-label">Filter by subject:</label>
                <div class="filter-form__controls">
                    <select
                        id="subject-select"
                        name="subject"
                        class="form-control"
                        aria-label="Select a subject to filter grades"
                    >
                        <option value="">— All subjects —</option>
                        <?php foreach ($enrolled_classes as $ec): ?>
                            <option
                                value="<?= htmlspecialchars((string) $ec['id'], ENT_QUOTES, 'UTF-8') ?>"
                                <?= ($filter_class_id === (int) $ec['id']) ? 'selected' : '' ?>
                            >
                                <?= htmlspecialchars($ec['name'], ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-primary">Apply</button>
                    <?php if ($filter_class_id !== null): ?>
                        <a href="<?= htmlspecialchars(BASE_URL . 'student/grades.php', ENT_QUOTES, 'UTF-8') ?>"
                           class="btn btn-secondary">Clear filter</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </section>

    <!-- ── Grades by subject — Requirements 4.1, 4.2, 4.3, 4.4 ──────────── -->
    <?php if (empty($display_classes)): ?>
        <div class="card">
            <div class="card-body">
                <p class="empty-state">You are not enrolled in any classes.</p>
            </div>
        </div>
    <?php else: ?>
        <?php foreach ($display_classes as $class): ?>
            <?php
                $cid        = (int) $class['id'];
                $class_name = $class['name'];
                $subject_grades = $grades_by_class[$cid]['grades'] ?? [];

                // Requirement 4.3 — calculate average as arithmetic mean of
                // (score / max_score * 100) across all grades for this subject.
                $average = null;
                if (!empty($subject_grades)) {
                    $sum = 0.0;
                    foreach ($subject_grades as $g) {
                        if ($g['max_score'] > 0) {
                            $sum += ($g['score'] / $g['max_score']) * 100;
                        }
                    }
                    $average = $sum / count($subject_grades);
                }

                // Badge colour based on average percentage.
                if ($average !== null) {
                    if ($average >= 75) {
                        $avg_badge = 'badge-active';
                    } elseif ($average >= 50) {
                        $avg_badge = 'badge-warning';
                    } else {
                        $avg_badge = 'badge-inactive';
                    }
                }
            ?>
            <section
                class="card grade-subject"
                aria-labelledby="subject-heading-<?= $cid ?>"
                style="margin-bottom: var(--space-6);"
            >
                <div class="card-header grade-subject__header">
                    <h2
                        class="card-header__title grade-subject__name"
                        id="subject-heading-<?= $cid ?>"
                    >
                        <?= htmlspecialchars($class_name, ENT_QUOTES, 'UTF-8') ?>
                    </h2>
                    <?php if ($average !== null): ?>
                        <span class="grade-subject__average">
                            Average:
                            <span class="badge <?= htmlspecialchars($avg_badge, ENT_QUOTES, 'UTF-8') ?>">
                                <?= htmlspecialchars(number_format($average, 1), ENT_QUOTES, 'UTF-8') ?>%
                            </span>
                        </span>
                    <?php endif; ?>
                </div>

                <div class="card-body">
                    <?php if (empty($subject_grades)): ?>
                        <!-- Requirement 4.4 — no grades message -->
                        <p class="empty-state">No grades recorded yet.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table
                                class="table table--striped table--hover"
                                aria-label="Grades for <?= htmlspecialchars($class_name, ENT_QUOTES, 'UTF-8') ?>"
                            >
                                <thead>
                                    <tr>
                                        <th scope="col">Assignment</th>
                                        <th scope="col">Score</th>
                                        <th scope="col">Max Score</th>
                                        <th scope="col">Percentage</th>
                                        <th scope="col">Date Posted</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($subject_grades as $grade): ?>
                                        <?php
                                            $pct = ($grade['max_score'] > 0)
                                                ? round(($grade['score'] / $grade['max_score']) * 100, 1)
                                                : 0;
                                            if ($pct >= 75) {
                                                $row_badge = 'badge-active';
                                            } elseif ($pct >= 50) {
                                                $row_badge = 'badge-warning';
                                            } else {
                                                $row_badge = 'badge-inactive';
                                            }
                                        ?>
                                        <tr>
                                            <td><?= htmlspecialchars($grade['assignment_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                            <td><?= htmlspecialchars((string) $grade['score'], ENT_QUOTES, 'UTF-8') ?></td>
                                            <td><?= htmlspecialchars((string) $grade['max_score'], ENT_QUOTES, 'UTF-8') ?></td>
                                            <td>
                                                <span class="badge <?= htmlspecialchars($row_badge, ENT_QUOTES, 'UTF-8') ?>">
                                                    <?= htmlspecialchars((string) $pct, ENT_QUOTES, 'UTF-8') ?>%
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
        <?php endforeach; ?>
    <?php endif; ?>

</main>

<?php require_once ROOT . '/templates/footer.php'; ?>
