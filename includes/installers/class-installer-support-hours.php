<?php
defined('ABSPATH') || exit;

class Supportivo_Installer_Support_Hours {

    public static function install() {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();

        $table = $wpdb->prefix . 'supportivo_time_entries';

        $sql = "CREATE TABLE $table (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            ticket_id BIGINT UNSIGNED NULL,
            minutes INT NOT NULL,
            note TEXT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY user_id (user_id),
            KEY ticket_id (ticket_id),
            KEY created_at (created_at)
        ) $charset;";

        dbDelta($sql);

        update_option('supportivo_support_hours_schema_version', 1, false);

        // Default options (run once)
        add_option('supportivo_hours_enabled', 0);
        add_option('supportivo_hours_required', 0);
        add_option('supportivo_hours_expiration', 0);

        if (class_exists('Supportivo_Debug')) {
            Supportivo_Debug::log(
                'Support Hours schema installed/checked',
                ['version' => 1],
                'info',
                'installer_support_hours'
            );
        }
    }
}