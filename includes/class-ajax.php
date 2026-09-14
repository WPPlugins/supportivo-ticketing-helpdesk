<?php

defined( 'ABSPATH' ) || exit;
class Supportivo_Ajax {
    public static function init() {
        add_action( 'wp_ajax_supportivo_send_message', [__CLASS__, 'send_message'] );
        add_action( 'wp_ajax_supportivo_create_ticket', [__CLASS__, 'create_ticket'] );
        add_action( 'wp_ajax_supportivo_load_messages', 'supportivo_load_messages' );
        add_action( 'wp_ajax_supportivo_filter_tickets', 'supportivo_filter_tickets' );
    }

    public static function send_message() {
        if ( !is_user_logged_in() ) {
            wp_send_json_error( [
                'message' => __( 'Not logged in', 'supportivo-ticketing-helpdesk' ),
            ] );
        }
        check_ajax_referer( 'supportivo_chat', 'security' );
        $ticket_id = absint( $_POST['ticket_id'] ?? 0 );
        $message = sanitize_textarea_field( trim( (string) wp_unslash( $_POST['message'] ?? '' ) ) );
        if ( !$ticket_id || $message === '' ) {
            wp_send_json_error( [
                'message' => __( 'Invalid data', 'supportivo-ticketing-helpdesk' ),
            ] );
        }
        $ticket = Supportivo_Tickets::get_ticket( $ticket_id );
        if ( !Supportivo_Tickets::user_can_view( $ticket, get_current_user_id() ) ) {
            Supportivo_Debug::log(
                'send_message — unauthorized',
                [
                    'ticket_id' => $ticket_id,
                    'user_id'   => get_current_user_id(),
                ],
                'warning',
                'messages'
            );
            wp_send_json_error( [
                'message' => __( 'No permission', 'supportivo-ticketing-helpdesk' ),
            ] );
        }
        $msg_id = Supportivo_Messages::save_message( $ticket_id, $message );
        if ( !$msg_id ) {
            wp_send_json_error( [
                'message' => __( 'Message could not be saved', 'supportivo-ticketing-helpdesk' ),
            ] );
        }
        if ( !empty( $_FILES['attachments'] ) && !empty( $_FILES['attachments']['name'][0] ) ) {
            Supportivo_Files::handle_uploads( [
                'files'       => $_FILES['attachments'],
                'object_type' => 'message',
                'object_id'   => $msg_id,
            ] );
        }
        wp_send_json_success( [
            'id'      => (int) $msg_id,
            'message' => esc_html( $message ),
            'user'    => wp_get_current_user()->display_name,
            'time'    => gmdate( 'H:i' ),
            'is_me'   => true,
        ] );
    }

