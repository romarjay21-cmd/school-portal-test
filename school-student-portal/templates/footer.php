<?php
/**
 * Shared footer template.
 *
 * Closes the <main> element opened by the including page, then closes
 * <body> and <html>.  Includes transitions.js before </body> so that the
 * DOM is fully parsed before the script runs.
 *
 * BASE_URL must already be defined (by header.php) before this template is
 * included.
 *
 * Requirements: 2.1, 2.2, 2.3
 */

if (!defined('BASE_URL')) {
    define('BASE_URL', '');
}
?>
    </main><!-- /.main-content -->

    <footer class="site-footer">
        <p class="site-footer__text">
            &copy; <?= date('Y') ?> School Student Portal
        </p>
    </footer>

    <script src="<?= htmlspecialchars(BASE_URL . 'assets/js/transitions.js', ENT_QUOTES, 'UTF-8') ?>"></script>
</body>
</html>
