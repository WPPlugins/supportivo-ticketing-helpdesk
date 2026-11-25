<?php
defined('ABSPATH') || exit;

/**
 * The single place that decides which edition is running.
 *
 * The premium package ships a pro/ folder and the free package does not.
 * The pro/ folder decides through the supportivo_premium_active filter
 * whether its features are switched on.
 */

define('SUPPORTIVO_UPGRADE_URL', 'https://getsupportivo.com');

function supportivo_has_pro_package(): bool
{
    static $has_pro = null;

    if ($has_pro === null) {
        $has_pro = is_readable(SUPPORTIVO_PATH . 'pro/bootstrap.php');
    }

    return $has_pro;
}

/**
 * True when the premium package is installed and its features are switched on.
 */
function supportivo_is_pro(): bool
{
    return supportivo_has_pro_package() && (bool) apply_filters('supportivo_premium_active', false);
}

function supportivo_upgrade_url(): string
{
    return (string) apply_filters('supportivo_upgrade_url', SUPPORTIVO_UPGRADE_URL);
}

/**
 * Print a settings control supplied by pro/, or the upgrade link when absent.
 */
function supportivo_render_pro_field(string $key): void
{
    if (has_action("supportivo_settings_field_{$key}")) {
        do_action("supportivo_settings_field_{$key}");
        return;
    }

    printf(
        '<a href="%s" class="spv-upgrade-btn" target="_blank">%s</a>',
        esc_url(supportivo_upgrade_url()),
        esc_html__('Upgrade to PRO', 'supportivo-ticketing-helpdesk')
    );
}

function supportivo_load_pro(): void
{
    if (!supportivo_has_pro_package()) {
        add_action('admin_init', 'supportivo_remember_free_edition');
        return;
    }

    require_once SUPPORTIVO_PATH . 'pro/bootstrap.php';
}

/**
 * Lets a later move to premium know this site ran the free edition.
 */
function supportivo_remember_free_edition(): void
{
    if (get_option('supportivo_last_edition') !== 'free') {
        update_option('supportivo_last_edition', 'free');
    }
}