    public static function create_ticket() {
        if ( !is_user_logged_in() ) {
            wp_send_json_error( [
                'message' => __( 'Not logged in', 'supportivo-ticketing-helpdesk' ),
            ], 401 );
        }
        if ( isset( $_POST['security'] ) ) {
            check_ajax_referer( 'supportivo_ticket', 'security' );
        } elseif ( isset( $_POST['supportivo_create_ticket_nonce'] ) ) {
            check_ajax_referer( 'supportivo_create_ticket', 'supportivo_create_ticket_nonce' );
        } else {
            wp_send_json_error( [
                'message' => __( 'Invalid nonce', 'supportivo-ticketing-helpdesk' ),
            ], 403 );
        }
        $user_id = get_current_user_id();
        $title = sanitize_text_field( trim( (string) wp_unslash( $_POST['title'] ?? $_POST['subject'] ?? '' ) ) );
        $description = sanitize_textarea_field( trim( (string) wp_unslash( $_POST['description'] ?? $_POST['message'] ?? '' ) ) );
        if ( $title === '' || $description === '' ) {
            wp_send_json_error( [
                'message' => __( 'Title and description are required.', 'supportivo-ticketing-helpdesk' ),
            ], 400 );
        }
        $domain_id = absint( $_POST['domain_id'] ?? 0 );
        $category_id = absint( $_POST['category_id'] ?? 0 );
        $subcategory_id = absint( $_POST['subcategory_id'] ?? 0 );
        $sub_subcategory_id = absint( $_POST['sub_subcategory_id'] ?? 0 );
        $domain = sanitize_text_field( wp_unslash( $_POST['domain'] ?? '' ) );
        $category = sanitize_text_field( wp_unslash( $_POST['category'] ?? '' ) );
        $subcategory = sanitize_text_field( wp_unslash( $_POST['subcategory'] ?? '' ) );
        $request_type = sanitize_text_field( wp_unslash( $_POST['request_type'] ?? '' ) );
        $sla_priority = sanitize_text_field( wp_unslash( $_POST['sla_priority'] ?? '' ) );
        // Categories are Premium only — class_exists() doubles as the tier
        // check here since class-supportivo.php only loads the class when
        // supportivo_fs()->can_use_premium_code__premium_only() is true.
        $final_category_id = ( $sub_subcategory_id ?: (( $subcategory_id ?: $category_id )) );
        if ( $final_category_id && class_exists( 'Supportivo_Categories' ) ) {
            $category_obj = Supportivo_Categories::get( $final_category_id );
            if ( $category_obj ) {
                $request_type = $category_obj->request_type ?? $request_type;
                $sla_priority = $category_obj->sla_priority ?? $sla_priority;
            }
        }
        do_action( 'supportivo_before_ticket_create', $user_id, map_deep( wp_unslash( $_POST ), 'sanitize_text_field' ) );
        $ticket_id = Supportivo_Tickets::create_ticket( $user_id, $title );
        if ( !$ticket_id ) {
            wp_send_json_error( [
                'message' => __( 'Ticket creation failed.', 'supportivo-ticketing-helpdesk' ),
            ], 500 );
        }
        if ( $final_category_id && class_exists( 'Supportivo_Categories' ) ) {
            $category_obj = Supportivo_Categories::get( $final_category_id );
            if ( $category_obj && $category_obj->template_id ) {
                Supportivo_Tickets::set_meta( $ticket_id, 'template_id', $category_obj->template_id );
            }
        }
        if ( $domain_id ) {
            Supportivo_Tickets::set_meta( $ticket_id, 'domain_id', $domain_id );
        }
        if ( $domain ) {
            Supportivo_Tickets::set_meta( $ticket_id, 'domain', $domain );
        }
        if ( $category_id ) {
            Supportivo_Tickets::set_meta( $ticket_id, 'category_id', $category_id );
        }
        if ( $category ) {
            Supportivo_Tickets::set_meta( $ticket_id, 'category', $category );
        }
        if ( $subcategory_id ) {
            Supportivo_Tickets::set_meta( $ticket_id, 'subcategory_id', $subcategory_id );
        }
        if ( $subcategory ) {
            Supportivo_Tickets::set_meta( $ticket_id, 'subcategory', $subcategory );
        }
        if ( $sub_subcategory_id ) {
            Supportivo_Tickets::set_meta( $ticket_id, 'sub_subcategory_id', $sub_subcategory_id );
        }
        if ( $final_category_id ) {
            Supportivo_Tickets::set_meta( $ticket_id, 'final_category_id', $final_category_id );
        }
        if ( $request_type ) {
            Supportivo_Tickets::set_meta( $ticket_id, 'request_type', $request_type );
        }
        if ( $sla_priority ) {
            Supportivo_Tickets::set_meta( $ticket_id, 'sla_priority', $sla_priority );
        }
        // Dynamic custom fields are saved below via the supportivo_ticket_dynamic_fields
        // hook (Supportivo_Dynamic_Fields::save()), which applies real per-field-type
        // sanitization — do not duplicate that write here.
        Supportivo_Tickets::set_meta( $ticket_id, 'opened_at', current_time( 'mysql' ) );
        $message_id = Supportivo_Messages::save_message( $ticket_id, $description );
        if ( !$message_id ) {
            wp_send_json_error( [
                'message' => __( 'Initial message could not be saved.', 'supportivo-ticketing-helpdesk' ),
            ], 500 );
        }
        // Sanitize before firing — this hook has no listener in this plugin
        // today, but do_action() is a public extension point; a future
        // callback (ours or a third party's) should receive an already-clean
        // filename, not the raw client-supplied one.
        $ticket_attachments = $_FILES ?? [];
        array_walk_recursive( $ticket_attachments, function ( &$value, $key ) {
            if ( $key === 'name' ) {
                $value = sanitize_file_name( $value );
            }
        } );
        do_action(
            'supportivo_ticket_attachments',
            $ticket_id,
            $message_id,
            $ticket_attachments
        );
        // General-purpose sanitization pass before firing this public hook —
        // every value is run through sanitize_textarea_field() (strips
        // dangerous markup, keeps line breaks) IN ADDITION TO, not instead
        // of, the type-aware sanitizer that the real listener,
        // Supportivo_Dynamic_Fields::save(), still applies per field type
        // (wp_kses_post for textarea, sanitize_email, esc_url_raw, etc.).
        do_action( 'supportivo_ticket_dynamic_fields', $ticket_id, map_deep( wp_unslash( $_POST ), 'sanitize_textarea_field' ) );
        do_action(
            'supportivo_ticket_created',
            $ticket_id,
            $user_id,
            $message_id
        );
        // Resolve the actual configured "Ticket" page (same pattern already
        // used by admin/views/tickets.php's "view on frontend" link) instead
        // of a hardcoded '/ticket/' path — that assumed both pretty
        // permalinks AND an unrenamed page slug, and 404'd on a plain-
        // permalink site (confirmed live) even though the ticket/reply had
        // already saved successfully server-side.
        $ticket_page_id = (int) get_option( 'supportivo_page_ticket', 0 );
        $redirect_url = ( $ticket_page_id ? add_query_arg( 'ticket_id', $ticket_id, get_permalink( $ticket_page_id ) ) : site_url( '/ticket/?ticket_id=' . (int) $ticket_id ) );
        wp_send_json_success( [
            'message'   => __( 'Ticket created successfully!', 'supportivo-ticketing-helpdesk' ),
            'redirect'  => $redirect_url,
            'ticket_id' => (int) $ticket_id,
        ] );
    }

