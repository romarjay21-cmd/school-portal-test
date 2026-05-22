<?php
/**
 * Admin User Management Page
 *
 * Allows authenticated admins to create, edit, and deactivate user accounts.
 * All state-changing operations are protected by CSRF tokens and validated
 * with the shared validator helpers.
 *
 * Requirements: 10.1, 10.2, 10.3, 10.4, 10.5
 */

// ── Bootstrap ────────────────────────────────────────────────────────────────

define('ROOT', dirname(__DIR__));

require_once ROOT . '/includes/auth.php';       // starts session, provides helpers
require_once ROOT . '/includes/csrf.php';
require_once ROOT . '/includes/validator.php';
require_once ROOT . '/config/db.php';

// Requirement 1.7 — redirect unauthenticated users to login
require_auth();

// Requirement 2.3 — return 403 for non-admin roles
require_role(['admin']);

// ── Shared state ─────────────────────────────────────────────────────────────

$db      = get_db();
$success = '';
$error   = '';

// ── POST handler ─────────────────────────────────────────────────────────────

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // All state-changing POSTs must carry a valid CSRF token.
    csrf_verify();

    $action = $_POST['action'] ?? '';

    // ── CREATE user ──────────────────────────────────────────────────────────
    if ($action === 'create') {
        $required = ['full_name', 'username', 'role', 'password'];

        if (!validate_required($_POST, $required)) {
            $missing = missing_fields($_POST, $required);
            $error   = 'Please fill in all required fields: ' . implode(', ', $missing) . '.';
        } else {
            $full_name = sanitize($_POST['full_name']);
            $username  = sanitize($_POST['username']);
            $role      = sanitize($_POST['role']);
            $password  = $_POST['password']; // plain-text; will be hashed

            // Validate role value
            $valid_roles = ['student', 'teacher', 'admin'];
            if (!in_array($role, $valid_roles, true)) {
                $error = 'Invalid role selected.';
            } elseif ($full_name === '') {
                $error = 'Full name cannot be empty.';
            } elseif ($username === '') {
                $error = 'Username cannot be empty.';
            } elseif (strlen($password) < 1) {
                $error = 'Password cannot be empty.';
            } else {
                // Requirement 10.3 — check username uniqueness
                $check = $db->prepare(
                    'SELECT id FROM users WHERE username = :username LIMIT 1'
                );
                $check->execute([':username' => $username]);

                if ($check->fetch()) {
                    // Requirement 10.3 — username already taken
                    $error = 'Username already taken.';
                } else {
                    try {
                        // Requirement 1.8 — hash password with bcrypt
                        $password_hash = password_hash($password, PASSWORD_BCRYPT);

                        $ins = $db->prepare(
                            'INSERT INTO users (username, password_hash, full_name, role, status)
                             VALUES (:username, :password_hash, :full_name, :role, \'active\')'
                        );
                        $ins->execute([
                            ':username'      => $username,
                            ':password_hash' => $password_hash,
                            ':full_name'     => $full_name,
                            ':role'          => $role,
                        ]);

                        $success = 'User created successfully.';
                    } catch (PDOException $e) {
                        if ($e->getCode() === '23000') {
                            $error = 'Username already taken.';
                        } else {
                            $error = 'Something went wrong, please try again.';
                        }
                    }
                }
            }
        }
    }

    // ── EDIT user ────────────────────────────────────────────────────────────
    elseif ($action === 'edit') {
        $required = ['user_id', 'full_name', 'role'];

        if (!validate_required($_POST, $required)) {
            $error = 'Please fill in all required fields.';
        } else {
            $user_id   = (int) $_POST['user_id'];
            $full_name = sanitize($_POST['full_name']);
            $role      = sanitize($_POST['role']);

            $valid_roles = ['student', 'teacher', 'admin'];
            if (!in_array($role, $valid_roles, true)) {
                $error = 'Invalid role selected.';
            } elseif ($full_name === '') {
                $error = 'Full name cannot be empty.';
            } elseif ($user_id <= 0) {
                $error = 'Invalid user ID.';
            } else {
                try {
                    // Requirement 10.4 — update name and role
                    $upd = $db->prepare(
                        'UPDATE users SET full_name = :full_name, role = :role WHERE id = :id'
                    );
                    $upd->execute([
                        ':full_name' => $full_name,
                        ':role'      => $role,
                        ':id'        => $user_id,
                    ]);

                    $success = 'User updated successfully.';
                } catch (PDOException $e) {
                    $error = 'Something went wrong, please try again.';
                }
            }
        }
    }

    // ── DEACTIVATE user ──────────────────────────────────────────────────────
    elseif ($action === 'deactivate') {
        $user_id = isset($_POST['user_id']) ? (int) $_POST['user_id'] : 0;

        if ($user_id <= 0) {
            $error = 'Invalid user ID.';
        } else {
            try {
                // Requirement 10.5 — set status to inactive
                $upd = $db->prepare(
                    'UPDATE users SET status = \'inactive\' WHERE id = :id'
                );
                $upd->execute([':id' => $user_id]);

                $success = 'User account deactivated.';
            } catch (PDOException $e) {
                $error = 'Something went wrong, please try again.';
            }
        }
    }
}

