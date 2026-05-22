<?php
/**
 * Admin Dashboard
 *
 * Displays the admin's personalised dashboard: full name, current date,
 * and summary counts for total users, total classes, and the three most
 * recent active announcements.
 *
 * Requirements: 2.3
 */

// ── Bootstrap ────────────────────────────────────────────────────────────────

define('ROOT', dirname(__DIR__));

require_once ROOT . '/includes/auth.php';   // starts session, provides helpers
require_once ROOT . '/config/db.php';

// Requirement 1.7 — redirect unauthenticated users to login
require_auth();

// Requirement 2.3 — return 403 for non-admin roles
require_role(['admin']);

// ── Data queries ─────────────────────────────────────────────────────────────

$admin_id = current_user_id();
$db       = get_db();

// 1. Admin full name (Requirement 2.3)
$stmt = $db->prepare(
    'SELECT full_name FROM users WHERE id = :id LIMIT 1'
);
$stmt->execute([':id' => $admin_id]);
$admin     = $stmt->fetch();
$full_name = $admin ? htmlspecialchars($admin['full_name'], ENT_QUOTES, 'UTF-8') : 'Admin';

// 2. Total user count
$stmt        = $db->query('SELECT COUNT(*) AS total FROM users');
$total_users = (int) $stmt->fetchColumn();

// 3. Total class count
$stmt          = $db->query('SELECT COUNT(*) AS total FROM classes');
$total_classes = (int) $stmt->fetchColumn();

// 4. Three most recent active announcements (school-wide)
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
      ORDER BY a.posted_at DESC
      LIMIT 3"
);
$stmt->execute();
$announcements = $stmt->fetchAll();

// ── Page render ───────────────────────────────────────────────────────────────

$page_title = 'Admin Dashboard';
require_once ROOT . '/templates/header.php';
require_once ROOT . '/templates/nav.php';
?>

<main class="main-content" id="main-content">

    <!-- Welcome banner — Requirement 2.3 -->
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

        <!-- ── Summary counts card ───────────────────────────────────────── -->
        <section class="card" aria-labelledby="summary-heading">
            <div class="card-header">
                <h2 class="card-header__title" id="summary-heading">Portal Overview</h2>
                <a href="<?= htmlspecialchars(BASE_URL . 'admin/users.php', ENT_QUOTES, 'UTF-8') ?>"
                   class="btn btn-ghost btn-sm">Manage Users</a>
            </div>
            <div class="card-body">
                <div class="stats-grid" style="display: flex; gap: var(--space-6); flex-wrap: wrap;">

                    <!-- Total Users -->
                    <div class="stat-card" style="flex: 1; min-width: 140px; text-align: center; padding: var(--space-6); background: var(--color-surface); border-radius: var(--radius-md); border: 1px solid var(--color-border);">
                        <p class="stat-card__value" style="font-size: 2.5rem; font-weight: var(--font-bold); color: var(--color-primary); margin: 0;">
                            <?= $total_users ?>
                        </p>
                        <p class="stat-card__label" style="color: var(--color-text-muted); margin: var(--space-1) 0 0;">
                            Total Users
                        </p>
                    </div>

                    <!-- Total Classes -->
                    <div class="stat-card" style="flex: 1; min-width: 140px; text-align: center; padding: var(--space-6); background: var(--color-surface); border-radius: var(--radius-md); border: 1px solid var(--color-border);">
                        <p class="stat-card__value" style="font-size: 2.5rem; font-weight: var(--font-bold); color: var(--color-primary); margin: 0;">
                            <?= $total_classes ?>
                        </p>
                        <p class="stat-card__label" style="color: var(--color-text-muted); margin: var(--space-1) 0 0;">
                            Total Classes
                        </p>
                    </div>

                    <!-- Recent Announcements count -->
                    <div class="stat-card" style="flex: 1; min-width: 140px; text-align: center; padding: var(--space-6); background: var(--color-surface); border-radius: var(--radius-md); border: 1px solid var(--color-border);">
                        <p class="stat-card__value" style="font-size: 2.5rem; font-weight: var(--font-bold); color: var(--color-primary); margin: 0;">
                            <?= count($announcements) ?>
                        </p>
                        <p class="stat-card__label" style="color: var(--color-text-muted); margin: var(--space-1) 0 0;">
                            Recent Announcements
                        </p>
                    </div>

                </div>
            </div>
        </section>

        <!-- ── Recent announcements card ─────────────────────────────────── -->
        <section class="card" aria-labelledby="announcements-heading">
            <div class="card-header">
                <h2 class="card-header__title" id="announcements-heading">Recent Announcements</h2>
                <a href="<?= htmlspecialchars(BASE_URL . 'admin/announcements.php', ENT_QUOTES, 'UTF-8') ?>"
                   class="btn btn-ghost btn-sm">View all</a>
            </div>
            <div class="card-body">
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