    public static function ajax_get_subcategories() {
        if ( !is_user_logged_in() ) {
            wp_send_json_error( [
                'message' => __( 'Not logged in', 'supportivo-ticketing-helpdesk' ),
            ], 401 );
        }
        if ( !isset( $_POST['nonce'] ) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'supportivo_nonce' ) ) {
            wp_send_json_error( [
                'message' => __( 'Invalid nonce', 'supportivo-ticketing-helpdesk' ),
            ], 403 );
        }
        $parent_id = absint( $_POST['parent_id'] ?? 0 );
        if ( !$parent_id ) {
            wp_send_json_error( [
                'message' => __( 'Invalid parent category ID', 'supportivo-ticketing-helpdesk' ),
            ], 400 );
        }
        $children = Supportivo_Categories::get_children( $parent_id, true );
        if ( empty( $children ) ) {
            wp_send_json_success( [
                'categories' => [],
            ] );
            return;
        }
        $categories = [];
        foreach ( $children as $category ) {
            $categories[] = [
                'id'    => (int) $category->id,
                'name'  => $category->name,
                'level' => (int) $category->level,
            ];
        }
        wp_send_json_success( [
            'categories' => $categories,
        ] );
    }

    public static function ajax_get_category_fields() {
        if ( !is_user_logged_in() ) {
            wp_send_json_error( [
                'message' => __( 'Not logged in', 'supportivo-ticketing-helpdesk' ),
            ], 401 );
        }
        if ( !isset( $_POST['nonce'] ) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'supportivo_nonce' ) ) {
            wp_send_json_error( [
                'message' => __( 'Invalid nonce', 'supportivo-ticketing-helpdesk' ),
            ], 403 );
        }
        $category_id = absint( $_POST['category_id'] ?? 0 );
        if ( !$category_id ) {
            wp_send_json_error( [
                'message' => __( 'Invalid category ID', 'supportivo-ticketing-helpdesk' ),
            ], 400 );
        }
        $category = Supportivo_Categories::get( $category_id );
        if ( !$category ) {
            wp_send_json_error( [
                'message' => __( 'Category not found', 'supportivo-ticketing-helpdesk' ),
            ], 404 );
        }
        $template_fields = [];
        if ( $category->template_id ) {
            $all_template_fields = Supportivo_Template_Fields::get_all( [
                'template_id' => $category->template_id,
                'per_page'    => 9999,
            ] );
            foreach ( $all_template_fields as $field ) {
                $normalized_key = strtolower( str_replace( [' ', '-'], '_', trim( $field->field_key ) ) );
                $template_fields[$normalized_key] = $field;
            }
        }
        $required_fields = [];
        if ( !empty( $category->required_fields ) ) {
            $decoded = json_decode( $category->required_fields, true );
            if ( is_array( $decoded ) ) {
                $required_fields = $decoded;
            }
        }
        $fields = [];
        foreach ( $required_fields as $field_key ) {
            $normalized_required = strtolower( str_replace( [' ', '-'], '_', trim( $field_key ) ) );
            if ( isset( $template_fields[$normalized_required] ) ) {
                $field = $template_fields[$normalized_required];
                $fields[] = [
                    'id'          => (int) $field->id,
                    'key'         => $field->field_key,
                    'label'       => $field->field_label,
                    'field_type'  => $field->field_type,
                    'placeholder' => $field->placeholder ?? '',
                    'options'     => $field->options ?? '',
                    'is_required' => (bool) $field->is_required,
                    'help_text'   => $field->help_text ?? '',
                ];
            }
        }
        wp_send_json_success( [
            'fields'       => $fields,
            'sla_priority' => $category->sla_priority ?? '',
            'request_type' => $category->request_type ?? '',
        ] );
    }

}

