<?php
defined('ABSPATH') || exit;

/**
 * Backfills fallback content on an already-seeded Login page whose
 * post_content is still empty (sites seeded before this fallback existed).
 * Same versioned, idempotent upgrade-routine pattern as
 * Supportivo_Tickets_Schema::maybe_upgrade().
 */
class Supportivo_Login_Content_Migration
{
    const VERSION = 1;

    public static function maybe_upgrade(): void
    {
        $installed = (int) get_option('supportivo_login_content_migration_version', 0);

        if ($installed >= self::VERSION) {
            return;
        }

        // v0 → v1: fill empty Login page content with a theme-independent fallback
        if ($installed < 1) {
            self::fill_empty_login_content();
        }

        update_option('supportivo_login_content_migration_version', self::VERSION);
    }

    /**
     * Theme-independent fallback content for the Login page: a plain link
     * to WordPress's own login screen. Used both here (backfilling an
     * already-seeded empty page) and by Supportivo_Installer::seed_pages()
     * (giving a brand-new Login page real content from the start) — single
     * source of truth for "what the Login page says with no companion
     * theme active".
     */
    public static function default_content(): string
    {
        return '<p>' . sprintf(
            /* translators: %s: login URL */
            __('Please <a href="%s">log in</a>.', 'supportivo-ticketing-helpdesk'),
            esc_url(wp_login_url())
        ) . '</p>';
    }

    protected static function fill_empty_login_content(): void
    {
        $page_id = (int) get_option('supportivo_page_login');

        if (!$page_id) {
            return;
        }

        $page = get_post($page_id);

        if (!$page || $page->post_status !== 'publish') {
            return;
        }

        // Never touch a page that already has content — whether that's the
        // real [supportivo_login]-style shortcode from a companion theme
        // era, or content an admin edited by hand.
        if (trim($page->post_content) !== '') {
            return;
        }

        wp_update_post([
            'ID'           => $page_id,
            'post_content' => self::default_content(),
        ]);
    }
}
