<?php
/**
 * API endpoint: dashboard data for the authenticated student.
 *
 * Returns JSON:
 * {
 *   "announcements": [{ "title", "body", "author", "posted_at" }],
 *   "recent_grades": [{ "subject", "assignment", "score", "max_score", "posted_at" }]
 * }
 *
 * Validates: Requirements 3.5
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

// Guard: must be authenticated and have the student role.
require_auth();
require_role(['student']);

// All output is JSON — set header before any output.
header('Content-Type: application/json');

try {
    $db         = get_db();
    $student_id = current_user_id();

    // ── Announcements ────────────────────────────────────────────────────────
    // Fetch the 3 most recent active announcements that are either:
    //   • school-wide (audience = 'school'), or
    //   • targeted at a class the student is enrolled in.
    $ann_sql = "
        SELECT
            a.title,
            a.body,
            u.full_name  AS author,
            a.posted_at
        FROM announcements a
        JOIN users u ON u.id = a.author_id
        WHERE a.active_status = 'active'
          AND (
              a.audience = 'school'
              OR (
                  a.audience = 'class'
                  AND a.class_id IN (
                      SELECT class_id
                      FROM   enrollments
                      WHERE  student_id = :student_id_ann
                  )
              )
          )
        ORDER BY a.posted_at DESC
        LIMIT 3
    ";

    $ann_stmt = $db->prepare($ann_sql);
    $ann_stmt->execute([':student_id_ann' => $student_id]);
    $announcements = $ann_stmt->fetchAll();

    // ── Recent grades ────────────────────────────────────────────────────────
    // Fetch the 5 most recently posted grades for the student, joined with
    // assignment and class data to provide subject and assignment names.
    $grades_sql = "
        SELECT
            c.name       AS subject,
            asn.name     AS assignment,
            g.score,
            asn.max_score,
            g.posted_at
        FROM grades g
        JOIN assignments asn ON asn.id = g.assignment_id
        JOIN classes     c   ON c.id   = asn.class_id
        WHERE g.student_id = :student_id_grades
        ORDER BY g.posted_at DESC
        LIMIT 5
    ";

    $grades_stmt = $db->prepare($grades_sql);
    $grades_stmt->execute([':student_id_grades' => $student_id]);
    $recent_grades = $grades_stmt->fetchAll();

    // Cast numeric fields to the correct types for clean JSON output.
    foreach ($recent_grades as &$row) {
        $row['score']     = (float) $row['score'];
        $row['max_score'] = (float) $row['max_score'];
    }
    unset($row);

    echo json_encode(
        [
            'announcements' => $announcements,
            'recent_grades' => $recent_grades,
        ],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );

} catch (Throwable $e) {
    // Return a JSON error response; never expose internal details.
    http_response_code(500);
    echo json_encode(['error' => 'An unexpected error occurred. Please try again later.']);
}
