<?php
defined('ABSPATH') || exit;

/**
 * Tables for future statistics (1.0.5): the events table and the extra
 * columns of the hours ledger. Runs on every load but does nothing once the
 * stored version is current, so a site updated from 1.0.4 (free or Premium)
 * gets them without reactivation; safe to run again.
 */
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- custom tables; one-time, versioned schema migration with internal names only
class Supportivo_Stats_Schema
{
    const VERSION = 1;
    const OPTION  = 'supportivo_stats_schema_version';

    public static function maybe_upgrade(): void
    {
        if ((int) get_option(self::OPTION, 0) >= self::VERSION) {
            return;
        }
        self::install();
    }

    /** Creates or completes both tables; the version is stored only when both are complete. */
    public static function install(): void
    {
        global $wpdb;

        $charset = $wpdb->get_charset_collate();
        $events  = $wpdb->prefix . 'supportivo_events';

        if (!function_exists('dbDelta')) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        }

        // One row per event. Only ids, numbers and times (data holds a small
        // JSON object of such values). created_at is UTC.
        dbDelta("CREATE TABLE $events (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            event_type VARCHAR(40) NOT NULL DEFAULT '',
            ticket_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            client_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            actor_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            object_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            data VARCHAR(1000) NOT NULL DEFAULT '',
            from_history TINYINT(1) NOT NULL DEFAULT 0,
            PRIMARY KEY  (id),
            KEY client_id (client_id),
            KEY ticket_id (ticket_id),
            KEY type_date (event_type,created_at),
            KEY created_at (created_at)
        ) $charset;");

        $ledger = $wpdb->prefix . 'supportivo_time_entries';
        $ledger_ok = self::table_exists($ledger);
        if ($ledger_ok) {
            // What the movement is, what it came from, what was paid, the
            // balance after it, who made it (0 = the system) and when (UTC).
            $columns = [
                'kind'            => "VARCHAR(32) NOT NULL DEFAULT ''",
                'order_id'        => 'BIGINT UNSIGNED NOT NULL DEFAULT 0',
                'subscription_id' => 'BIGINT UNSIGNED NOT NULL DEFAULT 0',
                'ref_id'          => 'BIGINT UNSIGNED NOT NULL DEFAULT 0',
                'amount'          => 'DECIMAL(19,4) NULL',
                'currency'        => "VARCHAR(3) NOT NULL DEFAULT ''",
                'balance_after'   => 'INT NULL',
                'actor_id'        => 'BIGINT UNSIGNED NULL',
                'created_utc'     => 'DATETIME NULL',
                'from_history'    => 'TINYINT(1) NOT NULL DEFAULT 0',
            ];
            foreach ($columns as $column => $definition) {
                self::add_column_if_missing($ledger, $column, $definition);
            }
            self::add_index_if_missing($ledger, 'kind_date', '(kind, created_utc)');
            self::add_index_if_missing($ledger, 'order_id', '(order_id)');
            self::add_index_if_missing($ledger, 'subscription_id', '(subscription_id)');
            self::add_index_if_missing($ledger, 'ref_id', '(ref_id)');
            self::add_index_if_missing($ledger, 'user_date', '(user_id, created_utc)');
            $ledger_ok = self::has_column($ledger, 'from_history');
        }

        if (self::table_exists($events) && $ledger_ok) {
            update_option(self::OPTION, self::VERSION);
            // The history before 1.0.5 is filled once, in small runs.
            if (class_exists('Supportivo_Events')) {
                Supportivo_Events::schedule_backfill();
            }
        }
    }

    protected static function table_exists(string $table): bool
    {
        global $wpdb;
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table;
    }

    protected static function has_column(string $table, string $column): bool
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
        return (bool) $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$table} LIKE %s", $column));
    }

    protected static function add_column_if_missing(string $table, string $column, string $definition): void
    {
        global $wpdb;
        if (!self::has_column($table, $column)) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table/column/definition are internal constants, never user input
            $wpdb->query("ALTER TABLE {$table} ADD {$column} {$definition}");
        }
    }

    protected static function add_index_if_missing(string $table, string $index, string $definition): void
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
        if (!$wpdb->get_var($wpdb->prepare("SHOW INDEX FROM {$table} WHERE Key_name = %s", $index))) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table/index/definition are internal constants, never user input
            $wpdb->query("ALTER TABLE {$table} ADD INDEX {$index} {$definition}");
        }
    }
}
