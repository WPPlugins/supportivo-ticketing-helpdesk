<?php
defined('ABSPATH') || exit;

class Supportivo_Post_Create_Ticket
{

    public static function init()
    {
        add_action('admin_post_supportivo_create_ticket',        [__CLASS__, 'handle']);
        add_action('admin_post_nopriv_supportivo_create_ticket', [__CLASS__, 'handle']);
    }

    public static function handle()
    {

        if (!is_user_logged_in()) {
            wp_die(esc_html__('Not logged in', 'supportivo-ticketing-helpdesk'));
        }

        check_admin_referer('supportivo_ticket', 'security');

        $user_id     = get_current_user_id();
        $title       = sanitize_text_field(trim((string) wp_unslash($_POST['title'] ?? '')));
        $description = sanitize_textarea_field(trim((string) wp_unslash($_POST['description'] ?? '')));

        if ($title === '' || $description === '') {
            wp_die(esc_html__('Title and description are required.', 'supportivo-ticketing-helpdesk'));
        }

        $domain       = sanitize_text_field(wp_unslash($_POST['domain'] ?? ''));
        $category     = sanitize_text_field(wp_unslash($_POST['category'] ?? ''));
        $subcategory  = sanitize_text_field(wp_unslash($_POST['subcategory'] ?? ''));
        $request_type = sanitize_text_field(wp_unslash($_POST['request_type'] ?? ''));
        $sla_priority = sanitize_text_field(wp_unslash($_POST['sla_priority'] ?? ''));

        do_action('supportivo_before_ticket_create', $user_id, map_deep(wp_unslash($_POST), 'sanitize_text_field'));

        $ticket_id = Supportivo_Tickets::create_ticket($user_id, $title);

        if (!$ticket_id) {
            Supportivo_Debug::log('POST ticket creation failed', ['user_id' => $user_id, 'title' => $title], 'error', 'tickets');
            wp_die(esc_html__('Ticket creation failed.', 'supportivo-ticketing-helpdesk'));
        }

        if ($domain)       Supportivo_Tickets::set_meta($ticket_id, 'domain', $domain);
        if ($category)     Supportivo_Tickets::set_meta($ticket_id, 'category', $category);
        if ($subcategory)  Supportivo_Tickets::set_meta($ticket_id, 'subcategory', $subcategory);
        if ($request_type) Supportivo_Tickets::set_meta($ticket_id, 'request_type', $request_type);
        if ($sla_priority) Supportivo_Tickets::set_meta($ticket_id, 'sla_priority', $sla_priority);

        Supportivo_Tickets::set_meta($ticket_id, 'opened_at', current_time('mysql'));

        $message_id = Supportivo_Messages::save_message($ticket_id, $description);

        if (!$message_id) {
            Supportivo_Debug::log('POST ticket first message failed', ['ticket_id' => $ticket_id], 'error', 'tickets');
            wp_die(esc_html__('Initial message could not be saved.', 'supportivo-ticketing-helpdesk'));
        }

        // Sanitize before firing — this hook has no listener in this plugin
        // today, but do_action() is a public extension point; a future
        // callback (ours or a third party's) should receive an already-clean
        // filename, not the raw client-supplied one.
        $ticket_attachments = $_FILES ?? [];
        array_walk_recursive($ticket_attachments, function (&$value, $key) {
            if ($key === 'name') {
                $value = sanitize_file_name($value);
            }
        });
        do_action('supportivo_ticket_attachments',    $ticket_id, $message_id, $ticket_attachments);
        // General-purpose sanitization pass before firing this public hook —
        // every value is run through sanitize_textarea_field() (strips
        // dangerous markup, keeps line breaks) IN ADDITION TO, not instead
        // of, the type-aware sanitizer that the real listener,
        // Supportivo_Dynamic_Fields::save(), still applies per field type
        // (wp_kses_post for textarea, sanitize_email, esc_url_raw, etc.).
        do_action('supportivo_ticket_dynamic_fields', $ticket_id, map_deep(wp_unslash($_POST), 'sanitize_textarea_field'));
        do_action('supportivo_ticket_created',        $ticket_id, $user_id, $message_id);

        // Same fix as includes/class-ajax.php create_ticket() — resolve the
        // actual configured "Ticket" page instead of a hardcoded '/ticket/'
        // path, which assumed pretty permalinks and 404'd on a plain-
        // permalink site even though the ticket had already saved.
        $ticket_page_id = (int) get_option('supportivo_page_ticket', 0);
        $redirect_url   = $ticket_page_id
            ? add_query_arg('ticket_id', $ticket_id, get_permalink($ticket_page_id))
            : site_url('/ticket/?ticket_id=' . (int) $ticket_id);

        wp_safe_redirect($redirect_url);
        exit;
    }
}
