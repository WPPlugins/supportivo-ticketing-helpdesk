<?php

defined( 'ABSPATH' ) || exit;
class Supportivo_Assets {
    public static function init() {
        add_action( 'wp_enqueue_scripts', [__CLASS__, 'enqueue'] );
    }

    public static function enqueue() {
        $is_app_page = is_page( [
            'tickets',
            'ticket',
            'files',
            'dashboard',
            'support-hours',
            'support-hours-packages',
            'profile'
        ] );
        $is_shortcode = class_exists( 'Supportivo_Render' ) && Supportivo_Render::is_active();
        if ( !$is_app_page && !$is_shortcode ) {
            return;
        }
        $ui_enabled = (bool) get_option( 'supportivo_ui_enabled', true );
        $ui_mode = apply_filters( 'supportivo_ui_mode', 'plugin' );
        $max_width = ( $ui_mode === 'theme' ? '100%' : Supportivo_Settings::get_max_width_css() );
        $ctx = [
            'page'      => ( is_page( 'ticket' ) ? 'ticket' : (( is_page( 'tickets' ) ? 'tickets' : (( is_page( 'files' ) ? 'files' : '' )) )) ),
            'shortcode' => $is_shortcode,
            'ui'        => $ui_enabled,
        ];
        if ( $ui_enabled ) {
            wp_enqueue_style(
                'supportivo-dashboard',
                SUPPORTIVO_URL . 'assets/css/dashboard.css',
                [],
                SUPPORTIVO_VERSION
            );
            wp_enqueue_style(
                'supportivo-support-hours',
                SUPPORTIVO_URL . 'assets/css/support-hours.css',
                [],
                SUPPORTIVO_VERSION
            );
            wp_enqueue_style(
                'supportivo-ui',
                SUPPORTIVO_URL . 'assets/css/supportivo-ui.css',
                [],
                SUPPORTIVO_VERSION
            );
            if ( $ctx['page'] === 'ticket' || $ctx['shortcode'] ) {
                wp_enqueue_style(
                    'supportivo-ticket-single',
                    SUPPORTIVO_URL . 'assets/css/tickets/single.css',
                    [],
                    SUPPORTIVO_VERSION
                );
                wp_add_inline_style( 'supportivo-ticket-single', ':root{--supportivo-max-width:' . esc_attr( $max_width ) . ';}' );
            }
            wp_enqueue_script(
                'supportivo-ui',
                SUPPORTIVO_URL . 'assets/js/supportivo-ui.js',
                ['jquery'],
                SUPPORTIVO_VERSION,
                true
            );
            if ( $ctx['page'] === 'ticket' || $ctx['shortcode'] ) {
                wp_enqueue_script(
                    'supportivo-user-files-pagination',
                    SUPPORTIVO_URL . 'assets/js/supportivo-user-files-pagination.js',
                    ['supportivo-ui'],
                    SUPPORTIVO_VERSION,
                    true
                );
            }
            wp_enqueue_script(
                'supportivo-core',
                SUPPORTIVO_URL . 'assets/js/supportivo.js',
                ['jquery'],
                SUPPORTIVO_VERSION,
                true
            );
            if ( $ctx['page'] === 'ticket' || $ctx['shortcode'] ) {
                wp_enqueue_script(
                    'supportivo-ticket-single',
                    SUPPORTIVO_URL . 'assets/js/tickets/single.js',
                    ['jquery'],
                    SUPPORTIVO_VERSION,
                    true
                );
            }
            if ( $ctx['page'] === 'files' ) {
                wp_enqueue_script(
                    'supportivo-files',
                    SUPPORTIVO_URL . 'assets/js/supportivo-files.js',
                    ['supportivo-core'],
                    SUPPORTIVO_VERSION,
                    true
                );
            }
            if ( is_page( 'profile' ) ) {
                wp_enqueue_style(
                    'supportivo-profile',
                    SUPPORTIVO_URL . 'assets/css/profile.css',
                    [],
                    SUPPORTIVO_VERSION
                );
                wp_enqueue_script(
                    'supportivo-profile',
                    SUPPORTIVO_URL . 'assets/js/profile.js',
                    [],
                    SUPPORTIVO_VERSION,
                    true
                );
            }
        }
        // wp_localize_script calls always run regardless of $ui_enabled
        $ticket_id = 0;
        if ( is_page( 'ticket' ) && isset( $_GET['ticket_id'] ) ) {
            $ticket_id = absint( $_GET['ticket_id'] );
        }
        wp_localize_script( 'supportivo-ui', 'SUPPORTIVO_UI', [
            'ajaxurl'               => admin_url( 'admin-ajax.php' ),
            'nonce'                 => wp_create_nonce( 'supportivo_ticket_action' ),
            'ticket_id'             => $ticket_id,
            'support_hours_enabled' => Supportivo_Support_Hours::enabled(),
            'is_staff'              => Supportivo_Permissions::is_staff(),
        ] );
        wp_localize_script( 'supportivo-ui', 'supportivoFiles', [
            'ajaxurl'     => admin_url( 'admin-ajax.php' ),
            'nonce'       => wp_create_nonce( 'supportivo_files_nonce' ),
            'maxSizeMB'   => Supportivo_Files::max_size_mb(),
            'allowedExts' => Supportivo_Files::allowed_extensions(),
        ] );
        wp_localize_script( 'supportivo-core', 'SUPPORTIVO', [
            'ajax_url'               => admin_url( 'admin-ajax.php' ),
            'ticket_url'             => site_url( '/ticket/' ),
            'nonce_create_ticket'    => wp_create_nonce( 'supportivo_create_ticket' ),
            'nonce_send_message'     => wp_create_nonce( 'supportivo_chat' ),
            'ui_mode'                => apply_filters( 'supportivo_ui_mode', 'plugin' ),
            'support_hours_enabled'  => Supportivo_Settings::hours_enabled(),
            'support_hours_required' => Supportivo_Settings::hours_required(),
            'support_hours_balance'  => ( is_user_logged_in() ? (int) Supportivo_Support_Hours::get_balance_minutes( get_current_user_id() ) : 0 ),
            'support_hours_buy_url'  => apply_filters( 'supportivo_support_hours_buy_url', site_url( '/support-hours/' ) ),
        ] );
        wp_localize_script( 'supportivo-core', 'supportivoAjax', [
            'ajaxurl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'supportivo_nonce' ),
        ] );
        // i18n strings for JS
        wp_localize_script( 'supportivo-core', 'supportivoI18n', [
            'loading'             => __( 'Loading...', 'supportivo-ticketing-helpdesk' ),
            'creating'            => __( 'Creating...', 'supportivo-ticketing-helpdesk' ),
            'errorLoadingSub'     => __( 'Error loading subcategories', 'supportivo-ticketing-helpdesk' ),
            'errorLoadingOptions' => __( 'Error loading options', 'supportivo-ticketing-helpdesk' ),
            'ticketCreated'       => __( 'Ticket created successfully!', 'supportivo-ticketing-helpdesk' ),
            'errorOccurred'       => __( 'An error occurred. Please try again.', 'supportivo-ticketing-helpdesk' ),
            'messageFailed'       => __( 'Message failed', 'supportivo-ticketing-helpdesk' ),
            'createTicket'        => __( 'Create Ticket', 'supportivo-ticketing-helpdesk' ),
            'networkError'        => __( 'Network error', 'supportivo-ticketing-helpdesk' ),
        ] );
        wp_localize_script( 'supportivo-ui', 'supportivoUiI18n', [
            'ok'                       => __( 'OK', 'supportivo-ticketing-helpdesk' ),
            'confirmBtn'               => __( 'Confirm', 'supportivo-ticketing-helpdesk' ),
            'noticeTitle'              => __( 'Notice', 'supportivo-ticketing-helpdesk' ),
            'validMinutes'             => __( 'Please enter valid minutes.', 'supportivo-ticketing-helpdesk' ),
            'closeFailed'              => __( 'Close failed', 'supportivo-ticketing-helpdesk' ),
            'confirm'                  => __( 'Confirm?', 'supportivo-ticketing-helpdesk' ),
            'copiedClipboard'          => __( 'Ticket link copied to clipboard!', 'supportivo-ticketing-helpdesk' ),
            'loadingOld'               => __( 'Loading...', 'supportivo-ticketing-helpdesk' ),
            'loadPrevious'             => __( 'Load Previous Messages', 'supportivo-ticketing-helpdesk' ),
            'uploadFailed'             => __( 'Upload failed', 'supportivo-ticketing-helpdesk' ),
            'uploadError'              => __( 'Upload error', 'supportivo-ticketing-helpdesk' ),
            'deleteError'              => __( 'Error deleting file', 'supportivo-ticketing-helpdesk' ),
            'previewNotSupported'      => __( 'Preview not supported.', 'supportivo-ticketing-helpdesk' ),
            'missingFileId'            => __( 'Missing file id', 'supportivo-ticketing-helpdesk' ),
            'networkError'             => __( 'Network error', 'supportivo-ticketing-helpdesk' ),
            'closeTicketTitle'         => __( 'Close ticket', 'supportivo-ticketing-helpdesk' ),
            'closeTicketMsgHoursStaff' => __( 'This action requires support hours.', 'supportivo-ticketing-helpdesk' ),
            'closeTicketMsgHoursOwner' => __( 'This ticket will be marked as closed. Our team will log the time spent separately.', 'supportivo-ticketing-helpdesk' ),
            'closeTicketMsgNoHours'    => __( 'This ticket will be marked as closed.', 'supportivo-ticketing-helpdesk' ),
            'logHoursTitle'            => __( 'Log support hours', 'supportivo-ticketing-helpdesk' ),
            'logHoursMessage'          => __( 'Enter the time actually spent on this ticket.', 'supportivo-ticketing-helpdesk' ),
        ] );
        if ( $ctx['page'] === 'files' ) {
            wp_localize_script( 'supportivo-files', 'SupportivoFiles', [
                'ajax_url'       => admin_url( 'admin-ajax.php' ),
                'nonce'          => wp_create_nonce( 'supportivo_files_nonce' ),
                'confirm_delete' => __( 'Are you sure you want to delete this file?', 'supportivo-ticketing-helpdesk' ),
            ] );
        }
    }

}
