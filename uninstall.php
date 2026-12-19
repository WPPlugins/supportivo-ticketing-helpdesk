<?php

/**
 * Runs when the plugin is deleted from wp-admin.
 *
 * By default tickets, users and settings are kept, so a reinstall or a move
 * between editions never loses data. Only with "Delete all data when the
 * plugin is deleted" turned on (Settings) is the data removed, and only when
 * the last edition is deleted (includes/class-uninstall.php). WordPress
 * prefers this file over any uninstall callback stored by an earlier version.
 */
defined('WP_UNINSTALL_PLUGIN') || exit;

if (is_file(__DIR__ . '/pro/uninstall.php')) {
    require __DIR__ . '/pro/uninstall.php';
}

require_once __DIR__ . '/includes/class-uninstall.php';
// This edition's folder (WP_UNINSTALL_PLUGIN names only the first plugin of a bulk delete).
Supportivo_Uninstall::run(__DIR__);
