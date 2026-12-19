<?php
defined('ABSPATH') || exit;

class Supportivo_Avatar
{
    const UPLOAD_SUBDIR = 'supportivo-avatars';
    const MAX_SIZE      = 2097152; // 2MB
    const ALLOWED_MIMES = [
        'jpg|jpeg' => 'image/jpeg',
        'png'      => 'image/png',
        'gif'      => 'image/gif',
        'webp'     => 'image/webp',
    ];

    public static function init()
    {
        add_filter('get_avatar_data', [__CLASS__, 'filter_avatar_data'], 10, 2);
    }

    /**
     * Serve the user's custom avatar (if any) wherever get_avatar()/
     * get_avatar_url() is called, site-wide.
     *
     * Core's get_avatar_data() does not expose a resolved user ID on
     * $args, so we resolve $id_or_email ourselves the same way core does
     * internally (numeric ID, WP_User, WP_Post, WP_Comment, or email).
     */
    public static function filter_avatar_data($args, $id_or_email)
    {
        $user_id = self::resolve_user_id($id_or_email);

        if (!$user_id) {
            return $args;
        }

        $custom_url = self::get_avatar_url($user_id);

        if ($custom_url) {
            $args['url'] = $custom_url;
        }

        return $args;
    }

    /**
     * Single source of truth for "does this user have a custom avatar,
     * and if so what's its URL". Used by filter_avatar_data() above and
     * by any template that needs the URL directly (e.g. to decide
     * between showing an <img> or an initials fallback).
     *
     * @return string|null Avatar URL, or null if the user has none.
     */
    public static function get_avatar_url(int $user_id): ?string
    {
        $url = (string) get_user_meta($user_id, 'dwsup_avatar_url', true);
        if ($url === '') {
            return null;
        }

        // The stored URL keeps the site address of the day it was uploaded:
        // after a move or an address change it points nowhere. A file in the
        // uploads folder is addressed from today's uploads URL instead.
        $path    = (string) get_user_meta($user_id, 'dwsup_avatar_path', true);
        $uploads = wp_get_upload_dir();
        $base    = wp_normalize_path((string) ($uploads['basedir'] ?? ''));
        $path    = wp_normalize_path($path);
        if ($path !== '' && $base !== '' && strpos($path, trailingslashit($base)) === 0 && is_file($path)) {
            $relative = substr($path, strlen(trailingslashit($base)));
            return trailingslashit((string) $uploads['baseurl']) . implode('/', array_map('rawurlencode', explode('/', $relative)));
        }

        return $url;
    }

    private static function resolve_user_id($id_or_email): int
    {
        if (is_numeric($id_or_email)) {
            return (int) $id_or_email;
        }

        if ($id_or_email instanceof WP_User) {
            return (int) $id_or_email->ID;
        }

        if ($id_or_email instanceof WP_Post) {
            return (int) $id_or_email->post_author;
        }

        if ($id_or_email instanceof WP_Comment) {
            if (!empty($id_or_email->user_id)) {
                return (int) $id_or_email->user_id;
            }
            if (!empty($id_or_email->comment_author_email)) {
                $user = get_user_by('email', $id_or_email->comment_author_email);
                return $user ? (int) $user->ID : 0;
            }
            return 0;
        }

        if (is_string($id_or_email) && strpos($id_or_email, '@') !== false) {
            $user = get_user_by('email', $id_or_email);
            return $user ? (int) $user->ID : 0;
        }

        return 0;
    }

    /**
     * @return array{success:bool, errors:string[], url:?string}
     */
    public static function handle_upload(int $user_id): array
    {
        check_admin_referer('supportivo_update_avatar', 'supportivo_avatar_nonce');

        if ($user_id !== get_current_user_id()) {
            return ['success' => false, 'errors' => [__('You can only change your own avatar.', 'supportivo-ticketing-helpdesk')], 'url' => null];
        }

        if (empty($_FILES['avatar']) || !isset($_FILES['avatar']['error']) || $_FILES['avatar']['error'] === UPLOAD_ERR_NO_FILE) {
            return ['success' => false, 'errors' => [__('No file was uploaded.', 'supportivo-ticketing-helpdesk')], 'url' => null];
        }

        if ($_FILES['avatar']['error'] !== UPLOAD_ERR_OK) {
            return ['success' => false, 'errors' => [__('File upload failed.', 'supportivo-ticketing-helpdesk')], 'url' => null];
        }

        if ($_FILES['avatar']['size'] > self::MAX_SIZE) {
            return ['success' => false, 'errors' => [__('Image must be smaller than 2MB.', 'supportivo-ticketing-helpdesk')], 'url' => null];
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';

        // Real MIME/extension check against the whitelist — extension
        // alone (e.g. a renamed .php) is not trusted. SVG is deliberately
        // excluded: it can carry embedded JS and is an XSS vector.
        $filetype = wp_check_filetype_and_ext(
            $_FILES['avatar']['tmp_name'],
            $_FILES['avatar']['name'],
            self::ALLOWED_MIMES
        );

        if (empty($filetype['ext']) || empty($filetype['type'])) {
            return ['success' => false, 'errors' => [__('Only JPG, PNG, GIF or WEBP images are allowed.', 'supportivo-ticketing-helpdesk')], 'url' => null];
        }

        // Second, independent confirmation that this is really an image:
        // getimagesize() parses actual image headers, catching a file
        // that merely has an image-like extension/MIME.
        $image_info = @getimagesize($_FILES['avatar']['tmp_name']);
        if ($image_info === false) {
            return ['success' => false, 'errors' => [__('The uploaded file is not a valid image.', 'supportivo-ticketing-helpdesk')], 'url' => null];
        }

        add_filter('upload_dir', [__CLASS__, 'custom_upload_dir']);
        $result = wp_handle_upload($_FILES['avatar'], [
            'test_form' => false,
            'mimes'     => self::ALLOWED_MIMES,
        ]);
        remove_filter('upload_dir', [__CLASS__, 'custom_upload_dir']);

        if (!empty($result['error'])) {
            return ['success' => false, 'errors' => [$result['error']], 'url' => null];
        }

        $old_path = get_user_meta($user_id, 'dwsup_avatar_path', true);

        // Save the new avatar first. Only once it's confirmed saved do we
        // remove the previous file — never delete-then-upload, so a
        // mid-upload failure never leaves the user without any avatar.
        update_user_meta($user_id, 'dwsup_avatar_url', $result['url']);
        update_user_meta($user_id, 'dwsup_avatar_path', $result['file']);

        if (!empty($old_path) && $old_path !== $result['file'] && file_exists($old_path)) {
            $wp_filesystem = Supportivo_File_Provider_Local::filesystem();
            if ($wp_filesystem) {
                $wp_filesystem->delete($old_path);
            }
        }

        return ['success' => true, 'errors' => [], 'url' => $result['url']];
    }

    public static function custom_upload_dir($dirs)
    {
        $dirs['subdir'] = '/' . self::UPLOAD_SUBDIR;
        $dirs['path']   = $dirs['basedir'] . $dirs['subdir'];
        $dirs['url']    = $dirs['baseurl'] . $dirs['subdir'];

        return $dirs;
    }
}
