<?php
defined('ABSPATH') || exit;

class Supportivo_Assets
{
    public static function init()
    {
        add_action('wp_enqueue_scripts', [__CLASS__, 'enqueue']);
        add_action('supportivo_enqueue_late_assets', [__CLASS__, 'enqueue']);
        add_action('wp_footer', [__CLASS__, 'print_files_picker']);
    }

    /**
     * The "Choose from My Files" window of the new ticket form (tickets list
     * page): once, in the footer, for a logged-in client with file uploads on.
     */
    public static function print_files_picker()
    {
        if (!is_user_logged_in() || !get_option('supportivo_files_enabled') || !self::section_on_page('tickets') || self::section_on_page('ticket')) {
            return;
        }
        echo Supportivo_Template_Loader::render('tickets/partials/my-files-picker.php', []); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the template escapes its own output
    }

    /**
     * Is this the portal page for $key (ticket, tickets, files, ...)? By its
     * slug, or by the page the installer stored, whose slug may differ
     * (ticket-2 when a trashed "ticket" page existed, a renamed or
     * translated slug), or by the section's shortcode in the page's text.
     * $by_slug false: only the stored page and the shortcode (is_page()
     * also matches any page titled or slugged e.g. "Login").
     */
    public static function is_portal_page(string $key, bool $by_slug = true): bool
    {
        if ($by_slug && is_page($key)) {
            return true;
        }
        $page_id = (int) get_option('supportivo_page_' . str_replace('-', '_', $key), 0);
        if ($page_id > 0 && is_page($page_id)) {
            return true;
        }

        // Or any page or post whose own text holds that section's shortcode
        // (the admin placed it on a page of their own): it needs the same
        // scripts and styles, which load before the content is rendered.
        $post = is_singular() ? get_queried_object() : null;
        if ($post instanceof WP_Post && $post->post_content !== '') {
            /** The shortcode of a portal section (a section whose shortcode is named otherwise maps it here). */
            $tag = (string) apply_filters('supportivo_portal_page_shortcode', 'supportivo_' . str_replace('-', '_', $key), $key);
            return has_shortcode($post->post_content, $tag);
        }
        return false;
    }

    /**
     * A portal section on this page: a portal page, a page whose text holds
     * its shortcode, or a section already rendered (e.g. a block theme's
     * template part, or a widget shown after the head).
     */
    public static function section_on_page(string $key): bool
    {
        return self::is_portal_page($key) || (class_exists('Supportivo_Render') && Supportivo_Render::has_section($key));
    }

