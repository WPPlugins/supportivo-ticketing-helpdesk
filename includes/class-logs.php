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
        // "Log retention (days)" needs this daily event; sites that update
        // without reactivating get it here.
        add_action('init', [__CLASS__, 'schedule_cleanup']);
    }

    public static function schedule_cleanup()
    {
        if (!wp_next_scheduled('supportivo_cleanup_logs')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'supportivo_cleanup_logs');
        }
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
                "SELECT * FROM {$table} WHERE {$where} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d",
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
        if (!current_user_can('manage_options')) wp_die(esc_html__('Forbidden', 'supportivo-ticketing-helpdesk'), '', ['response' => 403]);
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST['_wpnonce'] ?? '')), 'supportivo_logs_action')) wp_die(esc_html__('Invalid nonce', 'supportivo-ticketing-helpdesk'), '', ['response' => 403]);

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
        if (!current_user_can('manage_options')) wp_die(esc_html__('Forbidden', 'supportivo-ticketing-helpdesk'), '', ['response' => 403]);
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST['_wpnonce'] ?? '')), 'supportivo_logs_action')) wp_die(esc_html__('Invalid nonce', 'supportivo-ticketing-helpdesk'), '', ['response' => 403]);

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
        self::csv_row($out, ['ID', 'Date', 'Level', 'Source', 'Message', 'Context']);

        foreach ($logs as $log) {
            self::csv_row($out, [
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

    /**
     * A CSV cell a spreadsheet will show as text, never run as a formula
     * (OWASP "CSV injection"): text starting with = + - @, a tab or a
     * carriage return, also after leading spaces or line breaks, gets a
     * leading apostrophe. Plain numbers and amounts ("-5", "12.50") stay as
     * they are; so does anything that is not a string.
     */
    public static function csv_cell($value)
    {
        if (!is_string($value) || $value === '' || is_numeric($value)) {
            return $value;
        }
        $first   = $value[0];
        $trimmed = ltrim($value, " \t\r\n\0\x0B");
        if (in_array($first, ['=', '+', '-', '@', "\t", "\r"], true)
            || ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@'], true) && !is_numeric($trimmed))) {
            return "'" . $value;
        }
        return $value;
    }

    /**
     * The value a cell had before csv_cell(): the apostrophe it adds in front
     * of = + - @, a tab or a carriage return is taken off again. Only that one:
     * an apostrophe before anything else is part of the value.
     */
    public static function csv_uncell($value)
    {
        if (is_string($value) && strlen($value) > 1 && $value[0] === "'" && in_array($value[1], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return substr($value, 1);
        }
        return $value;
    }

    /**
     * Writes one CSV row the way spreadsheets read it (RFC 4180): every cell
     * through csv_cell(), a quote inside a cell doubled, and no escape
     * character, so a backslash in a value cannot end its cell early and
     * start a new one.
     *
     * @param resource $handle
     */
    public static function csv_row($handle, array $cells): void
    {
        fputcsv($handle, array_map([__CLASS__, 'csv_cell'], $cells), ',', '"', ''); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv -- php://output or memory stream, not a file
    }

    public static function cleanup()
    {
        $days = (int) get_option('supportivo_log_retention_days', 30);
        if ($days <= 0) return;

        global $wpdb;
        // created_at is in the site's time (current_time('mysql')); MySQL's
        // NOW() is in the database server's zone, which may differ.
        $cutoff = gmdate('Y-m-d H:i:s', (int) current_time('timestamp') - $days * DAY_IN_SECONDS); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- site-time cutoff, compared with site-time created_at
        $wpdb->query( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is an internal constant, never user input
                "DELETE FROM {$wpdb->prefix}supportivo_logs WHERE created_at < %s",
                $cutoff
            )
        );
    }
}
