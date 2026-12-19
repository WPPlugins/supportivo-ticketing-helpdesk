<?php
defined('ABSPATH') || exit;

class Supportivo_Admin
{

    public static function init()
    {

        // Plugin row "Settings" link
        add_filter(
            'plugin_action_links_' . plugin_basename(SUPPORTIVO_FILE),
            [__CLASS__, 'plugin_action_links']
        );

        // Admin menu
        add_action('admin_menu', [__CLASS__, 'register_menu']);

        // Admin page assets (moved out of inline <style>/<script> in the
        // admin/*.php view files — see enqueue_admin_page_assets()).
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_admin_page_assets']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_mobile_assets'], 100);
        add_action('wp_ajax_supportivo_hours_find_users', [__CLASS__, 'ajax_hours_find_users']);

        // Activation notice
        add_action('admin_notices', [__CLASS__, 'activation_notice']);

        // Setup Wizard
        if (class_exists('Supportivo_Setup_Wizard')) {
            Supportivo_Setup_Wizard::init();
        }

        // Company/VAT fields on wp-admin user profile screens
        add_action('show_user_profile', [__CLASS__, 'render_user_profile_fields']);
        add_action('edit_user_profile', [__CLASS__, 'render_user_profile_fields']);
        add_action('user_profile_update_errors', [__CLASS__, 'validate_user_profile_fields'], 10, 3);
        add_action('personal_options_update', [__CLASS__, 'save_own_profile_fields']);
        add_action('edit_user_profile_update', [__CLASS__, 'save_other_user_profile_fields']);
    }

    /**
     * Render Company/VAT fields on wp-admin/profile.php (own profile) and
     * wp-admin/user-edit.php (editing another user) — same fields and
     * user meta keys as the frontend profile page.
     *
     * @param WP_User $user
     */
    public static function render_user_profile_fields($user)
    {
        wp_nonce_field('supportivo_admin_user_fields', 'supportivo_admin_user_fields_nonce');
        ?>
        <h2><?php esc_html_e('Supportivo', 'supportivo-ticketing-helpdesk'); ?></h2>
        <table class="form-table">
            <tr>
                <th><label for="supportivo_company"><?php esc_html_e('Company', 'supportivo-ticketing-helpdesk'); ?></label></th>
                <td>
                    <input type="text" name="supportivo_company" id="supportivo_company"
                        value="<?php echo esc_attr(get_user_meta($user->ID, 'company', true)); ?>" class="regular-text">
                </td>
            </tr>
            <tr>
                <th><label for="supportivo_vat_number"><?php esc_html_e('VAT Number', 'supportivo-ticketing-helpdesk'); ?></label></th>
                <td>
                    <input type="text" name="supportivo_vat_number" id="supportivo_vat_number"
                        value="<?php echo esc_attr(get_user_meta($user->ID, 'dwsup_vat_number', true)); ?>"
                        class="regular-text" maxlength="15" pattern="[A-Za-z0-9]{1,15}">
                    <p class="description">
                        <?php esc_html_e('Optional. Letters and numbers only, max 15 characters.', 'supportivo-ticketing-helpdesk'); ?>
                    </p>
                </td>
            </tr>
            <?php if (supportivo_user_has_portal_access($user) && get_option('supportivo_email_notifications_enabled') === 'yes') : ?>
            <tr>
                <th><?php esc_html_e('Email Notifications', 'supportivo-ticketing-helpdesk'); ?></th>
                <td>
                    <input type="hidden" name="supportivo_email_opt_out_shown" value="1">
                    <label for="supportivo_email_opt_out">
                        <input type="checkbox" name="supportivo_email_opt_out" id="supportivo_email_opt_out" value="1" <?php checked(get_user_meta($user->ID, 'supportivo_email_opt_out', true), 'yes'); ?>>
                        <?php esc_html_e('No email notifications for this client\'s tickets', 'supportivo-ticketing-helpdesk'); ?>
                    </label>
                    <p class="description"><?php esc_html_e('The client can change this on their Profile in the portal.', 'supportivo-ticketing-helpdesk'); ?></p>
                </td>
            </tr>
            <?php endif; ?>
        </table>
        <?php
    }

    /**
     * Block the whole wp-admin user-profile save with a native admin
     * notice if the submitted VAT Number is invalid.
     *
     * @param WP_Error $errors
     * @param bool     $update
     * @param WP_User  $user
     */
    public static function validate_user_profile_fields($errors, $update, $user)
    {
        if (
            !isset($_POST['supportivo_admin_user_fields_nonce']) ||
            !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['supportivo_admin_user_fields_nonce'])), 'supportivo_admin_user_fields')
        ) {
            return;
        }

        $vat_number = sanitize_text_field(wp_unslash($_POST['supportivo_vat_number'] ?? ''));

        if ($vat_number !== '' && !preg_match('/^[A-Za-z0-9]{1,15}$/', $vat_number)) {
            $errors->add(
                'supportivo_vat_number_invalid',
                __('VAT Number must contain only letters and numbers (max 15 characters).', 'supportivo-ticketing-helpdesk')
            );
        }
    }

    /**
     * personal_options_update: user editing their OWN profile
     * (wp-admin/profile.php). No extra capability check needed beyond
     * WordPress's own access control for that screen.
     */
    public static function save_own_profile_fields($user_id)
    {
        self::save_user_profile_fields($user_id);
    }

    /**
     * edit_user_profile_update: an admin editing ANOTHER user's profile
     * (wp-admin/user-edit.php?user_id=X). Explicit capability check
     * before saving, per standard WP security practice for this hook.
     */
    public static function save_other_user_profile_fields($user_id)
    {
        if (!current_user_can('edit_user', $user_id)) {
            return;
        }

        self::save_user_profile_fields($user_id);
    }

    private static function save_user_profile_fields($user_id)
    {
        if (
            !isset($_POST['supportivo_admin_user_fields_nonce']) ||
            !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['supportivo_admin_user_fields_nonce'])), 'supportivo_admin_user_fields')
        ) {
            return;
        }

        $company = sanitize_text_field(wp_unslash($_POST['supportivo_company'] ?? ''));
        update_user_meta($user_id, 'company', $company);

        $vat_number = sanitize_text_field(wp_unslash($_POST['supportivo_vat_number'] ?? ''));

        if ($vat_number === '') {
            delete_user_meta($user_id, 'dwsup_vat_number');
        } elseif (preg_match('/^[A-Za-z0-9]{1,15}$/', $vat_number)) {
            update_user_meta($user_id, 'dwsup_vat_number', $vat_number);
        }
        if (isset($_POST['supportivo_email_opt_out_shown'])) {
            update_user_meta($user_id, 'supportivo_email_opt_out', !empty($_POST['supportivo_email_opt_out']) ? 'yes' : 'no');
        }
        // Invalid VAT is already blocked by validate_user_profile_fields()
        // via user_profile_update_errors, so this is just defense in depth.
    }

    /**
     * Show one-time notice after activation confirming pages were created
     */
    public static function activation_notice(): void
    {
        if (!get_transient('supportivo_activated')) {
            return;
        }
        delete_transient('supportivo_activated');

        $pages = [
            'supportivo_page_login'         => __('Login', 'supportivo-ticketing-helpdesk'),
            'supportivo_page_dashboard'     => __('Dashboard', 'supportivo-ticketing-helpdesk'),
            'supportivo_page_tickets'       => __('Tickets', 'supportivo-ticketing-helpdesk'),
            'supportivo_page_ticket'        => __('Ticket', 'supportivo-ticketing-helpdesk'),
            'supportivo_page_files'         => __('My Files', 'supportivo-ticketing-helpdesk'),
            'supportivo_page_support_hours' => __('Support Hours', 'supportivo-ticketing-helpdesk'),
        ];

        $links = [];
        foreach ($pages as $option => $label) {
            $id = (int) get_option($option, 0);
            if ($id) {
                $links[] = '<a href="' . esc_url(get_permalink($id)) . '">' . esc_html($label) . '</a>';
            }
        }

        if (empty($links)) return;

        echo '<div class="notice notice-success is-dismissible"><p>';
        echo '<strong>Supportivo:</strong> ';
        echo esc_html__('Portal pages created automatically: ', 'supportivo-ticketing-helpdesk');
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each $links entry is already esc_url()/esc_html()-escaped when built above; implode() here just joins already-safe strings
        echo implode(', ', $links);
        echo '</p></div>';
    }

    /**
     * Add "Settings" link next to Deactivate
     */
    public static function plugin_action_links($links)
    {

        $settings_link = sprintf(
            '<a href="%s">%s</a>',
            admin_url('admin.php?page=supportivo-settings'),
            esc_html__('Settings', 'supportivo-ticketing-helpdesk')
        );

        array_unshift($links, $settings_link);

        // Show Setup Wizard link only if setup not yet completed
        if (get_option('supportivo_setup_completed') !== 'yes') {
            $setup_link = sprintf(
                '<a href="%s">%s</a>',
                admin_url('admin.php?page=supportivo-setup'),
                esc_html__('Setup Wizard', 'supportivo-ticketing-helpdesk')
            );
            array_unshift($links, $setup_link);
        }

        return $links;
    }

    /**
     * Admin menu
     */
    public static function register_menu()
    {

        $logs_enabled = Supportivo_Debug::is_enabled();

        add_menu_page(
            'Supportivo',
            'Supportivo',
            'manage_options',
            'supportivo',
            [__CLASS__, $logs_enabled ? 'render_logs_page' : 'render_tickets_page'],
            self::menu_icon(),
            56
        );

        // Always override the auto-generated first submenu item (WordPress
        // duplicates the top-level menu title here by default) so it never
        // shows a bare "Supportivo" link. Then hide it from the sidebar
        // entirely when logs are disabled — remove_submenu_page() only
        // hides the nav entry, the page itself (bound above) stays intact.
        add_submenu_page(
            'supportivo',
            __('Logs', 'supportivo-ticketing-helpdesk'),
            __('Logs', 'supportivo-ticketing-helpdesk'),
            'manage_options',
            'supportivo',
            [__CLASS__, $logs_enabled ? 'render_logs_page' : 'render_tickets_page']
        );

        if (!$logs_enabled) {
            remove_submenu_page('supportivo', 'supportivo');
        }

        add_submenu_page(
            'supportivo',
            __('Tickets', 'supportivo-ticketing-helpdesk'),
            __('Tickets', 'supportivo-ticketing-helpdesk'),
            'manage_options',
            'supportivo-tickets',
            [__CLASS__, 'render_tickets_page']
        );

        do_action('supportivo_admin_menu_tickets');

        /**
         * ===============================
         * SUPPORT HOURS (NEW)
         * ===============================
         */

        add_submenu_page(
            'supportivo',
            __('Support Hours', 'supportivo-ticketing-helpdesk'),
            __('Support Hours', 'supportivo-ticketing-helpdesk'),
            'manage_options',
            'supportivo-support-hours',
            [__CLASS__, 'render_support_hours_dashboard']
        );

        // Hidden: user detail page
        $hook = add_submenu_page(
            '',
            __('Support Hours User', 'supportivo-ticketing-helpdesk'),
            __('Support Hours User', 'supportivo-ticketing-helpdesk'),
            'manage_options',
            'supportivo-support-hours-user',
            [__CLASS__, 'render_support_hours_user']
        );
        self::title_hidden_page($hook, __('Support Hours', 'supportivo-ticketing-helpdesk'));

        do_action('supportivo_admin_menu_support_hours');

        /**
         * ===============================
         * CLIENT PORTAL (invite clients)
         * ===============================
         */

        add_submenu_page(
            'supportivo',
            __('Clients', 'supportivo-ticketing-helpdesk'),
            __('Clients', 'supportivo-ticketing-helpdesk'),
            'manage_options',
            'supportivo-clients',
            [__CLASS__, 'render_clients_page']
        );

        /**
         * ===============================
         * SETTINGS (LAST)
         * ===============================
         */

        add_submenu_page(
            'supportivo',
            __('Settings', 'supportivo-ticketing-helpdesk'),
            __('Settings', 'supportivo-ticketing-helpdesk'),
            'manage_options',
            'supportivo-settings',
            [__CLASS__, 'render_settings_page']
        );
    }

    /**
     * SVG menu icon (admin sidebar)
     */
    protected static function menu_icon()
    {
        // The "S" of the brand; WordPress paints it in the menu's colours.
        return Supportivo_Brand::menu_icon();
    }

    /**
     * Logs page
     */
    public static function render_logs_page()
    {
        require SUPPORTIVO_PATH . 'admin/views/logs.php';
    }

    /**
     * Tickets page
     */
    public static function render_tickets_page()
    {
        require SUPPORTIVO_PATH . 'admin/views/tickets.php';
    }

    /**
     * Enqueue assets for the admin pages — previously inline
     * <style>/<script> in the view files.
     */
    /**
     * Every Supportivo admin page on a small screen (up to 782px): loaded
     * after the pages' own styles. On a desktop nothing changes.
     */
    public static function enqueue_mobile_assets($hook)
    {
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only
        if (strpos($page, 'supportivo') !== 0) {
            return;
        }
        wp_enqueue_style('supportivo-admin-mobile', SUPPORTIVO_URL . 'assets/css/admin/mobile.css', [], SUPPORTIVO_VERSION);
        wp_enqueue_script('supportivo-admin-mobile', SUPPORTIVO_URL . 'assets/js/admin/mobile.js', [], SUPPORTIVO_VERSION, true);
    }

    public static function enqueue_admin_page_assets($hook)
    {
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';

        if ($page === 'supportivo-clients') {
            wp_enqueue_style('supportivo-admin-clients', SUPPORTIVO_URL . 'assets/css/admin/clients.css', [], SUPPORTIVO_VERSION);
            wp_enqueue_script('supportivo-admin-client-username', SUPPORTIVO_URL . 'assets/js/admin/client-username.js', [], SUPPORTIVO_VERSION, true);
            wp_enqueue_script('supportivo-admin-client-import', SUPPORTIVO_URL . 'assets/js/admin/client-import.js', [], SUPPORTIVO_VERSION, true);
            wp_localize_script('supportivo-admin-client-username', 'supportivoClientUsername', [
                'ajaxurl' => admin_url('admin-ajax.php'),
                'nonce'   => wp_create_nonce('supportivo_invite_client'),
            ]);
        }

        if ($page === 'supportivo-support-hours') {
            wp_enqueue_style('supportivo-admin-support-hours-dashboard', SUPPORTIVO_URL . 'assets/css/admin/support-hours-dashboard.css', [], SUPPORTIVO_VERSION);
            wp_enqueue_script('supportivo-admin-hours-user-search', SUPPORTIVO_URL . 'assets/js/admin/hours-user-search.js', [], SUPPORTIVO_VERSION, true);
            wp_localize_script('supportivo-admin-hours-user-search', 'supportivoHoursUserSearch', [
                'ajaxurl' => admin_url('admin-ajax.php'),
                'nonce'   => wp_create_nonce('supportivo_hours_find_users'),
                'i18n'    => [
                    'none'      => __('No users found.', 'supportivo-ticketing-helpdesk'),
                    'choose'    => __('Choose a user from the list.', 'supportivo-ticketing-helpdesk'),
                    'searching' => __('Searching…', 'supportivo-ticketing-helpdesk'),
                    'error'     => __('The search did not work. Please try again.', 'supportivo-ticketing-helpdesk'),
                ],
            ]);
        }

        if ($page === 'supportivo-support-hours-user') {
            wp_enqueue_style('supportivo-admin-support-hours-user', SUPPORTIVO_URL . 'assets/css/admin/support-hours-user.css', [], SUPPORTIVO_VERSION);
            wp_enqueue_script('supportivo-admin-support-hours-user', SUPPORTIVO_URL . 'assets/js/admin/support-hours-user.js', [], SUPPORTIVO_VERSION, true);
            // The Adjust form is sent once (a double click would apply it twice).
            wp_enqueue_script('supportivo-admin-submit-once', SUPPORTIVO_URL . 'assets/js/supportivo-submit-once.js', [], SUPPORTIVO_VERSION, true);
        }

        // The top-level 'supportivo' slug renders EITHER logs.php OR
        // tickets.php depending on Supportivo_Debug::is_enabled() — see
        // register_menu()'s add_menu_page() call — so the enqueue has to
        // follow the same condition, not just the page slug.
        if ($page === 'supportivo' && class_exists('Supportivo_Debug') && Supportivo_Debug::is_enabled()) {
            wp_enqueue_style('supportivo-admin-logs', SUPPORTIVO_URL . 'assets/css/admin/logs.css', [], SUPPORTIVO_VERSION);
            wp_enqueue_script('supportivo-admin-logs', SUPPORTIVO_URL . 'assets/js/admin/logs.js', [], SUPPORTIVO_VERSION, true);
            wp_localize_script('supportivo-admin-logs', 'SupportivoLogs', [
                'nonce'        => wp_create_nonce('supportivo_logs_action'),
                'adminPostUrl' => admin_url('admin-post.php'),
                'i18n'         => [
                    'selectLevel' => __('Please select at least one log level.', 'supportivo-ticketing-helpdesk'),
                ],
            ]);
        }

        if (($page === 'supportivo-tickets') || ($page === 'supportivo' && (!class_exists('Supportivo_Debug') || !Supportivo_Debug::is_enabled()))) {
            wp_enqueue_style('supportivo-admin-tickets', SUPPORTIVO_URL . 'assets/css/admin/tickets.css', [], SUPPORTIVO_VERSION);
        }

        if ($page === 'supportivo-settings') {
            // The tabs and rows are styled by admin-ui.css (Supportivo_Admin_UI).
            wp_enqueue_script('supportivo-admin-settings-tabs', SUPPORTIVO_URL . 'assets/js/admin/settings-tabs.js', [], SUPPORTIVO_VERSION, true);
            wp_localize_script('supportivo-admin-settings-tabs', 'supportivoSettingsTabs', [
                'none' => __('No settings found.', 'supportivo-ticketing-helpdesk'),
            ]);
        }
    }

    /**
     * A page outside the menu gets no title from WordPress: the browser tab
     * is empty and admin-header.php passes null to strip_tags() (a notice
     * on PHP 8.1+). Set one before the header is printed.
     */
    public static function title_hidden_page($hook, string $page_title): void
    {
        if (!$hook) {
            return;
        }
        add_action('load-' . $hook, function () use ($page_title) {
            global $title;
            if (empty($title)) {
                $title = $page_title; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- WordPress reads it for the page title
            }
        });
    }

    /**
     * Support Hours overview, "Manage user": users whose name, username or
     * email contains the search (2 characters or more), 20 at most.
     */
    public static function ajax_hours_find_users()
    {
        check_ajax_referer('supportivo_hours_find_users', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('You do not have permission to do this.', 'supportivo-ticketing-helpdesk')], 403);
        }

        $q = isset($_POST['q']) ? trim(sanitize_text_field(wp_unslash($_POST['q']))) : '';
        if (function_exists('mb_strlen') ? mb_strlen($q) < 2 : strlen($q) < 2) {
            wp_send_json_success(['users' => []]);
        }

        $found = get_users([
            'search'         => '*' . $q . '*',
            'search_columns' => ['user_login', 'user_email', 'user_nicename', 'display_name'],
            'number'         => 20,
            'orderby'        => 'display_name',
            'order'          => 'ASC',
            'fields'         => ['ID', 'display_name', 'user_email'],
            'count_total'    => false,
        ]);

        $users = [];
        foreach ($found as $u) {
            $users[] = [
                'id'    => (int) $u->ID,
                'name'  => (string) $u->display_name,
                'email' => (string) $u->user_email,
            ];
        }
        wp_send_json_success(['users' => $users]);
    }

    /**
     * Support Hours – Overview
     */
    public static function render_support_hours_dashboard()
    {
        require SUPPORTIVO_PATH . 'admin/views/support-hours-dashboard.php';
    }

    /**
     * Support Hours – User details
     */
    public static function render_support_hours_user()
    {
        require SUPPORTIVO_PATH . 'admin/views/support-hours-user.php';
    }

    /**
     * Settings page
     */
    public static function render_settings_page()
    {
        require SUPPORTIVO_PATH . 'admin/views/settings.php';
    }

    /**
     * Client Portal (invite clients) page
     */
    public static function render_clients_page()
    {
        require SUPPORTIVO_PATH . 'admin/views/clients.php';
    }
}

