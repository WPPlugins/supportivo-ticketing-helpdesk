<?php
defined('ABSPATH') || exit;

require_once SUPPORTIVO_PATH . 'includes/edition.php';
require_once SUPPORTIVO_PATH . 'includes/trait-has-col.php';

/**
 * Core infrastructure
 */
require_once SUPPORTIVO_PATH . 'includes/class-logs.php';
require_once SUPPORTIVO_PATH . 'includes/class-debug.php';
require_once SUPPORTIVO_PATH . 'includes/class-labels.php';
require_once SUPPORTIVO_PATH . 'includes/class-installer.php';
require_once SUPPORTIVO_PATH . 'includes/installers/class-supportivo-setup-wizard.php';
require_once SUPPORTIVO_PATH . 'includes/class-pagination.php';
require_once SUPPORTIVO_PATH . 'includes/class-routing.php';

/**
 * Permissions
 */
require_once SUPPORTIVO_PATH . 'includes/class-permissions.php';

/**
 * Admin / Settings (needed early)
 */
require_once SUPPORTIVO_PATH . 'includes/class-settings.php';
require_once SUPPORTIVO_PATH . 'includes/class-brand.php';
require_once SUPPORTIVO_PATH . 'includes/class-admin-ui.php';
require_once SUPPORTIVO_PATH . 'includes/class-csv-text.php';
require_once SUPPORTIVO_PATH . 'includes/class-client-import.php';
require_once SUPPORTIVO_PATH . 'includes/class-admin.php';
require_once SUPPORTIVO_PATH . 'includes/class-review-request.php';
require_once SUPPORTIVO_PATH . 'includes/class-privacy.php';
require_once SUPPORTIVO_PATH . 'includes/class-login-codes.php';
require_once SUPPORTIVO_PATH . 'includes/class-staff.php';
require_once SUPPORTIVO_PATH . 'includes/class-clients.php';

/**
 * Schema migrations
 */
require_once SUPPORTIVO_PATH . 'includes/class-tickets-schema.php';
require_once SUPPORTIVO_PATH . 'includes/class-stats-schema.php';
require_once SUPPORTIVO_PATH . 'includes/class-events.php';
require_once SUPPORTIVO_PATH . 'includes/class-login-content-migration.php';
require_once SUPPORTIVO_PATH . 'includes/class-legacy-data-cleanup.php';

/**
 * Business logic (data layer)
 */
require_once SUPPORTIVO_PATH . 'includes/class-tickets.php';
require_once SUPPORTIVO_PATH . 'includes/class-messages.php';
require_once SUPPORTIVO_PATH . 'includes/class-email-notifications.php';
require_once SUPPORTIVO_PATH . 'includes/class-bridge.php';

/**
 * Auto-close inactive tickets (cron)
 */
require_once SUPPORTIVO_PATH . 'includes/cron/class-autoclose.php';

register_activation_hook(SUPPORTIVO_FILE, function () {
    if (!wp_next_scheduled('supportivo_autoclose')) {
        wp_schedule_event(time(), 'daily', 'supportivo_autoclose');
    }
});

// Also where the activation hook never ran: the other sites of a network.
add_action('init', function () {
    if (!wp_next_scheduled('supportivo_autoclose')) {
        wp_schedule_event(time(), 'daily', 'supportivo_autoclose');
    }
});

register_deactivation_hook(SUPPORTIVO_FILE, function () {
    wp_clear_scheduled_hook('supportivo_autoclose');
    wp_clear_scheduled_hook('supportivo_cleanup_logs');
    wp_clear_scheduled_hook('supportivo_files_daily_check');
});

add_action('supportivo_autoclose', ['Supportivo_Autoclose', 'run']);

/**
 * Support Hours (credits, usage, reports)
 */
require_once SUPPORTIVO_PATH . 'includes/support-hours/class-supportivo-support-hours.php';
require_once SUPPORTIVO_PATH . 'includes/support-hours/class-supportivo-support-hours-ledger.php';
require_once SUPPORTIVO_PATH . 'includes/support-hours/class-supportivo-support-hours-report.php';
require_once SUPPORTIVO_PATH . 'includes/support-hours/hooks.php';
require_once SUPPORTIVO_PATH . 'includes/support-hours/support-hours-bootstrap.php';

/**
 * Support Hours – Expiry handling
 */
require_once SUPPORTIVO_PATH . 'includes/support-hours/class-supportivo-support-hours-schema.php';

/**
 * View Contexts (Single source of truth for templates)
 */
require_once SUPPORTIVO_PATH . 'includes/views/class-supportivo-ticket-view.php';
require_once SUPPORTIVO_PATH . 'includes/views/class-supportivo-tickets-list-view.php';
require_once SUPPORTIVO_PATH . 'includes/views/class-supportivo-files-dashboard-view.php';
require_once SUPPORTIVO_PATH . 'includes/views/class-supportivo-tickets-new-view.php';
require_once SUPPORTIVO_PATH . 'includes/views/class-supportivo-dashboard-view.php';
require_once SUPPORTIVO_PATH . 'includes/views/class-profile-view.php';
require_once SUPPORTIVO_PATH . 'includes/views/class-supportivo-support-hours-view.php';

