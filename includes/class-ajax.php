<?php
defined('ABSPATH') || exit;

class Supportivo_Ajax
{

    public static function init()
    {
        add_action('wp_ajax_supportivo_send_message',         [__CLASS__, 'send_message']);
        add_action('wp_ajax_supportivo_create_ticket',        [__CLASS__, 'create_ticket']);
        add_action('wp_ajax_supportivo_load_messages',        'supportivo_load_messages');
        add_action('wp_ajax_supportivo_filter_tickets',       'supportivo_filter_tickets');
    }

    public static function send_message()
    {
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('Not logged in', 'supportivo-ticketing-helpdesk')]);
        }

        check_ajax_referer('supportivo_chat', 'security');

        $ticket_id = absint($_POST['ticket_id'] ?? 0);
        $message   = supportivo_ticket_text(supportivo_request_string(wp_unslash($_POST['message'] ?? ''))); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- supportivo_ticket_text() cleans it

        if (!$ticket_id || $message === '') {
            wp_send_json_error(['message' => __('Invalid data', 'supportivo-ticketing-helpdesk')]);
        }

        $ticket = Supportivo_Tickets::get_ticket($ticket_id);

        if (!Supportivo_Tickets::user_can_view($ticket, get_current_user_id())) {
            Supportivo_Debug::log('send_message — unauthorized', ['ticket_id' => $ticket_id, 'user_id' => get_current_user_id()], 'warning', 'messages');
            wp_send_json_error(['message' => __('No permission', 'supportivo-ticketing-helpdesk')]);
        }

        if (!Supportivo_Tickets::user_can_reply($ticket, get_current_user_id())) {
            wp_send_json_error(['message' => __('This ticket is closed.', 'supportivo-ticketing-helpdesk')]);
        }

        $msg_id = Supportivo_Messages::save_message($ticket_id, $message);

        if (!$msg_id) {
            // Closed by staff while the reply was on its way?
            if (!Supportivo_Tickets::user_can_reply(Supportivo_Tickets::get_ticket($ticket_id), get_current_user_id())) {
                wp_send_json_error(['message' => __('This ticket is closed.', 'supportivo-ticketing-helpdesk')]);
            }
            wp_send_json_error(['message' => Supportivo_Messages::too_long($message) ? Supportivo_Messages::too_long_text() : __('Message could not be saved', 'supportivo-ticketing-helpdesk')]);
        }

        if (!empty($_FILES['attachments']) && !empty($_FILES['attachments']['name'][0])) {
            Supportivo_Files::handle_uploads([
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- raw $_FILES passed intentionally; Supportivo_Files::handle_uploads() sanitizes each filename via sanitize_file_name() before storage (see class-supportivo-files.php)
                'files'       => $_FILES['attachments'],
                'object_type' => 'message',
                'object_id'   => $msg_id,
            ]);
        }

        wp_send_json_success([
            'id'      => (int) $msg_id,
            // Plain text: the reply's script escapes it as it inserts it.
            'message' => str_replace('&lt;', '<', $message),
            'user'    => wp_get_current_user()->display_name,
            'time'    => wp_date('H:i'), // the site's time zone, as on reload
            'is_me'   => true,
            'refused' => Supportivo_Files::refused_text(),
        ]);
    }

    public static function create_ticket()
    {
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('Not logged in', 'supportivo-ticketing-helpdesk')], 401);
        }

        if (isset($_POST['security'])) {
            check_ajax_referer('supportivo_ticket', 'security');
        } elseif (isset($_POST['supportivo_create_ticket_nonce'])) {
            check_ajax_referer('supportivo_create_ticket', 'supportivo_create_ticket_nonce');
        } else {
            wp_send_json_error(['message' => __('Invalid nonce', 'supportivo-ticketing-helpdesk')], 403);
        }

        $user_id     = get_current_user_id();
        $title       = supportivo_ticket_text(supportivo_request_string(wp_unslash($_POST['title'] ?? $_POST['subject'] ?? '')), true); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- supportivo_ticket_text() cleans it
        $description = supportivo_ticket_text(supportivo_request_string(wp_unslash($_POST['description'] ?? $_POST['message'] ?? ''))); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- supportivo_ticket_text() cleans it

        if ($title === '' || $description === '') {
            wp_send_json_error(['message' => __('Title and description are required.', 'supportivo-ticketing-helpdesk')], 400);
        }
        // Before anything is written: a ticket without its message is of no use.
        if (mb_strlen(wp_specialchars_decode($title, ENT_QUOTES)) > 255) {
            wp_send_json_error(['message' => __('The title is too long: 255 characters at most.', 'supportivo-ticketing-helpdesk')], 400);
        }
        if (mb_strlen($title) > 255) {
            // "<" is stored as "&lt;": it no longer fits.
            wp_send_json_error(['message' => __('The title is too long: each "<" in it counts as 4 characters. Please shorten it a little.', 'supportivo-ticketing-helpdesk')], 400);
        }
        if (Supportivo_Messages::too_long($description)) {
            wp_send_json_error(['message' => Supportivo_Messages::too_long_text()], 400);
        }

        $domain_id          = absint($_POST['domain_id'] ?? 0);
        $category_id        = absint($_POST['category_id'] ?? 0);
        $subcategory_id     = absint($_POST['subcategory_id'] ?? 0);
        $sub_subcategory_id = absint($_POST['sub_subcategory_id'] ?? 0);
        $domain             = sanitize_text_field(wp_unslash($_POST['domain'] ?? ''));
        $category           = sanitize_text_field(wp_unslash($_POST['category'] ?? ''));
        $subcategory        = sanitize_text_field(wp_unslash($_POST['subcategory'] ?? ''));

        // Request type and priority come from the chosen category (premium,
        // supportivo_new_ticket_classification), never from the client's
        // request: a client must not mark their own ticket "urgent".
        $final_category_id = $sub_subcategory_id ?: ($subcategory_id ?: $category_id);
        $classification = apply_filters(
            'supportivo_new_ticket_classification',
            ['request_type' => '', 'sla_priority' => ''],
            $final_category_id,
            ['category_id' => $category_id, 'subcategory_id' => $subcategory_id, 'sub_subcategory_id' => $sub_subcategory_id]
        );
        // A category the form does not offer (inactive, another template,
        // wrong parent) is refused, so its priority cannot be borrowed.
        if (isset($classification['valid']) && !$classification['valid']) {
            wp_send_json_error(['message' => __('Please choose a category from the list.', 'supportivo-ticketing-helpdesk')], 400);
        }
        $request_type = $classification['request_type'];
        $sla_priority = $classification['sla_priority'];

        do_action('supportivo_before_ticket_create', $user_id, map_deep(wp_unslash($_POST), 'sanitize_text_field'));

        if (class_exists('Supportivo_Events')) {
            Supportivo_Events::$ticket_source = 'portal';
        }
        $ticket_id = Supportivo_Tickets::create_ticket($user_id, $title);

        if (!$ticket_id) {
            wp_send_json_error(['message' => __('Ticket creation failed.', 'supportivo-ticketing-helpdesk')], 500);
        }

        if ($domain_id)          Supportivo_Tickets::set_meta($ticket_id, 'domain_id', $domain_id);
        if ($domain)             Supportivo_Tickets::set_meta($ticket_id, 'domain', $domain);
        if ($category_id)        Supportivo_Tickets::set_meta($ticket_id, 'category_id', $category_id);
        if ($category)           Supportivo_Tickets::set_meta($ticket_id, 'category', $category);
        if ($subcategory_id)     Supportivo_Tickets::set_meta($ticket_id, 'subcategory_id', $subcategory_id);
        if ($subcategory)        Supportivo_Tickets::set_meta($ticket_id, 'subcategory', $subcategory);
        if ($sub_subcategory_id) Supportivo_Tickets::set_meta($ticket_id, 'sub_subcategory_id', $sub_subcategory_id);
        if ($final_category_id)  Supportivo_Tickets::set_meta($ticket_id, 'final_category_id', $final_category_id);
        if ($request_type)       Supportivo_Tickets::set_meta($ticket_id, 'request_type', $request_type);
        if ($sla_priority)       Supportivo_Tickets::set_meta($ticket_id, 'sla_priority', $sla_priority);

        // Dynamic custom fields are saved below via the supportivo_ticket_dynamic_fields
        // hook (the dynamic-fields handler), which applies real per-field-type
        // sanitization — do not duplicate that write here.

        Supportivo_Tickets::set_meta($ticket_id, 'opened_at', current_time('mysql'));

        do_action('supportivo_new_ticket_saved', $ticket_id, $final_category_id, $sla_priority);

        $message_id = Supportivo_Messages::save_message($ticket_id, $description);

        if (!$message_id) {
            Supportivo_Tickets::discard((int) $ticket_id);
            wp_send_json_error(['message' => __('Initial message could not be saved.', 'supportivo-ticketing-helpdesk')], 500);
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
        Supportivo_Files::keep_refused((int) $ticket_id);
        // General-purpose sanitization pass before firing this public hook —
        // every value is run through supportivo_ticket_text() (no HTML left,
        // the text as typed) IN ADDITION TO, not instead of, the type-aware
        // sanitizer that the real listener, the dynamic-fields handler, still
        // applies per field type (sanitize_email, esc_url_raw, etc.).
        do_action('supportivo_ticket_dynamic_fields', $ticket_id, map_deep(wp_unslash($_POST), 'supportivo_ticket_text')); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- supportivo_ticket_text() cleans it
        do_action('supportivo_ticket_created',        $ticket_id, $user_id, $message_id);

        // Resolve the actual configured "Ticket" page (same pattern already
        // used by admin/views/tickets.php's "view on frontend" link) instead
        // of a hardcoded '/ticket/' path — that assumed both pretty
        // permalinks AND an unrenamed page slug, and 404'd on a plain-
        // permalink site (confirmed live) even though the ticket/reply had
        // already saved successfully server-side.
        $ticket_page_id = (int) get_option('supportivo_page_ticket', 0);
        $redirect_url   = $ticket_page_id
            ? add_query_arg('ticket_id', $ticket_id, get_permalink($ticket_page_id))
            : site_url('/ticket/?ticket_id=' . (int) $ticket_id);

        wp_send_json_success([
            'message'   => __('Ticket created successfully!', 'supportivo-ticketing-helpdesk'),
            'redirect'  => $redirect_url,
            'ticket_id' => (int) $ticket_id,
            'refused'   => Supportivo_Files::refused_text(), // also shown on the ticket's page
        ]);
    }
}

