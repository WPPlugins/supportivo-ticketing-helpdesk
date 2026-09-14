<?php

defined( 'ABSPATH' ) || exit;
if ( !function_exists( 'supportivo_fs' ) ) {
    function supportivo_fs() {
        global $supportivo_fs;
        if ( !isset( $supportivo_fs ) ) {
            require_once SUPPORTIVO_PATH . 'vendor/freemius/start.php';
            $supportivo_fs = fs_dynamic_init( array(
                'id'                             => '33946',
                'slug'                           => 'supportivo-core',
                'type'                           => 'plugin',
                'public_key'                     => 'pk_b385a2e284eb041da7a122396a4cf',
                'is_premium'                     => false,
                'has_addons'                     => false,
                'has_paid_plans'                 => true,
                'is_org_compliant'               => true,
                'bundle_license_auto_activation' => true,
                'trial'                          => array(
                    'days'               => 30,
                    'is_require_payment' => false,
                ),
                'menu'                           => array(
                    'slug'       => 'supportivo',
                    'first-path' => 'admin.php?page=supportivo-setup',
                    'account'    => false,
                    'support'    => false,
                ),
                'is_live'                        => true,
            ) );
        }
        return $supportivo_fs;
    }

    supportivo_fs();
    do_action( 'supportivo_fs_loaded' );
    // Default to EUR on the pricing/plans page — primary audience is
    // Greece/Europe, USD is Freemius's own default.
    supportivo_fs()->add_filter( 'default_currency', function () {
        return 'eur';
    } );
    // Uninstall logic via Freemius hook (replaces uninstall.php)
    supportivo_fs()->add_action( 'after_uninstall', 'supportivo_fs_uninstall_cleanup' );
    function supportivo_fs_uninstall_cleanup() {
        // Future: delete plugin data if user chose to remove on uninstall
        // global $wpdb;
        // delete_option('supportivo_settings');
        // $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}supportivo_tickets");
    }

    // Fires only on a genuine free->premium code-type switch (Freemius
    // compares its own stored prev_is_premium against the current
    // package before calling this — never on a plain
    // activation/deactivation/reactivation of the same package). Send
    // the user back through the setup wizard so the newly-unlocked PRO
    // steps show up; every step already pre-fills from the options the
    // free version saved, so nothing gets reset.
    supportivo_fs()->add_action( 'after_premium_version_activation', 'supportivo_redirect_to_wizard_after_premium_activation' );
    function supportivo_redirect_to_wizard_after_premium_activation() {
        // Freemius can fire this action a second time, minutes after the
        // first, for the same transition (observed in testing — e.g.
        // triggered from a background/connect-account request rather than
        // the live admin page) — potentially AFTER the user already
        // finished the wizard. Without this guard, that late re-fire
        // unconditionally reset supportivo_setup_completed back to "no",
        // silently bringing back the "setup incomplete" notice on an
        // already-finished setup. Only ever act on this once per transition.
        if ( get_option( 'supportivo_premium_wizard_prompted' ) === 'yes' ) {
            return;
        }
        update_option( 'supportivo_premium_wizard_prompted', 'yes' );
        // The wizard's own step_url() (step-to-step navigation inside the
        // wizard) does not carry the "force" query arg forward, so relying
        // on ?force=1 alone only bypasses the bounce-to-settings check on
        // the very first step — clicking "Continue" past welcome loses it
        // and the wizard kicks the user out to Settings. Reset the same
        // options a fresh install sets (class-installer.php) instead, so
        // every step's own render() sees "not completed" and the wizard's
        // unmodified internal navigation works the whole way through.
        update_option( 'supportivo_setup_completed', 'no' );
        update_option( 'supportivo_needs_setup', 'yes' );
        // Redirecting only makes sense for a live admin page request — a
        // cron run or background AJAX call has no browser to send a
        // Location header to, and calling wp_safe_redirect() there is a
        // harmless no-op, so skip it for clarity.
        if ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() || wp_doing_ajax() || !is_admin() ) {
            return;
        }
        wp_safe_redirect( admin_url( 'admin.php?page=supportivo-setup&force=1' ) );
        // Deliberately no exit here — do_action('after_premium_version_activation')
        // and the prev_is_premium storage update both happen inside the SAME
        // Freemius _plugin_code_type_changed() call, with the storage update
        // running AFTER this action fires. Exiting here would skip that
        // update, so every future page load would see the same false->true
        // mismatch and re-fire this redirect forever. The browser honors the
        // Location header and navigates away before any further output matters.
    }

}
function supportivo_is_pro() : bool {
    return function_exists( 'supportivo_fs' ) && supportivo_fs()->can_use_premium_code();
}
