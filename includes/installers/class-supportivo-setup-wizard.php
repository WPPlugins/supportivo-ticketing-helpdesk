<?php

defined( 'ABSPATH' ) || exit;
/**
 * Supportivo Setup Wizard
 * WooCommerce-style setup wizard for first-time configuration.
 *
 * @package Supportivo
 */
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom tables (no WP_Query/post-type equivalent); data changes on every write, not a caching candidate
class Supportivo_Setup_Wizard {
    /**
     * Allowed tags/attributes for the hardcoded inline SVG icons used
     * throughout the wizard (module/feature/type icons). wp_kses_post()
     * strips <svg> entirely, so icons need their own explicit allowlist
     * even though the icon strings are 100% developer-authored constants,
     * never derived from user input.
     */
    protected static function svg_icon_kses() : array {
        $attrs = [
            'width'           => true,
            'height'          => true,
            'viewbox'         => true,
            'fill'            => true,
            'stroke'          => true,
            'stroke-width'    => true,
            'stroke-linecap'  => true,
            'stroke-linejoin' => true,
            'd'               => true,
            'points'          => true,
            'cx'              => true,
            'cy'              => true,
            'r'               => true,
            'x'               => true,
            'y'               => true,
            'x1'              => true,
            'y1'              => true,
            'x2'              => true,
            'y2'              => true,
            'rx'              => true,
            'ry'              => true,
        ];
        return [
            'svg'      => $attrs,
            'path'     => $attrs,
            'polyline' => $attrs,
            'circle'   => $attrs,
            'line'     => $attrs,
            'rect'     => $attrs,
        ];
    }

    /**
     * Wizard steps definition
     */
    protected static function get_steps() : array {
        $steps = [
            'welcome' => __( 'Welcome', 'supportivo-ticketing-helpdesk' ),
        ];
        $steps['modules'] = __( 'Features', 'supportivo-ticketing-helpdesk' );
        $steps['finish'] = __( 'Finish', 'supportivo-ticketing-helpdesk' );
        return $steps;
    }

    /**
     * Initialize hooks
     */
    public static function init() : void {
        add_action( 'admin_menu', [__CLASS__, 'register_page'] );
        add_action( 'admin_notices', [__CLASS__, 'setup_notice'] );
        add_action( 'admin_init', [__CLASS__, 'handle_skip'] );
        add_action( 'admin_init', [__CLASS__, 'render'], 20 );
        add_action( 'admin_enqueue_scripts', [__CLASS__, 'enqueue_wizard_assets'] );
        add_action( 'wp_ajax_supportivo_install_woocommerce', [__CLASS__, 'ajax_install_woocommerce'] );
        add_action( 'admin_init', [__CLASS__, 'suppress_wc_wizard'], 1 );
    }

    /**
     * Register hidden wizard admin page
     */
    public static function register_page() : void {
        // Empty callback — we handle output in admin_init like WooCommerce
        add_submenu_page(
            null,
            __( 'Supportivo Setup', 'supportivo-ticketing-helpdesk' ),
            __( 'Supportivo Setup', 'supportivo-ticketing-helpdesk' ),
            'manage_options',
            'supportivo-setup',
            '__return_null'
        );
    }

    /**
     * Show admin notice prompting setup completion
     */
    public static function setup_notice() : void {
        if ( !current_user_can( 'manage_options' ) ) {
            return;
        }
        if ( get_option( 'supportivo_setup_completed' ) === 'yes' ) {
            return;
        }
        if ( get_option( 'supportivo_needs_setup' ) !== 'yes' ) {
            return;
        }
        // Don't show notice on the wizard page itself
        $screen = get_current_screen();
        if ( $screen && strpos( $screen->id, 'supportivo-setup' ) !== false ) {
            return;
        }
        ?>
        <div class="notice notice-info spv-setup-notice" style="display:flex;align-items:center;gap:16px;padding:16px 20px;border-left-color:#0f172a;">
            <div style="flex-shrink:0;">
                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#0f172a" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" />
                </svg>
            </div>
            <div style="flex:1;">
                <strong style="font-size:14px;color:#0f172a;">
                    <?php 
        esc_html_e( 'Complete your Supportivo setup', 'supportivo-ticketing-helpdesk' );
        ?>
                </strong>
                <p style="margin:4px 0 0;color:#64748b;font-size:13px;">
                    <?php 
        esc_html_e( 'Configure your support system in a few easy steps — choose your business type, features, and import your first template.', 'supportivo-ticketing-helpdesk' );
        ?>
                </p>
            </div>
            <div style="flex-shrink:0;display:flex;gap:8px;">
                <a href="<?php 
        echo esc_url( admin_url( 'admin.php?page=supportivo-setup' ) );
        ?>"
                    class="button button-primary"
                    style="background:#0f172a;border-color:#0f172a;">
                    <?php 
        esc_html_e( 'Start Setup', 'supportivo-ticketing-helpdesk' );
        ?>
                </a>
                <a href="<?php 
        echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=supportivo&supportivo_skip_setup=1' ), 'supportivo_skip_setup' ) );
        ?>"
                    class="button">
                    <?php 
        esc_html_e( 'Skip', 'supportivo-ticketing-helpdesk' );
        ?>
                </a>
            </div>
        </div>
    <?php 
    }

