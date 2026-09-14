<?php
defined('ABSPATH') || exit;

/**
 * Plugin Support Hours Entry
 * NO LOGIC HERE
 */

$ctx = Supportivo_Support_Hours_View::build();

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output already escaped in leaf template
echo Supportivo_Template_Loader::render('support-hours/layout.php', $ctx);
