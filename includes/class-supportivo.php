<?php

defined( 'ABSPATH' ) || exit;
require_once SUPPORTIVO_PATH . 'includes/class-supportivo-licensing.php';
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
require_once SUPPORTIVO_PATH . 'includes/class-admin.php';
require_once SUPPORTIVO_PATH . 'includes/class-staff.php';
require_once SUPPORTIVO_PATH . 'includes/class-clients.php';
/**
 * Schema migrations
 */
require_once SUPPORTIVO_PATH . 'includes/class-tickets-schema.php';
require_once SUPPORTIVO_PATH . 'includes/class-login-content-migration.php';
/**
 * Business logic (data layer)
 */
require_once SUPPORTIVO_PATH . 'includes/class-tickets.php';
require_once SUPPORTIVO_PATH . 'includes/class-messages.php';
require_once SUPPORTIVO_PATH . 'includes/class-email-notifications.php';
/**
 * Auto-close inactive tickets (cron)
 */
require_once SUPPORTIVO_PATH . 'includes/cron/class-autoclose.php';
register_activation_hook( SUPPORTIVO_FILE, function () {
    if ( !wp_next_scheduled( 'supportivo_autoclose' ) ) {
        wp_schedule_event( time(), 'daily', 'supportivo_autoclose' );
    }
} );
register_deactivation_hook( SUPPORTIVO_FILE, function () {
    wp_clear_scheduled_hook( 'supportivo_autoclose' );
} );
add_action( 'supportivo_autoclose', ['Supportivo_Autoclose', 'run'] );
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
 * WooCommerce integration
 */
add_action( 'init', function () {
    if ( !class_exists( 'WooCommerce' ) ) {
        return;
    }
}, 20 );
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
require_once SUPPORTIVO_PATH . 'includes/class-dynamic-fields.php';
/**
 * Files module (providers + db layer + ajax)
 */
require_once SUPPORTIVO_PATH . 'includes/files/interfaces/interface-file-provider.php';
require_once SUPPORTIVO_PATH . 'includes/files/class-file-provider-registry.php';
require_once SUPPORTIVO_PATH . 'includes/files/class-file-provider-manager.php';
require_once SUPPORTIVO_PATH . 'includes/files/providers/class-local-file-provider.php';
require_once SUPPORTIVO_PATH . 'includes/files/class-supportivo-files.php';
require_once SUPPORTIVO_PATH . 'includes/files/class-supportivo-file-preview.php';
require_once SUPPORTIVO_PATH . 'includes/files/class-file-download.php';
require_once SUPPORTIVO_PATH . 'includes/ajax/class-files-ajax.php';
require_once SUPPORTIVO_PATH . 'includes/ajax/class-ticket-actions.php';
require_once SUPPORTIVO_PATH . 'includes/files/class-ticket-files.php';
/**
 * Runtime (frontend, ajax, post handlers)
 */
require_once SUPPORTIVO_PATH . 'includes/class-ajax.php';
require_once SUPPORTIVO_PATH . 'includes/class-post-handler.php';
require_once SUPPORTIVO_PATH . 'includes/class-post-create-ticket.php';
require_once SUPPORTIVO_PATH . 'includes/class-assets.php';
require_once SUPPORTIVO_PATH . 'includes/class-avatar.php';
class Supportivo {
    /**
     * Fired on plugins_loaded
     */
    public static function init() {
        // Translations: no load_plugin_textdomain() call — wp.org-hosted
        // plugins get their translations loaded automatically by WordPress
        // core based on the Text Domain header, and an explicit call here
        // is both redundant and flagged by plugin review.
        // Routing / Canonical fixes
        Supportivo_Routing::init();
        // Settings/Admin/Logs
        Supportivo_Settings::init();
        Supportivo_Admin::init();
        Supportivo_Logs::init();
        // Staff Management
        //
        // Always wire up init() (admin_post hooks + role registration),
        // regardless of module toggle or tier: the CSV import/export/remove
        // handlers already gate their real logic behind
        // can_use_premium_code__premium_only() internally (with a clear
        // "requires PRO" wp_die). Gating registration itself here as well
        // meant a free-tier admin POSTing to those endpoints never reached
        // that message at all — WordPress's own admin-post.php returns a
        // blank wp_die('', 400) when no handler is registered for the
        // action, before our code runs. The Staff submenu's visibility
        // (module toggle + tier) is still independently enforced in
        // class-admin.php, so this doesn't expose anything new — it just
        // lets the handler-level check be the one that actually fires.
        Supportivo_Staff::init();
        // Client Portal Access
        //
        // Registers the 'supportivo_client' role (read-only, same minimal
        // pattern as 'supportivo_agent'). Always wired up, no premium gate —
        // this is base functionality of the portal, not a PRO add-on.
        Supportivo_Clients::init();
        // Files: providers + ajax + ticket attachments hook
        Supportivo_File_Provider_Manager::init();
        Supportivo_Files_Ajax::init();
        Supportivo_Ticket_Files::init();
        Supportivo_File_Preview::init();
        Supportivo_File_Download::init();
        // Support Hours schema upgrade (safe & idempotent)
        Supportivo_Support_Hours_Schema::maybe_upgrade();
        // Tickets schema upgrade (safe & idempotent)
        Supportivo_Tickets_Schema::maybe_upgrade();
        // Login page content backfill (safe & idempotent) — fills an
        // already-seeded but still-empty Login page with fallback content
        Supportivo_Login_Content_Migration::maybe_upgrade();
        // Runtime
        Supportivo_Ajax::init();
        Supportivo_Post_Handler::init();
        Supportivo_Post_Create_Ticket::init();
        Supportivo_Assets::init();
        Supportivo_Avatar::init();
        // Shortcodes / Render flags
        Supportivo_Shortcodes::init();
        Supportivo_Dynamic_Fields::init();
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
    private static function register_filters() {
        add_filter( 'supportivo_tickets_per_page', function ( $default ) {
            return (int) Supportivo_Settings::get( 'tickets_per_page' );
        } );
        add_filter( 'supportivo_messages_per_page', function ( $default ) {
            return (int) Supportivo_Settings::get( 'messages_per_page' );
        } );
    }

    /**
     * Plugin activation
     */
    public static function activate() {
        Supportivo_Installer::install();
        set_transient( 'supportivo_activated', true, 30 );
    }

    /**
     * Plugin uninstall
     */
    public static function uninstall() {
        Supportivo_Installer::uninstall();
    }

}
