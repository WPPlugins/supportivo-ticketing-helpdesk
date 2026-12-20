<?php
defined('ABSPATH') || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom tables (no WP_Query/post-type equivalent); data changes on every write, not a caching candidate
class Supportivo_Installer
{

    public static function install()
    {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();

        /**
         * ======================================================
         * EXISTING TABLES (ΔΕΝ ΑΛΛΑΖΟΥΝ)
         * ======================================================
         */

        // Supportivo tickets table
        $tickets_table = $wpdb->prefix . 'supportivo_tickets';
        $sql_tickets = "CREATE TABLE $tickets_table (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            title VARCHAR(255) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'open',
            created_at DATETIME NOT NULL,
            updated_at DATETIME NULL,
            PRIMARY KEY (id),
            KEY user_id (user_id),
            KEY updated_at (updated_at)
        ) $charset;";

        // Supportivo messages table
        $messages_table = $wpdb->prefix . 'supportivo_messages';
        $sql_messages = "CREATE TABLE $messages_table (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            ticket_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            message TEXT NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY ticket_id (ticket_id),
            KEY user_id (user_id)
        ) $charset;";

        // Logs table
        $logs_table = $wpdb->prefix . 'supportivo_logs';
        $sql_logs = "CREATE TABLE $logs_table (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            level VARCHAR(20) NOT NULL,
            message TEXT NOT NULL,
            context LONGTEXT NULL,
            source VARCHAR(50) DEFAULT 'system',
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY level (level),
            KEY created_at (created_at)
        ) $charset;";

        /**
         * ======================================================
         * NEW TABLES (ΠΡΟΣΘΗΚΗ – ΧΩΡΙΣ BREAKING CHANGES)
         * ======================================================
         */

        // Domains per user (multi-domain support)
        $domains_table = $wpdb->prefix . 'supportivo_domains';
        $sql_domains = "CREATE TABLE $domains_table (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            domain VARCHAR(255) NOT NULL,
            is_primary TINYINT(1) DEFAULT 0,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY user_id (user_id),
            KEY domain (domain)
        ) $charset;";

        // Standalone files (NO wp_media)
        $files_table = $wpdb->prefix . 'supportivo_files';
        $sql_files = "CREATE TABLE $files_table (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            owner_user_id BIGINT UNSIGNED NOT NULL,
            uploaded_by BIGINT UNSIGNED NOT NULL,
            original_name VARCHAR(255) NOT NULL,
            stored_name VARCHAR(255) NOT NULL,
            mime_type VARCHAR(100) NOT NULL,
            file_size BIGINT UNSIGNED NOT NULL,
            storage_driver VARCHAR(50) DEFAULT 'local',
            storage_path TEXT NOT NULL,
            visibility VARCHAR(20) DEFAULT 'private',
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY owner_user_id (owner_user_id),
            KEY uploaded_by (uploaded_by),
            KEY created_at (created_at)
        ) $charset;";

        // Polymorphic file relations (ticket / message / time / export / none)
        $file_links_table = $wpdb->prefix . 'supportivo_file_links';
        $sql_file_links = "CREATE TABLE $file_links_table (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            file_id BIGINT UNSIGNED NOT NULL,
            object_type VARCHAR(50) NOT NULL,
            object_id BIGINT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY file_id (file_id),
            KEY object_lookup (object_type, object_id)
        ) $charset;";

        // Flexible ticket metadata (category, SLA, domain, etc)
        $ticket_meta_table = $wpdb->prefix . 'supportivo_ticket_meta';
        $sql_ticket_meta = "CREATE TABLE $ticket_meta_table (
            ticket_id BIGINT UNSIGNED NOT NULL,
            meta_key VARCHAR(100) NOT NULL,
            meta_value LONGTEXT NULL,
            PRIMARY KEY (ticket_id, meta_key),
            KEY meta_key (meta_key)
        ) $charset;";

        // Time tracking (support packages, billing, stats)
        $time_entries_table = $wpdb->prefix . 'supportivo_time_entries';
        $sql_time_entries = "CREATE TABLE $time_entries_table (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            ticket_id BIGINT UNSIGNED NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            minutes INT NOT NULL DEFAULT 0,
            source VARCHAR(50) NOT NULL DEFAULT '',
            note TEXT NULL,
            created_at DATETIME NOT NULL,
            expires_at DATETIME NULL,
            expired TINYINT(1) NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            KEY ticket_id (ticket_id),
            KEY user_id (user_id),
            KEY expires_at (expires_at)
        ) $charset;";

        /**
         * ======================================================
         * RUN MIGRATIONS
         * ======================================================
         */

        dbDelta($sql_tickets);
        dbDelta($sql_messages);
        dbDelta($sql_logs);

        dbDelta($sql_domains);
        dbDelta($sql_files);
        dbDelta($sql_file_links);
        dbDelta($sql_ticket_meta);
        dbDelta($sql_time_entries);

        // Migration: add missing columns to existing installations
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
        $existing_columns = $wpdb->get_col("DESCRIBE {$time_entries_table}", 0);

        if (!in_array('source', $existing_columns)) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.SchemaChange -- table name is internal; one-time activation-time schema migration, no user input
            $wpdb->query("ALTER TABLE {$time_entries_table} ADD COLUMN `source` VARCHAR(50) NOT NULL DEFAULT '' AFTER `minutes`");
        }
        if (!in_array('expires_at', $existing_columns)) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.SchemaChange -- table name is internal; one-time activation-time schema migration, no user input
            $wpdb->query("ALTER TABLE {$time_entries_table} ADD COLUMN `expires_at` DATETIME NULL AFTER `created_at`");
        }
        if (!in_array('expired', $existing_columns)) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.SchemaChange -- table name is internal; one-time activation-time schema migration, no user input
            $wpdb->query("ALTER TABLE {$time_entries_table} ADD COLUMN `expired` TINYINT(1) NOT NULL DEFAULT 0 AFTER `expires_at`");
        }
        // minutes must be signed (deductions are negative). SHOW COLUMNS reads
        // this site's own table and its full type ("int unsigned"; DATA_TYPE
        // in INFORMATION_SCHEMA is only "int", so that check never matched).
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
        $minutes_col = $wpdb->get_row("SHOW COLUMNS FROM {$time_entries_table} LIKE 'minutes'");
        if ($minutes_col && !empty($minutes_col->Type) && stripos($minutes_col->Type, 'unsigned') !== false) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.SchemaChange -- table name is internal; one-time activation-time schema migration, no user input
            $wpdb->query("ALTER TABLE {$time_entries_table} MODIFY COLUMN `minutes` INT NOT NULL DEFAULT 0");
        }

        do_action('supportivo_install_tables', $charset);

        // Statistics: events table and the ledger's 1.0.5 columns.
        if (class_exists('Supportivo_Stats_Schema')) {
            Supportivo_Stats_Schema::install();
        }

        /**
         * ======================================================
         * DEFAULT OPTIONS
         * ======================================================
         */

        add_option('supportivo_debug_enabled', false);

        // File Manager on by default, as in the Setup Wizard. add_option() never
        // changes a value that already exists (a site that switched it off).
        add_option('supportivo_files_enabled', 1);
        add_option('supportivo_files_max_size_mb', 20);

        // Setup wizard options — set on first install only
        if (get_option('supportivo_setup_completed') !== 'yes') {
            update_option('supportivo_needs_setup', 'yes');
            update_option('supportivo_setup_completed', 'no');
        }
        add_option('supportivo_debug_level', 'error');

        // Blocks direct web access to the file storage folder.
        if (class_exists('Supportivo_File_Provider_Local') && get_option('supportivo_files_enabled')) {
            Supportivo_File_Provider_Local::protect_storage();
        }

        // Pages that never existed are made (first install). A page the admin
        // trashed, drafted or deleted stays so: only the wizard's Finish
        // makes the portal pages again.
        self::seed_pages([], false);

        do_action('supportivo_after_install');

        Supportivo_Debug::log(
            'Installer ran – supportivo tables checked/created',
            [],
            'info',
            'installer'
        );
    }

    /**
     * Ticket texts of 1.0.4 and earlier, shown as typed. Where a "<" had no ">"
     * after it, WordPress stored what followed as HTML (&amp; &quot; &#039;),
     * and a long field (textarea) was stored as HTML all through
     * (wp_kses_post: &amp; &lt; &gt;, and tags it allows); now only each "<"
     * is (supportivo_ticket_text()). Made the same once, up to the last text
     * there was at the start: a range of ids at a time, each range once, by
     * one request at a time, going on where it stopped.
     */
    public static function convert_old_texts(): void
    {
        global $wpdb;
        $p    = $wpdb->prefix . 'supportivo_';
        $lock = 'supportivo_old_texts_lock';
        if (!add_option($lock, time(), '', 'no')) {
            if ((int) get_option($lock) > time() - 2 * MINUTE_IN_SECONDS) {
                return; // another request does it
            }
            update_option($lock, time(), false);
        }
        $tables = ['tickets' => ['id', 'title', 5000], 'messages' => ['id', 'message', 5000], 'ticket_meta' => ['ticket_id', 'meta_value', 1000]];
        $state  = get_option('supportivo_old_texts');
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery -- table and column names are constants of this method; a one-time conversion
        if (!is_array($state)) {
            $state = [];
            foreach ($tables as $table => [$id]) {
                if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($p . $table))) !== $p . $table) {
                    delete_option($lock);
                    return; // not installed yet
                }
                $state[$table] = [0, (int) $wpdb->get_var("SELECT MAX({$id}) FROM {$p}{$table}")];
            }
            $long = [];
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($p . 'template_fields'))) === $p . 'template_fields') {
                $long = array_map('intval', (array) $wpdb->get_col("SELECT id FROM {$p}template_fields WHERE field_type = 'textarea'"));
            }
            $state['long'] = $long;
            update_option('supportivo_old_texts', $state, false);
        }
        $long  = array_flip(array_map(static function ($id) { return 'field_' . $id; }, (array) ($state['long'] ?? [])));
        $start = microtime(true);
        $left  = false;
        foreach ($tables as $table => [$id, $column, $step]) {
            while ($state[$table][0] < $state[$table][1] && microtime(true) - $start < 1) {
                [$from, $to] = $state[$table];
                $until = min($to, $from + $step);
                $meta  = $table === 'ticket_meta';
                // Table and column names come from the fixed list above, never from input.
                if ($meta) {
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table and column names from the fixed list above
                    $rows = $wpdb->get_results($wpdb->prepare("SELECT {$id} AS id, {$column} AS text, meta_key FROM {$p}{$table} WHERE {$id} > %d AND {$id} <= %d AND meta_key LIKE %s AND ({$column} LIKE %s OR {$column} LIKE %s)", $from, $until, $wpdb->esc_like('field_') . '%', '%' . $wpdb->esc_like('&lt;') . '%', '%' . $wpdb->esc_like('&') . '%'));
                } else {
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table and column names from the fixed list above
                    $rows = $wpdb->get_results($wpdb->prepare("SELECT {$id} AS id, {$column} AS text FROM {$p}{$table} WHERE {$id} > %d AND {$id} <= %d AND {$column} LIKE %s AND {$column} LIKE %s", $from, $until, '%' . $wpdb->esc_like('&lt;') . '%', '%' . $wpdb->esc_like('&') . '%'));
                }
                $ok = $wpdb->last_error === '';
                foreach ((array) $rows as $row) {
                    $text = (string) $row->text;
                    if ($meta && isset($long[$row->meta_key])) {
                        $new = self::old_long_text($text);
                    } elseif (strpos($text, '&lt;') !== false) {
                        $new = self::old_text($text);
                    } else {
                        continue;
                    }
                    $at = $meta ? ['ticket_id' => $row->id, 'meta_key' => $row->meta_key] : ['id' => $row->id]; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one ticket's row
                    $ok = ($new === $text || $wpdb->update($p . $table, [$column => $new], $at) !== false) && $ok;
                }
                if (!$ok) {
                    set_transient('supportivo_old_texts_wait', 1, 5 * MINUTE_IN_SECONDS); // this range again later
                    break;
                }
                $state[$table][0] = $until;
            }
            $left = $left || $state[$table][0] < $state[$table][1];
        }
        // phpcs:enable
        update_option('supportivo_old_texts', $left ? $state : 'done', false);
        delete_option($lock);
    }

    /** A title, message or one-line field of convert_old_texts(): the signs after its first "<" as they were typed. */
    public static function old_text(string $text): string
    {
        $at = strpos($text, '&lt;');
        return $at === false ? $text : substr($text, 0, $at) . preg_replace(['/&quot;/', '/&#039;/', '/&amp;(?!lt;)/'], ['"', "'", '&'], substr($text, $at));
    }

    /** A long field of convert_old_texts(), stored as HTML: as typed, with each "<" as "&lt;". */
    public static function old_long_text(string $text): string
    {
        return str_replace('<', '&lt;', strtr($text, ['&lt;' => '<', '&gt;' => '>', '&amp;' => '&']));
    }

    /**
     * ======================================================
     * SEED PORTAL PAGES (runs on activation, idempotent)
     * Same pattern as WooCommerce page installer.
     * ======================================================
     */
    /**
     * @param string[] $only     Page keys to seed (all when empty).
     * @param bool     $recreate false: a page Supportivo already made (its option
     *                           is set) that is no longer published is left as the
     *                           admin left it (activation, upgrade); true: it is
     *                           made again (the wizard's Finish).
     */
    public static function seed_pages(array $only = [], bool $recreate = true): void
    {
        // In the language of the site, not of the admin who installs.
        $switched = switch_to_locale(get_locale());

        $pages = [
            'login' => [
                'title'     => __('Login', 'supportivo-ticketing-helpdesk'),
                'slug'      => 'login',
                'template'  => 'page-login.php',
                'option'    => 'supportivo_page_login',
                // Theme-independent fallback (plain link to wp-login.php) —
                // never leaves this page fully empty, even without the
                // companion theme's page-login.php template. See
                // Supportivo_Login_Content_Migration::default_content(),
                // the single source of truth for this string (also used to
                // backfill already-seeded, still-empty Login pages).
                'shortcode' => class_exists('Supportivo_Login_Content_Migration')
                    ? Supportivo_Login_Content_Migration::default_content()
                    : '',
            ],
            'dashboard' => [
                'title'     => __('Dashboard', 'supportivo-ticketing-helpdesk'),
                'slug'      => 'dashboard',
                'template'  => 'page-dashboard.php',
                'option'    => 'supportivo_page_dashboard',
                'shortcode' => '[supportivo_dashboard]',
            ],
            'tickets' => [
                'title'     => __('Tickets', 'supportivo-ticketing-helpdesk'),
                'slug'      => 'tickets',
                'template'  => 'page-tickets.php',
                'option'    => 'supportivo_page_tickets',
                'shortcode' => '[supportivo_tickets]',
            ],
            'ticket' => [
                'title'     => __('Ticket', 'supportivo-ticketing-helpdesk'),
                'slug'      => 'ticket',
                'template'  => 'page-ticket.php',
                'option'    => 'supportivo_page_ticket',
                'shortcode' => '[supportivo_ticket]',
            ],
            'files' => [
                'title'     => __('My Files', 'supportivo-ticketing-helpdesk'),
                'slug'      => 'files',
                'template'  => 'page-files.php',
                'option'    => 'supportivo_page_files',
                'shortcode' => '[supportivo_files]',
            ],
            'support-hours' => [
                'title'     => __('Support Hours', 'supportivo-ticketing-helpdesk'),
                'slug'      => 'support-hours',
                'template'  => 'page-support-hours.php',
                'option'    => 'supportivo_page_support_hours',
                'shortcode' => '[supportivo_support_hours]',
                'requires'  => [],
            ],
            'profile' => [
                'title'     => __('My Profile', 'supportivo-ticketing-helpdesk'),
                'slug'      => 'profile',
                'template'  => 'page-profile.php',
                'option'    => 'supportivo_page_profile',
                'shortcode' => '[supportivo_profile]',
            ],
        ];

        $pages = apply_filters('supportivo_portal_pages', $pages);
        if ($only) {
            $pages = array_intersect_key($pages, array_flip($only));
        }

        foreach ($pages as $page) {

            // Έλεγχος προϋποθέσεων
            if (!empty($page['requires'])) {
                if (in_array('woocommerce', $page['requires'], true) && !class_exists('WooCommerce')) {
                    continue;
                }
                if (in_array('hours_enabled', $page['requires'], true) && !get_option('supportivo_hours_enabled')) {
                    continue;
                }
                if (in_array('woocommerce_packages_enabled', $page['requires'], true) && get_option('supportivo_woocommerce_enabled') !== 'yes') {
                    continue;
                }
            }

            $existing_id = (int) get_option($page['option'], 0);

            // Αν υπάρχει ήδη και δεν έχει διαγραφεί → skip
            if ($existing_id && get_post_status($existing_id) === 'publish') {
                // Βεβαιώσου ότι έχει shortcode αν δεν υπάρχει περιεχόμενο
                if (!empty($page['shortcode'])) {
                    $post = get_post($existing_id);
                    if ($post && empty(trim($post->post_content))) {
                        wp_update_post([
                            'ID'           => $existing_id,
                            'post_content' => $page['shortcode'],
                        ]);
                    }
                }
                continue;
            }

            // Trashed, drafted or deleted by the admin: kept so, unless asked.
            if ($existing_id && !$recreate) {
                continue;
            }

            // Ψάξε με slug
            $existing = get_page_by_path($page['slug']);
            if ($existing && $existing->post_status === 'publish') {
                update_option($page['option'], $existing->ID);
                // A page the site already had keeps its own template; it gets
                // ours only when it has none and the theme has that file.
                $own_template = get_page_template_slug($existing->ID);
                if (($own_template === '' || $own_template === 'default') && locate_template($page['template'])) {
                    update_post_meta($existing->ID, '_wp_page_template', $page['template']);
                }
                if (!empty($page['shortcode']) && empty(trim($existing->post_content))) {
                    wp_update_post([
                        'ID'           => $existing->ID,
                        'post_content' => $page['shortcode'],
                    ]);
                }
                continue;
            }

            // Only gate page creation on the companion theme template when
            // this page has no shortcode of its own (currently just Login).
            // A page with a real shortcode (Dashboard, Tickets, etc.)
            // degrades gracefully without the theme via that shortcode, so
            // it must always be created — gating it here was a regression
            // that silently created ZERO plugin pages on a theme-less
            // install. Only a page with empty post_content and no theme
            // template would have nothing to render at all, so that's the
            // only case worth skipping. This still only gates *creating* a
            // brand-new page here; an already-existing page (handled by the
            // two branches above) is never touched by this check, so
            // deactivating/switching the theme later can't delete or break
            // a page that was already seeded.
            if (empty($page['shortcode']) && empty(locate_template($page['template']))) {
                continue;
            }

            // Δημιούργησε τη σελίδα
            $page_id = wp_insert_post([
                'post_title'     => $page['title'],
                'post_name'      => $page['slug'],
                'post_status'    => 'publish',
                'post_type'      => 'page',
                'post_content'   => $page['shortcode'] ?? '',
                'comment_status' => 'closed',
            ]);

            if ($page_id && !is_wp_error($page_id)) {
                update_post_meta($page_id, '_wp_page_template', $page['template']);
                // Made by Supportivo (not a page the site already had): only
                // such pages go to the trash if the data is deleted on uninstall.
                update_post_meta($page_id, '_supportivo_created_page', 1);
                update_option($page['option'], $page_id);

                Supportivo_Debug::log(
                    'Supportivo page created',
                    ['page' => $page['slug'], 'id' => $page_id],
                    'info',
                    'installer'
                );
            }
        }

        if ($switched) {
            restore_previous_locale();
        }
    }
}
