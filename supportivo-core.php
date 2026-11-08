<?php
/**
 * Plugin Name: Supportivo Ticketing & Helpdesk Portal
 * Plugin URI: https://getsupportivo.com
 * Description: Core ticketing & chat system for Supportivo.
 * Version: 1.0.3
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Tested up to: 7.0
 * Author: Codiji
 * Author URI: https://codiji.com
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: supportivo-ticketing-helpdesk
 * Domain Path: /languages
 */

defined('ABSPATH') || exit;

// Stops here when the other edition of the plugin owns this request.
if (!require __DIR__ . '/includes/coexistence.php') {
    return;
}

/**
 * Plugin constants
 */
define('SUPPORTIVO_VERSION', '1.0.3');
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