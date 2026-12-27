<?php
defined('ABSPATH') || exit;

/**
 * Records what happens to tickets (and, in Premium, to hours subscriptions)
 * for future statistics: one row per event in {prefix}supportivo_events.
 * Recording only: nothing here changes what the plugin does, and a failed
 * write never stops the ticket or payment it describes (the error goes to
 * the PHP error log and the Supportivo log).
 *
 * Only ids, numbers and times are stored: never message text, names,
 * email addresses or IP addresses. Times are UTC.
 */
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, write-once rows; not a caching candidate
class Supportivo_Events
{
    /** Where the ticket being created comes from (set by the creating request). */
    public static $ticket_source = '';

    /** Who closes the tickets of this request when it is not a person: 'auto' (autoclose). */
    public static $close_by = '';

    /** A ticket is being created in this request: its first message is not a reply. */
    protected static $creating = false;

    public static function init(): void
    {
        add_action('supportivo_before_ticket_create', [__CLASS__, 'before_ticket_create']);
        add_action('supportivo_ticket_created', [__CLASS__, 'ticket_created'], 99, 3);

        // Personal data: a deleted or erased user's rows stay (totals stay
        // right) but lose the link to that user.
        add_action('deleted_user', [__CLASS__, 'forget_user']);
        add_filter('wp_privacy_personal_data_erasers', [__CLASS__, 'register_eraser']);

        add_action('supportivo_stats_backfill', [__CLASS__, 'run_backfill']);
    }

    public static function table(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'supportivo_events';
    }

    /**
     * Writes one event. $fields: ticket_id, client_id, actor_id (default: the
     * current user, 0 = the system), object_id (an order or a subscription),
     * at (UTC 'Y-m-d H:i:s', default now), from_history.
     */
    public static function record(string $type, array $fields = [], array $data = []): bool
    {
        try {
            global $wpdb;

            if ((int) get_option('supportivo_stats_schema_version', 0) < 1) {
                return false; // tables not there yet (migration runs on the next load)
            }

            $row = [
                'event_type'   => substr(sanitize_key($type), 0, 40),
                'ticket_id'    => absint($fields['ticket_id'] ?? 0),
                'client_id'    => absint($fields['client_id'] ?? 0),
                'actor_id'     => absint(array_key_exists('actor_id', $fields) ? $fields['actor_id'] : get_current_user_id()),
                'object_id'    => absint($fields['object_id'] ?? 0),
                'created_at'   => self::utc_or_now($fields['at'] ?? ''),
                'data'         => self::encode($data),
                'from_history' => empty($fields['from_history']) ? 0 : 1,
            ];

            $suppress = $wpdb->suppress_errors(true);
            $ok       = (bool) $wpdb->insert(self::table(), $row, ['%s', '%d', '%d', '%d', '%d', '%s', '%s', '%d']);
            $error    = $wpdb->last_error;
            $wpdb->suppress_errors($suppress);

            if (!$ok) {
                self::failed($type, $error);
            }
            return $ok;
        } catch (\Throwable $e) {
            self::failed($type, $e->getMessage());
            return false;
        }
    }

    protected static function failed(string $type, string $error): void
    {
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- the event could not be written; the request goes on, the admin can see why
        error_log('Supportivo: event "' . $type . '" not recorded: ' . $error);
        if (class_exists('Supportivo_Debug')) {
            Supportivo_Debug::log('Event not recorded', ['event' => $type, 'db_error' => $error], 'error', 'events');
        }
    }

    /** Keeps only numbers, booleans, null and short plain tokens (statuses, dates): never free text. */
    public static function encode(array $data): string
    {
        $clean = [];
        foreach ($data as $key => $value) {
            $key = substr(sanitize_key((string) $key), 0, 30);
            if ($key === '') {
                continue;
            }
            if (is_int($value) || is_float($value) || is_bool($value) || $value === null) {
                $clean[$key] = $value;
            } elseif (is_string($value) && preg_match('/^[A-Za-z0-9_.:\- ]{0,40}$/', $value)) {
                $clean[$key] = $value;
            }
        }
        $json = $clean ? (string) wp_json_encode($clean) : '';
        return strlen($json) <= 1000 ? $json : '';
    }

