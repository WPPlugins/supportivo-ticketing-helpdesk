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
                "SELECT * FROM {$table} ORDER BY {$order_col} DESC LIMIT %d OFFSET %d",
                $per_page,
                $offset
            ));
        } else {
            $rows = $wpdb->get_results($wpdb->prepare( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal; $order_col is whitelisted above (never raw user input)
                "SELECT * FROM {$table} WHERE user_id = %d ORDER BY {$order_col} DESC LIMIT %d OFFSET %d",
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

        $where_sql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

        return $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
            $wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- array_merge() count always matches the %d/%s tokens in the WHERE/LIMIT clause (scanner can't see through the interpolated $where_sql)
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is an internal constant, never user input
                "SELECT * FROM {$table} {$where_sql} ORDER BY created_at DESC LIMIT %d OFFSET %d",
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

    /* =====================================================
     * STATE-CHANGING OPERATIONS (logged at info)
     * ===================================================== */

    public static function create_ticket($user_id, $title, $description = '')
    {
        global $wpdb;

        $user_id     = absint($user_id);
        $title       = sanitize_text_field($title);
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
            ['ticket_id' => $ticket_id, 'user_id' => $user_id, 'title' => $title],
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

        do_action('supportivo_ticket_status_changed', $ticket_id, $status);

        return true;
    }

    public static function close_with_hours(int $ticket_id, int $minutes, string $note = ''): bool
    {
        $ticket = self::get_ticket($ticket_id);
        if (!$ticket) {
            Supportivo_Debug::log('close_with_hours — ticket not found', ['ticket_id' => $ticket_id], 'error', 'tickets');
            return false;
        }

        // Idempotency guard — a double-submit (double-click, network retry)
        // on an already-closed ticket must never deduct hours a second time.
        if (($ticket->status ?? '') === 'closed') {
            Supportivo_Debug::log('close_with_hours — already closed, skipped', ['ticket_id' => $ticket_id], 'warning', 'tickets');
            return false;
        }

        $user_id = (int) $ticket->user_id;

        if (!Supportivo_Support_Hours::enabled()) {
            return self::mark_closed($ticket_id);
        }

        if ($minutes <= 0) {
            Supportivo_Debug::log('close_with_hours — minutes=0 rejected', ['ticket_id' => $ticket_id], 'warning', 'support-hours');
            return false;
        }

        $ok = Supportivo_Support_Hours::deduct_minutes(
            $user_id,
            $minutes,
            $ticket_id,
            $note ?: 'Ticket closed'
        );

        if (!$ok) {
            Supportivo_Debug::log(
                'close_with_hours — deduct_minutes failed',
                ['ticket_id' => $ticket_id, 'user_id' => $user_id, 'minutes' => $minutes],
                'error',
                'support-hours'
            );
            return false;
        }

        self::set_meta_many($ticket_id, [
            'hours_deducted_minutes' => $minutes,
            'hours_deducted_at'      => current_time('mysql'),
        ]);

        return self::mark_closed($ticket_id);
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

        if (!self::mark_closed($ticket_id)) {
            return false;
        }

        self::set_meta($ticket_id, 'hours_pending_review', 1);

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

        // Idempotency guard — hours for this ticket were already logged
        // (double-submit / network retry); never deduct a second time.
        if (self::get_meta($ticket_id, 'hours_deducted_at')) {
            Supportivo_Debug::log('log_pending_hours — hours already logged, skipped', ['ticket_id' => $ticket_id], 'warning', 'support-hours');
            return false;
        }

        // Deduct from the ticket's OWNER (the client) — never from whichever
        // staff member happens to be doing the logging.
        $owner_id = (int) $ticket->user_id;

        $ok = Supportivo_Support_Hours::deduct_minutes(
            $owner_id,
            $minutes,
            $ticket_id,
            $note ?: 'Hours logged'
        );

        if (!$ok) {
            Supportivo_Debug::log(
                'log_pending_hours — deduct_minutes failed',
                ['ticket_id' => $ticket_id, 'user_id' => $owner_id, 'minutes' => $minutes],
                'error',
                'support-hours'
            );
            return false;
        }

        self::set_meta_many($ticket_id, [
            'hours_deducted_minutes' => $minutes,
            'hours_deducted_at'      => current_time('mysql'),
        ]);

        // Clear the pending-review flag now that hours have actually been
        // logged — otherwise the "Needs hours review" badge would stay
        // stuck on this ticket forever.
        self::set_meta($ticket_id, 'hours_pending_review', 0);

        return true;
    }
}
