<?php
defined('ABSPATH') || exit;

/**
 * Plugin Profile Entry
 * NO LOGIC HERE — logic is in Supportivo_Profile_View
 */

$ctx = Supportivo_Profile_View::build();

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output already escaped in leaf template
echo Supportivo_Template_Loader::render('profile/layout.php', $ctx);
