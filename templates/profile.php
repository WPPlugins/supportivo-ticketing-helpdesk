<?php
defined('ABSPATH') || exit;

/**
 * Plugin Profile Entry
 * NO LOGIC HERE — logic is in Supportivo_Profile_View
 */

$ctx = Supportivo_Profile_View::build();

if (!empty($ctx['login_required'])) {
    echo esc_html__('You must be logged in.', 'supportivo-ticketing-helpdesk');
    return;
}

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output already escaped in leaf template
echo Supportivo_Template_Loader::render('profile/layout.php', $ctx);
