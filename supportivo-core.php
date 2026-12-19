<?php
/**
 * Plugin Name: Supportivo Ticketing & Helpdesk Portal
 * Plugin URI: https://getsupportivo.com
 * Description: Core ticketing & chat system for Supportivo.
 * Version: 1.0.5
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Tested up to: 7.2
 * WC tested up to: 11.4
 * Author: Codiji
 * Author URI: https://codiji.com
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: supportivo-ticketing-helpdesk
 * Domain Path: /languages
 */

defined('ABSPATH') || exit;

// WooCommerce features this edition works with. Before the guard below, so that an active copy that does not run
// is not listed as incompatible either. WooCommerce ignores a feature it does not know.
add_action('before_woocommerce_init', static function (): void {
    if (!class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
        return;
    }
    $features = [
        'custom_order_tables', // High-performance order storage
        'cart_checkout_blocks',
        'hpos_datastore_caching',
        'product_instance_caching',
        'deferred_transactional_emails',
        'email_improvements',
    ];
    foreach ($features as $feature) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility($feature, __FILE__, true);
    }
});

// Stops here when the other edition of the plugin owns this request.
if (!require __DIR__ . '/includes/coexistence.php') {
    return;
}

/**
 * Plugin constants
 */
define('SUPPORTIVO_VERSION', '1.0.5');
define('SUPPORTIVO_FILE', __FILE__);
define('SUPPORTIVO_PATH', plugin_dir_path(__FILE__));
define('SUPPORTIVO_URL', plugin_dir_url(__FILE__));

/**
 * DEBUG MODE
 * TRUE  → development
 * FALSE → production
 */
define('SUPPORTIVO_DEBUG', false);

/**
 * Load main plugin class
 */
require_once SUPPORTIVO_PATH . 'includes/class-supportivo.php';

/**
 * Hooks
 */
register_activation_hook(__FILE__, ['Supportivo', 'activate']);

add_action('plugins_loaded', ['Supportivo', 'init']);