<?php
/**
 * Student Announcements Page
 *
 * Displays all active announcements visible to the authenticated student:
 * school-wide announcements and announcements targeted at any class the
 * student is enrolled in.  Results are ordered by posted_at DESC.
 *
 * Requirements: 7.1, 7.2, 7.3, 7.5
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

// Requirement 7.1 — retrieve all active announcements visible to the student:
//   • school-wide (audience = 'school')
//   • class-specific (audience = 'class') for any class the student is enrolled in
//
// Requirement 7.2 — include title, body, author full_name, and posted_at
// Requirement 7.3 — order by posted_at DESC
$stmt = $db->prepare(
    "SELECT a.id,
            a.title,
            a.body,
            a.audience,
            a.posted_at,
            u.full_name AS author_name
       FROM announcements a
       JOIN users         u ON u.id = a.author_id
      WHERE a.active_status = 'active'
        AND (
              a.audience = 'school'
              OR (
                   a.audience = 'class'
                   AND a.class_id IN (
                       SELECT e.class_id
                         FROM enrollments e
                        WHERE e.student_id = :sid
                   )
                 )
            )
      ORDER BY a.posted_at DESC"
);
$stmt->execute([':sid' => $student_id]);
$announcements = $stmt->fetchAll();

// ── Page render ───────────────────────────────────────────────────────────────

$page_title = 'Announcements';
require_once ROOT . '/templates/header.php';
require_once ROOT . '/templates/nav.php';
?>

<main class="main-content" id="main-content">

    <section class="page-header" aria-label="Page header">
        <h1 class="page-title">Announcements</h1>
        <p class="page-subtitle">Stay up to date with school and class news.</p>
    </section>

    <!-- ── Announcements list — Requirements 7.1, 7.2, 7.3, 7.5 ─────────── -->
    <?php if (empty($announcements)): ?>
        <!-- Requirement 7.5 — empty state message -->
        <div class="card">
            <div class="card-body">
                <p class="empty-state">No announcements at this time.</p>
            </div>
        </div>
    <?php else: ?>
        <?php foreach ($announcements as $announcement): ?>
            <article
                class="announcement-card"
                aria-label="Announcement: <?= htmlspecialchars($announcement['title'], ENT_QUOTES, 'UTF-8') ?>"
            >
                <!-- Requirement 7.2 — title -->
                <h2 class="announcement-card__title">
                    <?= htmlspecialchars($announcement['title'], ENT_QUOTES, 'UTF-8') ?>
                </h2>

                <!-- Requirement 7.2 — author name and posted date -->
                <p class="announcement-card__meta">
                    <span class="announcement-card__author">
                        <?= htmlspecialchars($announcement['author_name'], ENT_QUOTES, 'UTF-8') ?>
                    </span>
                    &mdash;
                    <time
                        class="announcement-card__date"
                        datetime="<?= htmlspecialchars($announcement['posted_at'], ENT_QUOTES, 'UTF-8') ?>"
                    >
                        <?= htmlspecialchars(
                                date('F j, Y', strtotime($announcement['posted_at'])),
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                    </time>
                    <?php if ($announcement['audience'] === 'school'): ?>
                        <span class="badge badge-active" aria-label="School-wide announcement">School-wide</span>
                    <?php else: ?>
                        <span class="badge badge-warning" aria-label="Class announcement">Class</span>
                    <?php endif; ?>
                </p>

                <!-- Requirement 7.2 — body text -->
                <div class="announcement-card__body">
                    <?= nl2br(htmlspecialchars($announcement['body'], ENT_QUOTES, 'UTF-8')) ?>
                </div>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>

</main>

<?php require_once ROOT . '/templates/footer.php'; ?>
