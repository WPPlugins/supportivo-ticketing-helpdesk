<?php
defined('ABSPATH') || exit;

/**
 * Supportivo – File Download Handler
 *
 * Download links, ?supportivo_file_download={id}&_wpnonce=...: handled by
 * Supportivo_File_Access, like every other file link.
 */
class Supportivo_File_Download
{
    public static function init(): void
    {
        add_action('init', [__CLASS__, 'handle_download']);
    }

    /** Download links: served by the one file handler (Supportivo_File_Access). */
    public static function handle_download(): void
    {
        Supportivo_File_Access::handle('download');
    }
}
