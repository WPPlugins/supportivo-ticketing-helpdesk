<?php
defined('ABSPATH') || exit;

/**
 * One-time removal of what the previous licensing SDK (Freemius) left behind.
 *
 * Most of its options are shared by every plugin on the site that uses the
 * same SDK, so they are deleted only when no other such plugin exists.
 */
class Supportivo_Legacy_Data_Cleanup
{
    private const DONE_OPTION = 'supportivo_legacy_sdk_cleanup_done';
    private const SLUG        = 'supportivo-core';
    private const MODULE_ID   = 33946;
    private const FOLDERS     = ['supportivo-core', 'supportivo-core-premium', 'supportivo-ticketing-helpdesk'];
    private const SHARED      = ['fs_accounts', 'fs_active_plugins', 'fs_options', 'fs_api_cache', 'fs_gdpr', 'fs_clone_management', 'fs_debug_mode'];

    public static function maybe_run(): void
    {
        if (get_option(self::DONE_OPTION) === '1') {
            return;
        }

        wp_clear_scheduled_hook('fs_data_sync_' . self::SLUG);
        wp_clear_scheduled_hook('fs_install_sync_' . self::SLUG);
        delete_option('fs_cache_' . self::MODULE_ID);
        delete_option('supportivo_premium_wizard_prompted');
        self::forget_uninstall_callback();

        if (!self::site_uses_sdk_elsewhere()) {
            foreach (self::SHARED as $option) {
                delete_option($option);
                if (is_multisite()) {
                    delete_site_option($option);
                }
            }
        }

        update_option(self::DONE_OPTION, '1', false);
    }

    private static function forget_uninstall_callback(): void
    {
        $callbacks = (array) get_option('uninstall_plugins', []);
        $basename  = plugin_basename(SUPPORTIVO_FILE);

        if (isset($callbacks[$basename])) {
            unset($callbacks[$basename]);
            update_option('uninstall_plugins', $callbacks);
        }
    }

    private static function site_uses_sdk_elsewhere(): bool
    {
        if (class_exists('Freemius', false)) {
            return true;
        }

        $accounts = [get_option('fs_accounts')];
        $sdks     = [get_option('fs_active_plugins')];
        if (is_multisite()) {
            $accounts[] = get_site_option('fs_accounts');
            $sdks[]     = get_site_option('fs_active_plugins');
        }

        foreach ($accounts as $account) {
            foreach (['plugins', 'themes'] as $type) {
                if (is_array($account) && !empty($account[$type]) && is_array($account[$type])) {
                    if (array_diff(array_keys($account[$type]), [self::SLUG])) {
                        return true;
                    }
                }
            }
        }

        foreach ($sdks as $sdk) {
            if (is_object($sdk) && !empty($sdk->plugins)) {
                foreach (array_keys((array) $sdk->plugins) as $path) {
                    if (!in_array(strtok($path, '/'), self::FOLDERS, true)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }
}