    protected static function utc_or_now($at): string
    {
        $at = is_string($at) ? $at : '';
        return preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $at) ? $at : current_time('mysql', true);
    }

    /** A site-time date ('Y-m-d H:i:s') as UTC, '' when empty or invalid. */
    public static function to_utc($local): string
    {
        $local = is_string($local) ? trim($local) : '';
        if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $local) || $local === '0000-00-00 00:00:00') {
            return '';
        }
        return get_gmt_from_date($local);
    }

    /* =====================================================
     * TICKETS
     * ===================================================== */

    /** Category, priority and SLA deadline of a ticket, as stored now. */
    public static function ticket_context(int $ticket_id): array
    {
        if (!class_exists('Supportivo_Tickets')) {
            return [];
        }
        $category = (int) Supportivo_Tickets::get_meta($ticket_id, 'final_category_id', 0);
        if (!$category) {
            $category = (int) Supportivo_Tickets::get_meta($ticket_id, 'category_id', 0);
        }
        $context = [
            'category' => $category ?: null,
            'priority' => (string) Supportivo_Tickets::get_meta($ticket_id, 'sla_priority', '') ?: null,
        ];
        $deadline = self::to_utc((string) Supportivo_Tickets::get_meta($ticket_id, 'sla_deadline', ''));
        if ($deadline !== '') {
            $context['sla_deadline'] = $deadline;
        }
        return $context;
    }

    protected static function ticket_owner(int $ticket_id): int
    {
        $ticket = class_exists('Supportivo_Tickets') ? Supportivo_Tickets::get_ticket($ticket_id) : null;
        return $ticket ? (int) $ticket->user_id : 0;
    }

    public static function before_ticket_create(): void
    {
        self::$creating = true;
    }

    public static function ticket_created($ticket_id, $user_id = 0, $message_id = 0): void
    {
        self::$creating = false;
        $ticket_id      = (int) $ticket_id;
        $data           = ['source' => self::$ticket_source !== '' ? self::$ticket_source : 'portal'] + self::ticket_context($ticket_id);
        self::record('ticket_created', [
            'ticket_id' => $ticket_id,
            'client_id' => (int) $user_id ?: self::ticket_owner($ticket_id),
            'object_id' => (int) $message_id,
        ], $data);
        self::$ticket_source = '';
    }

    /**
     * A saved message: a reply by the client or by the team (anyone who is
     * not the ticket's owner), the team's first reply, and the status
     * change the message caused (a client reply on a closed ticket reopens it).
     */
    public static function ticket_message(int $ticket_id, int $message_id, int $author_id, string $old_status, string $new_status, bool $first_team_reply): void
    {
        if (self::$creating) {
            return; // the opening message is part of ticket_created
        }
        $owner   = self::ticket_owner($ticket_id);
        $role    = $author_id && $author_id === $owner ? 'client' : 'team';
        $context = self::ticket_context($ticket_id);
        $fields  = ['ticket_id' => $ticket_id, 'client_id' => $owner, 'actor_id' => $author_id, 'object_id' => $message_id];

        self::record('ticket_reply', $fields, ['role' => $role] + $context);
        if ($first_team_reply) {
            self::record('ticket_first_team_reply', $fields, $context);
        }
        self::status_changed($ticket_id, $old_status, $new_status, $role, $author_id);
    }

    /** The ticket was made, or could not be: what follows in this request is not part of it. */
    public static function creation_ended(): void
    {
        self::$creating      = false;
        self::$ticket_source = '';
    }

    /** A ticket is being made in this request: what happens to it is part of ticket_created. */
    public static function is_creating(): bool
    {
        return self::$creating;
    }

    /** A status change, with reopen and close as their own events. */
    public static function status_changed(int $ticket_id, string $old_status, string $new_status, string $by = '', ?int $actor_id = null): void
    {
        if ($new_status === '' || $old_status === $new_status) {
            return;
        }
        $actor_id = $actor_id ?? get_current_user_id();
        $owner    = self::ticket_owner($ticket_id);
        if ($by === '') {
            $by = self::$close_by !== '' ? self::$close_by : (!$actor_id ? 'system' : ($actor_id === $owner ? 'client' : 'team'));
        }
        $fields  = ['ticket_id' => $ticket_id, 'client_id' => $owner, 'actor_id' => self::$close_by !== '' ? 0 : $actor_id];
        $context = self::ticket_context($ticket_id);

        self::record('ticket_status_changed', $fields, ['from' => $old_status ?: null, 'to' => $new_status, 'by' => $by] + $context);
        if ($new_status === 'closed') {
            self::record('ticket_closed', $fields, ['by' => $by] + $context);
        } elseif ($old_status === 'closed') {
            self::record('ticket_reopened', $fields, ['by' => $by] + $context);
        }
    }

    /** Priority or category changed after the ticket was created. */
    public static function meta_changed(int $ticket_id, string $key, $old, $new): void
    {
        if (self::$creating || (string) $old === (string) $new || $old === null || $old === '') {
            return; // set while creating: part of ticket_created
        }
        $type = $key === 'sla_priority' ? 'ticket_priority_changed' : 'ticket_category_changed';
        $norm = function ($v) use ($key) {
            return $key === 'sla_priority' ? (preg_match('/^[a-z0-9_-]{1,40}$/', (string) $v) ? (string) $v : null) : (int) $v;
        };
        self::record($type, ['ticket_id' => $ticket_id, 'client_id' => self::ticket_owner($ticket_id)], ['from' => $norm($old), 'to' => $norm($new)]);
    }

    /** Work charged to a ticket that the client's hours did not cover. */
    public static function hours_uncovered(int $ticket_id, int $client_id, int $asked, int $charged): void
    {
        if ($asked <= $charged) {
            return;
        }
        self::record('hours_uncovered', ['ticket_id' => $ticket_id, 'client_id' => $client_id], [
            'minutes' => $asked - $charged,
            'asked'   => $asked,
            'charged' => $charged,
        ] + self::ticket_context($ticket_id));
    }

    /* =====================================================
     * PERSONAL DATA
     * ===================================================== */

    /**
     * Rows stay, without the link to the user (events and hours movements).
     * On a network an account is deleted for all its sites at once, with one
     * call: every site's rows are unlinked then.
     */
    public static function forget_user($user_id): int
    {
        $user_id = absint($user_id);
        if (!$user_id) {
            return 0;
        }
        if (!is_multisite() || get_userdata($user_id)) {
            return self::forget_user_here($user_id); // only removed from this site
        }
        $changed = 0;
        foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $site) {
            switch_to_blog((int) $site);
            $changed += self::forget_user_here($user_id);
            restore_current_blog();
        }
        return $changed;
    }

    protected static function forget_user_here(int $user_id): int
    {
        global $wpdb;
        $changed = 0;
        try {
            $suppress = $wpdb->suppress_errors(true);
            $events   = self::table();
            $ledger   = $wpdb->prefix . 'supportivo_time_entries';
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table names are internal constants
            $changed += (int) $wpdb->query($wpdb->prepare("UPDATE {$events} SET client_id = 0 WHERE client_id = %d", $user_id));
            $changed += (int) $wpdb->query($wpdb->prepare("UPDATE {$events} SET actor_id = 0 WHERE actor_id = %d", $user_id));
            $changed += (int) $wpdb->query($wpdb->prepare("UPDATE {$ledger} SET user_id = 0 WHERE user_id = %d", $user_id));
            if ((int) get_option('supportivo_stats_schema_version', 0) >= 1) {
                $changed += (int) $wpdb->query($wpdb->prepare("UPDATE {$ledger} SET actor_id = 0 WHERE actor_id = %d", $user_id));
            }
            // phpcs:enable
            $wpdb->suppress_errors($suppress);
        } catch (\Throwable $e) {
            self::failed('forget_user', $e->getMessage());
        }
        return $changed;
    }

    public static function register_eraser($erasers)
    {
        $erasers['supportivo-statistics'] = [
            'eraser_friendly_name' => __('Supportivo statistics', 'supportivo-ticketing-helpdesk'),
            'callback'             => [__CLASS__, 'erase_personal_data'],
        ];
        return $erasers;
    }

    /**
     * Supportivo's eraser. The statistics (also the sign-in records) hold only ids, numbers and times
     * (no names, emails, IPs or message texts). While the account exists its
     * hours movements and events stay linked to it, so its balance and
     * history stay right; they lose the link only when the account itself is
     * deleted (forget_user() on deleted_user). Nothing is removed here.
     */
    public static function erase_personal_data($email, $page = 1): array
    {
        $user     = get_user_by('email', (string) $email);
        $messages = [];
        $kept     = false;
        if ($user) {
            global $wpdb;
            $uid     = (int) $user->ID;
            $ledger  = $wpdb->prefix . 'supportivo_time_entries';
            $events  = self::table();
            $signins = ['login_code_sent', 'login_code_failed', 'login_locked', 'login_blocked', 'login_success', 'email_verified'];
            $in      = implode(',', array_fill(0, count($signins), '%s'));
            $suppress = $wpdb->suppress_errors(true); // a table not made yet counts as empty
            // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table names are internal constants; placeholders built from a fixed list
            $hours  = (bool) $wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$ledger} WHERE user_id = %d LIMIT 1", $uid));
            $signed = (bool) $wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$events} WHERE client_id = %d AND event_type IN ({$in}) LIMIT 1", array_merge([$uid], $signins)));
            $other  = (bool) $wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$events} WHERE client_id = %d AND event_type NOT IN ({$in}) LIMIT 1", array_merge([$uid], $signins)));
            // phpcs:enable
            $wpdb->suppress_errors($suppress);
            if ($hours) {
                $messages[] = __('Supportivo keeps this account\'s support hours and their history (IDs, minutes and times only) while the account exists, so its balance stays right. They are unlinked from the person when the account is deleted.', 'supportivo-ticketing-helpdesk');
            }
            if ($signed) {
                $messages[] = __('Supportivo keeps this account\'s sign-in records (what happened and when, with no IP address or email) for the account\'s security while the account exists. They are unlinked from the person when the account is deleted.', 'supportivo-ticketing-helpdesk');
            }
            if ($other && !$hours) {
                $messages[] = __('Supportivo keeps this account\'s statistics (IDs, numbers and times only, no texts) while the account exists. They are unlinked from the person when the account is deleted.', 'supportivo-ticketing-helpdesk');
            }
            $kept = $hours || $signed || $other;
        }
        return [
            'items_removed'  => false,
            'items_retained' => $kept,
            'messages'       => $messages,
            'done'           => true,
        ];
    }

    /* =====================================================
     * HISTORY BEFORE 1.0.5 (filled once, in small runs)
     * ===================================================== */

    public static function schedule_backfill(): void
    {
        if (get_option('supportivo_stats_backfill') === 'done') {
            return;
        }
        if (!get_option('supportivo_stats_since')) {
            // Everything before this moment is history; after it, recorded live.
            update_option('supportivo_stats_since', current_time('mysql', true), false);
        }
        if (!wp_next_scheduled('supportivo_stats_backfill')) {
            wp_schedule_single_event(time() + 30, 'supportivo_stats_backfill');
        }
    }

    /**
     * One small step of the history fill; schedules the next until done.
     * Ledger rows written before 1.0.5 get their kind, order, subscription
     * and UTC time where these can be read from them; tickets, replies, the
     * team's first reply and the last close are added as events marked
     * "from history". Nothing that cannot be found is made up.
     */
    public static function run_backfill($batch = 200): void
    {
        global $wpdb;
        // One at a time: a slow step may still run when the next is due. The
        // lock goes with its connection, also after a timeout.
        $lock = $wpdb->prefix . 'supportivo_backfill';
        if (!$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock))) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            if (!wp_next_scheduled('supportivo_stats_backfill')) {
                wp_schedule_single_event(time() + 5 * MINUTE_IN_SECONDS, 'supportivo_stats_backfill');
            }
            return;
        }
        try {
            self::backfill_step($batch);
        } finally {
            $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
    }

    protected static function backfill_step($batch): void
    {
        // WP-Cron passes no argument; a do_action() without one passes ''.
        $batch = (int) $batch > 0 ? (int) $batch : 200;
        $state = get_option('supportivo_stats_backfill');
        if ($state === 'done' || (int) get_option('supportivo_stats_schema_version', 0) < 1) {
            return;
        }
        $state = is_array($state) ? $state : ['phase' => 'ledger', 'cursor' => 0];
        $since = (string) get_option('supportivo_stats_since', current_time('mysql', true));
        // A step that failed 3 times leaves out the rows that fail; if it
        // still cannot run, the fill ends there instead of repeating for ever.
        $tries = (int) ($state['tries'] ?? 0);
        if ($tries >= 6) {
            self::failed('backfill', 'given up after 6 tries');
            update_option('supportivo_stats_backfill', 'done', false);
            return;
        }
        $skip = $tries >= 3;
        // Fewer rows after a failure, which may have been a timeout.
        $batch = max(1, (int) ($batch / 4 ** $tries));
        // Planned and counted before the work: a timeout or a memory error
        // ends the request here, and the next run goes on from the same row.
        wp_clear_scheduled_hook('supportivo_stats_backfill');
        wp_schedule_single_event(time() + 30 * 2 ** ($tries + 1), 'supportivo_stats_backfill');
        update_option('supportivo_stats_backfill', ['tries' => $tries + 1] + $state, false);

        try {
            if ($state['phase'] === 'ledger') {
                $next = self::backfill_ledger((int) $state['cursor'], $batch, $skip);
                $state = $next ? ['phase' => 'ledger', 'cursor' => $next] : ['phase' => 'tickets', 'cursor' => 0];
            } else {
                $next = self::backfill_tickets((int) $state['cursor'], $batch, $since, $skip);
                $state = $next ? ['phase' => 'tickets', 'cursor' => $next] : 'done';
            }
        } catch (\Throwable $e) {
            self::failed('backfill', $e->getMessage());
            return; // the run planned above tries again, later each time (1 to 32 minutes)
        }

        wp_clear_scheduled_hook('supportivo_stats_backfill');
        update_option('supportivo_stats_backfill', $state, false);
        if ($state !== 'done') {
            wp_schedule_single_event(time() + 15, 'supportivo_stats_backfill');
        }
    }

    /** @return int the last row handled, 0 when there is nothing left */
    protected static function backfill_ledger(int $after, int $batch, bool $skip = false): int
    {
        global $wpdb;
        $ledger = $wpdb->prefix . 'supportivo_time_entries';
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant
        $rows = $wpdb->get_results($wpdb->prepare("SELECT id, user_id, minutes, source, note, created_at, order_id, subscription_id FROM {$ledger} WHERE id > %d AND kind = '' ORDER BY id ASC LIMIT %d", $after, $batch));
        if (!$rows) {
            return 0;
        }
        foreach ($rows as $row) {
            self::backfill_row(static function () use ($row, $ledger) {
                self::backfill_ledger_row($row, $ledger);
            }, $skip);
        }
        return (int) end($rows)->id;
    }

    /** One row of the fill. With $skip an error leaves that row out (and is logged); else it stops the step. */
    protected static function backfill_row(callable $fill, bool $skip): void
    {
        try {
            $fill();
        } catch (\Throwable $e) {
            if (!$skip) {
                throw $e;
            }
            self::failed('backfill', $e->getMessage());
        }
    }

    protected static function backfill_ledger_row($row, string $ledger): void
    {
        global $wpdb;
        $note  = (string) $row->note;
        $order = 0;
        $sub   = 0;
        if (preg_match('/^Order #(\d+)/', $note, $m)) {
            $order = (int) $m[1];
        }
        if (preg_match('/^Subscription (?:activated|renewal) #(\d+)/', $note, $m)) {
            $sub = (int) $m[1];
        }
        $data = [
            'kind'            => Supportivo_Support_Hours::kind_from_source((string) $row->source, (int) $row->minutes, $note),
            'order_id'        => $order,
            'subscription_id' => $sub,
            'created_utc'     => self::to_utc((string) $row->created_at) ?: null,
            'from_history'    => 1,
        ];
        // An order number is an id only when that order is this user's.
        if ($order && function_exists('wc_get_order')) {
            $wc = wc_get_order($order);
            if (!$wc || (int) $wc->get_user_id() !== (int) $row->user_id) {
                $data['order_id'] = 0;
            }
        }
        // A package credit before 1.0.5 names its package, not its order:
        // the order is the one the credit was marked on at the same time.
        if (!$data['order_id'] && !(int) $row->order_id && $row->source === 'woocommerce' && (int) $row->minutes > 0) {
            $data['order_id'] = self::history_package_order((int) $row->user_id, (string) $row->created_at);
        }
        // Already found by a refund or renewal since the update: kept.
        foreach (['order_id', 'subscription_id'] as $column) {
            if ((int) $row->$column > 0) {
                $data[$column] = (int) $row->$column;
            }
        }
        $wpdb->update($ledger, $data, ['id' => (int) $row->id, 'kind' => '']);
    }

    /**
     * The order of a package credit written before 1.0.5: the customer's
     * only order marked as credited (_supportivo_hours_credited) within 2
     * seconds of the row, not already given to another row. 0 when there is
     * none or more than one: never a guess.
     */
    protected static function history_package_order(int $user_id, string $created_at): int
    {
        global $wpdb;
        $at = strtotime($created_at);
        if (!$user_id || !$at || !function_exists('wc_get_orders')) {
            return 0;
        }
        $found = [];
        foreach ((array) wc_get_orders(['customer_id' => $user_id, 'limit' => 200, 'meta_key' => '_supportivo_hours_credited', 'meta_compare' => 'EXISTS']) as $order) {
            $marked = strtotime((string) $order->get_meta('_supportivo_hours_credited'));
            if ($marked && abs($marked - $at) <= 2) {
                $found[] = (int) $order->get_id();
            }
        }
        if (count($found) !== 1) {
            return 0;
        }
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant
        $taken = $wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$wpdb->prefix}supportivo_time_entries WHERE order_id = %d AND minutes > 0 LIMIT 1", $found[0]));
        return $taken ? 0 : $found[0];
    }

    /** @return int the last ticket handled, 0 when there is nothing left */
    protected static function backfill_tickets(int $after, int $batch, string $since, bool $skip = false): int
    {
        global $wpdb;
        $tickets  = $wpdb->prefix . 'supportivo_tickets';
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table names are internal constants
        $rows = $wpdb->get_results($wpdb->prepare("SELECT id, user_id, status, created_at FROM {$tickets} WHERE id > %d ORDER BY id ASC LIMIT %d", $after, $batch));
        if (!$rows) {
            return 0;
        }
        // phpcs:enable
        foreach ($rows as $t) {
            self::backfill_row(static function () use ($t, $since) {
                self::backfill_ticket($t, $since);
            }, $skip);
        }
        return (int) end($rows)->id;
    }

    protected static function backfill_ticket($t, string $since): void
    {
        global $wpdb;
        $messages = $wpdb->prefix . 'supportivo_messages';
        $events   = self::table();
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table names are internal constants
        $ticket_id = (int) $t->id;
        $owner     = (int) $t->user_id;
        // Written before (a step that stopped halfway, or ran twice): not again.
        $have = [];
        foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT event_type, object_id FROM {$events} WHERE ticket_id = %d AND from_history = 1", $ticket_id)) as $e) {
            $have[$e->event_type . ':' . (int) $e->object_id] = true;
        }
        $write = static function (string $type, array $fields, array $data) use ($have) {
            if (!isset($have[$type . ':' . (int) ($fields['object_id'] ?? 0)])) {
                self::record($type, $fields, $data);
            }
        };
        $context = self::ticket_context($ticket_id);
        $opened  = (string) Supportivo_Tickets::get_meta($ticket_id, 'opened_at', '') ?: (string) $t->created_at;
        $opened  = self::to_utc($opened);
        $history = ['ticket_id' => $ticket_id, 'client_id' => $owner, 'actor_id' => 0, 'from_history' => 1];

        if ($opened !== '' && $opened < $since) {
            $write('ticket_created', ['at' => $opened, 'actor_id' => $owner] + $history, $context);
        }

        $msgs = $wpdb->get_results($wpdb->prepare("SELECT id, user_id, created_at FROM {$messages} WHERE ticket_id = %d ORDER BY created_at ASC, id ASC", $ticket_id));
        $first_team = false;
        foreach ((array) $msgs as $i => $msg) {
            $at = self::to_utc((string) $msg->created_at);
            if ($at === '' || $at >= $since) {
                continue;
            }
            if ($i === 0) {
                continue; // the opening message
            }
            $role   = (int) $msg->user_id === $owner ? 'client' : 'team';
            $fields = ['at' => $at, 'actor_id' => (int) $msg->user_id, 'object_id' => (int) $msg->id] + $history;
            $write('ticket_reply', $fields, ['role' => $role] + $context);
            if ($role === 'team' && !$first_team) {
                $first_team = true;
                $write('ticket_first_team_reply', $fields, $context);
            }
        }

        $closed = self::to_utc((string) Supportivo_Tickets::get_meta($ticket_id, 'closed_at', ''));
        if ($t->status === 'closed' && $closed !== '' && $closed < $since) {
            $write('ticket_closed', $history + ['at' => $closed], $context);
        }
        // phpcs:enable
    }
}
