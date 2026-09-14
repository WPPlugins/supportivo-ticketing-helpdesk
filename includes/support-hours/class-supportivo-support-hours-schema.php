<?php
defined('ABSPATH') || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom tables (no WP_Query/post-type equivalent); data changes on every write, not a caching candidate
class Supportivo_Support_Hours_Schema {

    const VERSION = 2; // current schema version

    public static function maybe_upgrade(): void {
        if (!Supportivo_Support_Hours::enabled()) {
            return;
        }

        $installed = (int) get_option('supportivo_support_hours_schema_version', 0);

        if ($installed >= self::VERSION) {
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'supportivo_time_entries';

        if (!self::table_exists($table)) {
            return;
        }

        // v1 → v2 : expires_at + expired
        if ($installed < 2) {
            self::add_column_if_missing($table, 'expires_at', "DATETIME NULL");
            self::add_column_if_missing($table, 'expired', "TINYINT(1) NOT NULL DEFAULT 0");
            self::add_index_if_missing($table, 'expires_idx', '(expires_at, expired)');
        }

        update_option('supportivo_support_hours_schema_version', self::VERSION);
    }

    /* =========================
     * Helpers
     * ========================= */

    protected static function table_exists(string $table): bool {
        global $wpdb;
        return $wpdb->get_var(
            $wpdb->prepare("SHOW TABLES LIKE %s", $table)
        ) === $table;
    }

    protected static function add_column_if_missing(string $table, string $column, string $definition): void {
        global $wpdb;

        $exists = $wpdb->get_var( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is an internal constant, never user input
            $wpdb->prepare("SHOW COLUMNS FROM {$table} LIKE %s", $column)
        );

        if (!$exists) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.SchemaChange -- table/column/definition are internal constants (never user input); one-time activation-time schema migration
            $wpdb->query("ALTER TABLE {$table} ADD {$column} {$definition}");
        }
    }

    protected static function add_index_if_missing(string $table, string $index, string $definition): void {
        global $wpdb;

        $exists = $wpdb->get_var( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is an internal constant, never user input
            $wpdb->prepare("SHOW INDEX FROM {$table} WHERE Key_name = %s", $index)
        );

        if (!$exists) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.SchemaChange -- table/index/definition are internal constants (never user input); one-time activation-time schema migration
            $wpdb->query("ALTER TABLE {$table} ADD INDEX {$index} {$definition}");
        }
    }
}