<?php
/**
 * Shared HTML <head> template.
 *
 * Expects $page_title to be set by the including page before this file is
 * included.  Asset paths are resolved via the ROOT constant so this template
 * works correctly from any subdirectory (student/, teacher/, admin/, etc.).
 *
 * Requirements: 2.1, 2.2, 2.3
 */

// ROOT is the absolute filesystem path to the project root.
// Pages that include this template should define it before the include, e.g.:
//   define('ROOT', dirname(__DIR__));
// If it has not been defined yet, derive it from this file's location.
if (!defined('ROOT')) {
    define('ROOT', dirname(__DIR__));
}

// BASE_URL is the web-root-relative path prefix used for asset URLs.
// Derive it from the script's position relative to the document root so that
// assets resolve correctly regardless of which subdirectory the page lives in.
if (!defined('BASE_URL')) {
    // $_SERVER['DOCUMENT_ROOT'] may not always be reliable; fall back to a
    // simple relative path calculation based on the depth of the current script.
    $script_dir  = dirname($_SERVER['SCRIPT_FILENAME'] ?? '');
    $doc_root    = rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/\\');
    $rel         = str_replace('\\', '/', substr($script_dir, strlen($doc_root)));
    $depth       = substr_count(trim($rel, '/'), '/');
    define('BASE_URL', str_repeat('../', $depth));
}

$page_title = isset($page_title) ? htmlspecialchars($page_title, ENT_QUOTES, 'UTF-8') : 'School Student Portal';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $page_title ?> — School Student Portal</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/main.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/animations.css">
</head>
<body>