/* =====================================================
 * LOAD MESSAGES
 * ===================================================== */
function supportivo_load_messages()
{
    if (!is_user_logged_in()) {
        wp_send_json_error();
    }

    check_ajax_referer('supportivo_chat', 'security');

    $ticket_id = absint($_POST['ticket_id'] ?? 0);
    $before_id = absint($_POST['before_id'] ?? 0);

    if (!$ticket_id) {
        wp_send_json_error();
    }

    $ticket = Supportivo_Tickets::get_ticket($ticket_id);

    if (!Supportivo_Tickets::user_can_view($ticket, get_current_user_id())) {
        Supportivo_Debug::log('load_messages — unauthorized', ['ticket_id' => $ticket_id, 'user_id' => get_current_user_id()], 'warning', 'messages');
        wp_send_json_error();
    }

    $messages = Supportivo_Messages::get_messages_before(
        $ticket_id,
        apply_filters('supportivo_messages_per_page', 30),
        $before_id ?: null
    );

    $ui_mode = apply_filters('supportivo_ui_mode', 'plugin');

    ob_start();

    if ($ui_mode === 'theme') {
        set_query_var('messages', $messages);
        get_template_part('template-parts/app/messages-list');
    } else {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output already escaped in leaf template (tickets/messages/items.php)
        echo Supportivo_Template_Loader::render('tickets/messages/items.php', ['messages' => $messages]);
    }

    $html = ob_get_clean();

    // More only if a message older than this batch exists (a short last batch
    // would otherwise leave a button that loads nothing).
    $has_more = $messages
        && Supportivo_Messages::get_messages_before($ticket_id, 1, (int) $messages[0]->id);

    wp_send_json_success([
        'html'     => $html,
        'has_more' => (bool) $has_more,
        'first_id' => $messages ? $messages[0]->id : null,
    ]);
}

