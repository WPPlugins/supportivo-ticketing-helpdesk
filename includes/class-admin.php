<?php

defined( 'ABSPATH' ) || exit;
class Supportivo_Admin {
    public static function init() {
        // Plugin row "Settings" link
        add_filter( 'plugin_action_links_' . plugin_basename( SUPPORTIVO_FILE ), [__CLASS__, 'plugin_action_links'] );
        // Admin menu
        add_action( 'admin_menu', [__CLASS__, 'register_menu'] );
        // Admin page assets (moved out of inline <style>/<script> in the
        // admin/*.php view files — see enqueue_admin_page_assets()).
        add_action( 'admin_enqueue_scripts', [__CLASS__, 'enqueue_admin_page_assets'] );
        // Activation notice
        add_action( 'admin_notices', [__CLASS__, 'activation_notice'] );
        // Setup Wizard
        if ( class_exists( 'Supportivo_Setup_Wizard' ) ) {
            Supportivo_Setup_Wizard::init();
        }
        // Company/VAT fields on wp-admin user profile screens
        add_action( 'show_user_profile', [__CLASS__, 'render_user_profile_fields'] );
        add_action( 'edit_user_profile', [__CLASS__, 'render_user_profile_fields'] );
        add_action(
            'user_profile_update_errors',
            [__CLASS__, 'validate_user_profile_fields'],
            10,
            3
        );
        add_action( 'personal_options_update', [__CLASS__, 'save_own_profile_fields'] );
        add_action( 'edit_user_profile_update', [__CLASS__, 'save_other_user_profile_fields'] );
    }