/**
 * Templates & Rendering (Plugin UI independence)
 */
require_once SUPPORTIVO_PATH . 'includes/class-template-loader.php';
require_once SUPPORTIVO_PATH . 'includes/class-render.php';
require_once SUPPORTIVO_PATH . 'includes/class-shortcodes.php';

/**
 * Files module (providers + db layer + ajax)
 */
require_once SUPPORTIVO_PATH . 'includes/files/interfaces/interface-file-provider.php';
require_once SUPPORTIVO_PATH . 'includes/files/class-file-provider-registry.php';
require_once SUPPORTIVO_PATH . 'includes/files/class-file-provider-manager.php';
require_once SUPPORTIVO_PATH . 'includes/files/providers/class-local-file-provider.php';
require_once SUPPORTIVO_PATH . 'includes/files/class-supportivo-files.php';
require_once SUPPORTIVO_PATH . 'includes/files/class-file-access.php';
require_once SUPPORTIVO_PATH . 'includes/files/class-file-download.php';
require_once SUPPORTIVO_PATH . 'includes/ajax/class-files-ajax.php';
require_once SUPPORTIVO_PATH . 'includes/ajax/class-ticket-actions.php';
require_once SUPPORTIVO_PATH . 'includes/files/class-ticket-files.php';

/**
 * Runtime (frontend, ajax, post handlers)
 */
require_once SUPPORTIVO_PATH . 'includes/class-ajax.php';
require_once SUPPORTIVO_PATH . 'includes/class-post-handler.php';
require_once SUPPORTIVO_PATH . 'includes/class-assets.php';
require_once SUPPORTIVO_PATH . 'includes/class-page-cache.php';
require_once SUPPORTIVO_PATH . 'includes/class-avatar.php';

supportivo_load_pro();

class Supportivo
{
    /**
     * Fired on plugins_loaded
     */
    public static function init()
    {
        // Translations: WordPress 6.7+ loads the bundled languages/ files by
        // itself (Domain Path header) and language packs from
        // translate.wordpress.org. Older versions only load language packs,
        // so there the bundled files are loaded here.
        self::load_bundled_translations();
        // WordPress 6.0 only: after switch_to_locale() (emails are written in
        // each recipient's language) reload them for the new locale.
        add_action('change_locale', [__CLASS__, 'reload_translations_for_locale']);

        // Routing / Canonical fixes
        Supportivo_Routing::init();

        // Settings/Admin/Logs
        Supportivo_Settings::init();
        Supportivo_Admin::init();
        Supportivo_Admin_UI::init();
        Supportivo_Review_Request::init();
        Supportivo_Privacy::init();
        Supportivo_Login_Codes::init();
        Supportivo_Logs::init();

        // Registers the support agent role
        Supportivo_Staff::init();

        // Client Portal Access
        //
        // Registers the 'supportivo_client' role (read-only, same minimal
        // pattern as 'supportivo_agent'). Always wired up, no premium gate —
        // this is base functionality of the portal, not a PRO add-on.
        Supportivo_Clients::init();
        Supportivo_Client_Import::init();

        // Files: providers + ajax + ticket attachments hook
        Supportivo_File_Provider_Manager::init();
        Supportivo_Files_Ajax::init();
        Supportivo_Ticket_Files::init();
        Supportivo_File_Download::init();

        // Blocks direct web access to uploads/supportivo-files (once per site,
        // also right after an update from 1.0.4, on any page load).
        add_action('init', ['Supportivo_File_Provider_Local', 'maybe_protect_storage']);
        // Once a day: a missing .htaccess or index.php is written again
        // (e.g. removed by a cleanup or a migration plugin).
        add_action('init', ['Supportivo_File_Provider_Local', 'schedule_daily_check']);
        add_action('supportivo_files_daily_check', ['Supportivo_File_Provider_Local', 'daily_check']);
        // Tells the admin when the server ignores that protection (nginx).
        add_action('admin_notices', ['Supportivo_File_Provider_Local', 'direct_access_notice']);

        // A site that never ran the activation (a subsite of a network
        // where the plugin is network-activated) gets its tables and pages.
        add_action('init', [__CLASS__, 'maybe_install_site'], 4);

        // Support Hours schema upgrade (safe & idempotent)
        Supportivo_Support_Hours_Schema::maybe_upgrade();

        // Tickets schema upgrade (safe & idempotent)
        Supportivo_Tickets_Schema::maybe_upgrade();

        // Statistics tables (events, hours ledger columns): safe & idempotent,
        // also for a site updated from 1.0.4 without reactivation.
        Supportivo_Stats_Schema::maybe_upgrade();
        Supportivo_Events::init();

        // Tickets asked for in the chat of Ushera (its two tables, the link, the clean-up).
        Supportivo_Bridge::init();

        // Login page content backfill (safe & idempotent) — fills an
        // already-seeded but still-empty Login page with fallback content.
        // Deferred to init: wp_update_post() needs WP_POST_REVISIONS, which
        // WordPress defines only after plugins_loaded.
        add_action('init', ['Supportivo_Login_Content_Migration', 'maybe_upgrade'], 20);

        Supportivo_Legacy_Data_Cleanup::maybe_run();

        // Runtime
        Supportivo_Ajax::init();
        Supportivo_Post_Handler::init();
        Supportivo_Assets::init();
        Supportivo_Page_Cache::init();
        Supportivo_Avatar::init();

        // Shortcodes / Render flags
        Supportivo_Shortcodes::init();
        Supportivo_Profile_View::init();

        // Email Notifications
        Supportivo_Email_Notifications::init();

        // Filters
        self::register_filters();

        // Throttled init log
        Supportivo_Debug::log_throttled(
            'init',
            'Supportivo initialized',
            [],
            'info',
            'core',
            300
        );
    }

