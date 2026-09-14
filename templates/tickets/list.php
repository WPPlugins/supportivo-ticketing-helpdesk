<?php
defined('ABSPATH') || exit;

/**
 * Plugin Tickets List Entry
 * NO LOGIC HERE
 */

$ctx = Supportivo_Tickets_List_View::build();

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output already escaped in leaf template
echo Supportivo_Template_Loader::render(
    'tickets/list/layout.php',
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output already escaped in leaf template
    $ctx
);