<?php

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom tables (no WP_Query/post-type equivalent); data changes on every write, not a caching candidate
class Supportivo_Email_Notifications {
    public static function init() : void {
        // Only run if enabled
        if ( get_option( 'supportivo_email_notifications_enabled' ) !== 'yes' ) {
            return;
        }
        add_action(
            'supportivo_ticket_created',
            [__CLASS__, 'on_ticket_created'],
            10,
            3
        );
        add_action(
            'supportivo_message_saved',
            [__CLASS__, 'on_message_saved'],
            10,
            4
        );
        add_action( 'wp_mail_failed', [__CLASS__, 'log_mail_failure'] );
    }

    /**
     * Fired when a new ticket is created.
     * Sends:
     * - Email to client: "Your ticket has been received"
     * - Email to all staff (manage_options users + supportivo_agent role): "New ticket opened"
     */
    public static function on_ticket_created( int $ticket_id, int $user_id, int $message_id = 0 ) : void {
        // Ticket creation fires this hook twice in this codebase: once from
        // Supportivo_Tickets::create_ticket() (before the first message exists,
        // no $message_id), and once from the caller after the message is saved
        // (with $message_id). Only act on the latter to avoid a fatal argument
        // mismatch and a duplicate notification.
        if ( $message_id < 1 ) {
            return;
        }
        $ticket = Supportivo_Tickets::get_ticket( $ticket_id );
        if ( !$ticket ) {
            return;
        }
        $client = get_userdata( $user_id );
        if ( !$client ) {
            return;
        }
        // Email to client — skipped if the client opted out, but this must
        // never short-circuit the staff notification below: a client muting
        // their own emails has no bearing on whether staff get notified.
        if ( get_user_meta( $user_id, 'supportivo_email_opt_out', true ) !== 'yes' ) {
            $subject = sprintf( __( '[Ticket #%d] Your support request has been received', 'supportivo-ticketing-helpdesk' ), $ticket_id );
            $body = self::render_template( 'new-ticket-client', [
                'ticket_id'    => $ticket_id,
                'ticket_title' => $ticket->title,
                'client_name'  => $client->display_name,
                'ticket_url'   => site_url( '/ticket/?ticket_id=' . $ticket_id ),
                'site_name'    => get_bloginfo( 'name' ),
            ] );
            self::send( $client->user_email, $subject, $body );
        }
        // Email to all staff (one call, all recipients — see note on send())
        $staff_emails = self::get_staff_emails();
        if ( !empty( $staff_emails ) ) {
            $subject_staff = sprintf( __( '[New Ticket #%d] %s', 'supportivo-ticketing-helpdesk' ), $ticket_id, $ticket->title );
            $body_staff = self::render_template( 'new-ticket-staff', [
                'ticket_id'    => $ticket_id,
                'ticket_title' => $ticket->title,
                'client_name'  => $client->display_name,
                'client_email' => $client->user_email,
                'ticket_url'   => admin_url( 'admin.php?page=supportivo-tickets&ticket_id=' . $ticket_id ),
                'site_name'    => get_bloginfo( 'name' ),
            ] );
            self::send( $staff_emails, $subject_staff, $body_staff );
        }
    }

    /**
     * Fired when a message is saved (reply by client or staff).
     * Determines who sent it and notifies the other party.
     * - Staff reply → email to client
     * - Client reply → email to all staff
     */
    public static function on_message_saved(
        int $msg_id,
        int $ticket_id,
        int $user_id,
        string $message
    ) : void {
        $ticket = Supportivo_Tickets::get_ticket( $ticket_id );
        if ( !$ticket ) {
            return;
        }
        $sender = get_userdata( $user_id );
        if ( !$sender ) {
            return;
        }
        $is_support = apply_filters(
            'supportivo_is_support_agent',
            user_can( $user_id, 'manage_options' ),
            $user_id,
            $ticket_id
        );
        // Get ticket owner
        $client = get_userdata( $ticket->user_id );
        if ( !$client ) {
            return;
        }
        // Skip the very first message — that's the ticket description, handled by on_ticket_created
        $message_count = Supportivo_Messages::count_messages_for_ticket( $ticket_id );
        if ( $message_count <= 1 ) {
            return;
        }
        if ( $is_support ) {
            // Staff replied → notify client
            if ( get_user_meta( $ticket->user_id, 'supportivo_email_opt_out', true ) === 'yes' ) {
                return;
            }
            $subject = sprintf( __( '[Ticket #%d] New reply from support', 'supportivo-ticketing-helpdesk' ), $ticket_id );
            $body = self::render_template( 'reply-to-client', [
                'ticket_id'    => $ticket_id,
                'ticket_title' => $ticket->title,
                'client_name'  => $client->display_name,
                'staff_name'   => $sender->display_name,
                'message'      => wp_strip_all_tags( $message ),
                'ticket_url'   => site_url( '/ticket/?ticket_id=' . $ticket_id ),
                'site_name'    => get_bloginfo( 'name' ),
            ] );
            self::send( $client->user_email, $subject, $body );
        } else {
            // Client replied → notify only the staff already handling this
            // ticket (+ admins), not the whole team. Falls back to everyone
            // if no staff member has replied yet, so nothing gets missed.
            $staff_emails = self::get_participating_staff_emails( $ticket_id );
            if ( empty( $staff_emails ) ) {
                return;
            }
            $subject = sprintf( __( '[Ticket #%d] Client replied: %s', 'supportivo-ticketing-helpdesk' ), $ticket_id, $ticket->title );
            $body = self::render_template( 'reply-to-staff', [
                'ticket_id'    => $ticket_id,
                'ticket_title' => $ticket->title,
                'client_name'  => $client->display_name,
                'client_email' => $client->user_email,
                'message'      => wp_strip_all_tags( $message ),
                'ticket_url'   => admin_url( 'admin.php?page=supportivo-tickets&ticket_id=' . $ticket_id ),
                'site_name'    => get_bloginfo( 'name' ),
            ] );
            self::send( $staff_emails, $subject, $body );
        }
    }