    /**
     * Handle skip setup action
     */
    public static function handle_skip() : void {
        if ( !isset( $_GET['supportivo_skip_setup'] ) ) {
            return;
        }
        if ( !current_user_can( 'manage_options' ) ) {
            return;
        }
        if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) ), 'supportivo_skip_setup' ) ) {
            return;
        }
        update_option( 'supportivo_setup_completed', 'yes' );
        update_option( 'supportivo_needs_setup', 'no' );
        wp_safe_redirect( admin_url( 'admin.php?page=supportivo' ) );
        exit;
    }

    /**
     * Get current step
     */
    protected static function get_current_step() : string {
        $step = sanitize_key( $_GET['step'] ?? 'welcome' );
        $steps = array_keys( self::get_steps() );
        return ( in_array( $step, $steps, true ) ? $step : 'welcome' );
    }

    /**
     * Get next step key
     */
    protected static function get_next_step( string $current ) : string {
        $steps = array_keys( self::get_steps() );
        $index = array_search( $current, $steps, true );
        return $steps[$index + 1] ?? 'finish';
    }

    /**
     * Get next step key, skipping steps not present for the current PRO status
     */
    protected static function get_next_step_from( string $current ) : string {
        $steps = array_keys( self::get_steps() );
        $index = array_search( $current, $steps, true );
        if ( $index === false || $index >= count( $steps ) - 1 ) {
            return 'finish';
        }
        return $steps[$index + 1];
    }

    /**
     * Get step URL
     */
    protected static function step_url( string $step ) : string {
        $url = admin_url( 'admin.php?page=supportivo-setup&step=' . $step );
        // Carry a genuine re-run's ?force=1 forward across every step —
        // without this, step 1's own "Continue" (built from this same
        // function) drops it, and render()'s "already completed, redirect
        // to Settings" check (this class, above) immediately bounces the
        // user straight back out before they reach Business Type. Only
        // matters once supportivo_setup_completed is already 'yes', which
        // is exactly the case a re-run starts from.
        if ( !empty( $_GET['force'] ) ) {
            $url = add_query_arg( 'force', '1', $url );
        }
        return $url;
    }

    /**
     * Register + enqueue the wizard's own CSS/JS.
     *
     * Hooked on admin_enqueue_scripts like any other plugin asset so it
     * stays filterable/dequeue-able the normal way. render() below also
     * fires this same hook manually — this page is rendered from
     * admin_init (with an exit at the end), which runs before WordPress
     * ever reaches admin-header.php, so admin_enqueue_scripts would
     * otherwise never fire for it on its own. Same pattern WooCommerce's
     * own (equally chrome-less) Setup_Wizard uses for its onboarding screen.
     */
    public static function enqueue_wizard_assets() : void {
        if ( sanitize_key( $_GET['page'] ?? '' ) !== 'supportivo-setup' ) {
            return;
        }
        wp_register_style(
            'supportivo-setup-wizard',
            SUPPORTIVO_URL . 'assets/css/setup-wizard.css',
            [],
            SUPPORTIVO_VERSION
        );
        wp_enqueue_style( 'supportivo-setup-wizard' );
        wp_register_script(
            'supportivo-setup-wizard',
            SUPPORTIVO_URL . 'assets/js/setup-wizard.js',
            [],
            SUPPORTIVO_VERSION,
            true
        );
        wp_enqueue_script( 'supportivo-setup-wizard' );
    }

    /**
     * Render the wizard
     */
    public static function render() : void {
        if ( empty( $_GET['page'] ) || $_GET['page'] !== 'supportivo-setup' ) {
            return;
        }
        if ( !current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Access denied', 'supportivo-ticketing-helpdesk' ) );
        }
        // If already completed and not forcing re-run, redirect to settings
        if ( get_option( 'supportivo_setup_completed' ) === 'yes' && empty( $_GET['force'] ) ) {
            wp_safe_redirect( admin_url( 'admin.php?page=supportivo-settings' ) );
            exit;
        }
        $current_step = self::get_current_step();
        $steps = self::get_steps();
        // admin_enqueue_scripts never fires on its own for this page (see
        // enqueue_wizard_assets() docblock) — call it directly (rather than
        // do_action('admin_enqueue_scripts')) so only OUR style/script get
        // queued. Firing the action itself would run every other plugin's
        // and WP core's own admin_enqueue_scripts callbacks too — on this
        // headless page (no real current-screen context) that pulled in
        // ~75 unrelated scripts (block-editor, WooCommerce Admin, autosave…)
        // including a hard ReferenceError from autosave.js expecting a real
        // post-editing screen. Calling our own method directly avoids that
        // entirely while admin_print_styles()/admin_print_footer_scripts()
        // below still only print whatever's actually been enqueued — i.e.
        // just these two.
        self::enqueue_wizard_assets();
        // Start clean output — WP admin-header.php never runs (empty callback)
        ob_start();
        global $title;
        $title = __( 'Supportivo Setup', 'supportivo-ticketing-helpdesk' );
        echo '<!DOCTYPE html>';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_language_attributes() is WP core, returns pre-escaped attribute markup meant to be echoed directly (same as core's own admin-header.php)
        echo '<html ' . get_language_attributes() . '>';
        echo '<head>';
        echo '<meta charset="' . esc_attr( get_bloginfo( 'charset' ) ) . '">';
        echo '<meta name="viewport" content="width=device-width,initial-scale=1">';
        echo '<title>Supportivo Setup</title>';
        do_action( 'admin_print_styles' );
        echo '</head>';
        echo '<body class="spv-wizard-body">';
        ?>
        <div class="spv-wizard-wrap">

                <!-- Header -->
                <div class="spv-wizard-header">
                    <div class="spv-wizard-logo">
                        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" />
                        </svg>
                        <span>Supportivo</span>
                    </div>
                    <a href="<?php 
        echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=supportivo&supportivo_skip_setup=1' ), 'supportivo_skip_setup' ) );
        ?>"
                        class="spv-wizard-skip">
                        <?php 
        esc_html_e( 'Skip setup', 'supportivo-ticketing-helpdesk' );
        ?>
                    </a>
                </div>

                <!-- Steps bar -->
                <div class="spv-wizard-steps">
                    <?php 
        $step_keys = array_keys( $steps );
        $current_i = array_search( $current_step, $step_keys, true );
        foreach ( $steps as $key => $label ) {
            $i = array_search( $key, $step_keys, true );
            $status = ( $i < $current_i ? 'done' : (( $i === $current_i ? 'active' : 'pending' )) );
            ?>
                        <div class="spv-step spv-step--<?php 
            echo esc_attr( $status );
            ?>">
                            <div class="spv-step-dot">
                                <?php 
            if ( $status === 'done' ) {
                ?>
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
                                        <polyline points="20 6 9 17 4 12" />
                                    </svg>
                                <?php 
            } else {
                ?>
                                    <?php 
                echo (int) ($i + 1);
                ?>
                                <?php 
            }
            ?>
                            </div>
                            <span class="spv-step-label"><?php 
            echo esc_html( $label );
            ?></span>
                        </div>
                        <?php 
            if ( $i < count( $steps ) - 1 ) {
                ?>
                            <div class="spv-step-line spv-step-line--<?php 
                echo ( $i < $current_i ? 'done' : 'pending' );
                ?>"></div>
                        <?php 
            }
            ?>
                    <?php 
        }
        ?>
                </div>

                <!-- Step content -->
                <div class="spv-wizard-content">
                    <?php 
        self::render_step( $current_step );
        ?>
                </div>

            </div>

    <?php 
        // The script was registered+enqueued in footer position by
        // enqueue_wizard_assets() above (fired via the manual
        // do_action('admin_enqueue_scripts') call earlier in this method),
        // so the handle already exists here — attach the runtime data as a
        // proper inline script instead of a hand-rolled <script> tag, then
        // let admin_print_footer_scripts() print both in one pass, the same
        // way WordPress core prints any other footer-registered script.
        wp_add_inline_script( 'supportivo-setup-wizard', 'window.SupportivoWizard = ' . wp_json_encode( [
            'ajaxUrl'           => admin_url( 'admin-ajax.php' ),
            'wooStepUrl'        => self::step_url( 'woocommerce' ),
            'savedBusinessType' => get_option( 'supportivo_setup_business_type', '' ),
            'installWoo'        => [
                'nonce' => wp_create_nonce( 'supportivo_install_woocommerce' ),
            ],
            'i18n'              => [
                'installing'       => __( 'Installing WooCommerce…', 'supportivo-ticketing-helpdesk' ),
                'installingBody'   => __( 'Downloading and installing WooCommerce. This may take a moment…', 'supportivo-ticketing-helpdesk' ),
                'installedSuccess' => __( 'WooCommerce installed successfully! Refreshing…', 'supportivo-ticketing-helpdesk' ),
                'done'             => __( 'Done! Refreshing…', 'supportivo-ticketing-helpdesk' ),
                'installFailed'    => __( 'Installation failed. Please install WooCommerce manually.', 'supportivo-ticketing-helpdesk' ),
                'retry'            => __( 'Retry Installation', 'supportivo-ticketing-helpdesk' ),
                'networkError'     => __( 'Network error. Please try again.', 'supportivo-ticketing-helpdesk' ),
            ],
        ] ) . ';', 'before' );
        do_action( 'admin_print_footer_scripts' );
        echo '</body></html>';
        // Explicitly close the buffer opened at the top of this method
        // instead of relying on PHP's implicit flush-on-shutdown.
        ob_end_flush();
        exit;
    }

    /**
     * Route to step renderer
     */
    protected static function render_step( string $step ) : void {
        switch ( $step ) {
            case 'welcome':
                self::render_step_welcome();
                break;
            case 'business':
                self::render_step_business();
                break;
            case 'modules':
                self::render_step_modules();
                break;
            case 'woocommerce':
                self::render_step_woocommerce();
                break;
            case 'import':
                self::render_step_import();
                break;
            case 'finish':
                self::render_step_finish();
                break;
        }
    }

    /**
     * ======================================================
     * STEP: WELCOME
     * ======================================================
     */
    /**
     * Deactivate ALL templates then activate only the specified one.
     */
    protected static function set_only_active_template( int $template_id ) : void {
        global $wpdb;
        $wpdb->update(
            $wpdb->prefix . 'supportivo_templates',
            [
                'is_active' => 0,
            ],
            [
                'is_active' => 1,
            ],
            ['%d'],
            ['%d']
        );
        $wpdb->update(
            $wpdb->prefix . 'supportivo_templates',
            [
                'is_active' => 1,
            ],
            [
                'id' => $template_id,
            ],
            ['%d'],
            ['%d']
        );
        update_option( 'supportivo_active_template', $template_id );
    }

    /**
     * Create demo WooCommerce support packages
     */
    protected static function create_demo_woo_products() : int {
        if ( !function_exists( 'wc_get_product_id_by_sku' ) || !class_exists( 'WC_Product_Simple' ) ) {
            return 0;
        }
        // Skip if already created
        if ( wc_get_product_id_by_sku( 'supportivo-hours' ) ) {
            return 0;
        }
        // Read expiry settings saved by the wizard WooCommerce step
        $expire_enabled = get_option( 'supportivo_hours_expire_enabled', 'no' );
        $expire_months = (int) get_option( 'supportivo_hours_expire_months', 12 );
        if ( $expire_enabled !== 'yes' ) {
            $expiry_mode = 'never';
            $expiry_days = 0;
        } elseif ( $expire_months === 12 ) {
            $expiry_mode = 'year';
            $expiry_days = 0;
        } else {
            $expiry_mode = 'days';
            $expiry_days = $expire_months * 30;
        }
        // IMPORTANT: use plain strings for label — do NOT use __() here.
        // __() serializes to unicode escapes in JSON (e.g. u0395...).
        $packages_data = [[
            'id'          => 'starter',
            'label'       => 'Starter',
            'minutes'     => 300,
            'price'       => 99.0,
            'expiry_mode' => $expiry_mode,
            'expiry_days' => $expiry_days,
        ], [
            'id'          => 'professional',
            'label'       => 'Professional',
            'minutes'     => 600,
            'price'       => 179.0,
            'expiry_mode' => $expiry_mode,
            'expiry_days' => $expiry_days,
        ], [
            'id'          => 'premium',
            'label'       => 'Premium',
            'minutes'     => 1200,
            'price'       => 329.0,
            'expiry_mode' => $expiry_mode,
            'expiry_days' => $expiry_days,
        ]];
        if ( class_exists( 'WC_Product_Support_Hours' ) ) {
            $product = new WC_Product_Support_Hours();
        } else {
            $product = new WC_Product_Simple();
        }
        $product->set_name( 'Support Hours' );
        $product->set_description( 'Purchase a support hours package. Choose from Starter (5h / €99), Professional (10h / €179), or Premium (20h / €329).' );
        $product->set_regular_price( '99' );
        $product->set_sku( 'supportivo-hours' );
        $product->set_status( 'publish' );
        $product->set_catalog_visibility( 'visible' );
        $product->set_virtual( true );
        $id = $product->save();
        if ( !$id ) {
            return 0;
        }
        update_post_meta( $id, '_supportivo_packages', wp_json_encode( $packages_data ) );
        update_post_meta( $id, '_supportivo_minutes', 300 );
        update_post_meta( $id, '_supportivo_expiry_mode', $expiry_mode );
        update_post_meta( $id, '_supportivo_expiry_days', $expiry_days );
        if ( !class_exists( 'WC_Product_Support_Hours' ) ) {
            wp_set_object_terms( $id, 'support_hours', 'product_type' );
        }
        return 1;
    }

    protected static function render_step_welcome() : void {
        ?>
        <div class="spv-step-inner">
            <div class="spv-step-icon">
                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="#0f172a" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" />
                </svg>
            </div>

            <h1><?php 
        esc_html_e( 'Welcome to Supportivo', 'supportivo-ticketing-helpdesk' );
        ?></h1>
            <p class="spv-subtitle">
                <?php 
        esc_html_e( 'We\'ll help you set up your client support system in a few easy steps.', 'supportivo-ticketing-helpdesk' );
        ?>
            </p>

            <div class="spv-features-grid">
                <?php 
        $features = [
            [
                'icon'  => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>',
                'label' => __( 'Ticket System', 'supportivo-ticketing-helpdesk' ),
                'desc'  => __( 'Manage client requests in one place', 'supportivo-ticketing-helpdesk' ),
                'pro'   => false,
            ],
            [
                'icon'  => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M13 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><polyline points="13 2 13 9 20 9"/></svg>',
                'label' => __( 'File Manager', 'supportivo-ticketing-helpdesk' ),
                'desc'  => __( 'Secure file sharing with clients', 'supportivo-ticketing-helpdesk' ),
                'pro'   => false,
            ],
            [
                'icon'  => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>',
                'label' => __( 'Support Hours', 'supportivo-ticketing-helpdesk' ),
                'desc'  => __( 'Track and sell support time packages', 'supportivo-ticketing-helpdesk' ),
                'pro'   => false,
            ],
            [
                'icon'  => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>',
                'label' => __( 'WooCommerce Packages', 'supportivo-ticketing-helpdesk' ),
                'desc'  => __( 'Sell support packages as products', 'supportivo-ticketing-helpdesk' ),
                'pro'   => true,
            ],
            [
                'icon'  => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18"/><path d="M9 21V9"/></svg>',
                'label' => __( 'Client Portal', 'supportivo-ticketing-helpdesk' ),
                'desc'  => __( 'Professional portal for your clients', 'supportivo-ticketing-helpdesk' ),
                'pro'   => false,
            ],
            [
                'icon'  => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>',
                'label' => __( 'Multilingual', 'supportivo-ticketing-helpdesk' ),
                'desc'  => __( 'Greek and English out of the box', 'supportivo-ticketing-helpdesk' ),
                'pro'   => false,
            ],
            [
                'icon'  => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
                'label' => __( 'Staff Management', 'supportivo-ticketing-helpdesk' ),
                'desc'  => __( 'Add support agents with their own role', 'supportivo-ticketing-helpdesk' ),
                'pro'   => true,
            ],
            [
                'icon'  => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>',
                'label' => __( 'Email Notifications', 'supportivo-ticketing-helpdesk' ),
                'desc'  => __( 'Automatic alerts to clients and staff', 'supportivo-ticketing-helpdesk' ),
                'pro'   => false,
            ],
            [
                'icon'  => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/><line x1="8" y1="14" x2="16" y2="14"/></svg>',
                'label' => __( 'Custom Email Templates', 'supportivo-ticketing-helpdesk' ),
                'desc'  => __( 'Design your own branded email templates', 'supportivo-ticketing-helpdesk' ),
                'pro'   => true,
            ],
            [
                'icon'  => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>',
                'label' => __( 'Profile Page', 'supportivo-ticketing-helpdesk' ),
                'desc'  => __( 'Clients can view and edit their profile', 'supportivo-ticketing-helpdesk' ),
                'pro'   => false,
            ]
        ];
        foreach ( $features as $feature ) {
            ?>
                    <div class="spv-welcome-feature">
                        <div class="spv-welcome-feature-icon"><?php 
            echo wp_kses( $feature['icon'], self::svg_icon_kses() );
            ?></div>
                        <div class="spv-welcome-feature-content">
                            <strong>
                                <?php 
            echo esc_html( $feature['label'] );
            ?>
                                <?php 
            if ( !empty( $feature['pro'] ) ) {
                ?>
                                <span class="spv-pro-badge">PRO</span>
                                <?php 
            }
            ?>
                            </strong>
                            <span><?php 
            echo esc_html( $feature['desc'] );
            ?></span>
                        </div>
                    </div>
                <?php 
        }
        ?>
            </div>

            <div class="spv-step-actions">
                <a href="<?php 
        echo esc_url( self::step_url( self::get_next_step_from( 'welcome' ) ) );
        ?>" class="spv-btn spv-btn--primary">
                    <?php 
        esc_html_e( 'Let\'s get started', 'supportivo-ticketing-helpdesk' );
        ?>
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="5" y1="12" x2="19" y2="12" />
                        <polyline points="12 5 19 12 12 19" />
                    </svg>
                </a>
            </div>
        </div>
    <?php 
    }

    /**
     * ======================================================
     * STEP: BUSINESS TYPE
     * ======================================================
     */
    protected static function render_step_business() : void {
    }

    /**
     * ======================================================
     * STEP: MODULES
     * ======================================================
     */
    protected static function render_step_modules() : void {
        if ( isset( $_POST['supportivo_modules_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['supportivo_modules_nonce'] ) ), 'supportivo_modules' ) && current_user_can( 'manage_options' ) ) {
            $modules = [
                'tickets'              => true,
                'files'                => isset( $_POST['module_files'] ),
                'support_hours'        => isset( $_POST['module_support_hours'] ),
                'staff'                => isset( $_POST['module_staff'] ),
                'woocommerce_packages' => isset( $_POST['module_woocommerce_packages'] ),
                'email_notifications'  => isset( $_POST['module_email_notifications'] ),
                'profile'              => isset( $_POST['module_profile'] ),
                'ui'                   => isset( $_POST['module_ui'] ),
            ];
            update_option( 'supportivo_enabled_modules', $modules );
            update_option( 'supportivo_hours_enabled', ( !empty( $modules['support_hours'] ) ? 1 : 0 ) );
            update_option( 'supportivo_hours_required', ( !empty( $modules['support_hours'] ) && isset( $_POST['module_hours_required'] ) ? 1 : 0 ) );
            // supportivo_hours_expiration is owned by the WooCommerce step
            // (render_step_woocommerce) — this step no longer renders that
            // checkbox, so it must not write to the option here either,
            // otherwise re-submitting this step would zero it back out.
            update_option( 'supportivo_files_enabled', ( !empty( $modules['files'] ) ? 1 : 0 ) );
            // Split out of the old single-line compound && so the PRO check
            // is its own simple if() — a compound condition can't be
            // pattern-matched by the Freemius free-build stripper.
            $staff_enabled = 'no';
            if ( !empty( $modules['staff'] ) ) {
            }
            update_option( 'supportivo_staff_enabled', $staff_enabled );
            update_option( 'supportivo_email_notifications_enabled', ( !empty( $modules['email_notifications'] ) ? 'yes' : 'no' ) );
            update_option( 'supportivo_profile_enabled', ( !empty( $modules['profile'] ) ? 'yes' : 'no' ) );
            update_option( 'supportivo_ui_enabled', ( !empty( $modules['ui'] ) ? 1 : 0 ) );
            $next = 'finish';
            wp_safe_redirect( self::step_url( $next ) );
            exit;
        }
        $saved = get_option( 'supportivo_enabled_modules', [
            'tickets'              => true,
            'files'                => true,
            'support_hours'        => true,
            'staff'                => false,
            'woocommerce_packages' => false,
            'email_notifications'  => false,
            'profile'              => true,
            'ui'                   => (bool) get_option( 'supportivo_ui_enabled', 1 ),
        ] );
        $modules = [
            'tickets'              => [
                'label'    => __( 'Tickets', 'supportivo-ticketing-helpdesk' ),
                'desc'     => __( 'Core ticketing system — clients submit requests and your team responds.', 'supportivo-ticketing-helpdesk' ),
                'icon'     => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
                'required' => true,
            ],
            'files'                => [
                'label'    => __( 'File Manager', 'supportivo-ticketing-helpdesk' ),
                'desc'     => __( 'Allow clients and staff to upload and share files securely within tickets.', 'supportivo-ticketing-helpdesk' ),
                'icon'     => '<path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/>',
                'required' => false,
            ],
            'support_hours'        => [
                'label'    => __( 'Support Hours', 'supportivo-ticketing-helpdesk' ),
                'desc'     => __( 'Track time spent on tickets and sell support hour packages to clients.', 'supportivo-ticketing-helpdesk' ),
                'icon'     => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
                'required' => false,
            ],
            'staff'                => [
                'label'    => __( 'Staff Management', 'supportivo-ticketing-helpdesk' ),
                'desc'     => __( 'Add support agents with their own role to view and reply to tickets.', 'supportivo-ticketing-helpdesk' ),
                'icon'     => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
                'required' => false,
                'pro'      => true,
            ],
            'woocommerce_packages' => [
                'label'    => __( 'WooCommerce Support Packages', 'supportivo-ticketing-helpdesk' ),
                'desc'     => __( 'Sell support hours as WooCommerce products or subscriptions. Requires WooCommerce.', 'supportivo-ticketing-helpdesk' ),
                'icon'     => '<path d="M6 2L3 6V20C3 21.1 3.9 22 5 22H19C20.1 22 21 21.1 21 20V6L18 2H6Z"/><line x1="3" y1="6" x2="21" y2="6"/>',
                'required' => false,
                'pro'      => true,
            ],
            'email_notifications'  => [
                'label'    => __( 'Email Notifications', 'supportivo-ticketing-helpdesk' ),
                'desc'     => __( 'Send automatic email alerts to clients and staff when tickets are updated.', 'supportivo-ticketing-helpdesk' ),
                'icon'     => '<path d="M4 4H20C21.1 4 22 4.9 22 6V18C22 19.1 21.1 20 20 20H4C2.9 20 2 19.1 2 18V6C2 4.9 2.9 4 4 4Z"/><polyline points="22,6 12,13 2,6"/>',
                'required' => false,
            ],
            'profile'              => [
                'label'    => __( 'Profile Page', 'supportivo-ticketing-helpdesk' ),
                'desc'     => __( 'Allow clients to view and edit their profile from the portal.', 'supportivo-ticketing-helpdesk' ),
                'icon'     => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
                'required' => false,
            ],
            'ui'                   => [
                'label'    => __( 'Default Plugin UI', 'supportivo-ticketing-helpdesk' ),
                'desc'     => __( 'Show the built-in plugin styling. Disable if you are using a custom theme.', 'supportivo-ticketing-helpdesk' ),
                'icon'     => '<circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>',
                'required' => false,
            ],
        ];
        ?>
        <div class="spv-step-inner">
            <h1><?php 
        esc_html_e( 'Which features do you need?', 'supportivo-ticketing-helpdesk' );
        ?></h1>
            <p class="spv-subtitle">
                <?php 
        esc_html_e( 'Enable the features that fit your workflow. You can change these at any time from Settings.', 'supportivo-ticketing-helpdesk' );
        ?>
            </p>

            <form method="post">
                <?php 
        wp_nonce_field( 'supportivo_modules', 'supportivo_modules_nonce' );
        ?>

                <div class="spv-modules-list">
                    <?php 
        foreach ( $modules as $key => $module ) {
            // Required modules always render checked, regardless of what's
            // stored — self-heals if a prior submit ever wrote a false value
            // (disabled checkboxes never appear in $_POST, see save handler above).
            $checked = ( $module['required'] ? true : !empty( $saved[$key] ) );
            ?>
                        <label class="spv-module-row <?php 
            echo ( $module['required'] ? 'spv-module-row--required' : '' );
            ?>">
                            <div class="spv-module-icon">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#0f172a" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                    <?php 
            echo wp_kses( $module['icon'], self::svg_icon_kses() );
            ?>
                                </svg>
                            </div>
                            <div class="spv-module-info">
                                <div class="spv-module-label">
                                    <?php 
            echo esc_html( $module['label'] );
            ?>
                                    <?php 
            if ( $module['required'] ) {
                ?>
                                        <span class="spv-required-badge"><?php 
                esc_html_e( 'Required', 'supportivo-ticketing-helpdesk' );
                ?></span>
                                    <?php 
            }
            ?>
                                </div>
                                <div class="spv-module-desc"><?php 
            echo esc_html( $module['desc'] );
            ?></div>
                            </div>
                            <?php 
            // Split out of the old single-line compound && —
            // the module-is-pro-tagged check is general/functional
            // (data-driven, not a license check) and stays outside;
            // only the license check itself gets its own simple
            // if() below, since a compound condition can't be
            // pattern-matched by the Freemius free-build stripper.
            ?>
                            <?php 
            if ( !empty( $module['pro'] ) ) {
                ?>
                                <?php 
                ?>
                                <span class="spv-pro-badge">PRO</span>
                                <a href="<?php 
                echo esc_url( supportivo_fs()->get_upgrade_url() );
                ?>" class="spv-upgrade-link" target="_blank">
                                    <?php 
                esc_html_e( 'Upgrade', 'supportivo-ticketing-helpdesk' );
                ?>
                                </a>
                                <?php 
                ?>
                            <?php 
            } else {
                ?>
                            <div class="spv-toggle">
                                <input type="checkbox"
                                    name="module_<?php 
                echo esc_attr( $key );
                ?>"
                                    id="module_<?php 
                echo esc_attr( $key );
                ?>"
                                    <?php 
                checked( $checked );
                ?>
                                    <?php 
                disabled( $module['required'] );
                ?>>
                                <span class="spv-toggle-slider"></span>
                            </div>
                            <?php 
            }
            ?>
                        </label>
                        <?php 
            if ( $key === 'support_hours' && !empty( $saved['support_hours'] ) ) {
                ?>
                        <div class="spv-module-suboptions">
                            <label class="spv-suboption">
                                <input type="checkbox" name="module_hours_required" id="module_hours_required"
                                    <?php 
                checked( 1, get_option( 'supportivo_hours_required' ) );
                ?>>
                                <span><?php 
                esc_html_e( 'Require hours to open a ticket', 'supportivo-ticketing-helpdesk' );
                ?></span>
                            </label>
                        </div>
                        <?php 
            }
            ?>
                    <?php 
        }
        ?>
                </div>

                <div class="spv-step-actions">
                    <a href="<?php 
        echo esc_url( self::step_url( 'business' ) );
        ?>" class="spv-btn spv-btn--ghost">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="19" y1="12" x2="5" y2="12" />
                            <polyline points="12 19 5 12 12 5" />
                        </svg>
                        <?php 
        esc_html_e( 'Back', 'supportivo-ticketing-helpdesk' );
        ?>
                    </a>
                    <button type="submit" class="spv-btn spv-btn--primary">
                        <?php 
        esc_html_e( 'Continue', 'supportivo-ticketing-helpdesk' );
        ?>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="5" y1="12" x2="19" y2="12" />
                            <polyline points="12 5 19 12 12 19" />
                        </svg>
                    </button>
                </div>
            </form>
        </div>
    <?php 
    }

    public static function suppress_wc_wizard() : void {
        delete_transient( '_wc_activation_redirect' );
    }

    /**
     * AJAX: Install & Activate WooCommerce
     * Secured with nonce + capability check. No API keys exposed.
     */
    public static function ajax_install_woocommerce() : void {
        if ( !check_ajax_referer( 'supportivo_install_woocommerce', 'nonce', false ) ) {
            wp_send_json_error( [
                'message' => __( 'Security check failed.', 'supportivo-ticketing-helpdesk' ),
            ], 403 );
        }
        if ( !current_user_can( 'install_plugins' ) || !current_user_can( 'activate_plugins' ) ) {
            wp_send_json_error( [
                'message' => __( 'You do not have permission to install plugins.', 'supportivo-ticketing-helpdesk' ),
            ], 403 );
        }
        $plugin_file = 'woocommerce/woocommerce.php';
        if ( is_plugin_active( $plugin_file ) ) {
            wp_send_json_success( [
                'message' => __( 'WooCommerce is already active.', 'supportivo-ticketing-helpdesk' ),
            ] );
        }
        if ( file_exists( WP_PLUGIN_DIR . '/' . $plugin_file ) ) {
            $result = activate_plugin( $plugin_file );
            if ( is_wp_error( $result ) ) {
                wp_send_json_error( [
                    'message' => $result->get_error_message(),
                ] );
            }
            wp_send_json_success( [
                'message' => __( 'WooCommerce activated.', 'supportivo-ticketing-helpdesk' ),
            ] );
        }
        require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        require_once ABSPATH . 'wp-admin/includes/class-plugin-upgrader.php';
        $api = plugins_api( 'plugin_information', [
            'slug'   => 'woocommerce',
            'fields' => [
                'sections' => false,
                'tags'     => false,
            ],
        ] );
        if ( is_wp_error( $api ) ) {
            wp_send_json_error( [
                'message' => $api->get_error_message(),
            ] );
        }
        $upgrader = new Plugin_Upgrader(new WP_Ajax_Upgrader_Skin());
        $result = $upgrader->install( $api->download_link );
        if ( is_wp_error( $result ) || $result === false ) {
            wp_send_json_error( [
                'message' => __( 'Installation failed. Please install WooCommerce manually.', 'supportivo-ticketing-helpdesk' ),
            ] );
        }
        $activate = activate_plugin( $plugin_file );
        if ( is_wp_error( $activate ) ) {
            wp_send_json_error( [
                'message' => $activate->get_error_message(),
            ] );
        }
        wp_send_json_success( [
            'message' => __( 'WooCommerce installed and activated.', 'supportivo-ticketing-helpdesk' ),
        ] );
    }

    /**
     * ======================================================
     * STEP: WOOCOMMERCE
     * ======================================================
     */
    protected static function render_step_woocommerce() : void {
    }

    /**
     * ======================================================
     * STEP: IMPORT
     * ======================================================
     */
    protected static function render_step_import() : void {
    }

    /**
     * ======================================================
     * STEP: FINISH
     * ======================================================
     */
    protected static function render_step_finish() : void {
        $selected_templates = get_option( 'supportivo_setup_selected_templates', [] );
        $ticket_mode = get_option( 'supportivo_setup_ticket_mode', 'categories' );
        $modules = get_option( 'supportivo_enabled_modules', [] );
        $business = get_option( 'supportivo_setup_business_type', '' );
        $imported_count = 0;
        $categories_count = 0;
        $woo_products_created = 0;
        // Guard — run import only once per 60s window. add_option() is
        // atomic (it fails if the row already exists, via the UNIQUE index
        // on option_name) — unlike the get_transient()+set_transient() pair
        // this replaces, which had a check-then-act gap letting two
        // concurrent "Finish" submissions both pass and both create
        // duplicate demo data (e.g. duplicate WooCommerce products in
        // create_demo_woo_products()).
        //
        // Fully permanent (the original version) meant a site that already
        // finished the wizard once could never seed anything on a genuine
        // later re-run (e.g. via "Re-run Setup Wizard" in Settings) — a
        // stale guard option nothing ever clears (uninstall intentionally
        // doesn't touch plugin data). So: still atomic-guard concurrent
        // double-submits, but self-heal once the lock is older than 60s —
        // stale by definition at that point, since Finish only takes a
        // handful of seconds to run.
        $finish_lock = get_option( 'supportivo_wizard_finish_ran' );
        if ( $finish_lock !== false && time() - (int) $finish_lock > 60 ) {
            delete_option( 'supportivo_wizard_finish_ran' );
        }
        if ( add_option(
            'supportivo_wizard_finish_ran',
            time(),
            '',
            'no'
        ) ) {
            delete_transient( '_wc_activation_redirect' );
            $selected_templates = ['simple'];
            $ticket_mode = 'simple';
            // Import selected templates
            if ( !empty( $selected_templates ) && class_exists( 'Supportivo_Installer' ) ) {
                foreach ( $selected_templates as $template_key ) {
                    $result = Supportivo_Installer::install_template_by_key( $template_key );
                    if ( $result ) {
                        $imported_count++;
                        $categories_count += (int) ($result['categories'] ?? 0);
                    }
                }
            }
            // Set active template AFTER import so get_by_slug() finds the freshly created row
            // Set active template — deactivate ALL first, then activate correct one.
            // Templates is Premium only (class-supportivo.php loads it
            // conditionally) — free users are forced to $ticket_mode ===
            // 'simple' above, so this whole block would otherwise run
            // unconditionally on every free-tier "Finish" click. Confirmed
            // via live test (2026-08-16) that the free basic ticket flow
            // does not need any active template row to exist.
            if ( class_exists( 'Supportivo_Templates' ) ) {
                if ( $ticket_mode === 'simple' ) {
                    $tmpl = Supportivo_Templates::get_by_slug( 'simple' );
                } else {
                    $tmpl = Supportivo_Templates::get_by_slug( $business );
                    if ( !$tmpl ) {
                        $tmpl = Supportivo_Templates::get_by_slug( 'simple' );
                    }
                }
                if ( $tmpl ) {
                    global $wpdb;
                    $wpdb->update(
                        $wpdb->prefix . 'supportivo_templates',
                        [
                            'is_active' => 0,
                        ],
                        [
                            'is_active' => 1,
                        ],
                        ['%d'],
                        ['%d']
                    );
                    $wpdb->update(
                        $wpdb->prefix . 'supportivo_templates',
                        [
                            'is_active' => 1,
                        ],
                        [
                            'id' => (int) $tmpl->id,
                        ],
                        ['%d'],
                        ['%d']
                    );
                    update_option( 'supportivo_active_template', (int) $tmpl->id );
                }
            }
            // Create WooCommerce demo products if enabled
            if ( !empty( $modules['woocommerce_packages'] ) && class_exists( 'WooCommerce' ) && get_option( 'supportivo_create_default_products' ) === 'yes' ) {
                $woo_products_created = self::create_demo_woo_products();
            }
            // Re-seed pages now that WooCommerce state + hours_enabled are final —
            // gated pages (e.g. "Buy Support Hours") are skipped on plugin activation
            // when their requirements aren't met yet, so re-run here to catch them.
            if ( class_exists( 'Supportivo_Installer' ) ) {
                Supportivo_Installer::seed_pages();
            }
            // Mark setup as complete
            update_option( 'supportivo_setup_completed', 'yes' );
            update_option( 'supportivo_needs_setup', 'no' );
            // Save summary
            update_option( 'supportivo_wizard_summary', [
                'imported'   => $imported_count,
                'categories' => $categories_count,
                'products'   => $woo_products_created,
            ] );
        }
        // Load summary for display
        $summary = get_option( 'supportivo_wizard_summary', [
            'imported'   => count( $selected_templates ),
            'categories' => 0,
            'products'   => 0,
        ] );
        $imported_count = $summary['imported'];
        $categories_count = $summary['categories'];
        $woo_products_created = $summary['products'];
        $enabled_modules = array_filter( $modules );
        ?>
        <div class="spv-step-inner spv-step-inner--finish">
            <div class="spv-finish-icon">
                <svg width="56" height="56" viewBox="0 0 24 24" fill="none" stroke="#16a34a" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14" />
                    <polyline points="22 4 12 14.01 9 11.01" />
                </svg>
            </div>

            <h1><?php 
        esc_html_e( 'Supportivo is ready!', 'supportivo-ticketing-helpdesk' );
        ?></h1>
            <p class="spv-subtitle">
                <?php 
        esc_html_e( 'Your support system has been configured. Here\'s a summary of what was set up.', 'supportivo-ticketing-helpdesk' );
        ?>
            </p>

            <div class="spv-summary-grid">
                <div class="spv-summary-card">
                    <div class="spv-summary-number"><?php 
        echo (int) $imported_count;
        ?></div>
                    <div class="spv-summary-label"><?php 
        esc_html_e( 'Templates imported', 'supportivo-ticketing-helpdesk' );
        ?></div>
                </div>
                <div class="spv-summary-card">
                    <div class="spv-summary-number"><?php 
        echo (int) $categories_count;
        ?></div>
                    <div class="spv-summary-label"><?php 
        esc_html_e( 'Categories created', 'supportivo-ticketing-helpdesk' );
        ?></div>
                </div>
                <div class="spv-summary-card">
                    <div class="spv-summary-number"><?php 
        echo count( $enabled_modules );
        ?></div>
                    <div class="spv-summary-label"><?php 
        esc_html_e( 'Features enabled', 'supportivo-ticketing-helpdesk' );
        ?></div>
                </div>
                <?php 
        if ( $woo_products_created > 0 ) {
            ?>
                <div class="spv-summary-card">
                    <div class="spv-summary-number"><?php 
            echo (int) $woo_products_created;
            ?></div>
                    <div class="spv-summary-label"><?php 
            esc_html_e( 'WooCommerce packages created', 'supportivo-ticketing-helpdesk' );
            ?></div>
                </div>
                <?php 
        }
        ?>
            </div>

            <?php 
        if ( !empty( $enabled_modules ) ) {
            ?>
                <div class="spv-modules-summary">
                    <h3><?php 
            esc_html_e( 'Enabled features:', 'supportivo-ticketing-helpdesk' );
            ?></h3>
                    <ul>
                        <?php 
            $labels = [
                'tickets'              => __( 'Tickets', 'supportivo-ticketing-helpdesk' ),
                'files'                => __( 'File Manager', 'supportivo-ticketing-helpdesk' ),
                'support_hours'        => __( 'Support Hours', 'supportivo-ticketing-helpdesk' ),
                'staff'                => __( 'Staff Management', 'supportivo-ticketing-helpdesk' ),
                'woocommerce_packages' => __( 'WooCommerce Packages', 'supportivo-ticketing-helpdesk' ),
                'email_notifications'  => __( 'Email Notifications', 'supportivo-ticketing-helpdesk' ),
                'profile'              => __( 'Profile Page', 'supportivo-ticketing-helpdesk' ),
                'ui'                   => __( 'Default Plugin UI', 'supportivo-ticketing-helpdesk' ),
            ];
            foreach ( $enabled_modules as $key => $val ) {
                if ( !$val ) {
                    continue;
                }
                ?>
                            <li>
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#16a34a" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                    <polyline points="20 6 9 17 4 12" />
                                </svg>
                                <?php 
                echo esc_html( $labels[$key] ?? $key );
                ?>
                            </li>
                        <?php 
            }
            ?>
                    </ul>
                </div>
            <?php 
        }
        ?>

            <div class="spv-step-actions spv-step-actions--finish">
                <a href="<?php 
        echo esc_url( admin_url( 'admin.php?page=supportivo-templates' ) );
        ?>"
                    class="spv-btn spv-btn--ghost">
                    <?php 
        esc_html_e( 'View Templates', 'supportivo-ticketing-helpdesk' );
        ?>
                </a>
                <a href="<?php 
        echo esc_url( admin_url( 'admin.php?page=supportivo-tickets' ) );
        ?>"
                    class="spv-btn spv-btn--ghost">
                    <?php 
        esc_html_e( 'View Tickets', 'supportivo-ticketing-helpdesk' );
        ?>
                </a>
                <a href="<?php 
        echo esc_url( admin_url( 'admin.php?page=supportivo-settings' ) );
        ?>"
                    class="spv-btn spv-btn--primary">
                    <?php 
        esc_html_e( 'Go to Settings', 'supportivo-ticketing-helpdesk' );
        ?>
                </a>
            </div>
        </div>
<?php 
    }

}
