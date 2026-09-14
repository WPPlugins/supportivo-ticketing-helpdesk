<?php
defined('ABSPATH') || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom tables (no WP_Query/post-type equivalent); data changes on every write, not a caching candidate
class Supportivo_Support_Hours
{

    public static function enabled(): bool
    {
        return (bool) get_option('supportivo_hours_enabled', false);
    }

    public static function required_to_open(): bool
    {
        return self::enabled() && (bool) get_option('supportivo_hours_required', false);
    }

    public static function expiration_enabled(): bool
    {
        return self::enabled() && (bool) get_option('supportivo_hours_expiration', false);
    }

    public static function get_balance_minutes(int $user_id): int
    {
        global $wpdb;

        $table = $wpdb->prefix . 'supportivo_time_entries';
        $now   = current_time('mysql');
        $has_expires = self::table_has_column($table, 'expires_at');

        if (self::expiration_enabled() && $has_expires) {
            $total = (int) $wpdb->get_var( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
                $wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is an internal constant, never user input
                    "SELECT COALESCE(SUM(minutes),0) FROM {$table} WHERE user_id = %d AND (minutes < 0 OR expires_at IS NULL OR expires_at > %s)",
                    $user_id,
                    $now
                )
            );
        } else {
            $total = (int) $wpdb->get_var( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
                $wpdb->prepare("SELECT COALESCE(SUM(minutes),0) FROM {$table} WHERE user_id = %d", $user_id) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is an internal constant, never user input
            );
        }

