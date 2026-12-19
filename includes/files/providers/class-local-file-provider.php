<?php
defined('ABSPATH') || exit;

class Supportivo_File_Provider_Local implements Supportivo_File_Provider_Interface
{
    /**
     * Files live inside the standard WP uploads directory, not a custom
     * top-level wp-content folder — required for wp.org submission.
     */
    protected static function base_dir(): string
    {
        $upload_dir = wp_upload_dir();
        return $upload_dir['basedir'] . '/supportivo-files';
    }

    /** Option that records the one-time protection of folders created before 1.0.5. */
    const PROTECTION_OPTION = 'supportivo_files_protection_version';

    /**
     * WordPress's own class for direct file access, for the uploads and
     * temporary folders only. Not WP_Filesystem(): on a server where
     * WordPress's files belong to another user than PHP's, that one wants FTP
     * credentials, although PHP writes in uploads as the media library does.
     * The global $wp_filesystem is left alone. Every method returns false
     * when the file cannot be read or written.
     */
    public static function filesystem(): WP_Filesystem_Direct
    {
        static $direct = null;
        if ($direct === null) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
            require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
            // The class needs these; the same values WP_Filesystem() gives them.
            // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own constants
            if (!defined('FS_CHMOD_DIR')) {
                define('FS_CHMOD_DIR', (fileperms(ABSPATH) & 0777 | 0755));
            }
            if (!defined('FS_CHMOD_FILE')) {
                define('FS_CHMOD_FILE', (fileperms(ABSPATH . 'index.php') & 0777 | 0644));
            }
            // phpcs:enable
            $direct = new WP_Filesystem_Direct(false);
        }
        return $direct;
    }

    /**
     * Blocks direct web access to the storage folder. Files are only ever
     * served through the download and preview handlers (PHP), never by URL.
     * Apache: .htaccess denies every request (2.4 and 2.2 syntax). Every
     * folder also gets an empty index.php so a server with directory listing
     * on shows nothing. nginx ignores .htaccess; there a server rule is needed
     * (location ^~ /wp-content/uploads/supportivo-files/ { deny all; }: ^~ wins over
     * regex locations such as a static files rule; direct_access_notice() shows it
     * with the site's real uploads path).
     * Existing files are never touched.
     */
    public static function protect_storage(): bool
    {
        $wp_filesystem = self::filesystem();
        if (!$wp_filesystem) {
            return false;
        }

        $base = self::base_dir();
        if (!wp_mkdir_p($base)) {
            return false;
        }

        $ok = true;
        $htaccess = $base . '/.htaccess';
        if (!file_exists($htaccess)) {
            $rules = "# Supportivo: files are served only through WordPress, never directly.\n"
                . "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n"
                . "<IfModule !mod_authz_core.c>\n    Order deny,allow\n    Deny from all\n</IfModule>\n";
            $ok = $wp_filesystem->put_contents($htaccess, $rules, FS_CHMOD_FILE) && $ok;
        }

        // The base folder and the year/month folders below it.
        $dirs = [$base];
        foreach ((array) glob($base . '/[0-9][0-9][0-9][0-9]', GLOB_ONLYDIR) as $year) {
            $dirs[] = $year;
            foreach ((array) glob($year . '/[0-9][0-9]', GLOB_ONLYDIR) as $month) {
                $dirs[] = $month;
            }
        }
        foreach ($dirs as $dir) {
            $ok = self::add_index_file($dir) && $ok;
        }

        return $ok;
    }

    /**
     * Once per site: protects folders that existed before this protection.
     * Runs on init for any request, so a site updated from 1.0.4 (where the
     * activation hook does not run) is protected on its next page load, not
     * only when an administrator opens wp-admin. A failed attempt (e.g. PHP
     * cannot write in uploads) is retried at most once an hour.
     */
    public static function maybe_protect_storage(): void
    {
        // Runs on every request: the "done" flag is autoloaded, so checking
        // it costs no query. A flag saved without autoload (earlier 1.0.5
        // builds) is saved again with it, once.
        $all = wp_load_alloptions();
        if (isset($all[self::PROTECTION_OPTION]) && $all[self::PROTECTION_OPTION] === '1') {
            return;
        }
        if (get_option(self::PROTECTION_OPTION) === '1') {
            delete_option(self::PROTECTION_OPTION);
            add_option(self::PROTECTION_OPTION, '1', '', 'yes');
            return;
        }
        // Nothing to protect yet, and no folder for a site that keeps no files:
        // the first upload makes it, protected.
        if (!get_option('supportivo_files_enabled') && !is_dir(self::base_dir())) {
            return;
        }
        if (get_transient('supportivo_files_protection_retry')) {
            return;
        }
        if (self::protect_storage()) {
            update_option(self::PROTECTION_OPTION, '1', true);
            delete_transient(self::PROBE_TRANSIENT);
        } else {
            set_transient('supportivo_files_protection_retry', 1, HOUR_IN_SECONDS);
        }
    }

    /** The daily check of the storage folder's protection (see daily_check()). */
    public static function schedule_daily_check(): void
    {
        if (!wp_next_scheduled('supportivo_files_daily_check')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'supportivo_files_daily_check');
        }
    }

    /**
     * Daily: writes the storage folder's .htaccess and index.php files again
     * when one is missing (an existing one is never changed), and checks
     * again whether the server serves the folder directly. Only when the
     * folder exists (a site that stores no files gets none).
     */
    public static function daily_check(): void
    {
        $base = self::base_dir();
        if (!is_dir($base)) {
            return;
        }
        $had = file_exists($base . '/.htaccess');
        // Writes only what is missing, the year/month folders included.
        self::protect_storage();
        if (!$had && file_exists($base . '/.htaccess')) {
            delete_transient(self::PROBE_TRANSIENT);
            if (class_exists('Supportivo_Debug')) {
                Supportivo_Debug::log('The .htaccess file of the file folder was missing and was written again', [], 'warning', 'files');
            }
        }
    }

    /** Cached result of the direct-access probe: 'open', 'closed' or 'unknown'. */
    const PROBE_TRANSIENT = 'supportivo_files_direct_access';

    /**
     * Whether a file in the storage folder answers a direct web request.
     * Writes a small text file, requests it by URL and deletes it again.
     * The result is cached for 12 hours. 'unknown' when the request fails.
     */
    public static function direct_access_status(bool $refresh = false): string
    {
        if (!get_option('supportivo_files_enabled') && !is_dir(self::base_dir())) {
            return 'closed'; // no files, no folder: nothing to open
        }
        $cached = get_transient(self::PROBE_TRANSIENT);
        if (!$refresh && is_string($cached) && $cached !== '') {
            return $cached;
        }

        $wp_filesystem = self::filesystem();
        $status = 'unknown';
        $base   = self::base_dir();
        if (!empty($wp_filesystem) && wp_mkdir_p($base)) {
            $token = wp_generate_password(20, false);
            $name  = 'supportivo-probe-' . strtolower(wp_generate_password(8, false)) . '.txt';
            $path  = $base . '/' . $name;
            if ($wp_filesystem->put_contents($path, $token, FS_CHMOD_FILE)) {
                $upload   = wp_upload_dir();
                $response = wp_remote_get(
                    $upload['baseurl'] . '/supportivo-files/' . $name,
                    ['timeout' => 5, 'redirection' => 0, 'sslverify' => false]
                );
                if (!is_wp_error($response)) {
                    $code   = (int) wp_remote_retrieve_response_code($response);
                    $status = ($code === 200 && trim((string) wp_remote_retrieve_body($response)) === $token) ? 'open' : 'closed';
                }
                $wp_filesystem->delete($path);
            }
        }

        set_transient(self::PROBE_TRANSIENT, $status, 12 * HOUR_IN_SECONDS);
        return $status;
    }

    /**
     * Admin notice on the Supportivo screens when uploaded files can be
     * opened by direct URL: nginx (which ignores .htaccess) or an Apache or
     * LiteSpeed server where .htaccess files are switched off.
     */
    public static function direct_access_notice(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only selects the screen
        if (strpos($page, 'supportivo') !== 0 || $page === 'supportivo-setup') {
            return;
        }

        global $is_nginx;
        $status = self::direct_access_status();
        if ($status === 'closed' || ($status === 'unknown' && empty($is_nginx))) {
            return;
        }

        $upload = wp_upload_dir();
        $path   = (string) wp_parse_url($upload['baseurl'], PHP_URL_PATH);
        $rule   = 'location ^~ ' . untrailingslashit($path) . '/supportivo-files/ { deny all; }';
        ?>
        <div class="notice notice-warning">
            <p><strong><?php esc_html_e('Supportivo: ticket files can be opened by direct URL on this server.', 'supportivo-ticketing-helpdesk'); ?></strong></p>
            <?php if (!empty($is_nginx)) : ?>
                <p><?php esc_html_e('nginx does not read the .htaccess file that Supportivo puts in the file folder. Add this rule to the server block of this site and reload nginx:', 'supportivo-ticketing-helpdesk'); ?></p>
                <p><code><?php echo esc_html($rule); ?></code></p>
            <?php else : ?>
                <p><?php esc_html_e('The web server ignores the .htaccess file that Supportivo puts in the file folder. Ask your host to allow .htaccess files (AllowOverride) for the uploads folder, or to deny web access to this folder:', 'supportivo-ticketing-helpdesk'); ?></p>
                <p><code><?php echo esc_html(untrailingslashit($path) . '/supportivo-files/'); ?></code></p>
            <?php endif; ?>
            <p><?php esc_html_e('Files are still delivered to clients and staff through Supportivo, with their permission checks.', 'supportivo-ticketing-helpdesk'); ?></p>
        </div>
        <?php
    }

    protected static function add_index_file(string $dir): bool
    {
        $wp_filesystem = self::filesystem();
        if (!$wp_filesystem) {
            return false;
        }
        $index = $dir . '/index.php';
        if (file_exists($index)) {
            return true;
        }

        return (bool) $wp_filesystem->put_contents($index, "<?php\n// Silence is golden.\n", FS_CHMOD_FILE);
    }

    public function get_id(): string
    {
        return 'local';
    }

    public function get_label(): string
    {
        return __('Local storage', 'supportivo-ticketing-helpdesk');
    }

    public function supports_preview(): bool
    {
        return true;
    }

    /** Types of gz, rar, wma and Office files, which libmagic may call something else. */
    const RENAMED_TYPES = [
        'application/x-gzip',
        'application/rar',
        'audio/x-ms-wma',
        'application/msword',
        'application/vnd.ms-excel',
        'application/vnd.ms-powerpoint',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    ];

    /**
     * Does the file's content match the type its extension gives? Some
     * libmagic versions name the same content differently (a one-column CSV
     * is text/plain, an Office file whose zip parts are in another order is
     * application/zip), so those names are accepted for that type only.
     */
    public static function content_matches_type(string $path, string $type): bool
    {
        if (!function_exists('finfo_open')) {
            return true; // no fileinfo on this host: WordPress's own check stands
        }
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if (!$finfo) {
            return true;
        }
        $real = finfo_file($finfo, $path);
        if (!is_string($real) || $real === '') {
            return false;
        }
        if ($real === $type) {
            return true;
        }
        // Not application/octet-stream: that is any content libmagic could
        // not name, and it must not pass as an Office file.
        $ooxml  = ['application/zip'];
        $ole    = ['application/CDFV2', 'application/x-ole-storage', 'application/vnd.ms-office', 'application/msword'];
        $aliases = [
            'text/csv'         => ['text/plain', 'application/csv', 'text/x-csv', 'text/x-comma-separated-values', 'application/vnd.ms-excel'],
            'application/json' => ['text/plain'],
            'application/zip'  => ['application/x-zip-compressed', 'application/x-zip'],
            'image/jpeg'       => ['image/pjpeg'],
            'image/bmp'        => ['image/x-ms-bmp', 'image/x-bmp'],
            'application/x-gzip' => ['application/gzip'],
            'application/rar'  => ['application/vnd.rar', 'application/x-rar', 'application/x-rar-compressed'],
            'application/rtf'  => ['text/rtf'],
            'audio/wav'        => ['audio/x-wav', 'audio/wave', 'audio/vnd.wave'],
            'audio/mpeg'       => ['audio/mp4', 'audio/x-m4a', 'video/mp4'],
            'audio/aac'        => ['audio/x-hx-aac-adts', 'audio/x-aac'],
            'audio/flac'       => ['audio/x-flac'],
            'audio/ogg'        => ['application/ogg', 'video/ogg'],
            'audio/x-ms-wma'   => ['video/x-ms-asf', 'video/x-ms-wmv'],
            'video/x-ms-wmv'   => ['video/x-ms-asf'],
            'video/avi'        => ['video/x-msvideo', 'video/msvideo'],
            'video/mp4'        => ['video/x-m4v'],
            'video/ogg'        => ['application/ogg'],
            'application/msword'            => $ole,
            'application/vnd.ms-excel'      => $ole,
            'application/vnd.ms-powerpoint' => $ole,
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document'   => $ooxml,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'         => $ooxml,
            'application/vnd.openxmlformats-officedocument.presentationml.presentation' => $ooxml,
        ];
        return in_array($real, $aliases[$type] ?? [], true);
    }

    public function upload(array $file, array $context = []): array
    {
        // 1. Feature toggle
        if (!get_option('supportivo_files_enabled')) {
            throw new Exception(esc_html__('File uploads are disabled.', 'supportivo-ticketing-helpdesk'));
        }

        // 2. Validate upload
        $error = (int) ($file['error'] ?? UPLOAD_ERR_OK);
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw new Exception(esc_html__('File exceeds maximum size.', 'supportivo-ticketing-helpdesk'));
        }
        if ($error !== UPLOAD_ERR_OK || empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            throw new Exception(esc_html__('Invalid uploaded file.', 'supportivo-ticketing-helpdesk'));
        }

        // 3. Validate type
        // The ending as the person's device wrote it: a phone's IMG_0012.JPG
        // is a jpg. WordPress gives it back as typed, the list is lower case.
        $allowed = Supportivo_Files::allowed_extensions();
        if (!in_array(strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)), $allowed, true)) {
            throw new Exception(esc_html__('File type not allowed.', 'supportivo-ticketing-helpdesk'));
        }
        // WordPress also refuses a real gz, rar, wma or Office file when
        // libmagic gives its type another name (content_matches_type()).
        // Answered before the filter of any other plugin, so what a security
        // plugin, or WordPress for another reason, refuses stays refused.
        $renamed = static function ($found, $path = '', $name = '') {
            $named = wp_check_filetype((string) $name);
            if (!empty($found['type']) || !in_array($named['type'], self::RENAMED_TYPES, true) || !function_exists('finfo_open')) {
                return $found;
            }
            return self::content_matches_type((string) $path, $named['type']) ? ['proper_filename' => false] + $named : $found;
        };
        add_filter('wp_check_filetype_and_ext', $renamed, PHP_INT_MIN, 3);
        $check = wp_check_filetype_and_ext($file['tmp_name'], $file['name']);
        remove_filter('wp_check_filetype_and_ext', $renamed, PHP_INT_MIN);
        if (empty($check['type']) || empty($check['ext'])) {
            $named = wp_check_filetype($file['name']);
            if (empty($named['ext']) || empty($named['type'])) {
                throw new Exception(esc_html__('Invalid file type.', 'supportivo-ticketing-helpdesk'));
            }
            throw new Exception(esc_html__('File content does not match extension.', 'supportivo-ticketing-helpdesk'));
        }
        // A picture may hold another type than its name says: WordPress then
        // gives the real one, and that must be allowed too.
        $ext = strtolower($check['ext']);
        if (!in_array($ext, $allowed, true)) {
            throw new Exception(esc_html__('File type not allowed.', 'supportivo-ticketing-helpdesk'));
        }

        // The content must match the extension (when PHP has fileinfo;
        // wp_check_filetype_and_ext() above already checked what it can).
        if (!self::content_matches_type($file['tmp_name'], $check['type'])) {
            throw new Exception(esc_html__('File content does not match extension.', 'supportivo-ticketing-helpdesk'));
        }

        // EXTRA image validation
        if (strpos($check['type'], 'image/') === 0) {
            if (!@getimagesize($file['tmp_name'])) {
                throw new Exception(esc_html__('Invalid image file.', 'supportivo-ticketing-helpdesk'));
            }
        }

        // 4. Max size (MB → bytes)
        $max_mb = (int) get_option('supportivo_files_max_size_mb', 20);
        if ($file['size'] > ($max_mb * 1024 * 1024)) {
            throw new Exception(esc_html__('File exceeds maximum size.', 'supportivo-ticketing-helpdesk'));
        }

        // 5. Build path
        $year  = gmdate('Y');
        $month = gmdate('m');

        $dir = self::base_dir() . '/' . $year . '/' . $month;

        if (!wp_mkdir_p($dir)) {
            throw new Exception(esc_html__('Failed to create storage directory.', 'supportivo-ticketing-helpdesk'));
        }

        // .htaccess and index.php files, also in the new year/month folders.
        self::protect_storage();

        // 6. Move file
        $stored_name = wp_generate_uuid4() . '.' . $ext;
        $absolute    = $dir . '/' . $stored_name;

        // WP_Filesystem API instead of a raw PHP filesystem call — required
        // for wp.org submission. is_uploaded_file() was already verified
        // above (step 2), so the upload-source guarantee move_uploaded_file()
        // would otherwise provide is already in place before we get here.
        $wp_filesystem = self::filesystem();
        if (!$wp_filesystem || !$wp_filesystem->move($file['tmp_name'], $absolute, true)) {
            throw new Exception(esc_html__('Failed to move uploaded file.', 'supportivo-ticketing-helpdesk'));
        }

        // 7. RETURN — ΑΚΡΙΒΩΣ ό,τι περιμένει το AJAX
        return [
            'original_name' => sanitize_file_name($file['name']),
            'stored_name'   => $stored_name,
            'mime_type'     => $check['type'],
            'file_size'     => (int) $file['size'],
            'storage_driver' => 'local',
            'storage_path'  => $year . '/' . $month . '/' . $stored_name,
        ];
    }

    public function delete(string $storage_path): bool
    {
        $path = self::base_dir() . '/' . ltrim($storage_path, '/');

        if (file_exists($path)) {
            $wp_filesystem = self::filesystem();
            if ($wp_filesystem) {
                $wp_filesystem->delete($path);
            }
            clearstatcache(true, $path);
        }

        // False when it is still there: the caller can say so or try again.
        return !file_exists($path);
    }

    public function get_url(string $storage_path): ?string
    {
        // ΠΟΤΕ public URL για support files
        return null;
    }

    public function get_preview_url(string $storage_path, array $args = []): ?string
    {
        // Θα υλοποιηθεί μέσω secure endpoint
        return null;
    }

    public function get_absolute_path(string $storage_path): ?string
    {
        $path = self::base_dir() . '/' . ltrim($storage_path, '/');
        return file_exists($path) ? $path : null;
    }

    /**
     * Types a preview may show in the browser; anything else is a download.
     */
    private const INLINE_TYPES = [
        'png'  => 'image/png',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif'  => 'image/gif',
        'webp' => 'image/webp',
        'pdf'  => 'application/pdf',
    ];

    /**
     * @param bool $inline A preview: images and PDF are shown, not downloaded.
     */
    public function stream($file, bool $inline = false): void
    {
        $path = self::base_dir() . '/' . ltrim($file->storage_path, '/');

        if (!file_exists($path)) {
            wp_die(esc_html__('File missing', 'supportivo-ticketing-helpdesk'), '', ['response' => 404]);
        }

        // ΚΑΘΑΡΙΣΜΟΣ OUTPUT BUFFER
        while (ob_get_level()) {
            ob_end_clean();
        }

        nocache_headers();

        $ext  = strtolower(pathinfo((string) $file->original_name, PATHINFO_EXTENSION));
        $type = $inline ? (self::INLINE_TYPES[$ext] ?? '') : '';

        header('Content-Type: ' . ($type ?: 'application/octet-stream'));
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: ' . ($type ? 'inline' : 'attachment') . '; filename="' . sanitize_file_name(basename($file->original_name)) . '"');
        header('X-Content-Type-Options: nosniff');

        // Streamed directly to the response so memory use stays flat
        // regardless of attachment size.
        readfile($path); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
        exit;
    }
}
