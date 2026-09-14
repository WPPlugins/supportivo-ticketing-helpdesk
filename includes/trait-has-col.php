<?php
defined('ABSPATH') || exit;

/**
 * Trait Supportivo_Has_Col
 * Reusable schema-inspection helpers shared across model classes.
 * Provides columns() and has_col() so each model can check whether
 * a DB column exists without duplicating the SHOW COLUMNS logic.
 */
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom tables (no WP_Query/post-type equivalent); schema-inspection queries, not a caching candidate
trait Supportivo_Has_Col
{
    protected static array $columns_cache = [];

    protected static function columns(): array
    {
        global $wpdb;
        $table = static::table();

        if (isset(static::$columns_cache[$table])) {
            return static::$columns_cache[$table];
        }

        $exists = $wpdb->get_var(
            $wpdb->prepare('SHOW TABLES LIKE %s', $table)
        );

        if (!$exists) {
            if (class_exists('Supportivo_Debug')) {
                Supportivo_Debug::log(
                    'Table not found in columns()',
                    ['table' => $table],
                    'warning',
                    'schema'
                );
            }
            return static::$columns_cache[$table] = [];
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
        $rows = $wpdb->get_results("SHOW COLUMNS FROM {$table}");
        $cols = array_column($rows ?: [], 'Field');
        return static::$columns_cache[$table] = $cols;
    }

    protected static function has_col(string $name): bool
    {
        return in_array($name, static::columns(), true);
    }
}
