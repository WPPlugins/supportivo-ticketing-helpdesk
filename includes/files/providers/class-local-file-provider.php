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

    public function upload(array $file, array $context = []): array
    {
        // 1. Feature toggle
        if (!get_option('supportivo_files_enabled')) {
            throw new Exception(esc_html__('File uploads are disabled.', 'supportivo-ticketing-helpdesk'));
        }

        // 2. Validate upload
        if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            throw new Exception(esc_html__('Invalid uploaded file.', 'supportivo-ticketing-helpdesk'));
        }

        // 3. Validate type
        $check = wp_check_filetype_and_ext($file['tmp_name'], $file['name']);
        if (empty($check['type']) || empty($check['ext'])) {
            throw new Exception(esc_html__('Invalid file type.', 'supportivo-ticketing-helpdesk'));
        }

        $allowed = Supportivo_Files::allowed_extensions();
        if (!in_array($check['ext'], $allowed, true)) {
            throw new Exception(esc_html__('File type not allowed.', 'supportivo-ticketing-helpdesk'));
        }

        // REAL MIME check
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $real_mime = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);

        if ($real_mime !== $check['type']) {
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

        // 6. Move file
        $stored_name = wp_generate_uuid4() . '.' . $check['ext'];
        $absolute    = $dir . '/' . $stored_name;

        // WP_Filesystem API instead of a raw PHP filesystem call — required
        // for wp.org submission. is_uploaded_file() was already verified
        // above (step 2), so the upload-source guarantee move_uploaded_file()
        // would otherwise provide is already in place before we get here.
        global $wp_filesystem;
        if (empty($wp_filesystem)) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            WP_Filesystem();
        }

        if (!$wp_filesystem->move($file['tmp_name'], $absolute, true)) {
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
            global $wp_filesystem;
            if (empty($wp_filesystem)) {
                require_once ABSPATH . 'wp-admin/includes/file.php';
                WP_Filesystem();
            }
            $wp_filesystem->delete($path);
        }

        return true;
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

    public function stream($file): void
    {
        $path = self::base_dir() . '/' . ltrim($file->storage_path, '/');

        if (!file_exists($path)) {
            wp_die(esc_html__('File missing', 'supportivo-ticketing-helpdesk'));
        }

        // ΚΑΘΑΡΙΣΜΟΣ OUTPUT BUFFER
        while (ob_get_level()) {
            ob_end_clean();
        }

        nocache_headers();

        header('Content-Type: application/octet-stream');
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: attachment; filename="' . sanitize_file_name(basename($file->original_name)) . '"');
        header('X-Content-Type-Options: nosniff');

        // Streamed directly to the response so memory use stays flat
        // regardless of attachment size — see class-supportivo-file-preview.php
        // for the same reasoning.
        readfile($path); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
        exit;
    }
}
