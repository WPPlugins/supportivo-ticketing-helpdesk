<?php
defined('ABSPATH') || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom tables (no WP_Query/post-type equivalent); data changes on every write, not a caching candidate
class Supportivo_Logs
{
    public static function init()
    {
        add_action('admin_post_supportivo_clear_logs', [__CLASS__, 'clear']);
        add_action('admin_post_supportivo_export_logs', [__CLASS__, 'export']);
        add_action('supportivo_cleanup_logs', [__CLASS__, 'cleanup']);
    }

    public static function insert(
        string $level,
        string $message,
        array $context = [],
        string $source = 'system'
    ) {
        global $wpdb;
        return $wpdb->insert(
            $wpdb->prefix . 'supportivo_logs',
            [
                'level'      => sanitize_text_field($level),
                'message'    => wp_kses_post($message),
                'context'    => !empty($context) ? wp_json_encode($context) : null,
                'source'     => sanitize_text_field($source),
                'created_at' => current_time('mysql'),
            ],
            ['%s', '%s', '%s', '%s', '%s']
        );
    }

    /**
     * Build WHERE clause — shared by get() and count()
     * $args['level']  = string OR array of strings
     * $args['source'] = string
     */
    private static function build_where(array $args): string
    {
        global $wpdb;
        $where = '1=1';

        if (!empty($args['level'])) {
            $levels = is_array($args['level'])
                ? array_map('sanitize_key', $args['level'])
                : [sanitize_key($args['level'])];

            $levels = array_filter($levels);

            if (count($levels) === 1) {
                $where .= $wpdb->prepare(' AND level = %s', reset($levels));
            } elseif (count($levels) > 1) {
                $placeholders = implode(',', array_fill(0, count($levels), '%s'));
                // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $placeholders always contains exactly count($levels) real %s tokens (built the line above), matching $levels 1:1
                $where .= $wpdb->prepare(" AND level IN ($placeholders)", $levels);
            }
        }

        if (!empty($args['source'])) {
            $where .= $wpdb->prepare(' AND source = %s', $args['source']);
        }

        return $where;
    }

    public static function get(array $args = [])
    {
        global $wpdb;
        $table  = $wpdb->prefix . 'supportivo_logs';
        $where  = self::build_where($args);
        $limit  = isset($args['limit'])  ? (int) $args['limit']  : 50;
        $offset = isset($args['offset']) ? (int) $args['offset'] : 0;

        return $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal; $where is already fully resolved/escaped by build_where() (each fragment goes through its own prepare() call)
                "SELECT * FROM {$table} WHERE {$where} ORDER BY created_at DESC LIMIT %d OFFSET %d",
                $limit,
                $offset
            )
        );
    }

    public static function count(array $args = [])
    {
        global $wpdb;
        $table = $wpdb->prefix . 'supportivo_logs';
        $where = self::build_where($args);
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is internal; $where is already fully resolved/escaped by build_where() (each fragment goes through its own prepare() call), nothing left to bind
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE {$where}");
    }

    public static function clear()
    {
        if (!current_user_can('manage_options')) wp_die(esc_html__('Forbidden', 'supportivo-ticketing-helpdesk'));
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST['_wpnonce'] ?? '')), 'supportivo_logs_action')) wp_die(esc_html__('Invalid nonce', 'supportivo-ticketing-helpdesk'));;

        global $wpdb;
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant ($wpdb->prefix), never user input; nothing to bind
        $wpdb->query("TRUNCATE TABLE {$wpdb->prefix}supportivo_logs");

        wp_safe_redirect(admin_url('admin.php?page=supportivo&cleared=1'));
        exit;
    }

    /**
     * Export as CSV — supports multiple levels via ?export_levels[]=error&export_levels[]=warning
     */
    public static function export()
    {
        if (!current_user_can('manage_options')) wp_die('Forbidden');
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST['_wpnonce'] ?? '')), 'supportivo_logs_action')) wp_die('Invalid nonce');

        $args = ['limit' => 99999];

        // Multi-level from export dialog
        if (!empty($_GET['export_levels']) && is_array($_GET['export_levels'])) {
            $args['level'] = array_map('sanitize_key', $_GET['export_levels']);
        } elseif (!empty($_GET['level'])) {
            $args['level'] = sanitize_key($_GET['level']);
        }

        if (!empty($_GET['source'])) {
            $args['source'] = sanitize_text_field(wp_unslash($_GET['source']));
        }

        $logs     = self::get($args);
        $filename = 'supportivo-logs-' . gmdate('Y-m-d') . '.csv';

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename=' . $filename);
        header('Pragma: no-cache');

        // php://output is a stream wrapper for the current HTTP response,
        // not a real filesystem path — WP_Filesystem has no equivalent.
        $out = fopen('php://output', 'w'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
        fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF)); // UTF-8 BOM
        fputcsv($out, ['ID', 'Date', 'Level', 'Source', 'Message', 'Context']);

        foreach ($logs as $log) {
            fputcsv($out, [
                $log->id,
                $log->created_at,
                strtoupper($log->level),
                $log->source,
                $log->message,
                $log->context ?? '',
            ]);
        }

        fclose($out); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        exit;
    }

    public static function cleanup()
    {
        $days = (int) get_option('supportivo_log_retention_days', 30);
        if ($days <= 0) return;

        global $wpdb;
        $wpdb->query( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is an internal constant, never user input
                "DELETE FROM {$wpdb->prefix}supportivo_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL %d DAY)",
                $days
            )
        );
    }
}