    /**
     * Register filters
     */
    private static function register_filters()
    {
        add_filter('supportivo_tickets_per_page', function ($default) {
            return (int) Supportivo_Settings::get('tickets_per_page');
        });

        add_filter('supportivo_messages_per_page', function ($default) {
            return (int) Supportivo_Settings::get('messages_per_page');
        });
    }

    /**
     * Network activation runs the activation hook on the main site only, so
     * the other sites of the network would have no tables or portal pages.
     * Checked once per site and version: the installer runs when the
     * tickets table is missing.
     */
    public static function maybe_install_site(): void
    {
        if (get_option('supportivo_old_texts') !== 'done' && !get_transient('supportivo_old_texts_wait')) {
            Supportivo_Installer::convert_old_texts();
        }
        if (get_option('supportivo_site_checked_version') === SUPPORTIVO_VERSION) {
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'supportivo_tickets';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one check per site and version
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== $table) {
            if (get_transient('supportivo_site_installing')) {
                return;
            }
            set_transient('supportivo_site_installing', 1, MINUTE_IN_SECONDS);
            Supportivo_Installer::install();
            delete_transient('supportivo_site_installing');
            // Not installed (e.g. a database error): tried again later.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one check per site and version
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== $table) {
                set_transient('supportivo_site_installing', 1, MINUTE_IN_SECONDS);
                return;
            }
        }

        update_option('supportivo_site_checked_version', SUPPORTIVO_VERSION);
    }

    /**
     * Loads languages/supportivo-ticketing-helpdesk-{locale}.mo on WordPress
     * before 6.7 only. load_plugin_textdomain() still prefers a language pack
     * in wp-content/languages/plugins when one exists.
     */
    public static function load_bundled_translations(?string $wp_version = null): bool
    {
        $wp_version = $wp_version ?? (string) get_bloginfo('version');
        if (version_compare($wp_version, '6.7', '>=')) {
            return false;
        }

        // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- WordPress < 6.7 does not load bundled translations by itself
        return load_plugin_textdomain('supportivo-ticketing-helpdesk', false, dirname(plugin_basename(SUPPORTIVO_FILE)) . '/languages');
    }

    /**
     * On WordPress before 6.1, switch_to_locale() unloads the plugin's
     * translations and looks for them only in wp-content/languages/plugins
     * (6.1+ remembers the languages/ folder given to load_plugin_textdomain()).
     * Without this a recipient's email, and every string after it in that
     * request, would be in English. Loads the language pack when there is
     * one, else the bundled file; none for the locale (e.g. en_US) = English.
     */
    public static function reload_translations_for_locale($locale, ?string $wp_version = null): bool
    {
        $wp_version = $wp_version ?? (string) get_bloginfo('version');
        if (version_compare($wp_version, '6.1', '>=') || !is_string($locale) || $locale === '') {
            return false;
        }

        $domain = 'supportivo-ticketing-helpdesk';
        unload_textdomain($domain);
        foreach ([WP_LANG_DIR . '/plugins/' . $domain . '-' . $locale . '.mo', SUPPORTIVO_PATH . 'languages/' . $domain . '-' . $locale . '.mo'] as $mofile) {
            if (is_readable($mofile)) {
                return load_textdomain($domain, $mofile);
            }
        }
        return false;
    }

    public static function activate()
    {
        // init() has not run yet: the titles of the portal pages need them.
        self::load_bundled_translations();
        Supportivo_Installer::install();
        set_transient('supportivo_activated', true, 30);
        set_transient('supportivo_activation_redirect', true, 30);
    }
}
