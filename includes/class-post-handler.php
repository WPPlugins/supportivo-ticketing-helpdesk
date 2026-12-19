<?php
defined('ABSPATH') || exit;

class Supportivo_Post_Handler
{

    public static function init()
    {
        add_action('admin_post_supportivo_send_message', [__CLASS__, 'handle']);
        add_action('admin_post_nopriv_supportivo_send_message', [__CLASS__, 'handle']);
    }

    public static function handle()
    {

        if (!is_user_logged_in()) {
            wp_die(esc_html__('Not logged in', 'supportivo-ticketing-helpdesk'), '', ['response' => 401]);
        }

        check_admin_referer('supportivo_post_message', 'security');

        $ticket_id = absint($_POST['ticket_id'] ?? 0);
        $message   = supportivo_ticket_text(supportivo_request_string(wp_unslash($_POST['message'] ?? ''))); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- supportivo_ticket_text() cleans it

        if (!$ticket_id || $message === '') {
            wp_die(esc_html__('Invalid data', 'supportivo-ticketing-helpdesk'), '', ['response' => 400]);
        }

        $ticket = Supportivo_Tickets::get_ticket($ticket_id);

        if (!Supportivo_Tickets::user_can_view($ticket, get_current_user_id())) {
            wp_die(esc_html__('No permission', 'supportivo-ticketing-helpdesk'), '', ['response' => 403]);
        }

        /**
         * =========================================
         * BLOCK CLIENT REPLY ON CLOSED TICKET
         * =========================================
         */
        if (!Supportivo_Tickets::user_can_reply($ticket, get_current_user_id())) {
            wp_die(esc_html__('This ticket is closed.', 'supportivo-ticketing-helpdesk'), '', ['response' => 409]);
        }

        /**
         * =========================================
         * SAVE MESSAGE
         * =========================================
         */
        $message_id = Supportivo_Messages::save_message($ticket_id, $message);

        if (!$message_id) {
            // Closed by staff while the reply was on its way?
            if (!Supportivo_Tickets::user_can_reply(Supportivo_Tickets::get_ticket($ticket_id), get_current_user_id())) {
                wp_die(esc_html__('This ticket is closed.', 'supportivo-ticketing-helpdesk'), '', ['response' => 409]);
            }
            if (Supportivo_Messages::too_long($message)) {
                wp_die(esc_html(Supportivo_Messages::too_long_text()), '', ['response' => 400, 'back_link' => true]);
            }
            wp_die(esc_html__('Message could not be saved', 'supportivo-ticketing-helpdesk'), '', ['response' => 500]);
        }

        /**
         * =========================================
         * LINK EXISTING FILES (My files tab)
         * =========================================
         */
        if (!empty($_POST['existing_files'])) {
            foreach ((array) wp_unslash($_POST['existing_files']) as $file_id) {
                $file_id = absint($file_id);
                // Only link files the current user actually owns (or admin) —
                // Supportivo_Files::get_attachable() enforces that.
                if (Supportivo_Files::get_attachable($file_id, get_current_user_id())) {
                    Supportivo_Files::link($file_id, 'message', $message_id);
                }
            }
        }

        /**
         * =========================================
         * HANDLE NEW UPLOADS
         * =========================================
         */
        if (!empty($_FILES['attachments']) && !empty($_FILES['attachments']['name'][0])) {
            Supportivo_Files::handle_uploads([
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- raw $_FILES passed intentionally; Supportivo_Files::handle_uploads() sanitizes each filename via sanitize_file_name() before storage (see class-supportivo-files.php)
                'files'       => $_FILES['attachments'],
                'object_type' => 'message',
                'object_id'   => $message_id,
            ]);
            Supportivo_Files::keep_refused($ticket_id);
        }

        /**
         * =========================================
         * REDIRECT
         * =========================================
         */
        // Same fix as includes/class-ajax.php create_ticket() — resolve the actual
        // configured "Ticket" page instead of a hardcoded '/ticket/' path,
        // which assumed pretty permalinks and 404'd on a plain-permalink
        // site even though the reply had already saved (confirmed live:
        // this exact handler is what fires on "Send Reply").
        $ticket_page_id = (int) get_option('supportivo_page_ticket', 0);
        $redirect_url   = $ticket_page_id
            ? add_query_arg('ticket_id', $ticket_id, get_permalink($ticket_page_id))
            : add_query_arg('ticket_id', $ticket_id, site_url('/ticket/'));

        wp_safe_redirect($redirect_url);
        exit;
    }
}
