<?php
defined('ABSPATH') || exit;

/**
 * Supportivo – File Preview Handler
 *
 * Handles secure preview for uploaded files
 * via ?supportivo_file_preview={id}&_wpnonce=...
 */
class Supportivo_File_Preview
{
    public static function init(): void
    {
        add_action('init', [__CLASS__, 'handle_preview']);
    }

    public static function handle_preview(): void
    {
        if (empty($_GET['supportivo_file_preview'])) {
            return;
        }

        $file_id = absint($_GET['supportivo_file_preview']);
        if (!$file_id) {
            wp_die(esc_html__('Invalid file', 'supportivo-ticketing-helpdesk'));
        }

        // Nonce check
        if (
            empty($_GET['_wpnonce']) ||
            !wp_verify_nonce(
                sanitize_text_field(wp_unslash($_GET['_wpnonce'])),
                'supportivo_file_preview_' . $file_id
            )
        ) {
            wp_die(esc_html__('Invalid request', 'supportivo-ticketing-helpdesk'));
        }

        // Load file (permission-aware)
        $file = Supportivo_Files::get($file_id);

        if (
            !$file ||
            empty($file->storage_driver) ||
            empty($file->storage_path)
        ) {
            wp_die(esc_html__('File missing', 'supportivo-ticketing-helpdesk'));
        }

        // Resolve via provider
        try {
            $provider = Supportivo_File_Provider_Manager::get(
                $file->storage_driver
            );

            $absolute_path = $provider->get_absolute_path(
                $file->storage_path
            );
        } catch (Throwable $e) {
            wp_die(esc_html__('File missing', 'supportivo-ticketing-helpdesk'));
        }

        if (!$absolute_path || !file_exists($absolute_path)) {
            wp_die(esc_html__('File missing', 'supportivo-ticketing-helpdesk'));
        }

        // Security headers
        nocache_headers();
        header('X-Content-Type-Options: nosniff');

        // Content headers
        header('Content-Type: ' . $file->mime_type);
        header('Content-Length: ' . filesize($absolute_path));
        header(
            'Content-Disposition: inline; filename="' .
            sanitize_file_name(basename($file->original_name)) .
            '"'
        );

        // Output file — streamed directly to the response so memory use stays
        // flat regardless of attachment size; WP_Filesystem::get_contents()
        // would buffer the whole file in memory first, which is a real
        // regression for large attachments.
        readfile($absolute_path); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
        exit;
    }
}