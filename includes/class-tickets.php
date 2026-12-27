<?php
defined('ABSPATH') || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom tables (no WP_Query/post-type equivalent); data changes on every write, not a caching candidate
class Supportivo_Tickets
{
    use Supportivo_Has_Col;

    public static function table()
    {
        global $wpdb;
        return $wpdb->prefix . 'supportivo_tickets';
    }

    protected static function meta_table()
    {
        global $wpdb;
        return $wpdb->prefix . 'supportivo_ticket_meta';
    }

    protected static function domains_table()
    {
        global $wpdb;
        return $wpdb->prefix . 'supportivo_domains';
    }

    public static function has_col(string $name): bool
    {
        return in_array($name, static::columns(), true);
    }

    /**
     * Whether the current user can see every ticket, not just their own —
     * administrators and Supportivo support agents both qualify. There is
     * no per-ticket assignment system (the 'assigned_to' meta key is only
     * ever read for display, never written), so any agent can see and
     * handle any ticket rather than being scoped to specific ones.
     */
    public static function can_view_all(): bool
    {
        return current_user_can('manage_options') || current_user_can('supportivo_agent');
    }

    /* =====================================================
     * META HELPERS
     * ===================================================== */

    public static function get_meta($ticket_id, $key, $default = null)
    {
        global $wpdb;

        $ticket_id = absint($ticket_id);
        $key       = sanitize_key($key);

        if (!$ticket_id || $key === '') return $default;

        $table  = self::meta_table();
        $exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table));
        if (!$exists) return $default;

        $value = $wpdb->get_var( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is an internal constant, never user input
                "SELECT meta_value FROM {$table} WHERE ticket_id = %d AND meta_key = %s",
                $ticket_id,
                $key
            )
        );

        if ($value === null) return $default;

        $trim = trim((string) $value);
        if ($trim !== '' && ($trim[0] === '{' || $trim[0] === '[')) {
            $decoded = json_decode($trim, true);
            if (json_last_error() === JSON_ERROR_NONE) return $decoded;
        }

        return $value;
    }

    public static function set_meta($ticket_id, $key, $value)
    {
        global $wpdb;

        $ticket_id = absint($ticket_id);
        $key       = sanitize_key($key);

        if (!$ticket_id || $key === '') return false;

        $table  = self::meta_table();
        $exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table));
        if (!$exists) return false;

        if (is_array($value) || is_object($value)) {
            $value = wp_json_encode($value);
        } else {
            $value = (string) $value;
        }

        // Priority and category: a change is recorded (Supportivo_Events).
        $watched = in_array($key, ['sla_priority', 'final_category_id'], true);
        $old     = $watched ? self::get_meta($ticket_id, $key, null) : null;

        $ok = $wpdb->query( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is an internal constant, never user input
                "INSERT INTO {$table} (ticket_id, meta_key, meta_value) VALUES (%d, %s, %s) ON DUPLICATE KEY UPDATE meta_value = VALUES(meta_value)",
                $ticket_id,
                $key,
                $value
            )
        );

        if ($ok === false) {
            Supportivo_Debug::log(
                'Ticket meta write failed',
                ['ticket_id' => $ticket_id, 'meta_key' => $key, 'db_error' => $wpdb->last_error], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- 'meta_key' here is a debug-log array key, not a SQL WHERE condition
                'error',
                'tickets'
            );
        } elseif ($watched && class_exists('Supportivo_Events')) {
            Supportivo_Events::meta_changed($ticket_id, $key, $old, $value);
        }

        return (bool) $ok;
    }

    /**
     * Atomically increment (or create) an integer meta value at the DB
     * level — a read-then-write (get_meta + set_meta) in PHP would let two
     * concurrent calls both read the same starting value and both write the
     * same result, permanently undercounting by 1 per collision.
     */
    public static function increment_meta($ticket_id, $key, int $by = 1)
    {
        global $wpdb;

        $ticket_id = absint($ticket_id);
        $key       = sanitize_key($key);

        if (!$ticket_id || $key === '') return false;

        $table  = self::meta_table();
        $exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table));
        if (!$exists) return false;

        $ok = $wpdb->query( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is an internal constant, never user input
                "INSERT INTO {$table} (ticket_id, meta_key, meta_value) VALUES (%d, %s, %d) ON DUPLICATE KEY UPDATE meta_value = CAST(meta_value AS SIGNED) + VALUES(meta_value)",
                $ticket_id,
                $key,
                $by
            )
        );

        if ($ok === false) {
            Supportivo_Debug::log(
                'Ticket meta increment failed',
                ['ticket_id' => $ticket_id, 'meta_key' => $key, 'db_error' => $wpdb->last_error], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- 'meta_key' here is a debug-log array key, not a SQL WHERE condition
                'error',
                'tickets'
            );
        }

        return (bool) $ok;
    }

    public static function set_meta_many($ticket_id, array $pairs)
    {
        $ok = true;
        foreach ($pairs as $k => $v) {
            $ok = self::set_meta($ticket_id, $k, $v) && $ok;
        }
        return $ok;
    }

    /* =====================================================
     * DOMAINS HELPERS
     * ===================================================== */

    public static function get_user_domains($user_id)
    {
        global $wpdb;
        $user_id = absint($user_id);
        if (!$user_id) return [];

        $table  = self::domains_table();
        $exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table));
        if (!$exists) return [];

        $rows = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is an internal constant, never user input
                "SELECT * FROM {$table} WHERE user_id = %d ORDER BY is_primary DESC, domain ASC",
                $user_id
            )
        );

        return is_array($rows) ? $rows : [];
    }

    public static function get_primary_domain($user_id)
    {
        global $wpdb;
        $user_id = absint($user_id);
        if (!$user_id) return null;

        $table  = self::domains_table();
        $exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table));
        if (!$exists) return null;

        return $wpdb->get_row( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is an internal constant, never user input
                "SELECT * FROM {$table} WHERE user_id = %d ORDER BY is_primary DESC, id ASC LIMIT 1",
                $user_id
            )
        ) ?: null;
    }

    /* =====================================================
     * QUERIES (silent — no info logs on reads)
     * ===================================================== */

    public static function get_tickets_for_user($user_id, $page = 1, $per_page = 20)
    {
        global $wpdb;

        $user_id  = absint($user_id);
        $page     = max(1, absint($page));
        $per_page = max(1, (int) apply_filters('supportivo_tickets_per_page', $per_page));
        if ($per_page < 1) $per_page = 20;

        $offset    = ($page - 1) * $per_page;
        $table     = self::table();
        $order_col = self::has_col('updated_at') ? 'updated_at' : 'created_at';

        if (self::can_view_all()) {
            $rows = $wpdb->get_results($wpdb->prepare( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal; $order_col is whitelisted above (never raw user input)
                "SELECT * FROM {$table} ORDER BY {$order_col} DESC, id DESC LIMIT %d OFFSET %d",
                $per_page,
                $offset
            ));
        } else {
            $rows = $wpdb->get_results($wpdb->prepare( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal; $order_col is whitelisted above (never raw user input)
                "SELECT * FROM {$table} WHERE user_id = %d ORDER BY {$order_col} DESC, id DESC LIMIT %d OFFSET %d",
                $user_id,
                $per_page,
                $offset
            ));
        }

        if ($wpdb->last_error) {
            Supportivo_Debug::log('Tickets query failed', ['db_error' => $wpdb->last_error], 'error', 'tickets');
        }

        return is_array($rows) ? $rows : [];
    }

    /**
     * The extra filters of the admin Tickets list: client, priority,
     * category and how recent. Only for those who see every ticket.
     *
     * @param array<string, mixed> $args
     * @param string[]             $where
     * @param array<int, mixed>    $bind
     */
    protected static function admin_filters(array $args, array &$where, array &$bind): void
    {
        if (!self::can_view_all()) {
            return;
        }
        $meta = self::meta_table();
        $tid  = self::table() . '.id'; // the outer row, not the meta row
        if (!empty($args['client'])) {
            $where[] = 'user_id = %d';
            $bind[]  = absint($args['client']);
        }
        if (!empty($args['priority'])) {
            $priority = sanitize_key((string) $args['priority']);
            if ($priority === 'medium') {
                // The list shows a ticket with no priority as Medium.
                $where[] = "NOT EXISTS (SELECT 1 FROM {$meta} m WHERE m.ticket_id = {$tid} AND m.meta_key = 'sla_priority' AND m.meta_value <> '' AND LOWER(m.meta_value) <> 'medium')";
            } else {
                $where[] = "EXISTS (SELECT 1 FROM {$meta} m WHERE m.ticket_id = {$tid} AND m.meta_key = 'sla_priority' AND LOWER(m.meta_value) = %s)";
                $bind[]  = $priority;
            }
        }
        if (!empty($args['category'])) {
            $where[] = "EXISTS (SELECT 1 FROM {$meta} m WHERE m.ticket_id = {$tid} AND m.meta_key = 'final_category_id' AND m.meta_value = %s)";
            $bind[]  = (string) absint($args['category']);
        }
        if (!empty($args['source'])) {
            $where[] = "EXISTS (SELECT 1 FROM {$meta} m WHERE m.ticket_id = {$tid} AND m.meta_key = 'source' AND m.meta_value = %s)";
            $bind[]  = sanitize_key((string) $args['source']);
        }
        $days = ['today' => 1, '7d' => 7, '30d' => 30, '90d' => 90];
        if (!empty($args['since']) && isset($days[$args['since']])) {
            $col     = self::has_col('updated_at') ? 'COALESCE(updated_at, created_at)' : 'created_at';
            $where[] = "{$col} >= %s";
            $bind[]  = $args['since'] === 'today'
                ? current_time('Y-m-d') . ' 00:00:00'
                : gmdate('Y-m-d H:i:s', (int) current_time('timestamp') - $days[$args['since']] * DAY_IN_SECONDS); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- compared with site-time columns
        }
    }

    /** Whether any ticket came from this source (the admin list then has the filter). */
    public static function has_source(string $source): bool
    {
        global $wpdb;
        $meta = self::meta_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- internal table name, admin list
        return (bool) $wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$meta} WHERE meta_key = 'source' AND meta_value = %s LIMIT 1", $source));
    }

    /** IDs of everyone who has opened a ticket (for the admin Client filter). */
    public static function client_ids_with_tickets(): array
    {
        global $wpdb;
        $table = self::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- internal table name, admin list
        return array_map('intval', (array) $wpdb->get_col("SELECT user_id FROM {$table} WHERE user_id > 0 GROUP BY user_id ORDER BY MAX(id) DESC LIMIT 500"));
    }

    public static function get_tickets_for_user_filtered($user_id, $args = [], $page = 1, $per_page = 20)
    {
        global $wpdb;

        $user_id  = absint($user_id);
        $page     = max(1, absint($page));
        $per_page = max(1, absint($per_page));
        $offset   = ($page - 1) * $per_page;

        $table = self::table();
        $where = [];
        $bind  = [];

        if (!self::can_view_all()) {
            $where[] = 'user_id = %d';
            $bind[]  = $user_id;
        }

        if (!empty($args['status']) && $args['status'] !== 'all') {
            $where[] = 'status = %s';
            $bind[]  = sanitize_key($args['status']);
        }

        if (!empty($args['search'])) {
            $search = trim((string) $args['search']);
            if (ctype_digit($search)) {
                $where[] = 'id = %d';
                $bind[]  = (int) $search;
            } else {
                $where[] = 'title LIKE %s';
                $bind[]  = '%' . $wpdb->esc_like($search) . '%';
            }
        }

        self::admin_filters($args, $where, $bind);

        $where_sql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

        return $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
            $wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- array_merge() count always matches the %d/%s tokens in the WHERE/LIMIT clause (scanner can't see through the interpolated $where_sql)
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is an internal constant, never user input
                "SELECT * FROM {$table} {$where_sql} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d",
                array_merge($bind, [$per_page, $offset])
            )
        ) ?: [];
    }

    public static function count_tickets_for_user_filtered($user_id, $args = [])
    {
        global $wpdb;

        $user_id = absint($user_id);
        $table   = self::table();
        $where   = [];
        $bind    = [];

        if (!self::can_view_all()) {
            $where[] = 'user_id = %d';
            $bind[]  = $user_id;
        }

        if (!empty($args['status']) && $args['status'] !== 'all') {
            $where[] = 'status = %s';
            $bind[]  = sanitize_key($args['status']);
        }

        if (!empty($args['search'])) {
            $search = trim((string) $args['search']);
            if (ctype_digit($search)) {
                $where[] = 'id = %d';
                $bind[]  = (int) $search;
            } else {
                $where[] = 'title LIKE %s';
                $bind[]  = '%' . $wpdb->esc_like($search) . '%';
            }
        }

        self::admin_filters($args, $where, $bind);

        $where_sql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

        // $bind can legitimately be empty (staff/admin, no status/search
        // filter) — calling prepare() with no placeholders and no args
        // triggers a "must have a placeholder" doing_it_wrong() notice, so
        // only prepare when there's actually something to bind.
        if ($bind) {
            $count = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} {$where_sql}", $bind)); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- table name is internal; $where_sql always contains real %d/%s tokens here since we're inside if ($bind)
        } else {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where_sql is empty here (no filters active); table name is an internal constant
            $count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table} {$where_sql}");
        }

        return $count;
    }

    public static function count_tickets_for_user($user_id)
    {
        global $wpdb;
        $user_id = absint($user_id);
        $table   = self::table();

        if (current_user_can('manage_options')) {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input; no filter to bind
            return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}");
        }

        return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE user_id = %d", $user_id)); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
    }

    public static function get_ticket($ticket_id)
    {
        global $wpdb;
        $ticket_id = absint($ticket_id);
        if (!$ticket_id) return null;

        $table = self::table();
        $row   = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $ticket_id)); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input

        if ($wpdb->last_error) {
            Supportivo_Debug::log('Get ticket query failed', ['ticket_id' => $ticket_id, 'db_error' => $wpdb->last_error], 'error', 'tickets');
        }

        return $row;
    }

    public static function user_can_view($ticket, $user_id)
    {
        if (!$ticket) return false;
        if (self::can_view_all()) return true;
        return ((int) $ticket->user_id === (int) absint($user_id));
    }

    /**
     * A closed ticket takes replies only from support (administrators and
     * agents); the client sees it but cannot reopen it with a reply.
     */
    public static function user_can_reply($ticket, $user_id)
    {
        if (!self::user_can_view($ticket, $user_id)) return false;
        if (($ticket->status ?? '') !== 'closed') return true;

        $user_id = absint($user_id);
        return (bool) apply_filters('supportivo_is_support_agent', user_can($user_id, 'manage_options'), $user_id, (int) $ticket->id);
    }

    /* =====================================================
     * STATE-CHANGING OPERATIONS (logged at info)
     * ===================================================== */

    /** A new ticket whose first message could not be saved: nothing of it stays. */
    public static function discard(int $ticket_id): void
    {
        global $wpdb;
        if ($ticket_id <= 0 || Supportivo_Messages::count_messages_for_ticket($ticket_id) > 0) {
            return;
        }
        $wpdb->delete(self::meta_table(), ['ticket_id' => $ticket_id], ['%d']); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->delete($wpdb->prefix . 'supportivo_events', ['ticket_id' => $ticket_id], ['%d']); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->delete(self::table(), ['id' => $ticket_id], ['%d']); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    }

    public static function create_ticket($user_id, $title, $description = '')
    {
        global $wpdb;

        $user_id     = absint($user_id);
        $title       = supportivo_ticket_text($title, true);
        $description = wp_kses_post($description);

        if (!$user_id || $title === '') {
            Supportivo_Debug::log(
                'Ticket create rejected — invalid input',
                ['user_id' => $user_id, 'title_empty' => ($title === '')],
                'warning',
                'tickets'
            );
            return 0;
        }

        $table = self::table();
        $now   = current_time('mysql');

        $data  = [];
        $types = [];

        if (self::has_col('user_id')) {
            $data['user_id']    = $user_id;
            $types[] = '%d';
        }
        if (self::has_col('title')) {
            $data['title']      = $title;
            $types[] = '%s';
        }
        if (self::has_col('status')) {
            $data['status']     = 'open';
            $types[] = '%s';
        }
        if (self::has_col('created_at')) {
            $data['created_at'] = $now;
            $types[] = '%s';
        }
        if (self::has_col('updated_at')) {
            $data['updated_at'] = $now;
            $types[] = '%s';
        }
        if (self::has_col('description')) {
            $data['description'] = $description;
            $types[] = '%s';
        }

        $ok = $wpdb->insert($table, $data, $types);

        if ($ok === false) {
            Supportivo_Debug::log(
                'Ticket insert failed',
                ['db_error' => $wpdb->last_error, 'user_id' => $user_id],
                'error',
                'tickets'
            );
            return 0;
        }

        $ticket_id = (int) $wpdb->insert_id;

        self::set_meta_many($ticket_id, [
            'opened_at'        => $now,
            'last_activity_at' => $now,
        ]);

        Supportivo_Debug::log(
            'Ticket created',
            ['ticket_id' => $ticket_id, 'user_id' => $user_id],
            'info',
            'tickets'
        );

        return $ticket_id;
    }

    public static function touch($ticket_id)
    {
        global $wpdb;

        $ticket_id = absint($ticket_id);
        if (!$ticket_id) return false;

        $table = self::table();
        $now   = current_time('mysql');

        self::set_meta($ticket_id, 'last_activity_at', $now);

        $ok = true;

        if (self::has_col('updated_at')) {
            $ok = (bool) $wpdb->update(
                $table,
                ['updated_at' => $now],
                ['id' => $ticket_id],
                ['%s'],
                ['%d']
            );
        }

        if ($wpdb->last_error) {
            Supportivo_Debug::log('Ticket touch failed', ['ticket_id' => $ticket_id, 'db_error' => $wpdb->last_error], 'error', 'tickets');
        }

        do_action('supportivo_ticket_touched', $ticket_id);

        return $ok;
    }

    public static function mark_closed($ticket_id)
    {
        global $wpdb;

        $ticket_id = absint($ticket_id);
        if (!$ticket_id) return false;

        $table = self::table();
        $now   = current_time('mysql');

        $before = self::get_ticket($ticket_id);
        $from   = $before ? (string) ($before->status ?? '') : '';

        if (self::has_col('status')) {
            $wpdb->update($table, ['status' => 'closed'], ['id' => $ticket_id], ['%s'], ['%d']);
        }

        self::set_meta_many($ticket_id, [
            'closed_at'        => $now,
            'last_activity_at' => $now,
        ]);

        if (self::has_col('updated_at')) {
            $wpdb->update($table, ['updated_at' => $now], ['id' => $ticket_id], ['%s'], ['%d']);
        }

        if (class_exists('Supportivo_Events')) {
            Supportivo_Events::status_changed($ticket_id, $from, 'closed');
        }

        self::status_change_done($ticket_id, $from, 'closed');
        do_action('supportivo_ticket_closed', $ticket_id);

        Supportivo_Debug::log(
            'Ticket closed',
            ['ticket_id' => $ticket_id],
            'info',
            'tickets'
        );

        return true;
    }

    public static function set_status($ticket_id, $status)
    {
        global $wpdb;

        $ticket_id = absint($ticket_id);
        $status    = sanitize_key($status);

        if (!$ticket_id || !$status) return false;

        // HARD BLOCK: never allow direct close when Support Hours are enabled
        if ($status === 'closed' && class_exists('Supportivo_Support_Hours') && Supportivo_Support_Hours::enabled()) {
            Supportivo_Debug::log(
                'Blocked direct close via set_status — Support Hours enabled',
                [
                    'ticket_id' => $ticket_id,
                    'backtrace' => (defined('WP_DEBUG') && WP_DEBUG && function_exists('wp_debug_backtrace_summary')) ? wp_debug_backtrace_summary() : null,
                ],
                'warning',
                'support-hours'
            );
            return false;
        }

        if (!self::has_col('status')) return false;

        $table = self::table();
        $now   = current_time('mysql');

        $before = self::get_ticket($ticket_id);
        $from   = $before ? (string) ($before->status ?? '') : '';

        $updated = $wpdb->update(
            $table,
            ['status' => $status],
            ['id' => $ticket_id],
            ['%s'],
            ['%d']
        );

        if ($updated === false) {
            Supportivo_Debug::log('set_status failed', ['ticket_id' => $ticket_id, 'status' => $status, 'db_error' => $wpdb->last_error], 'error', 'tickets');
            return false;
        }

        self::set_meta($ticket_id, 'last_activity_at', $now);

        if (self::has_col('updated_at')) {
            $wpdb->update($table, ['updated_at' => $now], ['id' => $ticket_id], ['%s'], ['%d']);
        }

        if (class_exists('Supportivo_Events')) {
            Supportivo_Events::status_changed($ticket_id, $from, $status);
        }

        self::status_change_done($ticket_id, $from, $status);

        return true;
    }

    /**
     * Tells other code that a ticket's status changed: after every place that
     * saves one. Nothing when it stayed the same, or while the ticket is being
     * made (supportivo_ticket_created says that one). The statistics are
     * recorded apart (Supportivo_Events::status_changed()).
     */
    public static function status_change_done(int $ticket_id, string $from, string $to): void
    {
        if ($to === '' || $from === $to) {
            return;
        }
        if (class_exists('Supportivo_Events') && Supportivo_Events::is_creating() && !doing_action('supportivo_ticket_created')) {
            return;
        }
        if (self::$changes_waiting !== null) {
            self::$changes_waiting[] = [$ticket_id, $from, $to];
            return;
        }
        /** A ticket's status changed: ticket id, new status, old status. */
        do_action('supportivo_ticket_status_changed', $ticket_id, $to, $from);
    }

    /** @var array<int, array{0:int,1:string,2:string}>|null status changes told when the work under a lock is done */
    protected static $changes_waiting = null;

    /**
     * Runs $work (it takes a client's hours lock) and tells the status changes
     * it made only after the lock is free and everything is saved.
     */
    protected static function tell_changes_after(callable $work)
    {
        $outer = self::$changes_waiting;
        self::$changes_waiting = [];
        try {
            $result = $work();
        } finally {
            $changes = self::$changes_waiting;
            self::$changes_waiting = $outer;
        }
        foreach ($changes as $change) {
            self::status_change_done(...$change);
        }
        return $result;
    }

    public static function close_with_hours(int $ticket_id, int $minutes, string $note = ''): bool
    {
        $ticket = self::get_ticket($ticket_id);
        if (!$ticket) {
            Supportivo_Debug::log('close_with_hours — ticket not found', ['ticket_id' => $ticket_id], 'error', 'tickets');
            return false;
        }

        if (!Supportivo_Support_Hours::enabled()) {
            if (($ticket->status ?? '') === 'closed') {
                return false;
            }
            return self::mark_closed($ticket_id);
        }

        if ($minutes <= 0) {
            Supportivo_Debug::log('close_with_hours — minutes=0 rejected', ['ticket_id' => $ticket_id], 'warning', 'support-hours');
            return false;
        }

        // The check and the deduction run under the lock of the ticket's
        // owner (the hours' lock), so two requests at the same moment
        // (double-click, two staff tabs) cannot both see the ticket open and
        // both deduct.
        return (bool) self::tell_changes_after(static function () use ($ticket, $ticket_id, $minutes, $note) { return Supportivo_Support_Hours::with_user_lock((int) $ticket->user_id, function () use ($ticket_id, $minutes, $note) {
            $ticket = self::get_ticket($ticket_id);
            if (!$ticket || ($ticket->status ?? '') === 'closed') {
                Supportivo_Debug::log('close_with_hours — already closed, skipped', ['ticket_id' => $ticket_id], 'warning', 'tickets');
                return false;
            }

            $taken = self::deduct_for_ticket((int) $ticket->user_id, $minutes, $ticket_id, $note ?: 'Ticket closed', 'close_with_hours');
            if ($taken === null) {
                return false;
            }

            self::set_meta_many($ticket_id, [
                'hours_deducted_minutes' => $taken,
                'hours_deducted_at'      => current_time('mysql'),
                // A review left from an earlier close by the client is done.
                'hours_pending_review'   => 0,
            ]);

            return self::mark_closed($ticket_id);
        }); });
    }

    /**
     * Deducts a ticket's minutes from its owner. Returns what was really
     * taken: less than asked, or 0, when the client has no more hours (the
     * ticket is still closed or logged: staff did the work, and a client
     * without hours must not keep a ticket open); null on a lock timeout or
     * a database error.
     */
    protected static function deduct_for_ticket(int $user_id, int $minutes, int $ticket_id, string $note, string $context): ?int
    {
        if (Supportivo_Support_Hours::deduct_minutes($user_id, $minutes, $ticket_id, $note)) {
            $taken = (int) Supportivo_Support_Hours::$last_deducted;
            if (class_exists('Supportivo_Events')) {
                Supportivo_Events::hours_uncovered($ticket_id, $user_id, $minutes, $taken);
            }
            if ($taken < $minutes) {
                Supportivo_Debug::log($context . ' — not enough hours, deducted what was left', ['ticket_id' => $ticket_id, 'user_id' => $user_id, 'asked' => $minutes, 'deducted' => $taken], 'warning', 'support-hours');
            }
            return $taken;
        }

        if (Supportivo_Support_Hours::get_balance_minutes($user_id) <= 0) {
            if (class_exists('Supportivo_Events')) {
                Supportivo_Events::hours_uncovered($ticket_id, $user_id, $minutes, 0);
            }
            Supportivo_Debug::log($context . ' — client has no hours left, nothing deducted', ['ticket_id' => $ticket_id, 'user_id' => $user_id, 'asked' => $minutes], 'warning', 'support-hours');
            return 0;
        }

        Supportivo_Debug::log(
            $context . ' — deduct_minutes failed',
            ['ticket_id' => $ticket_id, 'user_id' => $user_id, 'minutes' => $minutes],
            'error',
            'support-hours'
        );
        return null;
    }

    /**
     * Close a ticket that the CLIENT (the ticket owner) is closing
     * themselves, while Support Hours is enabled. We never ask a client to
     * estimate time spent — that isn't theirs to judge — so this closes the
     * ticket immediately and flags it for staff to log the actual minutes
     * afterward via log_pending_hours().
     */
    public static function close_pending_hours_review(int $ticket_id): bool
    {
        $ticket = self::get_ticket($ticket_id);
        if (!$ticket) {
            Supportivo_Debug::log('close_pending_hours_review — ticket not found', ['ticket_id' => $ticket_id], 'error', 'tickets');
            return false;
        }

        // Under the owner's hours lock, and only for a ticket that is open:
        // a client's stale tab must not re-close a ticket staff already
        // closed with hours and open a second billing round for that work.
        $done = self::tell_changes_after(static function () use ($ticket, $ticket_id) { return Supportivo_Support_Hours::with_user_lock((int) $ticket->user_id, function () use ($ticket_id) {
            $current = self::get_ticket($ticket_id);
            if (!$current || ($current->status ?? '') === 'closed') {
                Supportivo_Debug::log('close_pending_hours_review — already closed, skipped', ['ticket_id' => $ticket_id], 'warning', 'tickets');
                return false;
            }
            if (!self::mark_closed($ticket_id)) {
                return false;
            }

            self::set_meta($ticket_id, 'hours_pending_review', 1);
            // A new round of work (the ticket was reopened after hours were
            // deducted): staff can log hours for it again.
            self::set_meta($ticket_id, 'hours_deducted_at', '');
            return true;
        }); });
        if (!$done) {
            return false;
        }

        Supportivo_Debug::log(
            'Ticket closed by client — hours pending staff review',
            ['ticket_id' => $ticket_id, 'user_id' => (int) $ticket->user_id],
            'info',
            'support-hours'
        );

        return true;
    }

    /**
     * Staff logging the actual minutes spent on a ticket that the client
     * already closed themselves (see close_pending_hours_review()). The
     * ticket is already closed, so this only deducts hours and clears the
     * pending-review flag — it never re-touches ticket status.
     */
    public static function log_pending_hours(int $ticket_id, int $minutes, string $note = ''): bool
    {
        $ticket = self::get_ticket($ticket_id);
        if (!$ticket) {
            Supportivo_Debug::log('log_pending_hours — ticket not found', ['ticket_id' => $ticket_id], 'error', 'tickets');
            return false;
        }

        if ($minutes <= 0) {
            Supportivo_Debug::log('log_pending_hours — minutes=0 rejected', ['ticket_id' => $ticket_id], 'warning', 'support-hours');
            return false;
        }

        // The check and the deduction run under the lock of the ticket's
        // owner, so a double-submit or two staff at once cannot both deduct.
        return (bool) Supportivo_Support_Hours::with_user_lock((int) $ticket->user_id, function () use ($ticket, $ticket_id, $minutes, $note) {
            // Hours for this round were already logged: never deduct twice.
            if (self::get_meta($ticket_id, 'hours_deducted_at')) {
                Supportivo_Debug::log('log_pending_hours — hours already logged, skipped', ['ticket_id' => $ticket_id], 'warning', 'support-hours');
                return false;
            }

            // Deduct from the ticket's OWNER (the client), never from the
            // staff member doing the logging.
            $taken = self::deduct_for_ticket((int) $ticket->user_id, $minutes, $ticket_id, $note ?: 'Hours logged', 'log_pending_hours');
            if ($taken === null) {
                return false;
            }

            self::set_meta_many($ticket_id, [
                'hours_deducted_minutes' => $taken,
                'hours_deducted_at'      => current_time('mysql'),
            ]);

            // Clear the pending-review flag, or the "Needs hours review"
            // badge would stay on this ticket.
            self::set_meta($ticket_id, 'hours_pending_review', 0);

            return true;
        });
    }
}
