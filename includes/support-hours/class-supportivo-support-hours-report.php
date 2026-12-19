<?php
defined('ABSPATH') || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom tables (no WP_Query/post-type equivalent); data changes on every write, not a caching candidate
class Supportivo_Support_Hours_Report
{

    public static function table(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'supportivo_time_entries';
    }

    /**
     * Safe schema migrations:
     * - minutes signed
     * - add expires_at
     * - add user_date index only if missing
     */
    public static function maybe_migrate_schema(): void
    {
        global $wpdb;

        $table = self::table();

        $exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table));
        if (!$exists) return;

        // minutes unsigned -> signed
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input; no values to bind
        $col = $wpdb->get_row("SHOW COLUMNS FROM {$table} LIKE 'minutes'");
        if ($col && !empty($col->Type) && stripos($col->Type, 'unsigned') !== false) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.SchemaChange -- table name is internal; one-time activation-time schema migration, no user input
            $wpdb->query("ALTER TABLE {$table} MODIFY minutes INT NOT NULL");
        }

        // expires_at column (nullable)
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input; no values to bind
        $expires = $wpdb->get_var("SHOW COLUMNS FROM {$table} LIKE 'expires_at'");
        if (!$expires) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.SchemaChange -- table name is internal; one-time activation-time schema migration, no user input
            $wpdb->query("ALTER TABLE {$table} ADD COLUMN expires_at DATETIME NULL AFTER created_at");
            // useful index (optional)
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.SchemaChange -- table name is internal; one-time activation-time schema migration, no user input
            $wpdb->query("ALTER TABLE {$table} ADD INDEX expires_at (expires_at)");
        }

        // index user_date (user_id, created_at) only if missing
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input; no values to bind
        $idx = $wpdb->get_results("SHOW INDEX FROM {$table} WHERE Key_name = 'user_date'");
        if (empty($idx)) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.SchemaChange -- table name is internal; one-time activation-time schema migration, no user input
            $wpdb->query("ALTER TABLE {$table} ADD INDEX user_date (user_id, created_at)");
        }
    }

    // ... (όλα τα υπόλοιπα methods σου ΜΕΝΟΥΝ όπως είναι)
    // κράτα τα ίδια get_monthly_overview(), get_user_monthly_entries(), etc.

    protected static function month_range(int $year, int $month): array
    {
        $year  = max(1970, $year);
        $month = min(12, max(1, $month));

        $from = sprintf('%04d-%02d-01 00:00:00', $year, $month);
        $toTs = strtotime($from . ' +1 month');
        $to   = gmdate('Y-m-d H:i:s', $toTs);

        return [$from, $to];
    }

    public static function get_monthly_overview(int $year, int $month, int $page = 1, int $per_page = 30, string $search = ''): array
    {
        global $wpdb;

        $page     = max(1, $page);
        $per_page = min(200, max(1, $per_page));
        $offset   = ($page - 1) * $per_page;

        [$from, $to] = self::month_range($year, $month);

        $table = self::table();
        $users = $wpdb->users;

        $where = "te.created_at >= %s AND te.created_at < %s" . Supportivo_Support_Hours::visible_rows_sql('te.');
        $used  = Supportivo_Support_Hours::used_minutes_sql('te.');
        $bind  = [$from, $to];

        if ($search !== '') {
            $where .= " AND (u.user_login LIKE %s OR u.user_email LIKE %s OR u.display_name LIKE %s)";
            $like = '%' . $wpdb->esc_like($search) . '%';
            array_push($bind, $like, $like, $like);
        }

        $total_users = (int) $wpdb->get_var($wpdb->prepare( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table names are internal constants, never user input
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- table names are internal; $where always contains real %s tokens (set unconditionally above)
            "SELECT COUNT(DISTINCT te.user_id) FROM {$table} te INNER JOIN {$users} u ON u.ID = te.user_id WHERE {$where}",
            $bind
        ));

        $rows = $wpdb->get_results($wpdb->prepare( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- table names are internal; array_merge() count always matches the %s/%d tokens in the WHERE/LIMIT clause (scanner can't see through the interpolated $where)
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- table names are internal; $where always contains real %s tokens (set unconditionally above)
            "SELECT te.user_id, u.display_name, u.user_email, SUM(CASE WHEN te.minutes > 0 THEN te.minutes ELSE 0 END) AS credited_minutes, SUM({$used}) AS used_minutes, SUM(te.minutes) AS net_minutes, (SELECT COALESCE(SUM(te2.minutes), 0) FROM {$table} te2 WHERE te2.user_id = te.user_id) AS balance_minutes FROM {$table} te INNER JOIN {$users} u ON u.ID = te.user_id WHERE {$where} GROUP BY te.user_id ORDER BY used_minutes DESC, credited_minutes DESC LIMIT %d OFFSET %d",
            array_merge($bind, [$per_page, $offset])
        ), ARRAY_A);
        if (!is_array($rows)) $rows = [];

        // Αντικατάσταση balance_minutes με το πραγματικό balance (expiry-aware)
        foreach ($rows as &$r) {
            $r['balance_minutes'] = Supportivo_Support_Hours::get_balance_minutes((int) $r['user_id']);
        }
        unset($r);

        // KPI totals over the WHOLE matching set (not just this page) — a
        // separate unpaginated aggregate query, since summing $rows in PHP
        // only reflects the current page.
        $totals = $wpdb->get_row($wpdb->prepare( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table names are internal constants, never user input
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- table names are internal; $where always contains real %s tokens (set unconditionally above)
            "SELECT COALESCE(SUM(CASE WHEN te.minutes > 0 THEN te.minutes ELSE 0 END), 0) AS credited_minutes, COALESCE(SUM({$used}), 0) AS used_minutes, COALESCE(SUM(te.minutes), 0) AS net_minutes FROM {$table} te INNER JOIN {$users} u ON u.ID = te.user_id WHERE {$where}",
            $bind
        ), ARRAY_A);

        return [
            'rows'        => $rows,
            'total_users' => $total_users,
            'from'        => $from,
            'to'          => $to,
            'kpi'         => [
                'credited_minutes' => (int) ($totals['credited_minutes'] ?? 0),
                'used_minutes'     => (int) ($totals['used_minutes'] ?? 0),
                'net_minutes'      => (int) ($totals['net_minutes'] ?? 0),
            ],
        ];
    }

    public static function get_user_monthly_entries(int $user_id, int $year, int $month, int $page = 1, int $per_page = 50): array
    {
        global $wpdb;

        $user_id  = absint($user_id);
        $page     = max(1, $page);
        $per_page = min(200, max(1, $per_page));
        $offset   = ($page - 1) * $per_page;

        [$from, $to] = self::month_range($year, $month);

        $table   = self::table();
        $visible = Supportivo_Support_Hours::visible_rows_sql();

        $total = (int) $wpdb->get_var( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is an internal constant, never user input
                "SELECT COUNT(*) FROM {$table} WHERE user_id = %d AND created_at >= %s AND created_at < %s{$visible}",
                $user_id,
                $from,
                $to
            )
        );

        $entries = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is an internal constant, never user input
                "SELECT * FROM {$table} WHERE user_id = %d AND created_at >= %s AND created_at < %s{$visible} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d",
                $user_id,
                $from,
                $to,
                $per_page,
                $offset
            ),
            ARRAY_A
        );
        if (!is_array($entries)) $entries = [];

        return [
            'entries' => $entries,
            'total'   => $total,
            'from'    => $from,
            'to'      => $to,
        ];
    }

    public static function get_user_lifetime_totals(int $user_id): array
    {
        global $wpdb;

        $user_id = absint($user_id);
        $table   = self::table();
        $visible = Supportivo_Support_Hours::visible_rows_sql();
        $used    = Supportivo_Support_Hours::used_minutes_sql();

        $row = $wpdb->get_row( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is an internal constant, never user input
                "SELECT COALESCE(SUM(CASE WHEN minutes > 0 THEN minutes ELSE 0 END), 0) AS credited_minutes, COALESCE(SUM({$used}), 0) AS used_minutes, COALESCE(SUM(minutes), 0) AS balance_minutes FROM {$table} WHERE user_id = %d{$visible}",
                $user_id
            ),
            ARRAY_A
        );

        return [
            'credited_minutes' => (int) ($row['credited_minutes'] ?? 0),
            'used_minutes'     => (int) ($row['used_minutes'] ?? 0),
            'balance_minutes'  => (int) ($row['balance_minutes'] ?? 0),
        ];
    }

    public static function format_minutes(int $minutes): string
    {
        $minutes = (int) $minutes;
        $sign = $minutes < 0 ? '-' : '';
        $m = abs($minutes);
        $h = intdiv($m, 60);
        $r = $m % 60;
        return sprintf(
            '%s%d%s %02d%s',
            $sign,
            $h,
            _x('h', 'hour abbreviation', 'supportivo-ticketing-helpdesk'),
            $r,
            _x('m', 'minute abbreviation', 'supportivo-ticketing-helpdesk')
        );
    }
}
