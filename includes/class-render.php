<?php
defined('ABSPATH') || exit;

class Supportivo_Render
{
    protected static $active = false;
    protected static $section = null;
    /** @var array<string,bool> Every section rendered on this request. */
    protected static $sections = [];

    public static function is_active()
    {
        return self::$active;
    }

    public static function get_section()
    {
        return self::$section;
    }

    public static function activate($section = null)
    {
        self::$active  = true;
        self::$section = $section;

        $new_section = $section !== null && !isset(self::$sections[$section]);
        if ($section !== null) {
            self::$sections[$section] = true;
        }

        // A portal section on any page: that page is not kept by page caches.
        if (!is_admin() && class_exists('Supportivo_Page_Cache')) {
            Supportivo_Page_Cache::no_cache();
        }

        // A section shown after the page's head (a widget, a theme file, a
        // classic theme's template) missed wp_enqueue_scripts: its scripts
        // and styles are added now (printed in the footer).
        if ($new_section && did_action('wp_enqueue_scripts') && !doing_action('wp_enqueue_scripts') && !is_admin()) {
            /** Enqueue a portal section's assets late (Premium adds its own). */
            do_action('supportivo_enqueue_late_assets', $section);
        }
    }

    /** Whether a section (e.g. 'files', 'profile') was rendered on this request. */
    public static function has_section($section)
    {
        return isset(self::$sections[$section]);
    }

    /**
     * ======================================================
     * TICKETS LIST
     * ======================================================
     */
    public static function tickets_list()
    {
        self::activate('tickets');

        if (!is_user_logged_in()) {
            return esc_html__('You must be logged in.', 'supportivo-ticketing-helpdesk');
        }

        $tickets = Supportivo_Tickets::get_tickets_for_user(
            get_current_user_id()
        );

        return Supportivo_Template_Loader::render(
            'tickets/list.php',
            compact('tickets')
        );
    }

    /**
     * ======================================================
     * SINGLE TICKET
     * ======================================================
     */
    public static function single_ticket($ticket_id)
    {
        self::activate('ticket');

        if (!is_user_logged_in()) {
            return esc_html__('You must be logged in.', 'supportivo-ticketing-helpdesk');
        }

        $ticket = Supportivo_Tickets::get_ticket($ticket_id);

        if (
            !$ticket ||
            !Supportivo_Tickets::user_can_view($ticket, get_current_user_id())
        ) {
            return esc_html__('Access denied', 'supportivo-ticketing-helpdesk');
        }

        // templates/tickets/single.php doesn't read anything passed in here —
        // it re-derives everything (messages included) via
        // Supportivo_Ticket_View::single($ticket), so fetching messages here
        // too was a wasted, discarded query.
        return Supportivo_Files::refused_notice((int) $ticket->id) . Supportivo_Template_Loader::render(
            'tickets/single.php',
            compact('ticket')
        );
    }

    /**
     * ======================================================
     * FILES DASHBOARD (/dashboard/files)
     * ======================================================
     */
    public static function files_dashboard()
    {
        self::activate('files');

        if (!is_user_logged_in()) {
            return esc_html__('You must be logged in.', 'supportivo-ticketing-helpdesk');
        }

        // Feature flag
        if (!get_option('supportivo_files_enabled')) {
            return esc_html__('File management is disabled.', 'supportivo-ticketing-helpdesk');
        }

        // templates/files/dashboard.php builds its own context via
        // Supportivo_Files_Dashboard_View::build() (which already does
        // correct DB-level pagination via get_user_files_filtered()) — it
        // never reads anything passed in here. The $files/$year/$month
        // block that used to live here (an unbounded, hardcoded-limit-100,
        // no-pagination fetch) was dead: computed, discarded, never used.
        return Supportivo_Template_Loader::render('files/dashboard.php', []);
    }

    /**
     * ======================================================
     * DASHBOARD
     * ======================================================
     */
    public static function dashboard()
    {
        self::activate('dashboard');

        if (!is_user_logged_in()) {
            return esc_html__('You must be logged in.', 'supportivo-ticketing-helpdesk');
        }

        $ctx = Supportivo_Dashboard_View::build();

        return Supportivo_Template_Loader::render('dashboard.php', $ctx);
    }

    public static function support_hours()
    {
        self::activate('support-hours');

        if (!is_user_logged_in()) {
            return esc_html__('You must be logged in.', 'supportivo-ticketing-helpdesk');
        }

        $ctx = Supportivo_Support_Hours_View::build();

        return Supportivo_Template_Loader::render('support-hours.php', $ctx);
    }
}