    /**
     * Render Company/VAT fields on wp-admin/profile.php (own profile) and
     * wp-admin/user-edit.php (editing another user) — same fields and
     * user meta keys as the frontend profile page.
     *
     * @param WP_User $user
     */
    public static function render_user_profile_fields( $user ) {
        wp_nonce_field( 'supportivo_admin_user_fields', 'supportivo_admin_user_fields_nonce' );
        ?>
        <h2><?php 
        esc_html_e( 'Supportivo', 'supportivo-ticketing-helpdesk' );
        ?></h2>
        <table class="form-table">
            <tr>
                <th><label for="supportivo_company"><?php 
        esc_html_e( 'Company', 'supportivo-ticketing-helpdesk' );
        ?></label></th>
                <td>
                    <input type="text" name="supportivo_company" id="supportivo_company"
                        value="<?php 
        echo esc_attr( get_user_meta( $user->ID, 'company', true ) );
        ?>" class="regular-text">
                </td>
            </tr>
            <tr>
                <th><label for="supportivo_vat_number"><?php 
        esc_html_e( 'VAT Number', 'supportivo-ticketing-helpdesk' );
        ?></label></th>
                <td>
                    <input type="text" name="supportivo_vat_number" id="supportivo_vat_number"
                        value="<?php 
        echo esc_attr( get_user_meta( $user->ID, 'dwsup_vat_number', true ) );
        ?>"
                        class="regular-text" maxlength="15" pattern="[A-Za-z0-9]{1,15}">
                    <p class="description">
                        <?php 
        esc_html_e( 'Optional. Letters and numbers only, max 15 characters.', 'supportivo-ticketing-helpdesk' );
        ?>
                    </p>
                </td>
            </tr>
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
    public static function validate_user_profile_fields( $errors, $update, $user ) {
        if ( !isset( $_POST['supportivo_admin_user_fields_nonce'] ) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['supportivo_admin_user_fields_nonce'] ) ), 'supportivo_admin_user_fields' ) ) {
            return;
        }
        $vat_number = sanitize_text_field( wp_unslash( $_POST['supportivo_vat_number'] ?? '' ) );
        if ( $vat_number !== '' && !preg_match( '/^[A-Za-z0-9]{1,15}$/', $vat_number ) ) {
            $errors->add( 'supportivo_vat_number_invalid', __( 'VAT Number must contain only letters and numbers (max 15 characters).', 'supportivo-ticketing-helpdesk' ) );
        }
    }

    /**
     * personal_options_update: user editing their OWN profile
     * (wp-admin/profile.php). No extra capability check needed beyond
     * WordPress's own access control for that screen.
     */
    public static function save_own_profile_fields( $user_id ) {
        self::save_user_profile_fields( $user_id );
    }

    /**
     * edit_user_profile_update: an admin editing ANOTHER user's profile
     * (wp-admin/user-edit.php?user_id=X). Explicit capability check
     * before saving, per standard WP security practice for this hook.
     */
    public static function save_other_user_profile_fields( $user_id ) {
        if ( !current_user_can( 'edit_user', $user_id ) ) {
            return;
        }
        self::save_user_profile_fields( $user_id );
    }

    private static function save_user_profile_fields( $user_id ) {
        if ( !isset( $_POST['supportivo_admin_user_fields_nonce'] ) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['supportivo_admin_user_fields_nonce'] ) ), 'supportivo_admin_user_fields' ) ) {
            return;
        }
        $company = sanitize_text_field( wp_unslash( $_POST['supportivo_company'] ?? '' ) );
        update_user_meta( $user_id, 'company', $company );
        $vat_number = sanitize_text_field( wp_unslash( $_POST['supportivo_vat_number'] ?? '' ) );
        if ( $vat_number === '' ) {
            delete_user_meta( $user_id, 'dwsup_vat_number' );
        } elseif ( preg_match( '/^[A-Za-z0-9]{1,15}$/', $vat_number ) ) {
            update_user_meta( $user_id, 'dwsup_vat_number', $vat_number );
        }
        // Invalid VAT is already blocked by validate_user_profile_fields()
        // via user_profile_update_errors, so this is just defense in depth.
    }

    /**
     * Show one-time notice after activation confirming pages were created
     */
    public static function activation_notice() : void {
        if ( !get_transient( 'supportivo_activated' ) ) {
            return;
        }
        delete_transient( 'supportivo_activated' );
        $pages = [
            'supportivo_page_login'         => __( 'Login', 'supportivo-ticketing-helpdesk' ),
            'supportivo_page_dashboard'     => __( 'Dashboard', 'supportivo-ticketing-helpdesk' ),
            'supportivo_page_tickets'       => __( 'Tickets', 'supportivo-ticketing-helpdesk' ),
            'supportivo_page_ticket'        => __( 'Ticket', 'supportivo-ticketing-helpdesk' ),
            'supportivo_page_files'         => __( 'My Files', 'supportivo-ticketing-helpdesk' ),
            'supportivo_page_support_hours' => __( 'Support Hours', 'supportivo-ticketing-helpdesk' ),
        ];
        $links = [];
        foreach ( $pages as $option => $label ) {
            $id = (int) get_option( $option, 0 );
            if ( $id ) {
                $links[] = '<a href="' . esc_url( get_permalink( $id ) ) . '">' . esc_html( $label ) . '</a>';
            }
        }
        if ( empty( $links ) ) {
            return;
        }
        echo '<div class="notice notice-success is-dismissible"><p>';
        echo '<strong>Supportivo:</strong> ';
        echo esc_html__( 'Portal pages created automatically: ', 'supportivo-ticketing-helpdesk' );
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each $links entry is already esc_url()/esc_html()-escaped when built above; implode() here just joins already-safe strings
        echo implode( ', ', $links );
        echo '</p></div>';
    }

    /**
     * Add "Settings" link next to Deactivate
     */
    public static function plugin_action_links( $links ) {
        $settings_link = sprintf( '<a href="%s">%s</a>', admin_url( 'admin.php?page=supportivo-settings' ), esc_html__( 'Settings', 'supportivo-ticketing-helpdesk' ) );
        array_unshift( $links, $settings_link );
        // Show Setup Wizard link only if setup not yet completed
        if ( get_option( 'supportivo_setup_completed' ) !== 'yes' ) {
            $setup_link = sprintf( '<a href="%s">%s</a>', admin_url( 'admin.php?page=supportivo-setup' ), esc_html__( 'Setup Wizard', 'supportivo-ticketing-helpdesk' ) );
            array_unshift( $links, $setup_link );
        }
        return $links;
    }

    /**
     * Admin menu
     */
    public static function register_menu() {
        $logs_enabled = Supportivo_Debug::is_enabled();
        add_menu_page(
            'Supportivo',
            'Supportivo',
            'manage_options',
            'supportivo',
            [__CLASS__, ( $logs_enabled ? 'render_logs_page' : 'render_tickets_page' )],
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
            __( 'Logs', 'supportivo-ticketing-helpdesk' ),
            __( 'Logs', 'supportivo-ticketing-helpdesk' ),
            'manage_options',
            'supportivo',
            [__CLASS__, ( $logs_enabled ? 'render_logs_page' : 'render_tickets_page' )]
        );
        if ( !$logs_enabled ) {
            remove_submenu_page( 'supportivo', 'supportivo' );
        }
        add_submenu_page(
            'supportivo',
            __( 'Tickets', 'supportivo-ticketing-helpdesk' ),
            __( 'Tickets', 'supportivo-ticketing-helpdesk' ),
            'manage_options',
            'supportivo-tickets',
            [__CLASS__, 'render_tickets_page']
        );
        /**
         * ===============================
         * SUPPORT HOURS (NEW)
         * ===============================
         */
        add_submenu_page(
            'supportivo',
            __( 'Support Hours', 'supportivo-ticketing-helpdesk' ),
            __( 'Support Hours', 'supportivo-ticketing-helpdesk' ),
            'manage_options',
            'supportivo-support-hours',
            [__CLASS__, 'render_support_hours_dashboard']
        );
        // Hidden: user detail page
        add_submenu_page(
            null,
            __( 'Support Hours User', 'supportivo-ticketing-helpdesk' ),
            __( 'Support Hours User', 'supportivo-ticketing-helpdesk' ),
            'manage_options',
            'supportivo-support-hours-user',
            [__CLASS__, 'render_support_hours_user']
        );
        /**
         * ===============================
         * STAFF MANAGEMENT
         * ===============================
         */
        if ( get_option( 'supportivo_staff_enabled' ) === 'yes' ) {
        }
        /**
         * ===============================
         * CLIENT PORTAL (invite clients)
         * ===============================
         */
        add_submenu_page(
            'supportivo',
            __( 'Clients', 'supportivo-ticketing-helpdesk' ),
            __( 'Clients', 'supportivo-ticketing-helpdesk' ),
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
            __( 'Settings', 'supportivo-ticketing-helpdesk' ),
            __( 'Settings', 'supportivo-ticketing-helpdesk' ),
            'manage_options',
            'supportivo-settings',
            [__CLASS__, 'render_settings_page']
        );
    }

    /**
     * SVG menu icon (admin sidebar)
     */
    protected static function menu_icon() {
        $icon_path = SUPPORTIVO_PATH . 'assets/images/icon-supportivo.svg';
        if ( !file_exists( $icon_path ) ) {
            return 'dashicons-admin-generic';
        }
        $svg = file_get_contents( $icon_path );
        return 'data:image/svg+xml;base64,' . base64_encode( $svg );
    }

    /**
     * Logs page
     */
    public static function render_logs_page() {
        require SUPPORTIVO_PATH . 'admin/views/logs.php';
    }

    /**
     * Tickets page
     */
    public static function render_tickets_page() {
        require SUPPORTIVO_PATH . 'admin/views/tickets.php';
    }

    /**
     * Templates page
     */
    public static function render_templates_page() {
        require_once SUPPORTIVO_PATH . 'admin/templates.php';
    }

    /**
     * Categories page
     */
    public static function render_categories_page() {
        require_once SUPPORTIVO_PATH . 'admin/categories.php';
    }

    /**
     * Enqueue assets for admin/templates.php and admin/categories.php —
     * previously inline <style>/<script> in those files.
     */
    public static function enqueue_admin_page_assets( $hook ) {
        $page = ( isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '' );
        if ( $page === 'supportivo-templates' ) {
            wp_enqueue_style(
                'supportivo-admin-templates',
                SUPPORTIVO_URL . 'assets/css/admin/templates.css',
                [],
                SUPPORTIVO_VERSION
            );
            wp_enqueue_script(
                'supportivo-admin-templates',
                SUPPORTIVO_URL . 'assets/js/admin/templates.js',
                [],
                SUPPORTIVO_VERSION,
                true
            );
            wp_localize_script( 'supportivo-admin-templates', 'SupportivoTemplatesAdmin', [
                'confirmDelete' => __( 'Are you sure you want to delete this template? This cannot be undone.', 'supportivo-ticketing-helpdesk' ),
                'deleteUrl'     => admin_url( 'admin.php?page=supportivo-templates' ),
            ] );
        }
        if ( $page === 'supportivo-categories' ) {
            $template_id = ( isset( $_GET['template_id'] ) ? absint( $_GET['template_id'] ) : 0 );
            $all_template_fields = [];
            if ( $template_id && class_exists( 'Supportivo_Template_Fields' ) ) {
                $raw_fields = Supportivo_Template_Fields::get_all( [
                    'template_id' => $template_id,
                    'per_page'    => 9999,
                ] );
                foreach ( $raw_fields as $f ) {
                    $all_template_fields[] = [
                        'id'    => $f->id,
                        'key'   => $f->field_key,
                        'label' => $f->field_label,
                        'type'  => $f->field_type,
                    ];
                }
            }
            wp_enqueue_style(
                'supportivo-admin-categories',
                SUPPORTIVO_URL . 'assets/css/admin/categories.css',
                [],
                SUPPORTIVO_VERSION
            );
            wp_enqueue_script(
                'supportivo-admin-categories',
                SUPPORTIVO_URL . 'assets/js/admin/categories.js',
                [],
                SUPPORTIVO_VERSION,
                true
            );
            wp_localize_script( 'supportivo-admin-categories', 'SupportivoCategoriesAdmin', [
                'i18n'           => [
                    'confirmDelete'  => __( 'Delete this category? All subcategories will also be deleted.', 'supportivo-ticketing-helpdesk' ),
                    'confirmImport'  => __( 'This will import categories from the CSV file. Continue?', 'supportivo-ticketing-helpdesk' ),
                    'addNewCategory' => __( 'Add New Category', 'supportivo-ticketing-helpdesk' ),
                    'editCategory'   => __( 'Edit Category', 'supportivo-ticketing-helpdesk' ),
                    'notAvailable'   => __( 'N/A', 'supportivo-ticketing-helpdesk' ),
                ],
                'adminUrl'       => admin_url( 'admin.php?page=supportivo-categories&template_id=' . $template_id ),
                'templateFields' => $all_template_fields,
            ] );
        }
        if ( $page === 'supportivo-staff' ) {
            wp_enqueue_style(
                'supportivo-admin-staff',
                SUPPORTIVO_URL . 'assets/css/admin/staff.css',
                [],
                SUPPORTIVO_VERSION
            );
        }
        if ( $page === 'supportivo-clients' ) {
            wp_enqueue_style(
                'supportivo-admin-clients',
                SUPPORTIVO_URL . 'assets/css/admin/clients.css',
                [],
                SUPPORTIVO_VERSION
            );
        }
        if ( $page === 'supportivo-support-hours' ) {
            wp_enqueue_style(
                'supportivo-admin-support-hours-dashboard',
                SUPPORTIVO_URL . 'assets/css/admin/support-hours-dashboard.css',
                [],
                SUPPORTIVO_VERSION
            );
        }
        if ( $page === 'supportivo-support-hours-user' ) {
            wp_enqueue_style(
                'supportivo-admin-support-hours-user',
                SUPPORTIVO_URL . 'assets/css/admin/support-hours-user.css',
                [],
                SUPPORTIVO_VERSION
            );
            wp_enqueue_script(
                'supportivo-admin-support-hours-user',
                SUPPORTIVO_URL . 'assets/js/admin/support-hours-user.js',
                [],
                SUPPORTIVO_VERSION,
                true
            );
        }
        // The top-level 'supportivo' slug renders EITHER logs.php OR
        // tickets.php depending on Supportivo_Debug::is_enabled() — see
        // register_menu()'s add_menu_page() call — so the enqueue has to
        // follow the same condition, not just the page slug.
        if ( $page === 'supportivo' && class_exists( 'Supportivo_Debug' ) && Supportivo_Debug::is_enabled() ) {
            wp_enqueue_style(
                'supportivo-admin-logs',
                SUPPORTIVO_URL . 'assets/css/admin/logs.css',
                [],
                SUPPORTIVO_VERSION
            );
            wp_enqueue_script(
                'supportivo-admin-logs',
                SUPPORTIVO_URL . 'assets/js/admin/logs.js',
                [],
                SUPPORTIVO_VERSION,
                true
            );
            wp_localize_script( 'supportivo-admin-logs', 'SupportivoLogs', [
                'nonce'        => wp_create_nonce( 'supportivo_logs_action' ),
                'adminPostUrl' => admin_url( 'admin-post.php' ),
                'i18n'         => [
                    'selectLevel' => __( 'Please select at least one log level.', 'supportivo-ticketing-helpdesk' ),
                ],
            ] );
        }
        if ( $page === 'supportivo-tickets' || $page === 'supportivo' && (!class_exists( 'Supportivo_Debug' ) || !Supportivo_Debug::is_enabled()) ) {
            wp_enqueue_style(
                'supportivo-admin-tickets',
                SUPPORTIVO_URL . 'assets/css/admin/tickets.css',
                [],
                SUPPORTIVO_VERSION
            );
        }
        if ( $page === 'supportivo-settings' ) {
            wp_enqueue_style(
                'supportivo-admin-settings',
                SUPPORTIVO_URL . 'assets/css/admin/settings.css',
                [],
                SUPPORTIVO_VERSION
            );
        }
    }

    /**
     * Support Hours – Overview
     */
    public static function render_support_hours_dashboard() {
        require SUPPORTIVO_PATH . 'admin/views/support-hours-dashboard.php';
    }

    /**
     * Support Hours – User details
     */
    public static function render_support_hours_user() {
        require SUPPORTIVO_PATH . 'admin/views/support-hours-user.php';
    }

    /**
     * Settings page
     */
    public static function render_settings_page() {
        require SUPPORTIVO_PATH . 'admin/views/settings.php';
    }

    /**
     * Staff Management page
     */
    public static function render_staff_page() {
        require SUPPORTIVO_PATH . 'admin/views/staff.php';
    }

    /**
     * Client Portal (invite clients) page
     */
    public static function render_clients_page() {
        require SUPPORTIVO_PATH . 'admin/views/clients.php';
    }

}

