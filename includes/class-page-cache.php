<?php
defined('ABSPATH') || exit;

/**
 * Portal pages are never kept by page caches.
 *
 * Every portal page shows the visitor's own tickets, files, hours or login
 * state, and changes with every reply. A page cache would show an old copy:
 * LiteSpeed Cache, for example, keeps pages of logged-in users for 30
 * minutes by default ("Cache Logged-in Users"), so a client did not see the
 * reply just sent, a new ticket or the support team's answer. So on a
 * portal page (or any page where a portal section is shown):
 *  - DONOTCACHEPAGE is defined (read by most WordPress page caches:
 *    LiteSpeed Cache, WP Rocket, W3 Total Cache, WP Super Cache, ...);
 *  - LiteSpeed Cache is told directly (litespeed_control_set_nocache);
 *  - no-cache headers are sent, also to visitors who are not logged in,
 *    so a browser or a proxy does not keep the page either, whatever the
 *    server's default expiry rules (e.g. ExpiresDefault in .htaccess).
 */
class Supportivo_Page_Cache
{
    /** The portal pages (keys of the supportivo_page_* options). */
    const PAGES = ['dashboard', 'tickets', 'ticket', 'files', 'support-hours', 'profile', 'login'];

    public static function init(): void
    {
        add_action('template_redirect', [__CLASS__, 'on_page'], 0);
    }

    /**
     * A portal page (the page stored for it, or a page whose text holds its
     * shortcode; not just any page titled "Login" or "Dashboard"): no page
     * cache and no-cache headers, before any output.
     */
    public static function on_page(): void
    {
        if (is_admin() || !is_singular()) {
            return;
        }
        foreach ((array) apply_filters('supportivo_no_cache_pages', self::PAGES) as $key) {
            if (Supportivo_Assets::is_portal_page((string) $key, false)) {
                self::no_cache();
                return;
            }
        }
    }

    /**
     * Marks this response as not cacheable. Also called when a portal
     * section is rendered on any other page (a template part, a widget):
     * the headers are then sent only if nothing was sent yet.
     */
    public static function no_cache(): void
    {
        if (!defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true);
        }
        /** LiteSpeed Cache: this page is not cached. */
        do_action('litespeed_control_set_nocache', 'Supportivo portal page');
        if (!headers_sent()) {
            nocache_headers();
        }
    }
}
