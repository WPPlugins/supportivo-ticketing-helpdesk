<?php
defined('ABSPATH') || exit;

/**
 * Supportivo Setup Wizard
 * WooCommerce-style setup wizard for first-time configuration.
 *
 * @package Supportivo
 */
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom tables (no WP_Query/post-type equivalent); data changes on every write, not a caching candidate
class Supportivo_Setup_Wizard
{

    /**
     * Allowed tags/attributes for the hardcoded inline SVG icons used
     * throughout the wizard (module/feature/type icons). wp_kses_post()
     * strips <svg> entirely, so icons need their own explicit allowlist
     * even though the icon strings are 100% developer-authored constants,
     * never derived from user input.
     */
    protected static function svg_icon_kses(): array
    {
        $attrs = [
            'width'            => true,
            'height'           => true,
            'viewbox'          => true,
            'fill'             => true,
            'stroke'           => true,
            'stroke-width'     => true,
            'stroke-linecap'   => true,
            'stroke-linejoin'  => true,
            'd'                => true,
            'points'           => true,
            'cx'               => true,
            'cy'               => true,
            'r'                => true,
            'x'                => true,
            'y'                => true,
            'x1'               => true,
            'y1'               => true,
            'x2'               => true,
            'y2'               => true,
            'rx'               => true,
            'ry'               => true,
            'aria-hidden'      => true,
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
     * An icon (a whole <svg>, or only its shapes) ready to print: the one way
     * every icon of the wizard is printed, free and Premium.
     *
     * Each shape gets its own closing tag (<circle ...></circle>) before
     * wp_kses(): WordPress 7.2 drops the slash of <circle ... /> when the
     * shapes are not inside an <svg>, and the browser then puts every next
     * shape inside the first one and does not draw it.
     */
    protected static function svg_icon(string $svg): string
    {
        return wp_kses((string) preg_replace('~<([a-z]+)\b([^<>]*?)\s*/>~i', '<$1$2></$1>', $svg), self::svg_icon_kses());
    }

    /**
     * Wizard steps definition
     */
    protected static function get_steps(): array
    {
        $steps = [
            'welcome' => __('Welcome', 'supportivo-ticketing-helpdesk'),
        ];

        $steps['modules'] = __('Features', 'supportivo-ticketing-helpdesk');

        $steps['finish'] = __('Finish', 'supportivo-ticketing-helpdesk');

        return apply_filters('supportivo_wizard_steps', $steps);
    }

    /** The step before this one in the steps actually shown (free or Premium). */
    protected static function previous_step(string $step): string
    {
        $keys = array_keys(self::get_steps());
        $i    = array_search($step, $keys, true);
        return ($i !== false && $i > 0) ? (string) $keys[$i - 1] : 'welcome';
    }

    /**
     * Initialize hooks
     */
    public static function init(): void
    {
        add_action('admin_menu',    [__CLASS__, 'register_page']);
        add_action('admin_notices', [__CLASS__, 'setup_notice']);
        add_action('admin_init', [__CLASS__, 'handle_skip']);
        add_action('admin_init', [__CLASS__, 'render'], 20);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_wizard_assets']);
        add_action('admin_init', [__CLASS__, 'suppress_wc_wizard'], 1);
        add_action('admin_init', [__CLASS__, 'maybe_redirect_after_activation'], 1);
    }

    /**
     * Open the wizard once, right after a single plugin activation.
     */
    public static function maybe_redirect_after_activation(): void
    {
        if (!get_transient('supportivo_activation_redirect')) {
            return;
        }

        delete_transient('supportivo_activation_redirect');

        if (
            wp_doing_ajax()
            || is_network_admin()
            || isset($_GET['activate-multi']) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- presence check only
            || !current_user_can('manage_options')
            || get_option('supportivo_setup_completed') === 'yes'
        ) {
            return;
        }

        wp_safe_redirect(admin_url('admin.php?page=supportivo-setup'));
        exit;
    }

    /**
     * Register hidden wizard admin page
     */
    public static function register_page(): void
    {
        // Empty callback — we handle output in admin_init like WooCommerce
        // '' (not null): a hidden page without PHP 8.1+ notices.
        add_submenu_page(
            '',
            __('Supportivo Setup', 'supportivo-ticketing-helpdesk'),
            __('Supportivo Setup', 'supportivo-ticketing-helpdesk'),
            'manage_options',
            'supportivo-setup',
            '__return_null'
        );
    }

    /**
     * Show admin notice prompting setup completion
     */
    public static function setup_notice(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        if (get_option('supportivo_setup_completed') === 'yes') {
            return;
        }

        if (get_option('supportivo_needs_setup') !== 'yes') {
            return;
        }

        // Only on Supportivo's own pages, the Dashboard and Plugins (not on
        // every admin page), and never on the wizard itself.
        $screen = get_current_screen();
        if (!$screen || strpos($screen->id, 'supportivo-setup') !== false) {
            return;
        }
        if (!in_array($screen->id, ['dashboard', 'plugins'], true) && !Supportivo_Admin_UI::is_supportivo_page()) {
            return;
        }
?>
        <div class="notice notice-info spv-setup-notice" style="display:flex;align-items:center;flex-wrap:wrap;gap:12px 16px;padding:14px 20px;border-left-color:#0f172a;">
            <div style="flex:1 1 320px;">
                <strong style="font-size:14px;color:#0f172a;">
                    <?php esc_html_e('Complete your Supportivo setup', 'supportivo-ticketing-helpdesk'); ?>
                </strong>
                <p style="margin:4px 0 0;color:#64748b;font-size:13px;">
                    <?php
                    echo esc_html(supportivo_edition_text('setup_notice', __('Configure your support system in a few easy steps: choose the features you need.', 'supportivo-ticketing-helpdesk')));
                    ?>
                </p>
            </div>
            <div style="flex-shrink:0;display:flex;gap:8px;">
                <a href="<?php echo esc_url(admin_url('admin.php?page=supportivo-setup')); ?>"
                    class="button button-primary"
                    style="background:#0f172a;border-color:#0f172a;">
                    <?php esc_html_e('Start Setup', 'supportivo-ticketing-helpdesk'); ?>
                </a>
                <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=supportivo&supportivo_skip_setup=1'), 'supportivo_skip_setup')); ?>"
                    class="button">
                    <?php esc_html_e('Skip', 'supportivo-ticketing-helpdesk'); ?>
                </a>
            </div>
        </div>
    <?php
    }

    /**
     * Handle skip setup action
     */
    public static function handle_skip(): void
    {
        if (!isset($_GET['supportivo_skip_setup'])) {
            return;
        }

        if (!current_user_can('manage_options')) {
            return;
        }

        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'] ?? '')), 'supportivo_skip_setup')) {
            return;
        }

        update_option('supportivo_setup_completed', 'yes');
        update_option('supportivo_needs_setup', 'no');

        wp_safe_redirect(admin_url('admin.php?page=supportivo'));
        exit;
    }

    /**
     * Get current step
     */
    protected static function get_current_step(): string
    {
        $step = sanitize_key($_GET['step'] ?? 'welcome');
        $steps = array_keys(self::get_steps());
        return in_array($step, $steps, true) ? $step : 'welcome';
    }

    /**
     * Get next step key
     */
    protected static function get_next_step(string $current): string
    {
        $steps = array_keys(self::get_steps());
        $index = array_search($current, $steps, true);
        return $steps[$index + 1] ?? 'finish';
    }

    /**
     * Get next step key, skipping steps not present for the current PRO status
     */
    protected static function get_next_step_from(string $current): string
    {
        $steps = array_keys(self::get_steps());
        $index = array_search($current, $steps, true);
        if ($index === false || $index >= count($steps) - 1) {
            return 'finish';
        }
        return $steps[$index + 1];
    }

    /**
     * Get step URL
     */
    protected static function step_url(string $step): string
    {
        $url = admin_url('admin.php?page=supportivo-setup&step=' . $step);

        // Carry a genuine re-run's ?force=1 forward across every step —
        // without this, step 1's own "Continue" (built from this same
        // function) drops it, and render()'s "already completed, redirect
        // to Settings" check (this class, above) immediately bounces the
        // user straight back out before they reach Business Type. Only
        // matters once supportivo_setup_completed is already 'yes', which
        // is exactly the case a re-run starts from.
        if (!empty($_GET['force'])) {
            $url = add_query_arg('force', '1', $url);
        }

        // Finish seeds data and pages: it runs only with this nonce, so a
        // link from another site cannot trigger it.
        if ($step === 'finish') {
            $url = add_query_arg('_wpnonce', wp_create_nonce(self::FINISH_NONCE), $url);
        }

        return $url;
    }

    /** Nonce action of the Finish step. */
    const FINISH_NONCE = 'supportivo_wizard_finish';

    /** Whether this request may run the Finish step (capability and nonce). */
    protected static function can_run_finish(): bool
    {
        if (!current_user_can('manage_options')) {
            return false;
        }
        $nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';

        return (bool) wp_verify_nonce($nonce, self::FINISH_NONCE);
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
    public static function enqueue_wizard_assets(): void
    {
        if (sanitize_key($_GET['page'] ?? '') !== 'supportivo-setup') {
            return;
        }

        wp_register_style(
            'supportivo-setup-wizard',
            SUPPORTIVO_URL . 'assets/css/setup-wizard.css',
            [],
            SUPPORTIVO_VERSION
        );
        wp_enqueue_style('supportivo-setup-wizard');
        // Small screens only (every rule is inside a max-width: 782px query).
        wp_enqueue_style('supportivo-admin-mobile', SUPPORTIVO_URL . 'assets/css/admin/mobile.css', ['supportivo-setup-wizard'], SUPPORTIVO_VERSION);

        wp_register_script(
            'supportivo-setup-wizard',
            SUPPORTIVO_URL . 'assets/js/setup-wizard.js',
            [],
            SUPPORTIVO_VERSION,
            true
        );
        wp_enqueue_script('supportivo-setup-wizard');
    }

    /**
     * Render the wizard
     */
    public static function render(): void
    {
        if (empty($_GET['page']) || $_GET['page'] !== 'supportivo-setup') {
            return;
        }

        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Access denied', 'supportivo-ticketing-helpdesk'), '', ['response' => 403]);
        }

        // If already completed and not forcing re-run, redirect to settings
        if (
            get_option('supportivo_setup_completed') === 'yes' &&
            empty($_GET['force'])
        ) {
            wp_safe_redirect(admin_url('admin.php?page=supportivo-settings'));
            exit;
        }

        $current_step = self::get_current_step();
        $steps        = self::get_steps();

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
        $title = __('Supportivo Setup', 'supportivo-ticketing-helpdesk');

        echo '<!DOCTYPE html>';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_language_attributes() is WP core, returns pre-escaped attribute markup meant to be echoed directly (same as core's own admin-header.php)
        echo '<html ' . get_language_attributes() . '>';
        echo '<head>';
        echo '<meta charset="' . esc_attr(get_bloginfo('charset')) . '">';
        echo '<meta name="viewport" content="width=device-width,initial-scale=1">';
        echo '<title>' . esc_html__('Supportivo Setup', 'supportivo-ticketing-helpdesk') . '</title>';
        // WordPress unhooks its deprecated print_emoji_styles() on
        // admin_enqueue_scripts, which this page does not fire (see above):
        // without this it would run here and log a deprecation notice.
        remove_action('admin_print_styles', 'print_emoji_styles');
        do_action('admin_print_styles');
        echo '</head>';
        echo '<body class="spv-wizard-body">';
    ?>
        <div class="spv-wizard-wrap">

                <!-- Header -->
                <div class="spv-wizard-header">
                    <div class="spv-wizard-logo">
                        <?php echo Supportivo_Brand::mark_box('sm'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Supportivo_Brand::mark_box() ?>
                        <span><?php echo esc_html(Supportivo_Brand::name()); ?></span>
                    </div>
                    <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=supportivo&supportivo_skip_setup=1'), 'supportivo_skip_setup')); ?>"
                        class="spv-wizard-skip">
                        <?php esc_html_e('Skip setup', 'supportivo-ticketing-helpdesk'); ?>
                    </a>
                </div>

                <!-- Steps bar -->
                <div class="spv-wizard-steps">
                    <?php
                    $step_keys  = array_keys($steps);
                    $current_i  = array_search($current_step, $step_keys, true);
                    foreach ($steps as $key => $label) :
                        $i      = array_search($key, $step_keys, true);
                        $status = $i < $current_i ? 'done' : ($i === $current_i ? 'active' : 'pending');
                    ?>
                        <div class="spv-step spv-step--<?php echo esc_attr($status); ?>">
                            <div class="spv-step-dot">
                                <?php if ($status === 'done') : ?>
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
                                        <polyline points="20 6 9 17 4 12" />
                                    </svg>
                                <?php else : ?>
                                    <?php echo (int) ($i + 1); ?>
                                <?php endif; ?>
                            </div>
                            <span class="spv-step-label"><?php echo esc_html($label); ?></span>
                        </div>
                        <?php if ($i < count($steps) - 1) : ?>
                            <div class="spv-step-line spv-step-line--<?php echo $i < $current_i ? 'done' : 'pending'; ?>"></div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>

                <p class="spv-wizard-stepcap"><?php
                    echo esc_html(sprintf(
                        /* translators: 1: step number, 2: number of steps, 3: step name */
                        __('Step %1$d of %2$d: %3$s', 'supportivo-ticketing-helpdesk'),
                        (int) $current_i + 1,
                        count($steps),
                        $steps[$current_step] ?? ''
                    ));
                ?></p>

                <!-- Step content -->
                <div class="spv-wizard-content">
                    <?php self::render_step($current_step); ?>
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
        /** The wizard script's data; Premium adds its own steps' (business type, WooCommerce install). */
        wp_add_inline_script('supportivo-setup-wizard', 'window.SupportivoWizard = ' . wp_json_encode(apply_filters('supportivo_wizard_script_data', [
            'ajaxUrl'           => admin_url('admin-ajax.php'),
            'i18n' => [
                'installing'       => __('Installing WooCommerce…', 'supportivo-ticketing-helpdesk'),
                'installingBody'   => __('Downloading and installing WooCommerce. This may take a moment…', 'supportivo-ticketing-helpdesk'),
                'installedSuccess' => __('WooCommerce installed successfully! Refreshing…', 'supportivo-ticketing-helpdesk'),
                'done'             => __('Done! Refreshing…', 'supportivo-ticketing-helpdesk'),
                'installFailed'    => __('Installation failed. Please install WooCommerce manually.', 'supportivo-ticketing-helpdesk'),
                'retry'            => __('Retry Installation', 'supportivo-ticketing-helpdesk'),
                'networkError'     => __('Network error. Please try again.', 'supportivo-ticketing-helpdesk'),
            ],
        ])) . ';', 'before');

        do_action('admin_print_footer_scripts');
        echo '</body></html>';
        // Explicitly close the buffer opened at the top of this method
        // instead of relying on PHP's implicit flush-on-shutdown.
        ob_end_flush();
        exit;
    }

    /**
     * Route to step renderer
     */
    protected static function render_step(string $step): void
    {
        switch ($step) {
            case 'welcome':
                self::render_step_welcome();
                break;
            case 'modules':
                self::render_step_modules();
                break;
            case 'finish':
                self::render_step_finish();
                break;
            default:
                do_action('supportivo_wizard_render_step', $step);
                break;
        }
    }

    /**
     * ======================================================
     * STEP: WELCOME
     * ======================================================
     */

    protected static function render_step_welcome(): void
    {
    ?>
        <div class="spv-step-inner">
            <div class="spv-step-icon spv-step-icon--mark">
                <?php echo Supportivo_Brand::mark_box('lg'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Supportivo_Brand::mark_box() ?>
            </div>

            <span class="spv-wz-eyebrow"><?php esc_html_e('Setup takes about 2 minutes', 'supportivo-ticketing-helpdesk'); ?></span>
            <h1><?php esc_html_e('Welcome to Supportivo', 'supportivo-ticketing-helpdesk'); ?></h1>
            <p class="spv-subtitle">
                <?php esc_html_e('A client portal with tickets, files and support hours, inside your WordPress. Let\'s set it up together.', 'supportivo-ticketing-helpdesk'); ?>
            </p>

            <div class="spv-features-grid">
                <?php
                $features = [
                    [
                        'icon' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>',
                        'label' => __('Ticket System', 'supportivo-ticketing-helpdesk'),
                        'desc'  => __('Manage client requests in one place', 'supportivo-ticketing-helpdesk'),
                        'pro'   => false,
                    ],
                    [
                        'icon' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M13 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><polyline points="13 2 13 9 20 9"/></svg>',
                        'label' => __('File Manager', 'supportivo-ticketing-helpdesk'),
                        'desc'  => __('File sharing with clients', 'supportivo-ticketing-helpdesk'),
                        'pro'   => false,
                    ],
                    [
                        'icon' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>',
                        'label' => __('Support Hours', 'supportivo-ticketing-helpdesk'),
                        'desc'  => supportivo_edition_text('wizard_hours_desc', __('Track support time for each client', 'supportivo-ticketing-helpdesk')),
                        'pro'   => false,
                    ],
                    [
                        'icon' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>',
                        'label' => __('WooCommerce Packages', 'supportivo-ticketing-helpdesk'),
                        'desc'  => __('Sell support packages as products', 'supportivo-ticketing-helpdesk'),
                        'pro'   => true,
                    ],
                    [
                        'icon' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18"/><path d="M9 21V9"/></svg>',
                        'label' => __('Client Portal', 'supportivo-ticketing-helpdesk'),
                        'desc'  => __('Professional portal for your clients', 'supportivo-ticketing-helpdesk'),
                        'pro'   => false,
                    ],
                    [
                        'icon' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>',
                        'label' => __('Multilingual', 'supportivo-ticketing-helpdesk'),
                        'desc'  => __('Greek and English out of the box', 'supportivo-ticketing-helpdesk'),
                        'pro'   => false,
                    ],
                    [
                        'icon' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
                        'label' => __('Staff Management', 'supportivo-ticketing-helpdesk'),
                        'desc'  => __('Add support agents with their own role', 'supportivo-ticketing-helpdesk'),
                        'pro'   => true,
                    ],
                    [
                        'icon' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>',
                        'label' => __('Email Notifications', 'supportivo-ticketing-helpdesk'),
                        'desc'  => __('Automatic alerts to clients and staff', 'supportivo-ticketing-helpdesk'),
                        'pro'   => false,
                    ],
                    [
                        'icon' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/><line x1="8" y1="14" x2="16" y2="14"/></svg>',
                        'label' => __('Custom Email Templates', 'supportivo-ticketing-helpdesk'),
                        'desc'  => __('Use email templates from your theme', 'supportivo-ticketing-helpdesk'),
                        'pro'   => true,
                    ],
                    [
                        'icon' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>',
                        'label' => __('Profile Page', 'supportivo-ticketing-helpdesk'),
                        'desc'  => __('Clients can view and edit their profile', 'supportivo-ticketing-helpdesk'),
                        'pro'   => false,
                    ],
                ];
                foreach ($features as $feature) : ?>
                    <div class="spv-welcome-feature">
                        <div class="spv-welcome-feature-icon"><?php echo self::svg_icon($feature['icon']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in svg_icon() ?></div>
                        <div class="spv-welcome-feature-content">
                            <strong>
                                <?php echo esc_html($feature['label']); ?>
                                <?php if (!empty($feature['pro'])): ?>
                                <span class="spv-pro-badge">PRO</span>
                                <?php endif; ?>
                            </strong>
                            <span><?php echo esc_html($feature['desc']); ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="spv-step-actions">
                <a href="<?php echo esc_url(self::step_url(self::get_next_step_from('welcome'))); ?>" class="spv-btn spv-btn--primary">
                    <?php esc_html_e('Let\'s get started', 'supportivo-ticketing-helpdesk'); ?>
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
     * STEP: MODULES
     * ======================================================
     */
    protected static function render_step_modules(): void
    {
        if (
            isset($_POST['supportivo_modules_nonce']) &&
            wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['supportivo_modules_nonce'])), 'supportivo_modules') &&
            current_user_can('manage_options')
        ) {
            $modules = [
                // Mandatory module — never derived from $_POST. Its checkbox is
                // rendered disabled, so browsers never submit it, which would
                // otherwise always evaluate isset() here to false and silently
                // disable it on every save.
                'tickets'               => true,
                'files'                 => isset($_POST['module_files']),
                'support_hours'         => isset($_POST['module_support_hours']),
                'staff'                 => isset($_POST['module_staff']),
                'woocommerce_packages'  => isset($_POST['module_woocommerce_packages']),
                'email_notifications'   => isset($_POST['module_email_notifications']),
                'profile'               => isset($_POST['module_profile']),
                'ui'                    => isset($_POST['module_ui']),
            ];

            // Premium modules have no checkbox in free: keep what was saved.
            if (!supportivo_is_pro()) {
                $previous = (array) get_option('supportivo_enabled_modules', []);
                $modules['staff']                = !empty($previous['staff']);
                $modules['woocommerce_packages'] = !empty($previous['woocommerce_packages']);
            }

            update_option('supportivo_enabled_modules', $modules);
            /**
             * The Features step is being saved (Premium writes its own modules'
             * settings). Before the other settings, so that what they trigger
             * (e.g. creating the Buy Support Hours page) sees Premium's choice.
             */
            do_action('supportivo_wizard_modules_saved', $modules);
            update_option('supportivo_hours_enabled', !empty($modules['support_hours']) ? 1 : 0);
            // "Require hours" is the admin's choice: it is saved only when its
            // box was there to choose from (hours on). Hours off need no change
            // here, nothing is required then (Supportivo_Support_Hours::required_to_open()).
            if (!empty($modules['support_hours']) && isset($_POST['module_hours_required_shown'])) {
                update_option('supportivo_hours_required', isset($_POST['module_hours_required']) ? 1 : 0);
            }
            // supportivo_hours_expiration is owned by the WooCommerce step
            // (render_step_woocommerce) — this step no longer renders that
            // checkbox, so it must not write to the option here either,
            // otherwise re-submitting this step would zero it back out.
            update_option('supportivo_files_enabled', !empty($modules['files']) ? 1 : 0);

            // Staff is a Premium module with no checkbox in free: unless
            // Premium decides through this filter, the saved value stays.
            $staff_enabled = apply_filters('supportivo_wizard_staff_enabled', get_option('supportivo_staff_enabled', 'no'), $modules);
            update_option('supportivo_staff_enabled', $staff_enabled);

            update_option('supportivo_email_notifications_enabled', !empty($modules['email_notifications']) ? 'yes' : 'no');
            update_option('supportivo_profile_enabled', !empty($modules['profile']) ? 'yes' : 'no');
            update_option('supportivo_ui_enabled', !empty($modules['ui']) ? 1 : 0);

            $next = apply_filters('supportivo_wizard_next_after_modules', 'finish', $modules);
            wp_safe_redirect(self::step_url($next));
            exit;
        }

        $saved = get_option('supportivo_enabled_modules', [
            'tickets'              => true,
            'files'                => true,
            'support_hours'        => true,
            'staff'                => false,
            'woocommerce_packages' => false,
            'email_notifications'  => false,
            'profile'              => true,
            'ui'                   => (bool) get_option('supportivo_ui_enabled', 1),
        ]);
        // The toggles start from the settings as they are now: Settings may
        // have changed them since the wizard last ran, and Continue saves them.
        $live = [
            'files'               => ['supportivo_files_enabled', fn($v) => (bool) (int) $v],
            'support_hours'       => ['supportivo_hours_enabled', fn($v) => (bool) (int) $v],
            'staff'               => ['supportivo_staff_enabled', fn($v) => $v === 'yes'],
            'email_notifications' => ['supportivo_email_notifications_enabled', fn($v) => $v === 'yes'],
            'profile'             => ['supportivo_profile_enabled', fn($v) => $v !== 'no'],
            'ui'                  => ['supportivo_ui_enabled', fn($v) => (bool) (int) $v],
            'woocommerce_packages' => ['supportivo_woocommerce_enabled', fn($v) => $v === 'yes'],
        ];
        foreach ($live as $module_key => [$option, $to_bool]) {
            $value = get_option($option, null);
            if ($value !== null && $value !== false) {
                $saved[$module_key] = $to_bool($value);
            }
        }

        $modules = [
            'tickets' => [
                'label' => __('Tickets', 'supportivo-ticketing-helpdesk'),
                'desc'  => __('Core ticketing system — clients submit requests and your team responds.', 'supportivo-ticketing-helpdesk'),
                'icon'  => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
                'required' => true,
            ],
            'files' => [
                'label' => __('File Manager', 'supportivo-ticketing-helpdesk'),
                'desc'  => __('Allow clients and staff to upload and share files within tickets.', 'supportivo-ticketing-helpdesk'),
                'icon'  => '<path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/>',
                'required' => false,
            ],
            'support_hours' => [
                'label' => __('Support Hours', 'supportivo-ticketing-helpdesk'),
                'desc'  => supportivo_edition_text('module_hours_desc', __('Track time spent on tickets and keep a support hours balance for each client.', 'supportivo-ticketing-helpdesk')),
                'icon'  => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
                'required' => false,
            ],
            'staff' => [
                'label' => __('Staff Management', 'supportivo-ticketing-helpdesk'),
                'desc'  => __('Add support agents with their own role to view and reply to tickets.', 'supportivo-ticketing-helpdesk'),
                'icon'  => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
                'required' => false,
                'pro'   => true,
            ],
            'woocommerce_packages' => [
                'label' => __('WooCommerce Support Packages', 'supportivo-ticketing-helpdesk'),
                'desc'  => __('Sell support hours as WooCommerce products or subscriptions. Requires WooCommerce.', 'supportivo-ticketing-helpdesk'),
                'icon'  => '<path d="M6 2L3 6V20C3 21.1 3.9 22 5 22H19C20.1 22 21 21.1 21 20V6L18 2H6Z"/><line x1="3" y1="6" x2="21" y2="6"/>',
                'required' => false,
                'pro'   => true,
            ],
            'email_notifications' => [
                'label' => __('Email Notifications', 'supportivo-ticketing-helpdesk'),
                'desc'  => __('Send automatic email alerts to clients and staff when tickets are updated.', 'supportivo-ticketing-helpdesk'),
                'icon'  => '<path d="M4 4H20C21.1 4 22 4.9 22 6V18C22 19.1 21.1 20 20 20H4C2.9 20 2 19.1 2 18V6C2 4.9 2.9 4 4 4Z"/><polyline points="22,6 12,13 2,6"/>',
                'required' => false,
            ],
            'profile' => [
                'label' => __('Profile Page', 'supportivo-ticketing-helpdesk'),
                'desc'  => __('Allow clients to view and edit their profile from the portal.', 'supportivo-ticketing-helpdesk'),
                'icon'  => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
                'required' => false,
            ],
            'ui' => [
                'label' => __('Default Plugin UI', 'supportivo-ticketing-helpdesk'),
                'desc'  => __('Show the built-in plugin styling. Disable if you are using a custom theme.', 'supportivo-ticketing-helpdesk'),
                'icon'  => '<circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>',
                'required' => false,
            ],
        ];
    ?>
        <div class="spv-step-inner">
            <h1><?php esc_html_e('Which features do you need?', 'supportivo-ticketing-helpdesk'); ?></h1>
            <p class="spv-subtitle">
                <?php esc_html_e('Enable the features that fit your workflow. You can change these at any time from Settings.', 'supportivo-ticketing-helpdesk'); ?>
            </p>

            <form method="post">
                <?php wp_nonce_field('supportivo_modules', 'supportivo_modules_nonce'); ?>

                <div class="spv-modules-list">
                    <?php foreach ($modules as $key => $module) :
                        // Required modules always render checked, regardless of what's
                        // stored — self-heals if a prior submit ever wrote a false value
                        // (disabled checkboxes never appear in $_POST, see save handler above).
                        $checked = $module['required'] ? true : !empty($saved[$key]);
                    ?>
                        <div class="spv-module-item">
                        <label class="spv-module-row <?php echo $module['required'] ? 'spv-module-row--required' : ''; ?>">
                            <div class="spv-module-icon">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#0f172a" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                    <?php echo self::svg_icon($module['icon']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in svg_icon() ?>
                                </svg>
                            </div>
                            <div class="spv-module-info">
                                <div class="spv-module-label">
                                    <?php echo esc_html($module['label']); ?>
                                    <?php if ($module['required']) : ?>
                                        <span class="spv-required-badge"><?php esc_html_e('Required', 'supportivo-ticketing-helpdesk'); ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="spv-module-desc"><?php echo esc_html($module['desc']); ?></div>
                            </div>
                            <?php if (!empty($module['pro']) && !supportivo_is_pro()): ?>
                                <span class="spv-pro-badge">PRO</span>
                                <a href="<?php echo esc_url(supportivo_upgrade_url()); ?>" class="spv-upgrade-link" target="_blank">
                                    <?php esc_html_e('Upgrade', 'supportivo-ticketing-helpdesk'); ?>
                                </a>
                            <?php else: ?>
                            <div class="spv-toggle">
                                <input type="checkbox"
                                    name="module_<?php echo esc_attr($key); ?>"
                                    id="module_<?php echo esc_attr($key); ?>"
                                    <?php checked($checked); ?>
                                    <?php disabled($module['required']); ?>>
                                <span class="spv-toggle-slider"></span>
                            </div>
                            <?php endif; ?>
                        </label>
                        <?php if ($key === 'support_hours') : // With hours off it waits hidden; setup-wizard.js shows it when they are turned on. ?>
                        <div class="spv-module-suboptions" data-spv-hours-sub<?php echo empty($saved['support_hours']) ? ' hidden' : ''; ?>>
                            <input type="hidden" name="module_hours_required_shown" value="1">
                            <label class="spv-suboption">
                                <input type="checkbox" name="module_hours_required" id="module_hours_required"
                                    <?php checked(1, get_option('supportivo_hours_required')); ?>>
                                <span><?php esc_html_e('Require hours to open a ticket', 'supportivo-ticketing-helpdesk'); ?></span>
                            </label>
                        </div>
                        <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="spv-step-actions">
                    <a href="<?php echo esc_url(self::step_url(self::previous_step('modules'))); ?>" class="spv-btn spv-btn--ghost">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="19" y1="12" x2="5" y2="12" />
                            <polyline points="12 19 5 12 12 5" />
                        </svg>
                        <?php esc_html_e('Back', 'supportivo-ticketing-helpdesk'); ?>
                    </a>
                    <button type="submit" class="spv-btn spv-btn--primary">
                        <?php esc_html_e('Continue', 'supportivo-ticketing-helpdesk'); ?>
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

    public static function suppress_wc_wizard(): void
    {
        delete_transient('_wc_activation_redirect');
    }

    /**
     * ======================================================
     * STEP: FINISH
     * ======================================================
     */
    protected static function render_step_finish(): void
    {
        // Without a valid nonce nothing is seeded: the admin confirms first.
        if (!self::can_run_finish()) {
            ?>
            <div class="spv-step-inner spv-step-inner--finish">
                <h1><?php esc_html_e('Finish the setup', 'supportivo-ticketing-helpdesk'); ?></h1>
                <p class="spv-subtitle">
                    <?php esc_html_e('Supportivo will now create the portal pages and the data you chose in the previous steps.', 'supportivo-ticketing-helpdesk'); ?>
                </p>
                <div class="spv-step-actions spv-step-actions--finish">
                    <a href="<?php echo esc_url(self::step_url('finish')); ?>" class="spv-btn spv-btn--primary">
                        <?php esc_html_e('Finish setup', 'supportivo-ticketing-helpdesk'); ?>
                    </a>
                </div>
            </div>
            <?php
            return;
        }

        $selected_templates   = get_option('supportivo_setup_selected_templates', []);
        $ticket_mode          = get_option('supportivo_setup_ticket_mode', 'categories');
        $modules              = get_option('supportivo_enabled_modules', []);
        $business             = get_option('supportivo_setup_business_type', '');
        $imported_count       = 0;
        $categories_count     = 0;
        $woo_products_created = 0;

        // Guard — run import only once per 60s window. add_option() is
        // atomic (it fails if the row already exists, via the UNIQUE index
        // on option_name) — unlike the get_transient()+set_transient() pair
        // this replaces, which had a check-then-act gap letting two
        // concurrent "Finish" submissions both pass and both create
        // duplicate demo data.
        //
        // Fully permanent (the original version) meant a site that already
        // finished the wizard once could never seed anything on a genuine
        // later re-run (e.g. via "Re-run Setup Wizard" in Settings) — a
        // stale guard option nothing ever clears (uninstall intentionally
        // doesn't touch plugin data). So: still atomic-guard concurrent
        // double-submits, but self-heal once the lock is older than 60s —
        // stale by definition at that point, since Finish only takes a
        // handful of seconds to run.
        $finish_lock = get_option('supportivo_wizard_finish_ran');
        if ($finish_lock !== false && (time() - (int) $finish_lock) > 60) {
            delete_option('supportivo_wizard_finish_ran');
        }
        if (add_option('supportivo_wizard_finish_ran', time(), '', 'no')) {
            delete_transient('_wc_activation_redirect');

            $seeded = apply_filters(
                'supportivo_wizard_finish_seed',
                ['imported' => 0, 'categories' => 0, 'products' => 0],
                $selected_templates,
                $ticket_mode,
                $modules,
                $business
            );
            $imported_count       = $seeded['imported'];
            $categories_count     = $seeded['categories'];
            $woo_products_created = $seeded['products'];

            // Re-seed pages now that WooCommerce state + hours_enabled are final —
            // gated pages (e.g. "Buy Support Hours") are skipped on plugin activation
            // when their requirements aren't met yet, so re-run here to catch them.
            if (class_exists('Supportivo_Installer')) {
                Supportivo_Installer::seed_pages();
            }

            // Mark setup as complete
            update_option('supportivo_setup_completed', 'yes');
            update_option('supportivo_needs_setup', 'no');

            // Save summary
            update_option('supportivo_wizard_summary', [
                'imported'   => $imported_count,
                'categories' => $categories_count,
                'products'   => $woo_products_created,
                'problems'   => (array) ($seeded['problems'] ?? []),
            ]);
            if (!empty($seeded['problems']) && !$woo_products_created) {
                // No plan was made: the step may be opened again at once
                // (what is there already is not made twice).
                delete_option('supportivo_wizard_finish_ran');
            }
        }

        // Load summary for display
        $summary = get_option('supportivo_wizard_summary', [
            'imported'   => count($selected_templates),
            'categories' => 0,
            'products'   => 0,
        ]);
        $imported_count       = $summary['imported'];
        $categories_count     = $summary['categories'];
        $woo_products_created = $summary['products'];

        // Only the features this edition has (a free site may keep Premium's
        // module flags from an earlier Premium install).
        /** Module keys the Finish summary lists; Premium adds its own. */
        $summary_modules = (array) apply_filters('supportivo_wizard_summary_modules', ['tickets', 'files', 'support_hours', 'email_notifications', 'profile', 'ui']);
        $enabled_modules = array_intersect_key(array_filter((array) $modules), array_flip($summary_modules));
        // What to do next: cards with a link each. Premium adds its own (plans, templates).
        $dashboard_id = (int) get_option('supportivo_page_dashboard');
        $next_steps   = [];
        if ($dashboard_id && get_post_status($dashboard_id) === 'publish') {
            $next_steps['portal'] = [
                'title' => __('Open the client portal', 'supportivo-ticketing-helpdesk'),
                'desc'  => __('See what your clients see when they sign in.', 'supportivo-ticketing-helpdesk'),
                'url'   => (string) get_permalink($dashboard_id),
                'icon'  => 'portal',
                'new'   => true,
            ];
        }
        $next_steps['clients'] = [
            'title' => __('Invite your first client', 'supportivo-ticketing-helpdesk'),
            'desc'  => __('Give a client access to the portal, or import them.', 'supportivo-ticketing-helpdesk'),
            'url'   => admin_url('admin.php?page=supportivo-clients&view=new'),
            'icon'  => 'clients',
        ];
        $next_steps['settings'] = [
            'title' => __('Fine-tune the settings', 'supportivo-ticketing-helpdesk'),
            'desc'  => __('Tickets, emails, login security and more.', 'supportivo-ticketing-helpdesk'),
            'url'   => admin_url('admin.php?page=supportivo-settings'),
            'icon'  => 'settings',
        ];
        /** The Finish step's "Next steps" cards: key => [title, desc, url, icon, new]. */
        $next_steps = (array) apply_filters('supportivo_wizard_next_steps', $next_steps, $modules);
        $next_icons = [
            'portal'    => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18"/><path d="M9 21V9"/></svg>',
            'clients'   => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/></svg>',
            'settings'  => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/></svg>',
            'plans'     => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>',
            'templates' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="8" y1="13" x2="16" y2="13"/><line x1="8" y1="17" x2="13" y2="17"/></svg>',
        ];
    ?>
        <div class="spv-step-inner spv-step-inner--finish">
            <div class="spv-finish-mark">
                <?php echo Supportivo_Brand::mark_box('lg'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Supportivo_Brand::mark_box() ?>
                <span class="spv-finish-mark__check" aria-hidden="true"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12" /></svg></span>
            </div>

            <h1><?php esc_html_e('Supportivo is ready!', 'supportivo-ticketing-helpdesk'); ?></h1>
            <p class="spv-subtitle">
                <?php esc_html_e('Your support portal is set up. Here is what was done, and where to go next.', 'supportivo-ticketing-helpdesk'); ?>
            </p>

            <?php if (!empty($summary['problems'])) : // Hours plans chosen in the wizard that could not be made. ?>
                <div class="spv-info-card spv-info-card--error" role="alert">
                    <p><strong><?php esc_html_e('Some of the plans you chose were not made:', 'supportivo-ticketing-helpdesk'); ?></strong></p>
                    <ul><?php foreach ((array) $summary['problems'] as $problem) : ?><li><?php echo esc_html((string) $problem); ?></li><?php endforeach; ?></ul>
                    <p><?php esc_html_e('You can add them in Supportivo › Hours plans.', 'supportivo-ticketing-helpdesk'); ?></p>
                    <?php if (!$woo_products_created) : // (The setup is complete by now: force opens the step again.) ?>
                        <p><a href="<?php echo esc_url(add_query_arg('force', '1', html_entity_decode(self::step_url('finish')))); ?>"><?php esc_html_e('Open this step again', 'supportivo-ticketing-helpdesk'); ?></a></p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div class="spv-summary-grid">
                <div class="spv-summary-card">
                    <div class="spv-summary-number"><?php echo esc_html(number_format_i18n(count(array_filter($enabled_modules)))); ?></div>
                    <div class="spv-summary-label"><?php esc_html_e('Features enabled', 'supportivo-ticketing-helpdesk'); ?></div>
                </div>
                <?php // Templates and categories come with Premium: shown when something was set up. ?>
                <?php if ($imported_count > 0) : ?>
                <div class="spv-summary-card">
                    <div class="spv-summary-number"><?php echo esc_html(number_format_i18n((int) $imported_count)); ?></div>
                    <div class="spv-summary-label"><?php esc_html_e('Templates imported', 'supportivo-ticketing-helpdesk'); ?></div>
                </div>
                <?php endif; ?>
                <?php if ($categories_count > 0) : ?>
                <div class="spv-summary-card">
                    <div class="spv-summary-number"><?php echo esc_html(number_format_i18n((int) $categories_count)); ?></div>
                    <div class="spv-summary-label"><?php esc_html_e('Categories created', 'supportivo-ticketing-helpdesk'); ?></div>
                </div>
                <?php endif; ?>
                <?php if ($woo_products_created > 0) : ?>
                <div class="spv-summary-card">
                    <div class="spv-summary-number"><?php echo esc_html(number_format_i18n((int) $woo_products_created)); ?></div>
                    <div class="spv-summary-label"><?php esc_html_e('Hours plans created', 'supportivo-ticketing-helpdesk'); ?></div>
                </div>
                <?php endif; ?>
            </div>

            <?php if (array_filter($enabled_modules)) : ?>
                <div class="spv-modules-summary">
                    <h2><?php esc_html_e('Enabled features', 'supportivo-ticketing-helpdesk'); ?></h2>
                    <ul>
                        <?php
                        $labels = [
                            'tickets'              => __('Tickets', 'supportivo-ticketing-helpdesk'),
                            'files'                => __('File Manager', 'supportivo-ticketing-helpdesk'),
                            'support_hours'        => __('Support Hours', 'supportivo-ticketing-helpdesk'),
                            'staff'                => __('Staff Management', 'supportivo-ticketing-helpdesk'),
                            'woocommerce_packages' => __('Hours plans in the shop', 'supportivo-ticketing-helpdesk'),
                            'email_notifications'  => __('Email Notifications', 'supportivo-ticketing-helpdesk'),
                            'profile'              => __('Profile Page', 'supportivo-ticketing-helpdesk'),
                            'ui'                   => __('Default Plugin UI', 'supportivo-ticketing-helpdesk'),
                        ];
                        foreach ($enabled_modules as $key => $val) :
                            if (!$val) continue;
                        ?>
                            <li>
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#16a34a" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <polyline points="20 6 9 17 4 12" />
                                </svg>
                                <?php echo esc_html($labels[$key] ?? $key); ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <?php if ($next_steps) : ?>
                <h2 class="spv-next-title"><?php esc_html_e('Next steps', 'supportivo-ticketing-helpdesk'); ?></h2>
                <div class="spv-next-grid">
                    <?php foreach ($next_steps as $next) : ?>
                        <a class="spv-next-card" href="<?php echo esc_url((string) $next['url']); ?>"<?php echo !empty($next['new']) ? ' target="_blank" rel="noopener"' : ''; ?>>
                            <span class="spv-next-card__icon"><?php echo self::svg_icon($next_icons[$next['icon'] ?? ''] ?? $next_icons['settings']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in svg_icon() ?></span>
                            <span class="spv-next-card__text">
                                <strong><?php echo esc_html((string) $next['title']); ?></strong>
                                <span><?php echo esc_html((string) $next['desc']); ?></span>
                            </span>
                            <span class="spv-next-card__go" aria-hidden="true">→</span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="spv-step-actions spv-step-actions--finish">
                <?php do_action('supportivo_wizard_finish_actions'); ?>
                <a href="<?php echo esc_url(admin_url('admin.php?page=supportivo-tickets')); ?>" class="spv-btn spv-btn--primary">
                    <?php esc_html_e('Go to Tickets', 'supportivo-ticketing-helpdesk'); ?>
                </a>
            </div>
        </div>
<?php
    }
}