add_action( 'admin_post_supportivo_adjust_hours', 'supportivo_handle_adjust_hours' );
function supportivo_handle_adjust_hours() {
    if ( !current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Unauthorized', 'supportivo-ticketing-helpdesk' ) );
    }
    if ( !isset( $_POST['_wpnonce'] ) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'supportivo_adjust_hours' ) ) {
        wp_die( esc_html__( 'Invalid nonce', 'supportivo-ticketing-helpdesk' ) );
    }
    $user_id = absint( $_POST['user_id'] ?? 0 );
    $minutes = absint( $_POST['minutes'] ?? 0 );
    $direction = sanitize_key( $_POST['direction'] ?? '' );
    $note = sanitize_text_field( wp_unslash( $_POST['note'] ?? '' ) );
    if ( !$user_id || $minutes <= 0 ) {
        wp_die( esc_html__( 'Invalid data', 'supportivo-ticketing-helpdesk' ) );
    }
    if ( !class_exists( 'Supportivo_Support_Hours' ) ) {
        wp_die( esc_html__( 'Support Hours not available', 'supportivo-ticketing-helpdesk' ) );
    }
    if ( $direction === 'add' ) {
        $expires_at = null;
        Supportivo_Support_Hours::add_minutes(
            $user_id,
            $minutes,
            'admin_adjustment',
            null,
            ( $note ?: __( 'Admin credit', 'supportivo-ticketing-helpdesk' ) ),
            $expires_at
        );
    } elseif ( $direction === 'deduct' ) {
        $balance = Supportivo_Support_Hours::get_balance_minutes( $user_id );
        if ( $balance <= 0 ) {
            wp_die( esc_html__( 'User has no support hours.', 'supportivo-ticketing-helpdesk' ) );
        }
        Supportivo_Support_Hours::deduct_minutes(
            $user_id,
            $minutes,
            0,
            ( $note ?: __( 'Admin deduction', 'supportivo-ticketing-helpdesk' ) ),
            'admin_adjustment'
        );
    } else {
        wp_die( esc_html__( 'Invalid action', 'supportivo-ticketing-helpdesk' ) );
    }
    // Redirect back to user screen
    $redirect = add_query_arg( [
        'page'    => 'supportivo-support-hours-user',
        'user_id' => $user_id,
        'year'    => absint( $_POST['year'] ?? gmdate( 'Y' ) ),
        'month'   => absint( $_POST['month'] ?? gmdate( 'm' ) ),
    ], admin_url( 'admin.php' ) );
    wp_safe_redirect( $redirect );
    exit;
}