add_action('admin_post_supportivo_adjust_hours', 'supportivo_handle_adjust_hours');

function supportivo_handle_adjust_hours()
{
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('Unauthorized', 'supportivo-ticketing-helpdesk'), '', ['response' => 403]);
    }

    if (!isset($_POST['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])), 'supportivo_adjust_hours')) {
        wp_die(esc_html__('Invalid nonce', 'supportivo-ticketing-helpdesk'), '', ['response' => 403]);
    }

    $user_id  = absint($_POST['user_id'] ?? 0);
    $minutes  = absint($_POST['minutes'] ?? 0);
    // Or a duration typed as on the Support Hours page: "1h", "2h 30m", "45m".
    if (!$minutes && class_exists('Supportivo_Support_Hours')) {
        // A quick-add button that was clicked wins over text left in the box.
        $typed = sanitize_text_field(wp_unslash($_POST['duration'] ?? ''));
        if ($typed === '') {
            $typed = sanitize_text_field(wp_unslash($_POST['duration_custom'] ?? ''));
        }
        $minutes = (int) Supportivo_Support_Hours::parse_duration($typed);
    }
    $direction = sanitize_key($_POST['direction'] ?? '');
    $note     = sanitize_text_field(wp_unslash($_POST['note'] ?? ''));

    if ($user_id && $minutes <= 0 && sanitize_key(wp_unslash($_POST['return'] ?? '')) === 'overview') {
        wp_safe_redirect(add_query_arg(['page' => 'supportivo-support-hours', 'hours_error' => 1], admin_url('admin.php')));
        exit;
    }
    if (!$user_id || $minutes <= 0) {
        wp_die(esc_html__('Invalid data', 'supportivo-ticketing-helpdesk'), '', ['response' => 400]);
    }

    if (!class_exists('Supportivo_Support_Hours')) {
        wp_die(esc_html__('Support Hours not available', 'supportivo-ticketing-helpdesk'), '', ['response' => 404]);
    }

    if ($direction === 'add') {

        $expires_at = apply_filters('supportivo_manual_hours_expires_at', null);

        $saved = Supportivo_Support_Hours::add_minutes(
            $user_id,
            $minutes,
            'admin_adjustment',
            null,
            $note ?: 'Admin credit', // stored in English, translated when shown
            $expires_at
        );
    } elseif ($direction === 'deduct') {

        $balance = Supportivo_Support_Hours::get_balance_minutes($user_id);

        if ($balance <= 0) {
            wp_die(esc_html__('User has no support hours.', 'supportivo-ticketing-helpdesk'), '', ['response' => 409]);
        }

        $saved = Supportivo_Support_Hours::deduct_minutes(
            $user_id,
            $minutes,
            0,
            $note ?: 'Admin deduction', // stored in English, translated when shown
            'admin_adjustment'
        );
    } else {
        wp_die(esc_html__('Invalid action', 'supportivo-ticketing-helpdesk'), '', ['response' => 400]);
    }

    // Not saved (the client's hours were busy, e.g. an order being credited,
    // or a database error): say so instead of returning as if it worked.
    if (!$saved) {
        wp_die(
            esc_html__('The support hours could not be changed. Please go back and try again.', 'supportivo-ticketing-helpdesk'),
            esc_html__('Support Hours', 'supportivo-ticketing-helpdesk'),
            ['back_link' => true, 'response' => 409]
        );
    }

    // Back to the Support Hours page when added from its "Near zero" list.
    if (sanitize_key(wp_unslash($_POST['return'] ?? '')) === 'overview' && $direction === 'add') {
        wp_safe_redirect(add_query_arg(['page' => 'supportivo-support-hours', 'added' => $user_id, 'added_min' => $minutes], admin_url('admin.php')));
        exit;
    }

    // Redirect back to user screen
    $redirect = add_query_arg([
        'page'    => 'supportivo-support-hours-user',
        'user_id' => $user_id,
        'year'    => absint($_POST['year'] ?? current_time('Y')),
        'month'   => absint($_POST['month'] ?? current_time('m')),
    ], admin_url('admin.php'));
    // The overview's search and page, kept for the user screen's way back.
    $ov_s     = sanitize_text_field(supportivo_request_string(wp_unslash($_POST['ov_s'] ?? '')));
    $ov_paged = absint($_POST['ov_paged'] ?? 0);
    $redirect = add_query_arg([
        'ov_s'     => $ov_s !== '' ? rawurlencode($ov_s) : false,
        'ov_paged' => $ov_paged > 1 ? $ov_paged : false,
    ], $redirect);

    wp_safe_redirect($redirect);
    exit;
}