/* =====================================================
 * LOAD MESSAGES
 * ===================================================== */
function supportivo_load_messages() {
    if ( !is_user_logged_in() ) {
        wp_send_json_error();
    }
    check_ajax_referer( 'supportivo_chat', 'security' );
    $ticket_id = absint( $_POST['ticket_id'] ?? 0 );
    $before_id = absint( $_POST['before_id'] ?? 0 );
    if ( !$ticket_id ) {
        wp_send_json_error();
    }
    $ticket = Supportivo_Tickets::get_ticket( $ticket_id );
    if ( !Supportivo_Tickets::user_can_view( $ticket, get_current_user_id() ) ) {
        Supportivo_Debug::log(
            'load_messages — unauthorized',
            [
                'ticket_id' => $ticket_id,
                'user_id'   => get_current_user_id(),
            ],
            'warning',
            'messages'
        );
        wp_send_json_error();
    }
    $messages = Supportivo_Messages::get_messages_before( $ticket_id, apply_filters( 'supportivo_messages_per_page', 30 ), ( $before_id ?: null ) );
    $ui_mode = apply_filters( 'supportivo_ui_mode', 'plugin' );
    ob_start();
    if ( $ui_mode === 'theme' ) {
        set_query_var( 'messages', $messages );
        get_template_part( 'template-parts/app/messages-list' );
    } else {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output already escaped in leaf template (tickets/messages.php)
        echo Supportivo_Template_Loader::render( 'tickets/messages.php', [
            'messages' => $messages,
        ] );
    }
    $html = ob_get_clean();
    wp_send_json_success( [
        'html'     => $html,
        'has_more' => count( $messages ) > 0,
        'first_id' => ( $messages ? $messages[0]->id : null ),
    ] );
}

/* =====================================================
 * FILTER TICKETS
 * ===================================================== */
function supportivo_filter_tickets() {
    if ( !is_user_logged_in() ) {
        wp_send_json_error( [
            'message' => __( 'Not logged in', 'supportivo-ticketing-helpdesk' ),
        ] );
        wp_die();
    }
    check_ajax_referer( 'supportivo_nonce', 'nonce' );
    $user_id = get_current_user_id();
    $filters = [
        'search' => sanitize_text_field( wp_unslash( $_POST['search'] ?? '' ) ),
        'status' => sanitize_key( wp_unslash( $_POST['status'] ?? 'all' ) ),
    ];
    $page = max( 1, (int) wp_unslash( $_POST['page'] ?? 1 ) );
    $per_page = (int) apply_filters( 'supportivo_tickets_per_page', 20 );
    $total = Supportivo_Tickets::count_tickets_for_user_filtered( $user_id, $filters );
    // Clamp to the last real page — see the same fix in
    // Supportivo_Tickets_List_View::build() / Supportivo_Files_Dashboard_View::build().
    $total_pages = ( $per_page > 0 ? (int) ceil( $total / $per_page ) : 1 );
    $page = min( $page, max( 1, $total_pages ) );
    $tickets = Supportivo_Tickets::get_tickets_for_user_filtered(
        $user_id,
        $filters,
        $page,
        $per_page
    );
    ob_start();
    if ( empty( $tickets ) ) {
        echo '<p class="supportivo-empty">' . esc_html__( 'No tickets found', 'supportivo-ticketing-helpdesk' ) . '</p>';
    } else {
        foreach ( $tickets as $ticket ) {
            Supportivo_Template_Loader::render( 'tickets/row.php', [
                'ticket' => $ticket,
            ] );
        }
    }
    $html_rows = ob_get_clean();
    $html_pagination = '';
    if ( class_exists( 'Supportivo_Pagination' ) ) {
        $html_pagination = Supportivo_Pagination::build( [
            'current_page' => $page,
            'total_items'  => $total,
            'per_page'     => $per_page,
            'base_url'     => site_url( '/tickets/' ),
            'query_arg'    => 'paged',
            'extra_args'   => [],
        ] );
    }
    wp_send_json_success( [
        'html'       => $html_rows,
        'pagination' => $html_pagination,
        'total'      => (int) $total,
    ] );
    wp_die();
}
