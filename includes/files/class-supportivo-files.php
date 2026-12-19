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
            Supportivo_Debug::log('File DB insert failed', ['db_error' => $wpdb->last_error, 'uploaded_by' => absint($data['uploaded_by'])], 'error', 'files');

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
            " ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d";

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
        if (!$file || !self::user_owns($file, get_current_user_id())) {
            return false;
        }

        // delete φυσικό αρχείο μέσω provider
        try {
            $provider = Supportivo_File_Provider_Manager::get($file->storage_driver);
            if (!$provider->delete($file->storage_path)) {
                throw new RuntimeException('The file is still in the storage folder.');
            }
        } catch (Throwable $e) {
            // The record and its links stay: the file can be deleted later, and
            // a privacy request still finds it.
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
            return false;
        }

        // unlink όλες τις σχέσεις
        self::unlink_all($file_id);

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
        $uid = (int) ($user_id ?: get_current_user_id());
        if (!$uid) {
            return false;
        }

        if (self::user_owns($file, $uid)) {
            return true;
        }

        // A file attached to a ticket, to one of its messages or to one of
        // its form fields is visible to everyone who can view that ticket:
        // the client who opened it, administrators and support agents.
        // Files in someone else's "My Files" that are on no ticket stay
        // private to their owner (and administrators).
        foreach (self::linked_ticket_ids((int) $file->id) as $ticket_id) {
            if (self::user_can_view_ticket($ticket_id, $uid)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The file's owner, or an administrator. Only they may delete a file or
     * attach it to another ticket or message.
     */
    public static function user_owns($file, int $user_id): bool
    {
        if (!$file || !$user_id) {
            return false;
        }

        return user_can($user_id, 'manage_options') || (int) $file->owner_user_id === $user_id;
    }

    /**
     * The file (if the user may see it at all) when the user may attach it
     * to a message: their own file, or any file for an administrator.
     */
    public static function get_attachable($file_id, int $user_id)
    {
        // File uploads switched off in Settings: My Files is off too.
        if (!get_option('supportivo_files_enabled')) {
            return null;
        }
        $file = self::get($file_id, $user_id);

        return ($file && self::user_owns($file, $user_id)) ? $file : null;
    }

    /**
     * Tickets a file is attached to, directly or through a message.
     *
     * @return int[]
     */
    protected static function linked_ticket_ids(int $file_id): array
    {
        global $wpdb;

        $ids = [];
        foreach ((array) self::get_links($file_id) as $link) {
            $object_id = (int) $link->object_id;
            if (!$object_id) {
                continue;
            }

            if (in_array($link->object_type, ['ticket', 'ticket_field'], true)) {
                $ids[] = $object_id;
            } elseif ($link->object_type === 'message') {
                $ticket_id = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, permission check must see the current row
                    $wpdb->prepare("SELECT ticket_id FROM {$wpdb->prefix}supportivo_messages WHERE id = %d", $object_id)
                );
                if ($ticket_id) {
                    $ids[] = $ticket_id;
                }
            }
        }

        return array_values(array_unique($ids));
    }

    protected static function user_can_view_ticket(int $ticket_id, int $user_id): bool
    {
        $ticket = Supportivo_Tickets::get_ticket($ticket_id);
        if (!$ticket) {
            return false;
        }

        if (user_can($user_id, 'manage_options') || user_can($user_id, 'supportivo_agent')) {
            return true;
        }

        return (int) $ticket->user_id === $user_id;
    }

    /**
     * ======================================================
     * PREVIEW URL
     * ======================================================
     */
    public static function preview_url($file_id): string
    {
        return Supportivo_File_Access::url('preview', (int) $file_id);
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
            return Supportivo_File_Access::url('download', $file_id);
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
        $sql = "SELECT f.* FROM {$wpdb->prefix}supportivo_files f INNER JOIN {$wpdb->prefix}supportivo_file_links l ON l.file_id = f.id WHERE l.object_type = 'ticket' AND l.object_id = %d ORDER BY f.created_at ASC, f.id ASC";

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
                "SELECT * FROM {$table} WHERE owner_user_id = %d ORDER BY created_at DESC, id DESC",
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
                "SELECT f.* FROM {$files_table} f INNER JOIN {$links_table} l ON l.file_id = f.id WHERE l.object_type = %s AND l.object_id = %d ORDER BY f.created_at ASC, f.id ASC",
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
    /**
     * The limit in Settings, or PHP's own when that is lower. Not
     * wp_max_upload_size(): on a network that is the limit of the media
     * library (1500 KB unless changed), which these files are not part of.
     */
    public static function max_bytes(): int
    {
        $limits = [max(1, (int) get_option('supportivo_files_max_size_mb', 20)) * MB_IN_BYTES];
        foreach (['upload_max_filesize', 'post_max_size'] as $key) {
            $server = (int) wp_convert_hr_to_bytes((string) ini_get($key));
            if ($server > 0) {
                $limits[] = $server; // 0: no limit
            }
        }

        return min($limits);
    }

    /**
     * What one request can carry on this server: files beyond these limits
     * are dropped by PHP before WordPress runs, so the page's script stops
     * them first and says so.
     *
     * @return array{maxFiles:int, maxTotal:int} maxTotal 0: no limit (maxFiles 0: PHP takes none)
     */
    public static function request_limits(): array
    {
        $total = wp_convert_hr_to_bytes((string) ini_get('post_max_size'));

        return [
            'maxFiles' => (int) ini_get('max_file_uploads'),
            'maxTotal' => $total > 0 ? max(1, $total - 256 * KB_IN_BYTES) : 0, // the form's other fields
        ];
    }

    /**
     * ======================================================
     * REFUSED UPLOADS
     * ======================================================
     */
    /** @var string[] "name: reason" for each file refused in this request */
    protected static $refused = [];

    /**
     * A file that could not be attached: the ticket or reply is saved
     * without it, so the person is told which file and why.
     */
    public static function refuse(string $name, ?Throwable $why = null): void
    {
        self::$refused[] = self::refusal($name, $why);
    }

    /** "name: reason", plain text. */
    public static function refusal(string $name, ?Throwable $why = null): string
    {
        // Our own reasons are Exceptions made for people; anything else is a
        // technical error, for the log only.
        $reason = $why && get_class($why) === 'Exception'
            ? wp_specialchars_decode($why->getMessage(), ENT_QUOTES)
            : __('File could not be saved.', 'supportivo-ticketing-helpdesk');

        return sanitize_text_field($name) . ': ' . $reason;
    }

    /** @return string[] */
    public static function refused(): array
    {
        return self::$refused;
    }

    /** One text for a script's message, '' when nothing was refused. */
    public static function refused_text(): string
    {
        return self::$refused
            ? __('Some files were not attached.', 'supportivo-ticketing-helpdesk') . ' ' . implode(' ', self::$refused)
            : '';
    }

    /** Keeps the refused files of this request for the ticket page that opens next. */
    public static function keep_refused(int $ticket_id): void
    {
        if (self::$refused) {
            set_transient('supportivo_refused_' . get_current_user_id() . '_' . $ticket_id, self::$refused, 10 * MINUTE_IN_SECONDS);
        }
    }

    /** The notice on the ticket page, once. */
    public static function refused_notice(int $ticket_id): string
    {
        $key     = 'supportivo_refused_' . get_current_user_id() . '_' . $ticket_id;
        $refused = get_transient($key);
        if (!is_array($refused) || !$refused) {
            return '';
        }
        delete_transient($key);

        return '<div class="supportivo-refused-files" role="alert"><strong>'
            . esc_html__('Some files were not attached.', 'supportivo-ticketing-helpdesk')
            . '</strong><ul><li>' . implode('</li><li>', array_map('esc_html', $refused)) . '</li></ul></div>';
    }

    /**
     * The dropzone hint from the real settings, e.g. "PNG, JPG, PDF up to 20 MB".
     */
    public static function upload_hint(): string
    {
        $exts = implode(', ', array_map('strtoupper', self::allowed_extensions()));

        /* translators: 1: allowed file types, e.g. "PNG, JPG, PDF"; 2: largest file size, e.g. "20 MB" */
        return sprintf(__('%1$s up to %2$s', 'supportivo-ticketing-helpdesk'), $exts, self::size_label(self::max_bytes()));
    }

    /** A size limit in words, with one decimal when it is not whole; never more than it is ("2.5 MB" for 2.59). */
    public static function size_label(int $bytes): string
    {
        $unit   = $bytes >= GB_IN_BYTES ? GB_IN_BYTES : ($bytes >= MB_IN_BYTES ? MB_IN_BYTES : KB_IN_BYTES);
        $tenths = (int) floor($bytes * 10 / $unit);
        return (string) size_format($tenths * $unit / 10, $tenths % 10 ? 1 : 0);
    }

    /**
     * ======================================================
     * ALLOWED EXTENSIONS
     * ======================================================
     */
    /**
     * Never accepted, whatever Settings say: types a browser or the web
     * server may run (markup, scripts, server code, programs).
     */
    const BLOCKED_EXTENSIONS = [
        'html', 'htm', 'xhtml', 'shtml', 'svg', 'svgz', 'xml', 'xsl', 'js', 'mjs', 'css',
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'pht', 'phps',
        'cgi', 'pl', 'py', 'rb', 'sh', 'asp', 'aspx', 'jsp', 'htaccess', 'htpasswd',
        'exe', 'com', 'bat', 'cmd', 'msi', 'dll', 'swf', 'jar',
    ];

    /**
     * @param string[] $extensions
     * @return string[]
     */
    public static function without_blocked_extensions(array $extensions): array
    {
        return array_values(array_diff($extensions, self::BLOCKED_EXTENSIONS));
    }

    /**
     * File types typed in a list: lower case, a-z and 0-9 only, each once.
     * Anything else separates them (comma, space, semicolon, dot).
     *
     * @return string[]
     */
    public static function split_extensions(string $list): array
    {
        $parts = preg_split('/[^a-z0-9]+/', strtolower($list), -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_unique($parts ?: []));
    }

    public static function allowed_extensions(): array
    {
        $raw = get_option('supportivo_files_allowed_exts', 'png,jpg,jpeg,pdf,zip');
        $ext = self::without_blocked_extensions(self::split_extensions((string) $raw));

        if (empty($ext)) {
            $ext = ['png', 'jpg', 'jpeg', 'pdf', 'zip'];
        }

        // The filter cannot bring a blocked type back either, however it is written.
        $ext = array_map('strtolower', array_filter((array) apply_filters('supportivo_files_allowed_extensions', $ext), 'is_string'));
        return self::without_blocked_extensions(array_values(array_unique($ext)));
    }

    /**
     * ======================================================
     * HANDLE UPLOADS
     * ======================================================
     */
    /**
     * The files of one $_FILES field as a list of single-file arrays,
     * whether the field was sent as one file (name="x") or many (name="x[]").
     *
     * @return array<int, array{name:string, type:string, tmp_name:string, error:int, size:int}>
     */
    public static function normalize_uploads($field): array
    {
        if (!is_array($field) || !isset($field['name'], $field['tmp_name'])) {
            return [];
        }
        $keys = ['name', 'type', 'tmp_name', 'error', 'size'];
        if (!is_array($field['name'])) {
            $one = [];
            foreach ($keys as $k) {
                $one[$k] = $field[$k] ?? ($k === 'error' || $k === 'size' ? 0 : '');
            }
            return is_string($one['name']) && is_string($one['tmp_name']) ? [$one] : [];
        }
        $list = [];
        foreach (array_keys($field['name']) as $i) {
            $one = [];
            foreach ($keys as $k) {
                $one[$k] = $field[$k][$i] ?? ($k === 'error' || $k === 'size' ? 0 : '');
            }
            if (is_string($one['name']) && is_string($one['tmp_name'])) {
                $list[] = $one;
            }
        }
        return $list;
    }

    /**
     * A stored file whose database row could not be written is removed, so
     * nothing is left in the files folder without a row.
     */
    public static function discard_stored(string $storage_path, string $driver = 'local'): void
    {
        if ($storage_path === '') {
            return;
        }
        try {
            Supportivo_File_Provider_Manager::get($driver)->delete($storage_path);
        } catch (Throwable $e) {
            Supportivo_Debug::log('Stored file could not be removed after a failed insert', ['path' => $storage_path, 'error' => $e->getMessage()], 'warning', 'files');
        }
    }

    public static function handle_uploads(array $args): void
    {
        if (
            empty($args['files']) ||
            empty($args['object_type']) ||
            empty($args['object_id'])
        ) {
            return;
        }

        $object_type = $args['object_type'];
        $object_id   = (int) $args['object_id'];

        foreach (self::normalize_uploads($args['files']) as $file) {

            if (empty($file['name'])) {
                continue;
            }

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

        try {
            $provider = Supportivo_File_Provider_Manager::get('local');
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
            self::refuse((string) ($file['name'] ?? ''), $e);
            return 0;
        }

        if (empty($stored['storage_path'])) {
            self::refuse((string) ($file['name'] ?? ''));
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

        if (!$ok) {
            self::discard_stored((string) $stored['storage_path']);
            self::refuse((string) ($file['name'] ?? ''));
            return 0;
        }

        return (int) $wpdb->insert_id;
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
                "SELECT * FROM {$wpdb->prefix}supportivo_files WHERE {$where_sql} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d",
                $values
            )
        );

        return [
            'files' => $files ?: [],
            'total' => $total,
        ];
    }
}