        return max(0, $total);
    }

    public static function add_minutes(
        int $user_id,
        int $minutes,
        string $source,
        ?int $ticket_id = null,
        string $note = '',
        ?string $expires_at = null
    ): bool {

        if ($minutes <= 0) return false;

        $ok = self::insert_entry($user_id, $minutes, $source, $ticket_id, $note, $expires_at);

        if ($ok) {
            Supportivo_Debug::log(
                'Support hours credited',
                [
                    'user_id'    => $user_id,
                    'minutes'    => $minutes,
                    'source'     => $source,
                    'note'       => $note,
                    'expires_at' => $expires_at,
                ],
                'info',
                'support-hours'
            );
        } else {
            Supportivo_Debug::log(
                'Support hours credit failed (DB insert error)',
                ['user_id' => $user_id, 'minutes' => $minutes, 'source' => $source],
                'error',
                'support-hours'
            );
        }

        return $ok;
    }

    public static function deduct_minutes(
        int $user_id,
        int $minutes,
        int $ticket_id,
        string $note = '',
        string $source = 'ticket_deduction'
    ): bool {

        $minutes = abs($minutes);

        return self::with_user_lock($user_id, function () use ($user_id, $minutes, $ticket_id, $note, $source) {
            $balance = self::get_balance_minutes($user_id);

            if ($balance <= 0) {
                Supportivo_Debug::log(
                    'Support hours deduction failed — zero balance',
                    ['user_id' => $user_id, 'requested' => $minutes],
                    'warning',
                    'support-hours'
                );
                return false;
            }

            $deduct = min($minutes, $balance);
            $ok     = self::insert_entry($user_id, -$deduct, $source, $ticket_id, $note, null);

            if ($ok) {
                Supportivo_Debug::log(
                    'Support hours deducted',
                    [
                        'user_id'   => $user_id,
                        'ticket_id' => $ticket_id,
                        'minutes'   => $deduct,
                        'balance_before' => $balance,
                        'balance_after'  => $balance - $deduct,
                    ],
                    'info',
                    'support-hours'
                );
            } else {
                Supportivo_Debug::log(
                    'Support hours deduction failed (DB insert error)',
                    ['user_id' => $user_id, 'ticket_id' => $ticket_id, 'minutes' => $deduct],
                    'error',
                    'support-hours'
                );
            }

            return $ok;
        });
    }

    /**
     * Serialize read-balance-then-write-entry operations per user via a MySQL
     * named lock (GET_LOCK/RELEASE_LOCK) — the balance is a SUM() over the
     * ledger table, not a single row we could UPDATE ... WHERE balance >= X,
     * so two concurrent deductions could otherwise both read the same balance
     * and both insert a full deduction, over-drawing the account.
     */
    protected static function with_user_lock(int $user_id, callable $fn)
    {
        global $wpdb;

        $lock_name = 'supportivo_hours_' . $user_id;
        $got_lock  = (bool) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock_name));

        if (!$got_lock) {
            Supportivo_Debug::log(
                'Support hours: could not acquire user lock (timed out)',
                ['user_id' => $user_id],
                'error',
                'support-hours'
            );
            return false;
        }

        try {
            return $fn();
        } finally {
            $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock_name));
        }
    }

    public static function parse_entry_display(object $entry): array
    {
        $source_labels = [
            'woocommerce'      => __('WooCommerce', 'supportivo-ticketing-helpdesk'),
            'admin_adjustment' => __('Admin', 'supportivo-ticketing-helpdesk'),
            'manual'           => __('Manual', 'supportivo-ticketing-helpdesk'),
            'ticket_deduction' => __('Ticket', 'supportivo-ticketing-helpdesk'),
            'subscription'     => __('Subscription', 'supportivo-ticketing-helpdesk'),
            'expiry_test'      => __('Test', 'supportivo-ticketing-helpdesk'),
            'admin_test'       => __('Test', 'supportivo-ticketing-helpdesk'),
            'system'           => __('System', 'supportivo-ticketing-helpdesk'),
        ];

        $description_labels = [
            'Admin credit'          => __('Credits added by admin', 'supportivo-ticketing-helpdesk'),
            'Admin deduction'       => __('Hours deducted by admin', 'supportivo-ticketing-helpdesk'),
            'Ticket closed'         => __('Used on ticket', 'supportivo-ticketing-helpdesk'),
            'Balance reset to zero' => __('Balance reset', 'supportivo-ticketing-helpdesk'),
            'Balance reset'         => __('Balance reset', 'supportivo-ticketing-helpdesk'),
            'Renewal reset'         => __('Renewal reset', 'supportivo-ticketing-helpdesk'),
        ];

        $raw_note = $entry->note ?? '';
        $source   = $entry->source ?? '';

        if (empty($source) && strpos($raw_note, ' | ') !== false) {
            [$source, $raw_note] = explode(' | ', $raw_note, 2);
            $source   = trim($source);
            $raw_note = trim($raw_note);
        }

        $source_label = $source_labels[$source] ?? ($source ? ucfirst(str_replace('_', ' ', $source)) : __('Admin', 'supportivo-ticketing-helpdesk'));
        if (isset($description_labels[$raw_note])) {
            $description = $description_labels[$raw_note];
        } elseif (strpos($raw_note, 'Subscription activated #') === 0) {
            $subscription_id = trim(str_replace('Subscription activated #', '', $raw_note));
            $description = sprintf(
                __('Subscription activated #%s', 'supportivo-ticketing-helpdesk'),
                $subscription_id
            );
        } elseif (strpos($raw_note, 'Subscription renewal #') === 0) {
            $subscription_id = trim(str_replace('Subscription renewal #', '', $raw_note));
            $description = sprintf(
                __('Subscription renewal #%s', 'supportivo-ticketing-helpdesk'),
                $subscription_id
            );
        } elseif (strpos($raw_note, 'Order #') === 0) {
            $order_id = trim(str_replace('Order #', '', $raw_note));
            $description = sprintf(
                __('Order #%s', 'supportivo-ticketing-helpdesk'),
                $order_id
            );
        } else {
            $description = $raw_note ?: '—';
        }

        if (!empty($entry->ticket_id) && (int) $entry->ticket_id > 0) {
            $description .= ' #' . (int) $entry->ticket_id;
        }

        return ['source_label' => $source_label, 'description' => $description];
    }

    public static function zero_balance(int $user_id, string $source = 'system', string $note = ''): bool
    {
        return self::with_user_lock($user_id, function () use ($user_id, $source, $note) {
            $balance = self::get_balance_minutes($user_id);
            if ($balance <= 0) return true;

            return self::insert_entry($user_id, -$balance, $source, null, $note ?: 'Balance reset to zero', null);
        });
    }

    protected static function insert_entry(
        int $user_id,
        int $minutes,
        string $source,
        ?int $ticket_id,
        string $note,
        ?string $expires_at = null
    ): bool {

        global $wpdb;

        $table = $wpdb->prefix . 'supportivo_time_entries';

        $ok = (bool) $wpdb->insert(
            $table,
            [
                'user_id'    => $user_id,
                'ticket_id'  => $ticket_id ?? 0,
                'minutes'    => $minutes,
                'source'     => $source,
                'note'       => $note ?: '',
                'created_at' => current_time('mysql'),
                'expires_at' => $expires_at,
                'expired'    => 0,
            ],
            ['%d', '%d', '%d', '%s', '%s', '%s', '%s', '%d']
        );

        if (!$ok) {
            Supportivo_Debug::log(
                'Time entry insert failed',
                ['user_id' => $user_id, 'minutes' => $minutes, 'source' => $source, 'db_error' => $wpdb->last_error],
                'error',
                'support-hours'
            );
        }

        return $ok;
    }

    protected static function table_has_column(string $table, string $col): bool
    {
        global $wpdb;
        static $cache = [];

        $key = $table . '::' . $col;
        if (isset($cache[$key])) return (bool) $cache[$key];

        $exists = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$table} LIKE %s", $col)); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
        $cache[$key] = !empty($exists);
        return (bool) $cache[$key];
    }

    public static function reset_balance(int $user_id): bool
    {
        $user_id = absint($user_id);
        if (!$user_id) return false;

        return self::with_user_lock($user_id, function () use ($user_id) {
            $balance = self::get_balance_minutes($user_id);
            if ($balance <= 0) return true;

            return self::insert_entry($user_id, -$balance, 'reset', null, 'Balance reset', null);
        });
    }
}