// ── Pagination ────────────────────────────────────────────────────────────────

// Requirement 10.1 — paginated list, 20 users per page
$per_page    = 20;
$page        = max(1, (int) ($_GET['page'] ?? 1));
$offset      = ($page - 1) * $per_page;

$count_stmt  = $db->query('SELECT COUNT(*) FROM users');
$total_users = (int) $count_stmt->fetchColumn();
$total_pages = (int) ceil($total_users / $per_page);
$page        = min($page, max(1, $total_pages)); // clamp to valid range

// ── Data query ────────────────────────────────────────────────────────────────

// Requirement 10.1 — list all users with name, role, and status
$stmt = $db->prepare(
    'SELECT id, username, full_name, role, status, created_at
       FROM users
      ORDER BY full_name ASC
      LIMIT :limit OFFSET :offset'
);
$stmt->bindValue(':limit',  $per_page, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset,   PDO::PARAM_INT);
$stmt->execute();
$users = $stmt->fetchAll();

// ── Page render ───────────────────────────────────────────────────────────────

$page_title = 'User Management';
require_once ROOT . '/templates/header.php';
require_once ROOT . '/templates/nav.php';
?>

<main class="main-content" id="main-content">

    <section class="page-header" aria-label="Page header">
        <h1 class="page-title">User Management</h1>
        <p class="page-subtitle">Create, edit, and deactivate user accounts.</p>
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

    <!-- ── Create User Form — Requirements 10.2, 10.3 ────────────────────── -->
    <section class="card" style="margin-bottom: var(--space-8);" aria-labelledby="create-user-heading">
        <div class="card-header">
            <h2 class="card-header__title" id="create-user-heading">Create New User</h2>
        </div>
        <div class="card-body">
            <form method="post" action="" class="form" aria-label="Create new user">
                <input type="hidden" name="action" value="create">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">

                <div class="form-row">
                    <div class="form-group">
                        <label for="create-full-name" class="form-label form-label--required">Full Name</label>
                        <input
                            type="text"
                            id="create-full-name"
                            name="full_name"
                            class="form-control"
                            placeholder="e.g. Jane Smith"
                            maxlength="100"
                            required
                            aria-required="true"
                        >
                    </div>

                    <div class="form-group">
                        <label for="create-username" class="form-label form-label--required">Username</label>
                        <input
                            type="text"
                            id="create-username"
                            name="username"
                            class="form-control"
                            placeholder="e.g. jsmith"
                            maxlength="50"
                            required
                            aria-required="true"
                        >
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="create-role" class="form-label form-label--required">Role</label>
                        <select
                            id="create-role"
                            name="role"
                            class="form-control"
                            required
                            aria-required="true"
                        >
                            <option value="">— Select a role —</option>
                            <option value="student">Student</option>
                            <option value="teacher">Teacher</option>
                            <option value="admin">Admin</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="create-password" class="form-label form-label--required">Temporary Password</label>
                        <input
                            type="password"
                            id="create-password"
                            name="password"
                            class="form-control"
                            placeholder="Temporary password"
                            required
                            aria-required="true"
                        >
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">Create User</button>
                </div>
            </form>
        </div>
    </section>

    <!-- ── Users List — Requirement 10.1 ─────────────────────────────────── -->
    <section class="card" aria-labelledby="users-list-heading">
        <div class="card-header">
            <h2 class="card-header__title" id="users-list-heading">
                All Users
                <span style="font-size: var(--text-sm); font-weight: normal; color: var(--color-text-muted);">
                    (<?= $total_users ?> total)
                </span>
            </h2>
        </div>
        <div class="card-body" style="padding: 0;">
            <?php if (empty($users)): ?>
                <p class="empty-state" style="padding: var(--space-6);">No users found.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table--striped table--hover" aria-label="All users">
                        <thead>
                            <tr>
                                <th scope="col">Full Name</th>
                                <th scope="col">Username</th>
                                <th scope="col">Role</th>
                                <th scope="col">Status</th>
                                <th scope="col">Created</th>
                                <th scope="col">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $user): ?>
                                <tr>
                                    <td><?= htmlspecialchars($user['full_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars($user['username'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td>
                                        <span class="badge badge-<?= $user['role'] === 'admin' ? 'danger' : ($user['role'] === 'teacher' ? 'warning' : 'info') ?>">
                                            <?= htmlspecialchars(ucfirst($user['role']), ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge badge-<?= $user['status'] === 'active' ? 'success' : 'secondary' ?>">
                                            <?= htmlspecialchars(ucfirst($user['status']), ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    </td>
                                    <td>
                                        <time datetime="<?= htmlspecialchars($user['created_at'], ENT_QUOTES, 'UTF-8') ?>">
                                            <?= htmlspecialchars(
                                                date('M j, Y', strtotime($user['created_at'])),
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
                                                onclick="openModal('edit-modal-<?= (int) $user['id'] ?>')"
                                                aria-label="Edit user <?= htmlspecialchars($user['full_name'], ENT_QUOTES, 'UTF-8') ?>"
                                            >
                                                Edit
                                            </button>

                                            <?php if ($user['status'] === 'active'): ?>
                                                <!-- Deactivate button opens confirmation modal -->
                                                <button
                                                    type="button"
                                                    class="btn btn-danger btn-sm"
                                                    onclick="openModal('deactivate-modal-<?= (int) $user['id'] ?>')"
                                                    aria-label="Deactivate user <?= htmlspecialchars($user['full_name'], ENT_QUOTES, 'UTF-8') ?>"
                                                >
                                                    Deactivate
                                                </button>
                                            <?php else: ?>
                                                <span
                                                    class="badge badge-secondary"
                                                    style="padding: var(--space-1) var(--space-2);"
                                                    aria-label="User is already inactive"
                                                >
                                                    Inactive
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- ── Pagination ─────────────────────────────────────────── -->
                <?php if ($total_pages > 1): ?>
                    <nav
                        class="pagination"
                        aria-label="User list pagination"
                        style="padding: var(--space-4) var(--space-6); display: flex; gap: var(--space-2); align-items: center;"
                    >
                        <?php if ($page > 1): ?>
                            <a
                                href="?page=<?= $page - 1 ?>"
                                class="btn btn-secondary btn-sm"
                                aria-label="Previous page"
                            >
                                &laquo; Previous
                            </a>
                        <?php endif; ?>

                        <?php for ($p = 1; $p <= $total_pages; $p++): ?>
                            <a
                                href="?page=<?= $p ?>"
                                class="btn <?= $p === $page ? 'btn-primary' : 'btn-secondary' ?> btn-sm"
                                <?= $p === $page ? 'aria-current="page"' : '' ?>
                            >
                                <?= $p ?>
                            </a>
                        <?php endfor; ?>

                        <?php if ($page < $total_pages): ?>
                            <a
                                href="?page=<?= $page + 1 ?>"
                                class="btn btn-secondary btn-sm"
                                aria-label="Next page"
                            >
                                Next &raquo;
                            </a>
                        <?php endif; ?>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </section>

</main>

<!-- ── Edit User Modals — Requirement 10.4 ───────────────────────────────── -->
<?php foreach ($users as $user): ?>
    <div
        class="modal-overlay"
        id="edit-modal-<?= (int) $user['id'] ?>"
        role="dialog"
        aria-modal="true"
        aria-labelledby="edit-modal-title-<?= (int) $user['id'] ?>"
    >
        <div class="modal">
            <div class="modal-header">
                <h3 class="modal-header__title" id="edit-modal-title-<?= (int) $user['id'] ?>">
                    Edit User
                </h3>
                <button
                    type="button"
                    class="modal-close"
                    onclick="closeModal('edit-modal-<?= (int) $user['id'] ?>')"
                    aria-label="Close edit dialog"
                >
                    &times;
                </button>
            </div>

            <form method="post" action="">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="user_id" value="<?= (int) $user['id'] ?>">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">

                <div class="modal-body">
                    <p style="margin-bottom: var(--space-4); font-size: var(--text-sm); color: var(--color-text-muted);">
                        Editing account for
                        <strong><?= htmlspecialchars($user['username'], ENT_QUOTES, 'UTF-8') ?></strong>
                    </p>

                    <div class="form-group">
                        <label
                            for="edit-full-name-<?= (int) $user['id'] ?>"
                            class="form-label form-label--required"
                        >
                            Full Name
                        </label>
                        <input
                            type="text"
                            id="edit-full-name-<?= (int) $user['id'] ?>"
                            name="full_name"
                            class="form-control"
                            value="<?= htmlspecialchars($user['full_name'], ENT_QUOTES, 'UTF-8') ?>"
                            maxlength="100"
                            required
                            aria-required="true"
                        >
                    </div>

                    <div class="form-group">
                        <label
                            for="edit-role-<?= (int) $user['id'] ?>"
                            class="form-label form-label--required"
                        >
                            Role
                        </label>
                        <select
                            id="edit-role-<?= (int) $user['id'] ?>"
                            name="role"
                            class="form-control"
                            required
                            aria-required="true"
                        >
                            <option value="student" <?= $user['role'] === 'student' ? 'selected' : '' ?>>Student</option>
                            <option value="teacher" <?= $user['role'] === 'teacher' ? 'selected' : '' ?>>Teacher</option>
                            <option value="admin"   <?= $user['role'] === 'admin'   ? 'selected' : '' ?>>Admin</option>
                        </select>
                    </div>
                </div>

                <div class="modal-footer">
                    <button
                        type="button"
                        class="btn btn-secondary"
                        onclick="closeModal('edit-modal-<?= (int) $user['id'] ?>')"
                    >
                        Cancel
                    </button>
                    <button type="submit" class="btn btn-primary">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
<?php endforeach; ?>

<!-- ── Deactivate Confirmation Modals — Requirement 10.5 ─────────────────── -->
<?php foreach ($users as $user): if ($user['status'] !== 'active') continue; ?>
    <div
        class="modal-overlay"
        id="deactivate-modal-<?= (int) $user['id'] ?>"
        role="dialog"
        aria-modal="true"
        aria-labelledby="deactivate-modal-title-<?= (int) $user['id'] ?>"
    >
        <div class="modal">
            <div class="modal-header">
                <h3 class="modal-header__title" id="deactivate-modal-title-<?= (int) $user['id'] ?>">
                    Deactivate User
                </h3>
                <button
                    type="button"
                    class="modal-close"
                    onclick="closeModal('deactivate-modal-<?= (int) $user['id'] ?>')"
                    aria-label="Close deactivate dialog"
                >
                    &times;
                </button>
            </div>

            <div class="modal-body">
                <p>
                    Are you sure you want to deactivate
                    <strong><?= htmlspecialchars($user['full_name'], ENT_QUOTES, 'UTF-8') ?></strong>
                    (<em><?= htmlspecialchars($user['username'], ENT_QUOTES, 'UTF-8') ?></em>)?
                </p>
                <p style="margin-top: var(--space-2); font-size: var(--text-sm); color: var(--color-text-muted);">
                    This will prevent the user from logging in. The account can be reactivated by editing the user record directly in the database.
                </p>
            </div>

            <form method="post" action="">
                <input type="hidden" name="action" value="deactivate">
                <input type="hidden" name="user_id" value="<?= (int) $user['id'] ?>">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">

                <div class="modal-footer">
                    <button
                        type="button"
                        class="btn btn-secondary"
                        onclick="closeModal('deactivate-modal-<?= (int) $user['id'] ?>')"
                    >
                        Cancel
                    </button>
                    <button type="submit" class="btn btn-danger">Deactivate</button>
                </div>
            </form>
        </div>
    </div>
<?php endforeach; ?>

<?php require_once ROOT . '/templates/footer.php'; ?>
