<?php
defined('ABSPATH') || exit;

class Supportivo_File_Provider_Manager {

    /**
     * Init & register all providers
     */
    public static function init(): void {

        // Built-in Local provider
        if (class_exists('Supportivo_File_Provider_Local')) {
            Supportivo_File_Provider_Registry::register(
                new Supportivo_File_Provider_Local()
            );
        }

        /**
         * Hook for addons (Google Drive, Dropbox κλπ)
         */
        do_action('supportivo_register_file_providers');
    }

    /**
     * Get provider by key
     */
    public static function get(string $key): ?Supportivo_File_Provider_Interface {
        return Supportivo_File_Provider_Registry::get($key);
    }

    /**
     * Get default provider (from settings / filter)
     */
    public static function get_default(): Supportivo_File_Provider_Interface {

        $default_key = apply_filters(
            'supportivo_default_file_provider',
            'local'
        );

        $provider = self::get($default_key);

        if (!$provider) {
            throw new RuntimeException('File provider not found: ' . esc_html((string) $default_key));
        }

        return $provider;
    }
}