<?php

defined( 'ABSPATH' ) || exit;
class Supportivo_Shortcodes {
    public static function init() {
        add_shortcode( 'supportivo_tickets', [__CLASS__, 'tickets'] );
        add_shortcode( 'supportivo_ticket', [__CLASS__, 'ticket'] );
        add_shortcode( 'supportivo_files', [__CLASS__, 'files'] );
        add_shortcode( 'supportivo_dashboard', [__CLASS__, 'dashboard'] );
        add_shortcode( 'supportivo_support_hours', [__CLASS__, 'support_hours'] );
        add_shortcode( 'supportivo_profile', function () {
            ob_start();
            require SUPPORTIVO_PATH . 'templates/profile.php';
            return ob_get_clean();
        } );
    }

    /**
     * Tickets list
     * Usage: [supportivo_tickets]
     */
    public static function tickets() {
        if ( !is_user_logged_in() ) {
            return esc_html__( 'You must be logged in.', 'supportivo-ticketing-helpdesk' );
        }
        return Supportivo_Render::tickets_list();
    }

    /**
     * Single ticket view
     * Usage: [supportivo_ticket]
     * URL: ?ticket_id=123
     */
    public static function ticket() {
        if ( !is_user_logged_in() ) {
            return esc_html__( 'You must be logged in.', 'supportivo-ticketing-helpdesk' );
        }
        $ticket_id = ( isset( $_GET['ticket_id'] ) ? (int) $_GET['ticket_id'] : 0 );
        if ( !$ticket_id ) {
            return esc_html__( 'Invalid ticket.', 'supportivo-ticketing-helpdesk' );
        }
        return Supportivo_Render::single_ticket( $ticket_id );
    }

    /**
     * Files dashboard
     * Usage: [supportivo_files]
     */
    public static function files() {
        if ( !is_user_logged_in() ) {
            return esc_html__( 'You must be logged in.', 'supportivo-ticketing-helpdesk' );
        }
        return Supportivo_Render::files_dashboard();
    }

    /**
     * Dashboard
     * Usage: [supportivo_dashboard]
     */
    public static function dashboard() {
        if ( !is_user_logged_in() ) {
            return esc_html__( 'You must be logged in.', 'supportivo-ticketing-helpdesk' );
        }
        return Supportivo_Render::dashboard();
    }

    /**
     * Support Hours
     * Usage: [supportivo_support_hours]
     */
    public static function support_hours() {
        if ( !is_user_logged_in() ) {
            return esc_html__( 'You must be logged in.', 'supportivo-ticketing-helpdesk' );
        }
        return Supportivo_Render::support_hours();
    }

    public static function hours_packages() {
        if ( !is_user_logged_in() ) {
            return esc_html__( 'You must be logged in.', 'supportivo-ticketing-helpdesk' );
        }
        return Supportivo_Render::hours_packages();
    }

}
