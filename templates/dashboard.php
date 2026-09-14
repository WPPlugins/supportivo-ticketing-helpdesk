<?php
defined('ABSPATH') || exit;

/**
 * Plugin Dashboard Entry
 * NO LOGIC HERE — logic is in Supportivo_Dashboard_View
 */

$ctx = Supportivo_Dashboard_View::build();

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output already escaped in leaf template
echo Supportivo_Template_Loader::render('dashboard/layout.php', $ctx);
