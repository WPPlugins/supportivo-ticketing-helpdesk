<?php
defined('ABSPATH') || exit;

/**
 * Schema upgrades (safe, idempotent)
 * Runs on every load, but does NOTHING if up-to-date
 */
add_action('plugins_loaded', function () {

    if (!class_exists('Supportivo_Support_Hours_Schema')) {
        return;
    }

    if (!Supportivo_Support_Hours::enabled()) {
        return;
    }

    Supportivo_Support_Hours_Schema::maybe_upgrade();
});
