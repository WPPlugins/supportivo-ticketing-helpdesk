<?php
defined('ABSPATH') || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom tables (no WP_Query/post-type equivalent); data changes on every write, not a caching candidate
class Supportivo_Files
{

    protected static function table()
    {
        global $wpdb;
        return $wpdb->prefix . 'supportivo_files';
    }

    protected static function links_table()
    {
        global $wpdb;
        return $wpdb->prefix . 'supportivo_file_links';
    }

    /**
     * ======================================================
     * CREATE FILE RECORD (no upload yet)
     * ======================================================
     */
    public static function create(array $data)
    {
        global $wpdb;

        if (!get_option('supportivo_files_enabled', 0)) {
            return 0;
        }

        $defaults = [
            'owner_user_id' => 0,
            'uploaded_by'   => 0,
            'original_name' => '',
            'stored_name'   => '',
            'mime_type'     => '',
            'file_size'     => 0,
            'storage_driver' => 'local',
            'storage_path'  => '',
            'visibility'    => 'private',
        ];

        $data = wp_parse_args($data, $defaults);

        if (!$data['owner_user_id'] || !$data['stored_name']) {
            return 0;
        }

        $ok = $wpdb->insert(
            self::table(),
            [
                'owner_user_id' => absint($data['owner_user_id']),
                'uploaded_by'   => absint($data['uploaded_by']),
                'original_name' => sanitize_text_field($data['original_name']),
                'stored_name'   => sanitize_file_name($data['stored_name']),
                'mime_type'     => sanitize_text_field($data['mime_type']),
                'file_size'     => absint($data['file_size']),
                'storage_driver' => sanitize_key($data['storage_driver']),
                'storage_path'  => sanitize_text_field($data['storage_path']),
                'visibility'    => sanitize_key($data['visibility']),
                'created_at'    => current_time('mysql'),
            ],
            ['%d', '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s']
        );

        if (!$ok) {
            Supportivo_Debug::log('File DB insert failed', ['db_error' => $wpdb->last_error, 'query' => $wpdb->last_query], 'error', 'files');

            return 0;
        }

        return (int) $wpdb->insert_id;
    }

    /**
     * ======================================================
     * GET FILE
     * ======================================================
     */
    public static function get($file_id, $user_id = null)
    {
        global $wpdb;

        $file = $wpdb->get_row( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
            $wpdb->prepare("SELECT * FROM " . self::table() . " WHERE id = %d", absint($file_id)) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name is an internal constant, never user input
        );

        if (!$file) {
            return null;
        }

        if (!self::user_can_view($file, $user_id)) {
            return null;
        }

        return $file;
    }

