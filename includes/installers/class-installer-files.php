<?php
defined('ABSPATH') || exit;

class Supportivo_Installer_Files {

    public static function install() {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();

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

        // Polymorphic file relations (ticket / message / none)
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

        dbDelta($sql_files);
        dbDelta($sql_file_links);

        // Mark installed (versioned)
        update_option('supportivo_files_schema_version', 1, false);

        // Default options (run once)
        add_option('supportivo_files_enabled', 1);
        add_option('supportivo_files_max_size_mb', 20);

        if (class_exists('Supportivo_Debug')) {
            Supportivo_Debug::log(
                'Files schema installed/checked',
                ['version' => 1],
                'info',
                'installer_files'
            );
        }
    }
}