    public static function enqueue()
    {
        // Runs again when a section is shown after the head: what was
        // already added (inline style, script data) is not added twice.
        static $data_added = false, $files_data_added = false;

        $is_app_page = false;
        foreach ((array) apply_filters('supportivo_app_pages', ['tickets', 'ticket', 'files', 'dashboard', 'support-hours', 'profile']) as $key) {
            if (self::section_on_page((string) $key)) {
                $is_app_page = true;
                break;
            }
        }
        $is_shortcode = class_exists('Supportivo_Render') && Supportivo_Render::is_active();

        if (!$is_app_page && !$is_shortcode) {
            return;
        }

        $ui_enabled = (bool) get_option('supportivo_ui_enabled', true);
        $ui_mode    = apply_filters('supportivo_ui_mode', 'plugin');

        $max_width = $ui_mode === 'theme' ? '100%' : Supportivo_Settings::get_max_width_css();

        // 'ticket' wherever a ticket is shown: the ticket page, a page whose
        // text holds the ticket shortcode, or a ticket section already
        // rendered (block themes render before the head). The single-ticket
        // files load only there: their styles would restyle the other pages
        // (ticket titles in the list) and blank them when printed.
        $ctx = [
            'page'      => self::section_on_page('ticket') ? 'ticket' : (self::section_on_page('tickets') ? 'tickets' : (self::section_on_page('files') ? 'files' : '')),
            'shortcode' => $is_shortcode,
            'ui'        => $ui_enabled,
        ];

        // "Default UI" is the plugin's own styling: off, the theme styles the
        // portal. The scripts always load, or the forms and buttons would stop
        // working (ticket creation, close, attachments are JS-only).
        if ($ui_enabled) {
            wp_enqueue_style('supportivo-dashboard',     SUPPORTIVO_URL . 'assets/css/dashboard.css',     [], SUPPORTIVO_VERSION);
            wp_enqueue_style('supportivo-support-hours', SUPPORTIVO_URL . 'assets/css/support-hours.css', [], SUPPORTIVO_VERSION);
            wp_enqueue_style('supportivo-ui', SUPPORTIVO_URL . 'assets/css/supportivo-ui.css', [], SUPPORTIVO_VERSION);
            // "Frontend Max Width" applies to every portal page (tickets list
            // and files too), so it goes with the stylesheet they all load.
            if (!$data_added) {
                wp_add_inline_style('supportivo-ui', ':root{--supportivo-max-width:' . esc_attr($max_width) . ';}');
            }

            if ($ctx['page'] === 'ticket') {
                wp_enqueue_style('supportivo-ticket-single', SUPPORTIVO_URL . 'assets/css/tickets/single.css', [], SUPPORTIVO_VERSION);
            }

            if (self::section_on_page('profile')) {
                wp_enqueue_style('supportivo-profile', SUPPORTIVO_URL . 'assets/css/profile.css', [], SUPPORTIVO_VERSION);
            }

            // Phones and small screens only (every rule is inside a
            // max-width: 600px query), loaded last so it wins.
            wp_enqueue_style('supportivo-mobile', SUPPORTIVO_URL . 'assets/css/supportivo-mobile.css', ['supportivo-ui'], SUPPORTIVO_VERSION);
        }

        wp_enqueue_script('supportivo-ui', SUPPORTIVO_URL . 'assets/js/supportivo-ui.js', ['jquery'], SUPPORTIVO_VERSION, true);

        // The My Files window: in a reply, and in the new ticket form.
        if ($ctx['page'] === 'ticket' || $ctx['page'] === 'tickets') {
            wp_enqueue_script('supportivo-user-files-pagination', SUPPORTIVO_URL . 'assets/js/supportivo-user-files-pagination.js', ['supportivo-ui'], SUPPORTIVO_VERSION, true);
        }

        wp_enqueue_script('supportivo-core', SUPPORTIVO_URL . 'assets/js/supportivo.js', ['jquery'], SUPPORTIVO_VERSION, true);
        // Esc closes a window and minutes get the number keypad everywhere;
        // the rest of it runs on screens up to 600px only.
        wp_enqueue_script('supportivo-mobile', SUPPORTIVO_URL . 'assets/js/supportivo-mobile.js', ['supportivo-ui'], SUPPORTIVO_VERSION, true);

        if ($ctx['page'] === 'ticket') {
            wp_enqueue_script('supportivo-ticket-single', SUPPORTIVO_URL . 'assets/js/tickets/single.js', ['jquery'], SUPPORTIVO_VERSION, true);
        }

        if (self::section_on_page('files')) {
            wp_enqueue_script('supportivo-files', SUPPORTIVO_URL . 'assets/js/supportivo-files.js', ['supportivo-core'], SUPPORTIVO_VERSION, true);
        }

        if (self::section_on_page('profile')) {
            wp_enqueue_script('supportivo-profile', SUPPORTIVO_URL . 'assets/js/profile.js', [], SUPPORTIVO_VERSION, true);
        }

        // The reply and profile forms are sent once (a second click in
        // Safari would save the reply or the profile twice).
        if ($ctx['page'] === 'ticket' || self::section_on_page('profile')) {
            wp_enqueue_script('supportivo-submit-once', SUPPORTIVO_URL . 'assets/js/supportivo-submit-once.js', [], SUPPORTIVO_VERSION, true);
        }

        // wp_localize_script calls always run regardless of $ui_enabled

        if (!$data_added) {
            $data_added = true;
            $ticket_id = 0;
            // The ticket shown on this page. Read whenever it is in the URL:
            // the data is added once, and a ticket section may render after
            // another section has already added it. Only the ticket's own
            // buttons use it; the server checks access.
            if (isset($_GET['ticket_id'])) {
                $ticket_id = absint($_GET['ticket_id']);
            }

            wp_localize_script('supportivo-ui', 'SUPPORTIVO_UI', [
                'ajaxurl'               => admin_url('admin-ajax.php'),
                'nonce'                 => wp_create_nonce('supportivo_ticket_action'),
                'ticket_id'             => $ticket_id,
                'support_hours_enabled' => Supportivo_Support_Hours::enabled(),
                'is_staff'              => Supportivo_Permissions::is_staff(),
            ]);

            wp_localize_script('supportivo-ui', 'supportivoFiles', [
                'ajaxurl'     => admin_url('admin-ajax.php'),
                'nonce'       => wp_create_nonce('supportivo_files_nonce'),
                'maxSizeMB'   => Supportivo_Files::max_bytes() / MB_IN_BYTES,
                'allowedExts' => Supportivo_Files::allowed_extensions(),
            ] + Supportivo_Files::request_limits());

            wp_localize_script('supportivo-core', 'SUPPORTIVO', [
                'ajax_url'               => admin_url('admin-ajax.php'),
                'ticket_url'             => supportivo_page_url('ticket'),
                'nonce_create_ticket'    => wp_create_nonce('supportivo_create_ticket'),
                'nonce_send_message'     => wp_create_nonce('supportivo_chat'),
                'ui_mode'                => apply_filters('supportivo_ui_mode', 'plugin'),
                'support_hours_enabled'  => Supportivo_Settings::hours_enabled(),
                'support_hours_required' => Supportivo_Settings::hours_required(),
                'support_hours_balance'  => is_user_logged_in()
                    ? (int) Supportivo_Support_Hours::get_balance_minutes(get_current_user_id())
                    : 0,
                'support_hours_buy_url'  => apply_filters('supportivo_support_hours_buy_url', supportivo_page_url('support-hours')),
            ]);

            wp_localize_script('supportivo-core', 'supportivoAjax', [
                'ajaxurl' => admin_url('admin-ajax.php'),
                'nonce'   => wp_create_nonce('supportivo_nonce'),
            ]);

            // i18n strings for JS
            wp_localize_script('supportivo-core', 'supportivoI18n', [
                'loading'              => __('Loading...', 'supportivo-ticketing-helpdesk'),
                'creating'             => __('Creating...', 'supportivo-ticketing-helpdesk'),
                'errorLoadingSub'      => __('Error loading subcategories', 'supportivo-ticketing-helpdesk'),
                'selectSubcategory'    => __('-- Select Subcategory --', 'supportivo-ticketing-helpdesk'),
                'selectIssue'          => __('-- Select Specific Issue --', 'supportivo-ticketing-helpdesk'),
                'errorLoadingOptions'  => __('Error loading options', 'supportivo-ticketing-helpdesk'),
                'errorLoadingFields'   => __('Could not load the fields for this category. Please choose it again.', 'supportivo-ticketing-helpdesk'),
                'ticketCreated'        => __('Ticket created successfully!', 'supportivo-ticketing-helpdesk'),
                'errorOccurred'        => __('An error occurred. Please try again.', 'supportivo-ticketing-helpdesk'),
                'pageExpired'          => __('This page has been open for too long. Please reload it and try again.', 'supportivo-ticketing-helpdesk'),
                'messageFailed'        => __('The message could not be sent.', 'supportivo-ticketing-helpdesk'),
                'createTicket'         => __('Create Ticket', 'supportivo-ticketing-helpdesk'),
                'networkError'         => __('Network error', 'supportivo-ticketing-helpdesk'),
                'selectPlaceholder'    => __('-- Select --', 'supportivo-ticketing-helpdesk'),
            ]);

            wp_localize_script('supportivo-ui', 'supportivoUiI18n', [
                'ok'                  => __('OK', 'supportivo-ticketing-helpdesk'),
                'chooseFromMyFiles'   => __('Choose from My Files', 'supportivo-ticketing-helpdesk'),
                'confirmBtn'          => __('Confirm', 'supportivo-ticketing-helpdesk'),
                'noticeTitle'         => __('Notice', 'supportivo-ticketing-helpdesk'),
                'validMinutes'        => __('Please enter valid minutes.', 'supportivo-ticketing-helpdesk'),
                'closeFailed'         => __('Close failed', 'supportivo-ticketing-helpdesk'),
                'confirm'             => __('Confirm?', 'supportivo-ticketing-helpdesk'),
                'copiedClipboard'     => __('Ticket link copied to clipboard!', 'supportivo-ticketing-helpdesk'),
                'copyThisLink'        => __('Copy this link:', 'supportivo-ticketing-helpdesk'),
                'loadingOld'          => __('Loading...', 'supportivo-ticketing-helpdesk'),
                'loadPrevious'        => __('Load Previous Messages', 'supportivo-ticketing-helpdesk'),
                'filesLoadError'      => __('Could not load your files. Please reload the page and try again.', 'supportivo-ticketing-helpdesk'),
                'uploadFailed'        => __('Upload failed', 'supportivo-ticketing-helpdesk'),
                'selectFileFirst'     => __('Select a file to upload.', 'supportivo-ticketing-helpdesk'),
                'uploadError'         => __('Upload error', 'supportivo-ticketing-helpdesk'),
                'deleteError'         => __('Error deleting file', 'supportivo-ticketing-helpdesk'),
                'previewNotSupported' => __('Preview not supported.', 'supportivo-ticketing-helpdesk'),
                'preview'             => __('Preview', 'supportivo-ticketing-helpdesk'),
                'missingFileId'       => __('Missing file id', 'supportivo-ticketing-helpdesk'),
                'networkError'        => __('Network error', 'supportivo-ticketing-helpdesk'),
                'closeTicketTitle'        => __('Close ticket', 'supportivo-ticketing-helpdesk'),
                'closeTicketMsgHoursStaff' => __('This action requires support hours.', 'supportivo-ticketing-helpdesk'),
                'closeTicketMsgHoursOwner' => __('This ticket will be marked as closed. Our team will log the time spent separately.', 'supportivo-ticketing-helpdesk'),
                'closeTicketMsgNoHours'    => __('This ticket will be marked as closed.', 'supportivo-ticketing-helpdesk'),
                'logHoursTitle'            => __('Log support hours', 'supportivo-ticketing-helpdesk'),
                'logHoursMessage'          => __('Enter the time actually spent on this ticket.', 'supportivo-ticketing-helpdesk'),
                'logHoursFailed'           => __('Failed to log hours', 'supportivo-ticketing-helpdesk'),
                'uploadHint'               => Supportivo_Files::upload_hint(),
                'filesDropped'             => __('File added.', 'supportivo-ticketing-helpdesk'),
                'filesRejected'            => __('Some files were rejected', 'supportivo-ticketing-helpdesk'),
                /* translators: %s: file name */
                'typeNotAllowed'           => __('%s (type not allowed)', 'supportivo-ticketing-helpdesk'),
                /* translators: %s: file name */
                'tooLarge'                 => __('%s (too large)', 'supportivo-ticketing-helpdesk'),
                /* translators: %s: file name */
                'tooMuch'                  => __('%s (too many or too large files together)', 'supportivo-ticketing-helpdesk'),
                'loadingFiles'             => __('Loading files…', 'supportivo-ticketing-helpdesk'),
                'noFiles'                  => __('No files found', 'supportivo-ticketing-helpdesk'),
                'removeFile'               => __('Remove', 'supportivo-ticketing-helpdesk'),
                'file'                     => __('File', 'supportivo-ticketing-helpdesk'),
            ]);

        }

        if (!$files_data_added && self::section_on_page('files')) {
            $files_data_added = true;
            wp_localize_script('supportivo-files', 'SupportivoFiles', [
                'ajax_url'       => admin_url('admin-ajax.php'),
                'nonce'          => wp_create_nonce('supportivo_files_nonce'),
                'confirm_delete' => __('Are you sure you want to delete this file?', 'supportivo-ticketing-helpdesk'),
            ]);
        }
    }
}
