<?php
defined('ABSPATH') || exit;

/**
 * Decides whether this copy of the plugin may load, so the free and premium
 * packages never declare the same classes in one request.
 *
 * Included before anything else is defined. It must stay free of named
 * functions and classes, which PHP would declare even when this copy stops.
 */

$supportivo_pro_guard = dirname(__DIR__) . '/pro/coexistence.php';

if (is_file($supportivo_pro_guard)) {
    return require $supportivo_pro_guard;
}

unset($supportivo_pro_guard);

return (static function (): bool {
    $main_file = '/supportivo-core.php';
    $self      = basename(dirname(__DIR__)) . $main_file;
    $premium   = defined('SUPPORTIVO_VERSION');

    $active = (array) get_option('active_plugins', []);
    if (is_multisite()) {
        $active = array_merge($active, array_keys((array) get_site_option('active_sitewide_plugins', [])));
    }

    foreach ($active as $plugin) {
        if ($plugin === $self || substr((string) $plugin, -strlen($main_file)) !== $main_file) {
            continue;
        }

        $folder = dirname($plugin);
        if ($folder === 'supportivo-core-premium' || is_file(WP_PLUGIN_DIR . '/' . $folder . '/pro/bootstrap.php')) {
            $premium = true;
            break;
        }
    }

    if (!$premium) {
        return true;
    }

    $notice = static function (): void {
        if (!current_user_can('activate_plugins')) {
            return;
        }

        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if ($screen && !in_array($screen->id, ['plugins', 'plugins-network', 'dashboard', 'dashboard-network'], true)) {
            return;
        }

        printf(
            '<div class="notice notice-info"><p>%s</p></div>',
            esc_html__('Supportivo Premium is active, so the free version is not running.', 'supportivo-ticketing-helpdesk')
        );
    };

    add_action('admin_notices', $notice);
    add_action('network_admin_notices', $notice);

    return false;
})();
