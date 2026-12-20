<?php
/**
 * What deleting the plugin does with its data (uninstall.php only).
 *
 * Supportivo's scheduled events are always cleared (no code is left to run
 * them). Data: nothing, unless the site turned on "Delete all data when the plugin is
 * deleted" (supportivo_delete_data_on_uninstall). Then everything Supportivo
 * made on that site goes: its tables, options and transients, its user meta,
 * its scheduled events, its user roles, its folders in uploads; the portal
 * pages it made go to the trash (a page the site already had stays). WooCommerce products and orders stay (they
 * are the store's records), and so do the users themselves.
 *
 * While the other edition (free or Premium) is still installed nothing is
 * deleted: the data goes with the last one. On a multisite network each
 * site follows its own setting; user meta, shared by the whole network, goes
 * with the main site's setting.
 */
defined('ABSPATH') || exit;
defined('WP_UNINSTALL_PLUGIN') || exit;

// Both editions may be deleted in one request (bulk delete, WP-CLI): the
// class is declared once, whichever edition's copy comes first.
if (!class_exists('Supportivo_Uninstall', false)) :

class Supportivo_Uninstall
{
    const OPTION = 'supportivo_delete_data_on_uninstall';

    /** Folders in uploads that only Supportivo writes to. */
    const FOLDERS = ['supportivo', 'supportivo-files', 'supportivo-avatars'];

    /** User meta keys Supportivo writes (besides those starting with supportivo_). */
    const USER_META = ['dwsup_vat_number', 'dwsup_avatar_url', 'dwsup_avatar_path', '_supportivo_erase_again'];

    /**
     * The company name Supportivo's client pages write. Its key is not
     * Supportivo's own, so it goes only for Supportivo's clients and agents:
     * another plugin may keep a company for other users.
     */
    const COMPANY = 'company';

    const ROLES = ['supportivo_agent', 'supportivo_client'];

    /** @param string $deleting the folder of the edition being deleted */
    public static function run(string $deleting): void
    {
        if (self::other_edition_installed($deleting)) {
            return;
        }
        $sites = is_multisite() && function_exists('get_sites') ? get_sites(['fields' => 'ids', 'number' => 100000]) : [0];
        foreach ($sites as $site_id) {
            if ($site_id) {
                switch_to_blog((int) $site_id);
            }
            try {
                // No Supportivo code is left to run its scheduled events.
                self::clear_cron();
                if (get_option(self::OPTION) === '1') {
                    self::purge(!$site_id || is_main_site());
                }
            } catch (\Throwable $e) {
                // Never block the deletion of the plugin.
            }
            if ($site_id) {
                restore_current_blog();
            }
        }
    }

    /**
     * The other edition's files are still there: another plugin folder with a
     * supportivo-core.php of Supportivo. Read from the disk, not from the
     * plugins cache, which is stale when both are deleted in one request
     * (WordPress deletes each folder right after its uninstall).
     */
    protected static function other_edition_installed(string $deleting): bool
    {
        // Real paths: a plugin folder may be a symlink (__DIR__ is resolved, glob is not).
        $real = realpath($deleting);
        $own  = wp_normalize_path(untrailingslashit($real !== false ? $real : $deleting));
        foreach ((array) glob(WP_PLUGIN_DIR . '/*/supportivo-core.php') as $file) {
            $dir = realpath(dirname((string) $file));
            if ($file === '' || $dir === false || wp_normalize_path($dir) === $own || !is_file((string) $file)) {
                continue;
            }
            $head = get_file_data($file, ['name' => 'Plugin Name', 'domain' => 'Text Domain']);
            if (stripos((string) $head['name'], 'Supportivo') !== false || $head['domain'] === 'supportivo-ticketing-helpdesk') {
                return true;
            }
        }
        return false;
    }

