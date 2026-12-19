<?php
defined('ABSPATH') || exit;

class Supportivo_Shortcodes
{

    public static function init()
    {
        add_shortcode('supportivo_tickets',       [__CLASS__, 'tickets']);
        add_shortcode('supportivo_ticket',        [__CLASS__, 'ticket']);
        add_shortcode('supportivo_files',         [__CLASS__, 'files']);
        add_shortcode('supportivo_dashboard',     [__CLASS__, 'dashboard']);
        add_shortcode('supportivo_support_hours', [__CLASS__, 'support_hours']);

        // templates/profile.php, overridable by the theme as supportivo/profile.php.
        add_shortcode('supportivo_profile', function() {
            Supportivo_Render::activate('profile');
            if (!supportivo_profile_enabled()) {
                return '<p class="supportivo-notice">' . esc_html__('The profile page is turned off.', 'supportivo-ticketing-helpdesk') . '</p>';
            }
            $out     = Supportivo_Template_Loader::render('profile.php');
            $erasure = Supportivo_Profile_View::erasure_context();
            // "Delete my data": its own template, so a theme's own profile layout still gets it.
            return $erasure ? $out . Supportivo_Template_Loader::render('profile/erasure.php', $erasure) : $out;
        });

        // Priority 8: before do_blocks (9), wpautop (10) and do_shortcode
        // (11), so it sees only the page's own text, never rendered output.
        add_filter('the_content', [__CLASS__, 'hide_unavailable'], 8);
    }

    /**
     * A Supportivo shortcode that this edition does not have (for example a
     * premium page after a move to the free edition, or while the license is
     * not valid) is left out instead of being shown as raw text.
     */
    public static function hide_unavailable($content)
    {
        if (!is_string($content) || strpos($content, '[supportivo_') === false) {
            return $content;
        }

        // A shortcode tag only: no brackets or markup inside, at most 200
        // characters; not one written as text ([[tag]], WordPress's own way).
        return (string) preg_replace_callback('/(?<!\[)\[\/?(supportivo_[a-z0-9_]+)(?:\s[^\[\]<>]{0,200})?\](?!\])/', static function ($m) {
            return shortcode_exists($m[1]) ? $m[0] : '';
        }, $content);
    }

    /**
     * Tickets list
     * Usage: [supportivo_tickets]
     */
    public static function tickets()
    {

        if (!is_user_logged_in()) {
            return esc_html__('You must be logged in.', 'supportivo-ticketing-helpdesk');
        }

        return Supportivo_Render::tickets_list();
    }

    /**
     * Single ticket view
     * Usage: [supportivo_ticket]
     * URL: ?ticket_id=123
     */
    public static function ticket()
    {

        if (!is_user_logged_in()) {
            return esc_html__('You must be logged in.', 'supportivo-ticketing-helpdesk');
        }

        $ticket_id = isset($_GET['ticket_id']) ? (int) $_GET['ticket_id'] : 0;

        if (!$ticket_id) {
            return esc_html__('Invalid ticket.', 'supportivo-ticketing-helpdesk');
        }

        return Supportivo_Render::single_ticket($ticket_id);
    }

    /**
     * Files dashboard
     * Usage: [supportivo_files]
     */
    public static function files()
    {

        if (!is_user_logged_in()) {
            return esc_html__('You must be logged in.', 'supportivo-ticketing-helpdesk');
        }

        return Supportivo_Render::files_dashboard();
    }

    /**
     * Dashboard
     * Usage: [supportivo_dashboard]
     */
    public static function dashboard()
    {

        if (!is_user_logged_in()) {
            return esc_html__('You must be logged in.', 'supportivo-ticketing-helpdesk');
        }

        return Supportivo_Render::dashboard();
    }

    /**
     * Support Hours
     * Usage: [supportivo_support_hours]
     */
    public static function support_hours()
    {

        if (!is_user_logged_in()) {
            return esc_html__('You must be logged in.', 'supportivo-ticketing-helpdesk');
        }

        return Supportivo_Render::support_hours();
    }
}
