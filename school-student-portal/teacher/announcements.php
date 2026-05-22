<?php
/**
 * Teacher Announcements Page
 *
 * Allows authenticated teachers to create new announcements (school-wide or
 * class-specific) and to archive their own existing announcements.
 * All state-changing operations are protected by CSRF tokens.
 *
 * Requirements: 7.4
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

// ── Fetch teacher's classes (for the audience class selector) ─────────────────

$classes_stmt = $db->prepare(
    'SELECT id, name FROM classes WHERE teacher_id = :tid ORDER BY name ASC'
);
$classes_stmt->execute([':tid' => $teacher_id]);
$teacher_classes = $classes_stmt->fetchAll();

// ── POST handler ─────────────────────────────────────────────────────────────

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // All state-changing POSTs must carry a valid CSRF token.
    csrf_verify();

    $action = $_POST['action'] ?? '';

    // ── CREATE announcement ───────────────────────────────────────────────────
    if ($action === 'create') {
        $required = ['title', 'body', 'audience'];

        if (!validate_required($_POST, $required)) {
            $missing = missing_fields($_POST, $required);
            $error   = 'Please fill in all required fields: ' . implode(', ', $missing) . '.';
        } else {
            $title    = sanitize($_POST['title']);
            $body     = sanitize($_POST['body']);
            $audience = $_POST['audience'];

            // Validate audience value
            if (!in_array($audience, ['school', 'class'], true)) {
                $error = 'Invalid audience selection.';
            } elseif ($title === '') {
                $error = 'Title cannot be empty.';
            } elseif ($body === '') {
                $error = 'Body cannot be empty.';
            } else {
                // For class-specific announcements, a class must be selected
                $class_id = null;
                if ($audience === 'class') {
                    $class_id_post = isset($_POST['class_id']) ? (int) $_POST['class_id'] : 0;

                    if ($class_id_post <= 0) {
                        $error = 'Please select a class for a class-specific announcement.';
                    } else {
                        // Verify the class belongs to this teacher
                        $check = $db->prepare(
                            'SELECT id FROM classes WHERE id = :cid AND teacher_id = :tid LIMIT 1'
                        );
                        $check->execute([':cid' => $class_id_post, ':tid' => $teacher_id]);

                        if (!$check->fetch()) {
                            $error = 'Invalid class selection.';
                        } else {
                            $class_id = $class_id_post;
                        }
                    }
                }

                if ($error === '') {
                    try {
                        $ins = $db->prepare(
                            'INSERT INTO announcements (author_id, title, body, audience, class_id)
                             VALUES (:author_id, :title, :body, :audience, :class_id)'
                        );
                        $ins->execute([
                            ':author_id' => $teacher_id,
                            ':title'     => $title,
                            ':body'      => $body,
                            ':audience'  => $audience,
                            ':class_id'  => $class_id,
                        ]);

                        $success = 'Announcement created successfully.';
                    } catch (PDOException $e) {
                        $error = 'Something went wrong, please try again.';
                    }
                }
            }
        }
    }

    // ── ARCHIVE announcement ──────────────────────────────────────────────────
    elseif ($action === 'archive') {
        $announcement_id = isset($_POST['announcement_id']) ? (int) $_POST['announcement_id'] : 0;

        if ($announcement_id <= 0) {
            $error = 'Invalid announcement ID.';
        } else {
            // Verify the announcement belongs to this teacher before archiving
            $check = $db->prepare(
                'SELECT id FROM announcements WHERE id = :aid AND author_id = :tid LIMIT 1'
            );
            $check->execute([':aid' => $announcement_id, ':tid' => $teacher_id]);

            if (!$check->fetch()) {
                $error = 'Announcement not found or access denied.';
            } else {
                try {
                    $upd = $db->prepare(
                        "UPDATE announcements SET active_status = 'archived' WHERE id = :aid"
                    );
                    $upd->execute([':aid' => $announcement_id]);

                    $success = 'Announcement archived successfully.';
                } catch (PDOException $e) {
                    $error = 'Something went wrong, please try again.';
                }
            }
        }
    }
}

// ── Data queries ─────────────────────────────────────────────────────────────

// Fetch all of this teacher's own announcements (active and archived)
$ann_stmt = $db->prepare(
    "SELECT a.id,
            a.title,
            a.body,
            a.audience,
            a.class_id,
            a.posted_at,
            a.active_status,
            c.name AS class_name
       FROM announcements a
       LEFT JOIN classes  c ON c.id = a.class_id
      WHERE a.author_id = :tid
      ORDER BY a.posted_at DESC"
);
$ann_stmt->execute([':tid' => $teacher_id]);
$my_announcements = $ann_stmt->fetchAll();

// ── Page render ───────────────────────────────────────────────────────────────

$page_title = 'Announcements';
require_once ROOT . '/templates/header.php';
require_once ROOT . '/templates/nav.php';
?>

<main class="main-content" id="main-content">

    <section class="page-header" aria-label="Page header">
        <h1 class="page-title">Announcements</h1>
        <p class="page-subtitle">Create and manage announcements for your classes or the whole school.</p>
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

    <!-- ── Create Announcement Form — Requirement 7.4 ────────────────────── -->
    <section class="card" style="margin-bottom: var(--space-8);" aria-labelledby="create-ann-heading">
        <div class="card-header">
            <h2 class="card-header__title" id="create-ann-heading">Create New Announcement</h2>
        </div>
        <div class="card-body">
            <form method="post" action="" class="form" aria-label="Create new announcement">
                <input type="hidden" name="action" value="create">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">

                <!-- Title -->
                <div class="form-group">
                    <label for="ann-title" class="form-label form-label--required">Title</label>
                    <input
                        type="text"
                        id="ann-title"
                        name="title"
                        class="form-control"
                        placeholder="e.g. Upcoming Exam Reminder"
                        maxlength="200"
                        required
                        aria-required="true"
                        value="<?= isset($_POST['title']) && $error !== '' ? htmlspecialchars(sanitize($_POST['title']), ENT_QUOTES, 'UTF-8') : '' ?>"
                    >
                </div>

                <!-- Body -->
                <div class="form-group">
                    <label for="ann-body" class="form-label form-label--required">Message</label>
                    <textarea
                        id="ann-body"
                        name="body"
                        class="form-control"
                        rows="5"
                        placeholder="Write your announcement here…"
                        required
                        aria-required="true"
                    ><?= isset($_POST['body']) && $error !== '' ? htmlspecialchars(sanitize($_POST['body']), ENT_QUOTES, 'UTF-8') : '' ?></textarea>
                </div>

                <!-- Audience selector -->
                <div class="form-row">
                    <div class="form-group">
                        <label for="ann-audience" class="form-label form-label--required">Audience</label>
                        <select
                            id="ann-audience"
                            name="audience"
                            class="form-control"
                            required
                            aria-required="true"
                            onchange="toggleClassSelector(this.value)"
                        >
                            <option value="">— Select audience —</option>
                            <option value="school"<?= (isset($_POST['audience']) && $_POST['audience'] === 'school') ? ' selected' : '' ?>>
                                School-wide
                            </option>
                            <option value="class"<?= (isset($_POST['audience']) && $_POST['audience'] === 'class') ? ' selected' : '' ?>>
                                Specific Class
                            </option>
                        </select>
                    </div>

                    <!-- Optional class selector (shown only when audience = 'class') -->
                    <div
                        class="form-group"
                        id="class-selector-group"
                        style="<?= (isset($_POST['audience']) && $_POST['audience'] === 'class') ? '' : 'display:none;' ?>"
                        aria-hidden="<?= (isset($_POST['audience']) && $_POST['audience'] === 'class') ? 'false' : 'true' ?>"
                    >
                        <label for="ann-class-id" class="form-label">Class</label>
                        <select
                            id="ann-class-id"
                            name="class_id"
                            class="form-control"
                        >
                            <option value="">— Select a class —</option>
                            <?php foreach ($teacher_classes as $cls): ?>
                                <option
                                    value="<?= htmlspecialchars((string) $cls['id'], ENT_QUOTES, 'UTF-8') ?>"
                                    <?= (isset($_POST['class_id']) && (int) $_POST['class_id'] === (int) $cls['id']) ? 'selected' : '' ?>
                                >
                                    <?= htmlspecialchars($cls['name'], ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (empty($teacher_classes)): ?>
                            <p class="form-hint" style="font-size: var(--text-sm); color: var(--color-text-muted); margin-top: var(--space-1);">
                                You have no classes assigned. Only school-wide announcements are available.
                            </p>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">Post Announcement</button>
                </div>
            </form>
        </div>
    </section>

    <!-- ── My Announcements List — Requirement 7.4 ───────────────────────── -->
    <section class="card" aria-labelledby="my-ann-heading">
        <div class="card-header">
            <h2 class="card-header__title" id="my-ann-heading">My Announcements</h2>
        </div>
        <div class="card-body" style="padding: 0;">
            <?php if (empty($my_announcements)): ?>
                <p class="empty-state" style="padding: var(--space-6);">You have not posted any announcements yet.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table--striped table--hover" aria-label="My announcements">
                        <thead>
                            <tr>
                                <th scope="col">Title</th>
                                <th scope="col">Audience</th>
                                <th scope="col">Class</th>
                                <th scope="col">Posted</th>
                                <th scope="col">Status</th>
                                <th scope="col">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($my_announcements as $ann): ?>
                                <tr>
                                    <td>
                                        <strong><?= htmlspecialchars($ann['title'], ENT_QUOTES, 'UTF-8') ?></strong>
                                        <p style="font-size: var(--text-sm); color: var(--color-text-muted); margin: var(--space-1) 0 0;">
                                            <?= htmlspecialchars(
                                                mb_strimwidth($ann['body'], 0, 80, '…'),
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>
                                        </p>
                                    </td>
                                    <td>
                                        <?php if ($ann['audience'] === 'school'): ?>
                                            <span class="badge badge-active">School-wide</span>
                                        <?php else: ?>
                                            <span class="badge badge-warning">Class</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?= $ann['class_name']
                                            ? htmlspecialchars($ann['class_name'], ENT_QUOTES, 'UTF-8')
                                            : '<span style="color: var(--color-text-muted);">—</span>' ?>
                                    </td>
                                    <td>
                                        <time datetime="<?= htmlspecialchars($ann['posted_at'], ENT_QUOTES, 'UTF-8') ?>">
                                            <?= htmlspecialchars(
                                                date('M j, Y', strtotime($ann['posted_at'])),
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>
                                        </time>
                                    </td>
                                    <td>
                                        <?php if ($ann['active_status'] === 'active'): ?>
                                            <span class="badge badge-active">Active</span>
                                        <?php else: ?>
                                            <span class="badge badge-inactive">Archived</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($ann['active_status'] === 'active'): ?>
                                            <button
                                                type="button"
                                                class="btn btn-secondary btn-sm"
                                                onclick="openModal('archive-modal-<?= (int) $ann['id'] ?>')"
                                                aria-label="Archive announcement: <?= htmlspecialchars($ann['title'], ENT_QUOTES, 'UTF-8') ?>"
                                            >
                                                Archive
                                            </button>
                                        <?php else: ?>
                                            <span style="font-size: var(--text-sm); color: var(--color-text-muted);">Archived</span>
                                        <?php endif; ?>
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

<!-- ── Archive Confirmation Modals ───────────────────────────────────────── -->
<?php foreach ($my_announcements as $ann): if ($ann['active_status'] !== 'active') continue; ?>
    <div
        class="modal-overlay"
        id="archive-modal-<?= (int) $ann['id'] ?>"
        role="dialog"
        aria-modal="true"
        aria-labelledby="archive-modal-title-<?= (int) $ann['id'] ?>"
    >
        <div class="modal">
            <div class="modal-header">
                <h3 class="modal-header__title" id="archive-modal-title-<?= (int) $ann['id'] ?>">
                    Archive Announcement
                </h3>
                <button
                    type="button"
                    class="modal-close"
                    onclick="closeModal('archive-modal-<?= (int) $ann['id'] ?>')"
                    aria-label="Close archive dialog"
                >
                    &times;
                </button>
            </div>

            <div class="modal-body">
                <p>
                    Are you sure you want to archive
                    <strong><?= htmlspecialchars($ann['title'], ENT_QUOTES, 'UTF-8') ?></strong>?
                    It will no longer be visible to students.
                </p>
            </div>

            <div class="modal-footer">
                <button
                    type="button"
                    class="btn btn-secondary"
                    onclick="closeModal('archive-modal-<?= (int) $ann['id'] ?>')"
                >
                    Cancel
                </button>

                <form method="post" action="" style="display:inline;">
                    <input type="hidden" name="action" value="archive">
                    <input type="hidden" name="announcement_id" value="<?= (int) $ann['id'] ?>">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                    <button type="submit" class="btn btn-danger">Archive</button>
                </form>
            </div>
        </div>
    </div>
<?php endforeach; ?>

<!-- ── Inline JS: toggle class selector visibility ───────────────────────── -->
<script>
    function toggleClassSelector(audienceValue) {
        var group = document.getElementById('class-selector-group');
        if (!group) return;
        if (audienceValue === 'class') {
            group.style.display = '';
            group.setAttribute('aria-hidden', 'false');
        } else {
            group.style.display = 'none';
            group.setAttribute('aria-hidden', 'true');
        }
    }
</script>

<?php require_once ROOT . '/templates/footer.php'; ?>