    /**
     * ======================================================
     * GET FILE LINKS
     * ======================================================
     */
    public static function get_links($file_id)
    {
        global $wpdb;

        return $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name is an internal constant, never user input
                "SELECT * FROM " . self::links_table() . " WHERE file_id = %d",
                absint($file_id)
            )
        );
    }

    /**
     * ======================================================
     * LIST FILES (filters: user / month / year)
     * ======================================================
     */
    public static function get_files(array $args = [])
    {
        global $wpdb;

        if (!get_option('supportivo_files_enabled')) {
            return [];
        }

        $defaults = [
            'user_id' => null,
            'year'    => null,
            'month'   => null,
            'search'  => '',
            'limit'   => 50,
            'offset'  => 0,
        ];

        $args = wp_parse_args($args, $defaults);

        $where = ['1=1'];
        $values = [];

        if ($args['user_id']) {
            $where[] = 'owner_user_id = %d';
            $values[] = absint($args['user_id']);
        }

        if ($args['year']) {
            $where[] = 'YEAR(created_at) = %d';
            $values[] = absint($args['year']);
        }

        if ($args['month']) {
            $where[] = 'MONTH(created_at) = %d';
            $values[] = absint($args['month']);
        }

        if (!empty($args['search'])) {
            $where[] = '(original_name LIKE %s OR mime_type LIKE %s)';
            $like = '%' . $wpdb->esc_like($args['search']) . '%';
            $values[] = $like;
            $values[] = $like;
        }

        $sql = "SELECT * FROM " . self::table() .
            " WHERE " . implode(' AND ', $where) .
            " ORDER BY created_at DESC LIMIT %d OFFSET %d";

        $values[] = absint($args['limit']);
        $values[] = absint($args['offset']);

        return $wpdb->get_results($wpdb->prepare($sql, $values)); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.NotPrepared -- table name is an internal constant, never user input; real values bound via %d/%s in $values
    }

    /**
     * ======================================================
     * LINK FILE TO OBJECT (ticket/message)
     * ======================================================
     */
    public static function link($file_id, $object_type, $object_id)
    {
        global $wpdb;

        return $wpdb->insert(
            self::links_table(),
            [
                'file_id'     => absint($file_id),
                'object_type' => sanitize_key($object_type),
                'object_id'   => absint($object_id),
                'created_at'  => current_time('mysql'),
            ],
            ['%d', '%s', '%d', '%s']
        );
    }

    /**
     * Remove all links for a file (tickets, messages, etc)
     */
    public static function unlink_all(int $file_id): bool
    {
        global $wpdb;

        $table = $wpdb->prefix . 'supportivo_file_links';

        $wpdb->delete(
            $table,
            ['file_id' => $file_id],
            ['%d']
        );

        return true;
    }

    /**
     * ======================================================
     * DELETE FILE (HARD)
     * ======================================================
     */
    public static function delete(int $file_id): bool
    {
        global $wpdb;

        $file = self::get($file_id);
        if (!$file) {
            return false;
        }

        // unlink όλες τις σχέσεις
        self::unlink_all($file_id);

        // delete φυσικό αρχείο μέσω provider
        try {
            $provider = Supportivo_File_Provider_Manager::get($file->storage_driver);
            $provider->delete($file->storage_path);
        } catch (Throwable $e) {
            // ΔΕΝ σταματάμε — log only
            if (class_exists('Supportivo_Debug')) {
                Supportivo_Debug::log(
                    'File physical delete failed',
                    [
                        'file_id' => $file_id,
                        'path'    => $file->storage_path,
                        'error'   => $e->getMessage(),
                    ],
                    'warning',
                    'files'
                );
            }
        }

        // delete από DB
        $deleted = $wpdb->delete(
            self::table(),
            ['id' => $file_id],
            ['%d']
        );

        return (bool) $deleted;
    }

    /**
     * ======================================================
     * PERMISSIONS
     * ======================================================
     */
    protected static function user_can_view($file, $user_id = null)
    {
        if (current_user_can('manage_options')) {
            return true;
        }

        $uid = $user_id ?: get_current_user_id();

        if ((int) $file->owner_user_id === (int) $uid) {
            return true;
        }

        // Support agents (staff) can view/manage ticket attachments too, not
        // just files they personally own — same access level as admins for
        // this purpose, matching how the rest of the plugin treats staff.
        return class_exists('Supportivo_Permissions') && Supportivo_Permissions::is_staff($uid);
    }

    /**
     * ======================================================
     * PREVIEW URL
     * ======================================================
     */
    public static function preview_url($file_id): string
    {
        return add_query_arg([
            'supportivo_file_preview' => $file_id,
            '_wpnonce' => wp_create_nonce('supportivo_file_preview_' . $file_id),
        ], site_url('/'));
    }

    /**
     * ======================================================
     * DOWNLOAD URL
     * ======================================================
     */
    public static function download_url(int $file_id): string
    {
        $file = self::get($file_id);
        if (!$file) {
            return '';
        }

        // Για local storage
        if ($file->storage_driver === 'local') {
            return add_query_arg([
                'supportivo_file_download' => $file_id,
                '_wpnonce' => wp_create_nonce('supportivo_file_download_' . $file_id),
            ], site_url('/'));
        }

        // Future providers (s3, etc)
        try {
            $provider = Supportivo_File_Provider_Manager::get($file->storage_driver);
            return $provider->download_url($file->storage_path);
        } catch (Throwable $e) {
            return '';
        }
    }

    public static function attach_to_ticket(int $file_id, int $ticket_id): bool
    {
        global $wpdb;

        return (bool) $wpdb->insert(
            $wpdb->prefix . 'supportivo_file_links',
            [
                'file_id'     => $file_id,
                'object_type' => 'ticket',
                'object_id'   => $ticket_id,
                'created_at'  => current_time('mysql'),
            ],
            ['%d', '%s', '%d', '%s']
        );
    }

    public static function get_files_for_ticket(int $ticket_id): array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names are internal constants ($wpdb->prefix), never user input
        $sql = "SELECT f.* FROM {$wpdb->prefix}supportivo_files f INNER JOIN {$wpdb->prefix}supportivo_file_links l ON l.file_id = f.id WHERE l.object_type = 'ticket' AND l.object_id = %d ORDER BY f.created_at ASC";

        return $wpdb->get_results($wpdb->prepare($sql, $ticket_id)); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.NotPrepared -- table names are internal constants, never user input
    }

    /**
     * ======================================================
     * GET FILES BY USER
     * ======================================================
     */
    public static function get_by_user(int $user_id): array
    {
        global $wpdb;

        if (!$user_id) {
            return [];
        }

        $table = self::table();

        return $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is an internal constant, never user input
                "SELECT * FROM {$table} WHERE owner_user_id = %d ORDER BY created_at DESC",
                $user_id
            )
        ) ?: [];
    }

    /**
     * ======================================================
     * GET FILES BY OBJECT (ticket/message)
     * ======================================================
     */
    public static function get_by_object(string $object_type, int $object_id): array
    {
        global $wpdb;

        $files_table = self::table();
        $links_table = self::links_table();

        return $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table names are internal constants, never user input
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names are internal constants, never user input
                "SELECT f.* FROM {$files_table} f INNER JOIN {$links_table} l ON l.file_id = f.id WHERE l.object_type = %s AND l.object_id = %d ORDER BY f.created_at ASC",
                $object_type,
                $object_id
            )
        ) ?: [];
    }

    /**
     * ======================================================
     * SETTINGS HELPERS
     * ======================================================
     */
    public static function max_size_mb(): int
    {
        return (int) get_option('supportivo_files_max_size_mb', 20);
    }

    /**
     * ======================================================
     * ALLOWED EXTENSIONS
     * ======================================================
     */
    public static function allowed_extensions(): array
    {
        $raw = get_option('supportivo_files_allowed_exts', 'png,jpg,jpeg,pdf,zip');
        $parts = array_filter(array_map('trim', explode(',', strtolower((string)$raw))));
        $parts = array_map(function ($x) {
            return preg_replace('/[^a-z0-9]/', '', $x);
        }, $parts);

        $ext = array_values(array_unique(array_filter($parts)));

        if (empty($ext)) {
            $ext = ['png', 'jpg', 'jpeg', 'pdf', 'zip'];
        }

        return apply_filters('supportivo_files_allowed_extensions', $ext);
    }

    /**
     * ======================================================
     * HANDLE UPLOADS
     * ======================================================
     */
    public static function handle_uploads(array $args): void
    {
        if (
            empty($args['files']) ||
            empty($args['object_type']) ||
            empty($args['object_id'])
        ) {
            return;
        }

        $files = $args['files'];
        $object_type = $args['object_type'];
        $object_id   = (int) $args['object_id'];

        // Normalize $_FILES structure
        $count = count($files['name']);

        for ($i = 0; $i < $count; $i++) {

            if (empty($files['name'][$i])) {
                continue;
            }

            $file = [
                'name'     => $files['name'][$i],
                'type'     => $files['type'][$i],
                'tmp_name' => $files['tmp_name'][$i],
                'error'    => $files['error'][$i],
                'size'     => $files['size'][$i],
            ];

            // Never trust the raw filename or client-supplied Content-Type
            // directly — the provider still does the real content-sniffed
            // validation, this is defense in depth.
            $file['name'] = sanitize_file_name($file['name']);
            $filetype = wp_check_filetype($file['name']);
            $file['type'] = $filetype['type'] ?: $file['type'];

            // αποθήκευση αρχείου
            $file_id = self::store_uploaded_file($file);

            if ($file_id) {
                self::link(
                    $file_id,
                    $object_type,
                    $object_id
                );
            }
        }
    }

    /**
     * ======================================================
     * STORE UPLOADED FILE
     * ======================================================
     */
    public static function store_uploaded_file(array $file): int
    {
        if (!is_user_logged_in()) {
            return 0;
        }

        if (
            empty($file['tmp_name']) ||
            !is_uploaded_file($file['tmp_name'])
        ) {
            return 0;
        }

        // Provider
        $provider = Supportivo_File_Provider_Manager::get('local');

        try {
            // Calling upload(), not store()
            $stored = $provider->upload($file, [
                'owner_user_id' => get_current_user_id(),
            ]);
        } catch (Throwable $e) {
            if (class_exists('Supportivo_Debug')) {
                Supportivo_Debug::log(
                    'File upload failed',
                    [
                        'error' => $e->getMessage(),
                        'file'  => $file['name'] ?? '',
                    ],
                    'error',
                    'files'
                );
            }
            return 0;
        }

        if (empty($stored['storage_path'])) {
            return 0;
        }

        // DB insert
        global $wpdb;

        $ok = $wpdb->insert(
            self::table(),
            [
                'owner_user_id' => get_current_user_id(),
                'uploaded_by'   => get_current_user_id(),
                'original_name' => sanitize_file_name($stored['original_name']),
                'stored_name'   => sanitize_file_name($stored['stored_name']),
                'mime_type'     => sanitize_text_field($stored['mime_type']),
                'file_size'     => (int) $stored['file_size'],
                'storage_driver' => 'local',
                'storage_path'  => sanitize_text_field($stored['storage_path']), // RELATIVE
                'visibility'    => 'private',
                'created_at'    => current_time('mysql'),
            ],
            ['%d', '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s']
        );

        return $ok ? (int) $wpdb->insert_id : 0;
    }

    /**
     * ======================================================
     * COUNT FILES BY USER
     * ======================================================
     */
    public static function count_by_user(int $user_id): int
    {
        global $wpdb;

        return (int) $wpdb->get_var( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is an internal constant, never user input
                "SELECT COUNT(*) FROM {$wpdb->prefix}supportivo_files WHERE owner_user_id = %d",
                $user_id
            )
        );
    }

    /**
     * ======================================================
     * LIST FILES FOR USER WITH FILTERS + PAGINATION
     * ======================================================
     */
    public static function get_user_files_filtered(
        int $user_id,
        array $filters,
        int $page = 1,
        int $per_page = 20
    ): array {
        global $wpdb;

        if (!$user_id) {
            return ['files' => [], 'total' => 0];
        }

        $where   = ['owner_user_id = %d'];
        $values  = [$user_id];

        if (!empty($filters['year'])) {
            $where[] = 'YEAR(created_at) = %d';
            $values[] = (int) $filters['year'];
        }

        if (!empty($filters['month'])) {
            $where[] = 'MONTH(created_at) = %d';
            $values[] = (int) $filters['month'];
        }

        if (!empty($filters['search'])) {
            $where[] = '(original_name LIKE %s OR mime_type LIKE %s)';
            $like = '%' . $wpdb->esc_like($filters['search']) . '%';
            $values[] = $like;
            $values[] = $like;
        }

        $where_sql = implode(' AND ', $where);

        // TOTAL
        $total = (int) $wpdb->get_var( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- table name is internal; $where_sql is built entirely from hardcoded %d/%s-bound fragments above
                "SELECT COUNT(*) FROM {$wpdb->prefix}supportivo_files WHERE {$where_sql}",
                $values
            )
        );

        // PAGINATION
        $offset = max(0, ($page - 1) * $per_page);
        $values[] = $per_page;
        $values[] = $offset;

        $files = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
            $wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $values count always matches the %d/%s tokens in the WHERE/LIMIT clause (scanner can't see through the interpolated $where_sql)
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal; $where_sql is built entirely from hardcoded %d/%s-bound fragments above
                "SELECT * FROM {$wpdb->prefix}supportivo_files WHERE {$where_sql} ORDER BY created_at DESC LIMIT %d OFFSET %d",
                $values
            )
        );

        return [
            'files' => $files ?: [],
            'total' => $total,
        ];
    }
}
