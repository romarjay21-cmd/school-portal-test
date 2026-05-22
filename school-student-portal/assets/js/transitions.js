/**
 * transitions.js — UI Animations and Transitions
 *
 * Handles all CSS-class-driven animations for the School Student Portal.
 *
 * Responsibilities:
 *  - Page entrance: adds .fade-in to <main> on DOMContentLoaded (Req 12.1)
 *  - Nav hover: registers mouseenter/mouseleave on nav items (Req 12.2)
 *  - Modal open/close: toggles .modal-open on overlay elements (Req 12.3)
 *  - Form feedback: adds .slide-down to feedback message elements (Req 12.4)
 *  - Graceful degradation: all functions are no-ops if the target element
 *    does not exist, so pages without modals or messages work fine (Req 12.5)
 *
 * This file is included by templates/footer.php, so the DOM is fully parsed
 * before any code here runs.
 */

/* =============================================================================
   1. Page entrance fade-in — Requirement 12.1
   Adds .fade-in to <main> so animations.css can play the fadeIn keyframe.
   ============================================================================= */

document.addEventListener('DOMContentLoaded', function () {
  var mainEl = document.querySelector('main');
  if (mainEl) {
    mainEl.classList.add('fade-in');
  }

  // Register nav hover handlers after the DOM is ready (Req 12.2)
  _registerNavHoverHandlers();
});


/* =============================================================================
   2. Nav hover highlight — Requirement 12.2
   mouseenter/mouseleave on .nav-links__item elements.
   The visual highlight itself is handled by CSS (transition ≤ 150ms);
   these handlers add/remove a JS-driven class for any extra behaviour and
   ensure the transition is triggered consistently across browsers.
   ============================================================================= */

function _registerNavHoverHandlers() {
  var navItems = document.querySelectorAll('.nav-links__item');

  navItems.forEach(function (item) {
    item.addEventListener('mouseenter', function () {
      item.classList.add('is-hovered');
    });

    item.addEventListener('mouseleave', function () {
      item.classList.remove('is-hovered');
    });
  });
}


/* =============================================================================
   3. Modal open/close — Requirement 12.3
   openModal(id)  — adds .modal-open to the element with the given id.
   closeModal(id) — removes .modal-open from the element with the given id.

   The .modal-overlay element starts with opacity:0 / pointer-events:none.
   Adding .modal-open triggers the CSS scale-and-fade transition defined in
   main.css and the modalOpen keyframe in animations.css.
   ============================================================================= */

/**
 * Open a modal overlay by id.
 *
 * @param {string} id - The id attribute of the .modal-overlay element.
 */
function openModal(id) {
  var overlay = document.getElementById(id);
  if (!overlay) {
    return;
  }
  overlay.classList.add('modal-open');

  // Move focus into the modal for accessibility
  var focusable = overlay.querySelector(
    'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])'
  );
  if (focusable) {
    focusable.focus();
  }
}

/**
 * Close a modal overlay by id.
 *
 * @param {string} id - The id attribute of the .modal-overlay element.
 */
function closeModal(id) {
  var overlay = document.getElementById(id);
  if (!overlay) {
    return;
  }
  overlay.classList.remove('modal-open');
}


/* =============================================================================
   4. Form feedback slide-down — Requirement 12.4
   showMessage(element, type) adds .slide-down to the feedback element so
   animations.css plays the slideDown keyframe.

   @param {HTMLElement|string} element - The feedback element or its id.
   @param {string}             type    - Message type: 'success'|'error'|
                                         'warning'|'info' (informational only;
                                         the CSS class is already set by PHP).
   ============================================================================= */

/**
 * Animate a feedback message element into view.
 *
 * @param {HTMLElement|string} element - Element reference or element id string.
 * @param {string}             type    - 'success', 'error', 'warning', or 'info'.
 */
function showMessage(element, type) {
  var el = (typeof element === 'string') ? document.getElementById(element) : element;
  if (!el) {
    return;
  }

  // Remove the class first so re-triggering the animation works correctly
  // (e.g., showing a second message after the first one has already animated).
  el.classList.remove('slide-down');

  // Force a reflow so the browser registers the class removal before re-adding.
  // eslint-disable-next-line no-unused-expressions
  void el.offsetWidth;

  el.classList.add('slide-down');
}