    /**
     * Get all staff email addresses:
     * - All users with manage_options capability
     * - All users with supportivo_agent role
     * Returns unique emails only.
     */
    protected static function get_staff_emails() : array {
        $emails = [];
        $admins = get_users( [
            'capability' => 'manage_options',
            'fields'     => ['user_email'],
        ] );
        foreach ( $admins as $u ) {
            $emails[] = $u->user_email;
        }
        $agents = get_users( [
            'role'   => 'supportivo_agent',
            'fields' => ['user_email'],
        ] );
        foreach ( $agents as $u ) {
            $emails[] = $u->user_email;
        }
        return array_unique( array_filter( $emails ) );
    }

    /**
     * Staff already handling this ticket (anyone who has posted a message on
     * it and counts as support, per the same supportivo_is_support_agent
     * check used everywhere else) + admins. Falls back to the full staff
     * list if no staff member has replied yet.
     */
    protected static function get_participating_staff_emails( int $ticket_id ) : array {
        $emails = [];
        $admins = get_users( [
            'capability' => 'manage_options',
            'fields'     => ['user_email'],
        ] );
        foreach ( $admins as $u ) {
            $emails[] = $u->user_email;
        }
        global $wpdb;
        $user_ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT user_id FROM {$wpdb->prefix}supportivo_messages WHERE ticket_id = %d", $ticket_id ) );
        $has_participating_staff = false;
        foreach ( $user_ids as $user_id ) {
            $user_id = (int) $user_id;
            if ( !$user_id || user_can( $user_id, 'manage_options' ) ) {
                continue;
            }
            $is_support = apply_filters(
                'supportivo_is_support_agent',
                user_can( $user_id, 'manage_options' ),
                $user_id,
                $ticket_id
            );
            if ( !$is_support ) {
                continue;
            }
            $user = get_userdata( $user_id );
            if ( $user ) {
                $emails[] = $user->user_email;
                $has_participating_staff = true;
            }
        }
        if ( !$has_participating_staff ) {
            return self::get_staff_emails();
        }
        return array_unique( array_filter( $emails ) );
    }

    /**
     * Render an email template.
     * Looks for override in active theme at: supportivo/emails/{template}.php
     * (Premium only — Free always uses the plugin default, even if a theme
     * override file exists, so this stays a real Premium feature rather than
     * something any site can already do by dropping in a file.)
     * Falls back to plugin default at: emails/templates/{template}.php
     */
    protected static function render_template( string $template, array $vars = [] ) : string {
        // Theme override — Premium only
        $theme_file = get_stylesheet_directory() . '/supportivo/emails/' . $template . '.php';
        // Plugin default
        $plugin_file = SUPPORTIVO_PATH . 'emails/templates/' . $template . '.php';
        $file = $plugin_file;
        if ( !file_exists( $file ) ) {
            return '';
        }
        extract( $vars, EXTR_SKIP );
        ob_start();
        include $file;
        return ob_get_clean();
    }

    /**
     * Send an HTML email via wp_mail().
     * Sets Content-Type to text/html. $to may be a single address or an
     * array of addresses (sent as one message to all of them).
     *
     * A fresh SMTP connection is forced before every send. Some SMTP
     * providers (Mailtrap's sandbox included) throttle or reject
     * back-to-back sends on a reused connection, and PHPMailer doesn't
     * close the socket when a send fails mid-transaction — so without
     * this, one failed send silently poisons every send after it in the
     * same request.
     */
    protected static function send( $to, string $subject, string $body ) : bool {
        if ( empty( $to ) || empty( $body ) ) {
            return false;
        }
        $headers = ['Content-Type: text/html; charset=UTF-8'];
        $from_name = get_option( 'supportivo_email_from_name', get_bloginfo( 'name' ) );
        $from_email = get_option( 'supportivo_email_from_address', get_option( 'admin_email' ) );
        $headers[] = 'From: ' . $from_name . ' <' . $from_email . '>';
        $sent = wp_mail(
            $to,
            $subject,
            $body,
            $headers
        );
        global $phpmailer;
        if ( $phpmailer && method_exists( $phpmailer, 'smtpClose' ) ) {
            $phpmailer->smtpClose();
        }
        return $sent;
    }

    /**
     * Surface send failures instead of letting them fail silently.
     */
    public static function log_mail_failure( \WP_Error $error ) : void {
        if ( class_exists( 'Supportivo_Debug' ) ) {
            Supportivo_Debug::log(
                'Email notification failed to send',
                [
                    'error' => $error->get_error_message(),
                ],
                'error',
                'email-notifications'
            );
        }
    }

}
