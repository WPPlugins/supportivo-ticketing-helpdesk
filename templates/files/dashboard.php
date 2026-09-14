<?php
defined('ABSPATH') || exit;

/**
 * Plugin Files Dashboard Entry
 * NO LOGIC HERE
 */

$ctx = Supportivo_Files_Dashboard_View::build();

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output already escaped in leaf template
echo Supportivo_Template_Loader::render(
    'files/layout.php',
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output already escaped in leaf template
    $ctx
);