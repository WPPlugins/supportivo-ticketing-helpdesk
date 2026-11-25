<?php

/**
 * Runs when the plugin is deleted from wp-admin.
 *
 * Tickets, users and settings are deliberately kept, so a reinstall or a move
 * between editions never loses data. WordPress prefers this file over any
 * uninstall callback stored by an earlier version.
 */
defined('WP_UNINSTALL_PLUGIN') || exit;

if (is_file(__DIR__ . '/pro/uninstall.php')) {
    require __DIR__ . '/pro/uninstall.php';
}