/* =====================================================
 * FILTER TICKETS
 * ===================================================== */
function supportivo_filter_tickets()
{
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Not logged in', 'supportivo-ticketing-helpdesk')]);
        wp_die();
    }

    check_ajax_referer('supportivo_nonce', 'nonce');

    $user_id  = get_current_user_id();
    $filters  = [
        'search' => supportivo_ticket_text(supportivo_request_string(wp_unslash($_POST['search'] ?? '')), true), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- supportivo_ticket_text() cleans it, as the titles it is compared with
        'status' => sanitize_key(wp_unslash($_POST['status'] ?? 'all')),
    ];
    $page     = max(1, (int) wp_unslash($_POST['page'] ?? 1));
    $per_page = (int) apply_filters('supportivo_tickets_per_page', 20);
    $total    = Supportivo_Tickets::count_tickets_for_user_filtered($user_id, $filters);

    // Clamp to the last real page — see the same fix in
    // Supportivo_Tickets_List_View::build() / Supportivo_Files_Dashboard_View::build().
    $total_pages = $per_page > 0 ? (int) ceil($total / $per_page) : 1;
    $page        = min($page, max(1, $total_pages));

    $tickets  = Supportivo_Tickets::get_tickets_for_user_filtered($user_id, $filters, $page, $per_page);

    ob_start();
    if (empty($tickets)) {
        echo '<p class="supportivo-empty">' . esc_html__('No tickets found', 'supportivo-ticketing-helpdesk') . '</p>';
    } else {
        $is_staff = Supportivo_Permissions::is_staff();
        foreach ($tickets as $ticket) {
            $row = Supportivo_Template_Loader::render('tickets/list/row.php', [
                'ticket' => Supportivo_Tickets_List_View::normalize_ticket($ticket, $is_staff),
            ]);
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output already escaped in leaf template (tickets/list/row.php)
            echo $row;
        }
    }
    $html_rows = ob_get_clean();

    // The same markup as the list page (tickets/list/pagination.php), not
    // the data array: the script puts it into the page with .html().
    $html_pagination = '';
    if (class_exists('Supportivo_Pagination')) {
        $pagination = Supportivo_Pagination::build([
            'current_page' => $page,
            'total_items'  => $total,
            'per_page'     => $per_page,
            'base_url'     => supportivo_page_url('tickets'),
            'query_arg'    => 'paged',
            'extra_args'   => [],
        ]);
        if ($pagination['total_pages'] > 1) {
            $html_pagination = Supportivo_Template_Loader::render('tickets/list/pagination.php', ['pagination' => $pagination]);
        }
    }

    wp_send_json_success([
        'html'       => $html_rows,
        'pagination' => $html_pagination,
        'total'      => (int) $total,
    ]);

    wp_die();
}
