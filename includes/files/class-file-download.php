<?php
defined('ABSPATH') || exit;

/**
 * Supportivo – File Download Handler
 *
 * Handles secure downloads via
 * ?supportivo_file_download={id}&_wpnonce=...
 */
class Supportivo_File_Download
{
    public static function init(): void
    {
        add_action('init', [__CLASS__, 'handle_download']);
    }

    public static function handle_download(): void
    {
        if (empty($_GET['supportivo_file_download'])) {
            return;
        }

        $file_id = absint($_GET['supportivo_file_download']);
        if (!$file_id) {
            wp_die(esc_html__('Invalid file', 'supportivo-ticketing-helpdesk'));
        }

        // Nonce check
        if (
            empty($_GET['_wpnonce']) ||
            !wp_verify_nonce(
                sanitize_text_field(wp_unslash($_GET['_wpnonce'])),
                'supportivo_file_download_' . $file_id
            )
        ) {
            wp_die(esc_html__('Invalid request', 'supportivo-ticketing-helpdesk'));
        }

        // Permission-aware load
        $file = Supportivo_Files::get($file_id);
        if (!$file) {
            wp_die(esc_html__('File not found', 'supportivo-ticketing-helpdesk'));
        }

        try {
            $provider = Supportivo_File_Provider_Manager::get(
                $file->storage_driver
            );
        } catch (Throwable $e) {
            wp_die(esc_html__('Storage provider not found', 'supportivo-ticketing-helpdesk'));
        }

        // Delegate streaming to provider
        $provider->stream($file);
        exit;
    }
}
