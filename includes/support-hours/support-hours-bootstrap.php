<?php

defined( 'ABSPATH' ) || exit;
/**
 * Schema upgrades (safe, idempotent)
 * Runs on every load, but does NOTHING if up-to-date
 */
add_action( 'plugins_loaded', function () {
    if ( !class_exists( 'Supportivo_Support_Hours_Schema' ) ) {
        return;
    }
    if ( !Supportivo_Support_Hours::enabled() ) {
        return;
    }
    Supportivo_Support_Hours_Schema::maybe_upgrade();
} );
/**
 * Schedule expiry cron (ONCE on activation) — Hours Expiry is Premium only;
 * no point scheduling an hourly cron on a free-tier site for a hook nothing
 * will ever be registered on (see the require_once/add_action guard below).
 */
register_activation_hook( SUPPORTIVO_FILE, function () {
    return;
    if ( !Supportivo_Support_Hours::enabled() ) {
        return;
    }
    if ( !wp_next_scheduled( 'supportivo_expire_minutes' ) ) {
        wp_schedule_event( time(), 'hourly', 'supportivo_expire_minutes' );
    }
} );
/**
 * Clear cron on deactivation — unconditional and harmless even if the hook
 * was never scheduled (e.g. free tier, or downgraded after being Premium).
 */
register_deactivation_hook( SUPPORTIVO_FILE, function () {
    wp_clear_scheduled_hook( 'supportivo_expire_minutes' );
} );