    protected static function purge(bool $user_meta): void
    {
        global $wpdb;

        // Portal pages to the trash (their ids are in options, read first):
        // only pages Supportivo made. A page the site already had and the
        // setup adopted keeps its place, unless all it holds is a Supportivo
        // shortcode (pages made before 1.0.5 carry no mark).
        $page_ids = $wpdb->get_col("SELECT option_value FROM {$wpdb->options} WHERE option_name LIKE 'supportivo\\_page\\_%'"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $login_id = (int) get_option('supportivo_page_login');
        foreach ((array) $page_ids as $page_id) {
            $page = get_post((int) $page_id);
            if (!$page || $page->post_type !== 'page' || $page->post_status === 'trash') {
                continue;
            }
            // The shortcode alone, also inside a Shortcode block.
            $content = trim((string) preg_replace('/<!--\s*\/?wp:[^>]*-->/', '', (string) $page->post_content));
            $ours    = get_post_meta($page->ID, '_supportivo_created_page', true)
                || $content === ''
                || preg_match('/^\[supportivo_[a-z_]+\]$/', $content)
                // The Login page's own fallback text ("Please log in.", any language).
                || ((int) $page->ID === $login_id && preg_match('#^<p>[^<]*<a href="[^"]*wp-login\.php[^"]*">[^<]*</a>[^<]*</p>$#u', $content));
            if ($ours) {
                wp_trash_post((int) $page->ID);
            }
        }

        $company_of = $user_meta ? self::our_users() : []; // (read before the roles and tables go)

        // User roles: users keep their accounts; one left with no role gets
        // the site's default role.
        foreach (self::ROLES as $role) {
            foreach (get_users(['role' => $role, 'fields' => 'all']) as $user) {
                $user->remove_role($role);
                if (!$user->roles) {
                    $user->set_role((string) get_option('default_role', 'subscriber'));
                }
            }
            remove_role($role);
        }

        // Tables of this site ({prefix}supportivo_*).
        $like   = $wpdb->esc_like($wpdb->prefix . 'supportivo_') . '%';
        $tables = $wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $like)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        foreach ((array) $tables as $table) {
            $wpdb->query('DROP TABLE IF EXISTS `' . esc_sql($table) . '`'); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.SchemaChange -- the plugin's own tables, names from SHOW TABLES
        }

        // Options and transients (the setting itself goes too).
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE 'supportivo\\_%' OR option_name LIKE '\\_transient\\_supportivo\\_%' OR option_name LIKE '\\_transient\\_timeout\\_supportivo\\_%'"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        if (is_multisite() && $user_meta) {
            $wpdb->query("DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE '\\_site\\_transient\\_supportivo\\_%' OR meta_key LIKE '\\_site\\_transient\\_timeout\\_supportivo\\_%'"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
        wp_cache_flush();

        // User meta (one table for the whole network).
        if ($user_meta) {
            $keys = "'" . implode("','", array_map('esc_sql', self::USER_META)) . "'";
            $wpdb->query("DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE 'supportivo\\_%' OR meta_key IN ({$keys})"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed keys
            foreach (array_chunk($company_of, 500) as $ids) {
                $in = implode(',', array_map('intval', $ids));
                $wpdb->query("DELETE FROM {$wpdb->usermeta} WHERE meta_key = '" . self::COMPANY . "' AND user_id IN ({$in})"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- a fixed key and integers
            }
        }

        // Folders in uploads.
        $uploads = wp_upload_dir(null, false);
        $base    = isset($uploads['basedir']) ? wp_normalize_path((string) $uploads['basedir']) : '';
        if ($base !== '') {
            foreach (self::FOLDERS as $folder) {
                self::remove_folder(trailingslashit($base) . $folder, $base);
            }
        }
    }

    /**
     * Users Supportivo knows: its clients and agents (on any site of the
     * network), those with other Supportivo meta, and this site's ticket owners.
     *
     * @return int[]
     */
    protected static function our_users(): array
    {
        global $wpdb;

        $keys = "'" . implode("','", array_map('esc_sql', self::USER_META)) . "'";
        $ids  = $wpdb->get_col("SELECT DISTINCT user_id FROM {$wpdb->usermeta} WHERE meta_key LIKE 'supportivo\\_%' OR meta_key IN ({$keys}) OR (meta_key LIKE '%capabilities' AND meta_value LIKE '%\"supportivo\\_%')"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed keys
        foreach (['supportivo_tickets', 'supportivo_time_entries'] as $name) {
            $table = $wpdb->prefix . $name;
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                $ids = array_merge((array) $ids, (array) $wpdb->get_col('SELECT DISTINCT user_id FROM `' . esc_sql($table) . '`')); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- the plugin's own table
            }
        }
        return array_values(array_unique(array_filter(array_map('intval', (array) $ids))));
    }

    /** Every scheduled event of Supportivo, with any arguments. */
    protected static function clear_cron(): void
    {
        foreach ((array) _get_cron_array() as $hooks) {
            foreach (array_keys((array) $hooks) as $hook) {
                if (strpos((string) $hook, 'supportivo_') === 0) {
                    wp_unschedule_hook($hook);
                }
            }
        }
    }

    /** Deletes a folder inside uploads with what it holds; nothing outside $base. */
    protected static function remove_folder(string $dir, string $base): void
    {
        $dir = wp_normalize_path($dir);
        if (!is_dir($dir) || is_link($dir) || strpos($dir, trailingslashit($base)) !== 0) {
            return;
        }
        // Uninstall loads nothing else of the plugin.
        if (!class_exists('Supportivo_File_Provider_Local')) {
            require_once __DIR__ . '/files/interfaces/interface-file-provider.php';
            require_once __DIR__ . '/files/providers/class-local-file-provider.php';
        }
        Supportivo_File_Provider_Local::filesystem()->delete($dir, true, 'd');
    }
}

endif;
