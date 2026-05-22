/**
 * dashboard.js — Progressive enhancement for the student dashboard.
 *
 * On DOMContentLoaded, fetches fresh data from /api/dashboard_data.php and
 * updates the announcements and grades sections without a full page reload.
 *
 * If the fetch fails or the response is not OK, the server-rendered content
 * is left untouched (silent degradation — Requirement 3.5).
 *
 * Validates: Requirements 3.5
 */

(function () {
  'use strict';

  // ── Helpers ────────────────────────────────────────────────────────────────

  /**
   * Escape a string so it is safe to insert as text content via innerHTML.
   * @param {string} str
   * @returns {string}
   */
  function escapeHtml(str) {
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  /**
   * Format an ISO-style datetime string (e.g. "2024-05-01 10:30:00") into a
   * human-readable date like "May 1, 2024".
   * Falls back to the raw string if parsing fails.
   * @param {string} dateStr
   * @returns {string}
   */
  function formatDate(dateStr) {
    // Replace space separator with 'T' so Date() parses it correctly in all
    // environments (the SQL TIMESTAMP format uses a space, not 'T').
    var d = new Date(String(dateStr).replace(' ', 'T'));
    if (isNaN(d.getTime())) {
      return escapeHtml(dateStr);
    }
    return d.toLocaleDateString('en-US', {
      year: 'numeric',
      month: 'short',
      day: 'numeric',
    });
  }

  // ── Renderers ──────────────────────────────────────────────────────────────

  /**
   * Build the HTML for the announcements list.
   * Matches the server-rendered markup in student/dashboard.php.
   *
   * @param {Array<{title: string, body: string, author: string, posted_at: string}>} announcements
   * @returns {string} HTML string
   */
  function renderAnnouncements(announcements) {
    if (!announcements || announcements.length === 0) {
      return '<p class="empty-state">No announcements at this time.</p>';
    }

    return announcements
      .map(function (ann) {
        var postedAt = escapeHtml(ann.posted_at || '');
        var formattedDate = formatDate(ann.posted_at || '');

        return (
          '<article class="announcement-card">' +
            '<h3 class="announcement-card__title">' +
              escapeHtml(ann.title || '') +
            '</h3>' +
            '<p class="announcement-card__meta">' +
              'By ' + escapeHtml(ann.author || '') +
              ' &middot; ' +
              '<time datetime="' + postedAt + '">' +
                formattedDate +
              '</time>' +
            '</p>' +
            '<p class="announcement-card__body">' +
              escapeHtml(ann.body || '') +
            '</p>' +
          '</article>'
        );
      })
      .join('');
  }

  /**
   * Build the HTML for the recent grades table.
   * Matches the server-rendered markup in student/dashboard.php.
   *
   * @param {Array<{subject: string, assignment: string, score: number, max_score: number, posted_at: string}>} grades
   * @returns {string} HTML string
   */
  function renderGrades(grades) {
    if (!grades || grades.length === 0) {
      return '<p class="empty-state">No grades posted yet.</p>';
    }

    var rows = grades
      .map(function (grade) {
        var score    = parseFloat(grade.score)     || 0;
        var maxScore = parseFloat(grade.max_score) || 0;
        var pct      = maxScore > 0 ? Math.round((score / maxScore) * 100) : 0;

        var badgeClass =
          pct >= 75 ? 'badge-active' :
          pct >= 50 ? 'badge-warning' :
                      'badge-inactive';

        var postedAt      = escapeHtml(grade.posted_at || '');
        var formattedDate = formatDate(grade.posted_at || '');

        return (
          '<tr>' +
            '<td>' + escapeHtml(grade.subject    || '') + '</td>' +
            '<td>' + escapeHtml(grade.assignment || '') + '</td>' +
            '<td>' +
              '<span class="badge ' + badgeClass + '">' +
                escapeHtml(String(score)) +
                ' / ' +
                escapeHtml(String(maxScore)) +
                ' (' + pct + '%)' +
              '</span>' +
            '</td>' +
            '<td>' +
              '<time datetime="' + postedAt + '">' +
                formattedDate +
              '</time>' +
            '</td>' +
          '</tr>'
        );
      })
      .join('');

    return (
      '<div class="table-responsive">' +
        '<table class="table table--hover" aria-label="Recent grades">' +
          '<thead>' +
            '<tr>' +
              '<th scope="col">Subject</th>' +
              '<th scope="col">Assignment</th>' +
              '<th scope="col">Score</th>' +
              '<th scope="col">Date</th>' +
            '</tr>' +
          '</thead>' +
          '<tbody>' +
            rows +
          '</tbody>' +
        '</table>' +
      '</div>'
    );
  }

  // ── Main fetch logic ───────────────────────────────────────────────────────

  /**
   * Fetch fresh dashboard data and update the DOM.
   * On any error (network failure, non-OK status, JSON parse error),
   * the server-rendered content is left in place — no error is shown.
   */
  function refreshDashboard() {
    var announcementsEl = document.getElementById('announcements-list');
    var gradesEl        = document.getElementById('grades-list');

    // If neither target element exists, there is nothing to update.
    if (!announcementsEl && !gradesEl) {
      return;
    }

    fetch('/api/dashboard_data.php', {
      method: 'GET',
      credentials: 'same-origin', // send the session cookie
      headers: { 'Accept': 'application/json' },
    })
      .then(function (response) {
        // Non-OK responses (e.g. 401, 403, 500) → silent degradation.
        if (!response.ok) {
          return null;
        }
        return response.json();
      })
      .then(function (data) {
        // Null means we chose to degrade silently above.
        if (!data) {
          return;
        }

        if (announcementsEl) {
          announcementsEl.innerHTML = renderAnnouncements(data.announcements);
        }

        if (gradesEl) {
          gradesEl.innerHTML = renderGrades(data.recent_grades);
        }
      })
      .catch(function () {
        // Network error or JSON parse failure — leave server-rendered content.
      });
  }

  // ── Entry point ────────────────────────────────────────────────────────────

  document.addEventListener('DOMContentLoaded', refreshDashboard);
})();
