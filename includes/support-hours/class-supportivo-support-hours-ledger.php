<?php
defined('ABSPATH') || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom tables (no WP_Query/post-type equivalent); data changes on every write, not a caching candidate
class Supportivo_Support_Hours_Ledger {

    /** A page of a user's entries, newest first (id breaks ties within the same second). */
    public static function get_entries_for_user(int $user_id, int $limit = 50, int $offset = 0): array {
        global $wpdb;

        $table = $wpdb->prefix . 'supportivo_time_entries';

        $visible = Supportivo_Support_Hours::visible_rows_sql();

        return $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name and $visible are internal constants, never user input
                "SELECT * FROM {$table} WHERE user_id = %d{$visible} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d",
                $user_id,
                max(1, $limit),
                max(0, $offset)
            )
        ) ?: [];
    }

    /** How many entries a user has. */
    public static function count_entries_for_user(int $user_id): int {
        global $wpdb;

        $table = $wpdb->prefix . 'supportivo_time_entries';

        $visible = Supportivo_Support_Hours::visible_rows_sql();

        return (int) $wpdb->get_var( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name and $visible are internal constants, never user input
            $wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE user_id = %d{$visible}", $user_id)
        );
    }
}