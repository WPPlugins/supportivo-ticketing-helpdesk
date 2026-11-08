<?php
defined('ABSPATH') || exit;

/**
 * The single place that decides which edition is running.
 *
 * The premium package ships a pro/ folder and the free package does not.
 */

define('SUPPORTIVO_UPGRADE_URL', 'https://getsupportivo.com');

function supportivo_is_pro(): bool
{
    static $is_pro = null;

    if ($is_pro === null) {
        $is_pro = is_readable(SUPPORTIVO_PATH . 'pro/bootstrap.php');
    }

    return $is_pro;
}

function supportivo_upgrade_url(): string
{
    return SUPPORTIVO_UPGRADE_URL;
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
    if (!supportivo_is_pro()) {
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
