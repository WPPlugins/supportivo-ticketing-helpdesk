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

    /**
     * Local site time (Settings > General > Timezone) after a relative change
     * such as '+1 year' or '+30 days', as 'Y-m-d H:i:s'. Expiry dates are
     * stored and compared in local time (current_time('mysql')), so they must
     * be computed in local time too, not in UTC.
     */
    public static function local_time_after(string $modify): string
    {
        return (new DateTimeImmutable('now', wp_timezone()))->modify($modify)->format('Y-m-d H:i:s');
    }

    /**
     * The balance with expiring credits, entry by entry ("lots"): each credit
     * is a lot until its end date; a deduction takes from the lot that ends
     * soonest (a revoke row first from the lot with its own end date, the
     * part it cancels); when a lot ends only what is left of it leaves the
     * balance. Summing unexpired rows instead would drop a whole expired
     * credit while the hours used from it kept counting, and take them again
     * from the next purchase.
     *
     * @param array<int, array{minutes:mixed, source?:mixed, kind?:mixed, created_at:mixed, expires_at:mixed}> $rows oldest first
     */
    public static function balance_from_entries(array $rows, string $now): int
    {
        $state = self::lots_from_entries($rows, true);
        $total = -$state['debt'];
        foreach ($state['lots'] as $lot) {
            if ($lot['end'] === null || $lot['end'] > $now) {
                $total += $lot['left'];
            }
        }
        return $total;
    }

    /**
     * The lots behind a balance (see balance_from_entries()), each with what
     * is left of it, its end date, and the subscription and order it came
     * from. Rows of kind "expiry" only record what the lots already left at
     * their end, so they are skipped. A subscription row that takes hours
     * back (reset, end of a cancelled subscription) takes only from that
     * subscription's lots; a refund row first from its own line's lot (same
     * order and subscription, 0 for one-off hours, and the same end date when
     * the row carries one), then its order's others.
     * With $expiry false (expiry turned off) no lot ever ends.
     * A row of kind "subscription_period" (0 minutes) says until when the
     * minutes its subscription has at that point can be used (a renewal that
     * replaces them, the end of a cancelled subscription): 'use'. It only
     * decides which minutes are used first from then on; what ends them is
     * the reset or end row itself.
     * A row of kind "subscription_moved" (0 minutes) says that from then on
     * the minutes of one subscription ('ref_id') belong to another one: the
     * subscription a plan switch, or a resubscribe before the paid period
     * ended, continues in. They keep the order that gave them, and a refund
     * of it still finds them ('was': the subscriptions they came from).
     *
     * Of each lot also: what it gave ('credit'), what refunds and cancels
     * took back ('back') and what a renewal reset or the end of its
     * subscription ended ('closed'); the rest of it was used.
     *
     * @return array{lots: array<int, array{left:int, end:?string, use:?string, sub:int, order:int, id:int, pkg:bool, credit:int, back:int, closed:int, note:string, again:bool, was:int[]}>, debt:int}
     */
    public static function lots_from_entries(array $rows, bool $expiry = true): array
    {
        $lots = [];
        $debt = 0;  // taken with nothing left to take from; paid by later credits

        foreach ($rows as $row) {
            $kind = (string) ($row['kind'] ?? '');
            if ($kind === 'expiry' || $kind === 'subscription_kept') {
                continue;
            }
            $minutes = (int) $row['minutes'];
            $at      = (string) $row['created_at'];
            $end     = $expiry && ($row['expires_at'] ?? '') !== '' && $row['expires_at'] !== null ? (string) $row['expires_at'] : null;
            $sub     = (int) ($row['subscription_id'] ?? 0);
            $order   = (int) ($row['order_id'] ?? 0);

            if ($kind === 'subscription_period') {
                $until = ($row['expires_at'] ?? '') !== '' && $row['expires_at'] !== null ? (string) $row['expires_at'] : null;
                foreach ($lots as $k => $lot) {
                    if ($sub > 0 && $lot['sub'] === $sub && $lot['left'] > 0) {
                        $lots[$k]['use'] = $until;
                    }
                }
                continue;
            }

            if ($kind === 'subscription_moved') {
                $from = (int) ($row['ref_id'] ?? 0);
                foreach ($lots as $k => $lot) {
                    if ($sub > 0 && $from > 0 && $lot['sub'] === $from) {
                        $lots[$k]['sub']   = $sub;
                        $lots[$k]['was'][] = $from;
                    }
                }
                continue;
            }

            if ($minutes > 0) {
                $again = $order > 0 && (int) ($row['ref_id'] ?? 0) === $order;
                $was   = [];
                foreach ($again ? $lots : [] as $lot) {
                    if ($lot['order'] === $order && in_array($sub, $lot['was'], true)) {
                        // Given back to an order whose minutes have moved since.
                        $was = $lot['was'];
                        $sub = $lot['sub'];
                        break;
                    }
                }
                $pay    = min($debt, $minutes);
                $debt  -= $pay;
                $pkg    = ($row['source'] ?? '') === 'woocommerce' || $kind === 'package_purchase';
                $lots[] = [
                    'left'   => $minutes - $pay, 'end' => $end, 'use' => null, 'sub' => $sub, 'order' => $order, 'id' => (int) ($row['id'] ?? 0), 'pkg' => $pkg,
                    'credit' => $minutes, 'back' => 0, 'closed' => 0, 'note' => (string) ($row['note'] ?? ''),
                    // Given back to an order paid again after a cancel or refund.
                    'again'  => $again,
                    'was'    => $was,
                ];
                continue;
            }

            $need = -$minutes;
            // A revoke row (order cancelled/refunded) cancels a part of its
            // own order: the lot of that order, or (rows from before 1.0.5,
            // without an order) the lot with the same end date.
            $revoke   = ($row['source'] ?? '') === 'woocommerce_revoked' || $kind === 'refund_removal';
            $sub_only = $sub > 0 && in_array($kind, ['subscription_reset', 'subscription_end'], true);
            // Credits written before 1.0.5 carry no order: then the end date.
            $by_order = false;
            if ($revoke && $order > 0) {
                foreach ($lots as $lot) {
                    if ($lot['order'] === $order) {
                        $by_order = true;
                        break;
                    }
                }
            }
            // Lots usable at the time of this entry: not ended, soonest end
            // first (their own end date, or the end of their subscription's
            // period), lots without an end last, then the oldest; a revoke
            // row's own lot first. With the same end, or none, a
            // subscription's minutes go first: they are the ones a renewal
            // reset or the subscription's end takes back, hours bought
            // separately stay.
            $order_list = [];
            foreach ($lots as $k => $lot) {
                if ($lot['left'] <= 0) continue;
                if ($sub_only && $lot['sub'] !== $sub) continue;
                // A lot of the row's own order. Or a credit from before 1.0.5,
                // which carries no order: one with the same end date (no
                // subscription), never a later credit that happens to share
                // it, or one of the row's own subscription. The 1.0.5
                // statistics backfill writes the order on the first package
                // row of a 1.0.4 order only, and the subscription on 1.0.4
                // subscription rows: their other lines stay credits without
                // an order, and still count as the row's own (with a lot of
                // the order present, only a package credit: never an admin
                // credit).
                $mine   = $revoke && $by_order && $lot['order'] === $order;
                $legacy = $revoke && $lot['order'] === 0
                    && (($sub > 0 && self::lot_of($lot, $sub)) || ($lot['sub'] === 0 && $lot['end'] === $end && (!$by_order || ($sub === 0 && $lot['pkg']))));
                $own    = $mine || $legacy;
                // A lot that has ended left the balance at its end: nothing
                // is taken from it, not even by a refund of its own order
                // (the caller leaves ended hours out of what it takes back).
                // Only a revoke row that carries that same end date (1.0.4
                // wrote one for a part refunded after it ended) cancels it.
                if ($lot['end'] !== null && $lot['end'] <= $at && !($own && $lot['end'] === $end)) continue;
                // Within its own order, the row's own line first: a one-off
                // refund (subscription 0) from the one-off lot, a
                // subscription's refund from that subscription's lot, and a
                // row that carries its line's end date from the lot with that
                // date (two one-off lines that end on different days); only
                // then the order's other lots, so a renewal reset, the end of
                // the subscription or the end of a line later reads the right
                // amount.
                // A credit from before 1.0.5 that matches the row (same end
                // date, or the row's subscription) comes after the order's
                // lot of that line, and before the order's other lines.
                if (!$own) {
                    $rank = 4;
                } elseif (!$mine) {
                    $rank = $by_order ? 1 : 0;
                } elseif (!self::lot_of($lot, $sub)) {
                    $rank = 3;
                } elseif ($end !== null && $lot['end'] !== $end) {
                    $rank = 2;
                } else {
                    $rank = 0;
                }
                $until        = $lot['end'] !== null && $lot['use'] !== null ? min($lot['end'], $lot['use']) : ($lot['end'] ?? $lot['use']);
                $order_list[] = [$rank, $until === null ? 1 : 0, (string) $until, $lot['sub'] > 0 ? 0 : 1, $k];
            }
            sort($order_list);
            foreach ($order_list as $o) {
                if ($need <= 0) break;
                $k                = $o[4];
                $take             = min($need, $lots[$k]['left']);
                $lots[$k]['left'] -= $take;
                $need            -= $take;
                if ($revoke) {
                    $lots[$k]['back'] += $take;
                } elseif ($sub_only) {
                    $lots[$k]['closed'] += $take;
                }
            }
            if (!$sub_only) {
                $debt += $need;
            }
        }

        return ['lots' => $lots, 'debt' => $debt];
    }

    /** A credit of this subscription (0: of none), also when its minutes have moved to another one since. */
    protected static function lot_of(array $lot, int $subscription_id): bool
    {
        return $lot['sub'] === $subscription_id || in_array($subscription_id, $lot['was'], true);
    }

    /**
     * The user's ledger rows, in the order they were written (not by their
     * local time, which goes back an hour in autumn), with the columns the
     * lots need.
     */
    protected static function ledger_rows(int $user_id): array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'supportivo_time_entries';
        $extra = self::table_has_column($table, 'kind') ? ', id, kind, order_id, subscription_id, ref_id, note' : ', id, note';
        $rows  = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
            $wpdb->prepare(
                "SELECT minutes, source, created_at, expires_at{$extra} FROM {$table} WHERE user_id = %d ORDER BY id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table and column names are internal constants, never user input
                $user_id
            ),
            ARRAY_A
        );
        return (array) $rows;
    }

    /**
     * Minutes from a duration typed by an administrator: "5h 30m", "5h",
     * "30m", "5:30", "1,5" or "1.5" (hours), "2" (hours), also with the
     * Greek "ω"/"λ" letters. null when it cannot be read; 0 for an empty
     * value.
     */
    public static function parse_duration(string $text): ?int
    {
        $t = trim(function_exists('mb_strtolower') ? mb_strtolower($text) : strtolower($text));
        if ($t === '') {
            return 0;
        }
        $t = str_replace(['ώρες', 'ώρα', 'ωρ', 'ω', 'λεπτά', 'λεπ', 'λ', 'hours', 'hour', 'hrs', 'hr', 'minutes', 'mins', 'min'], ['h', 'h', 'h', 'h', 'm', 'm', 'm', 'h', 'h', 'h', 'h', 'm', 'm', 'm'], $t);
        $t = preg_replace('/\s+/', '', $t);
        if (preg_match('/^(\d{1,4}):([0-5]?\d)$/', $t, $m)) {
            return (int) $m[1] * 60 + (int) $m[2];
        }
        if (preg_match('/^(\d{1,4})(?:[.,](\d{1,2}))?h?$/', $t, $m)) {
            $hours = (float) ($m[1] . '.' . ($m[2] ?? '0'));
            return (int) round($hours * 60);
        }
        if (preg_match('/^(?:(\d{1,4})h)?(?:(\d{1,5})m?)?$/', $t, $m) && (($m[1] ?? '') !== '' || ($m[2] ?? '') !== '')) {
            return (int) ($m[1] ?? 0) * 60 + (int) ($m[2] ?? 0);
        }
        return null;
    }

    public static function get_balance_minutes(int $user_id): int
    {
        return max(0, self::raw_balance($user_id));
    }

    /** The balance before it is shown as at least 0 (a debt is negative). */
    protected static function raw_balance(int $user_id): int
    {
        global $wpdb;

        $table = $wpdb->prefix . 'supportivo_time_entries';
        $now   = current_time('mysql');
        $has_expires = self::table_has_column($table, 'expires_at');

        if (self::expiration_enabled() && $has_expires) {
            return self::balance_from_entries(self::ledger_rows($user_id), $now);
        }
        if (self::table_has_column($table, 'kind')) {
            // Rows of kind "expiry" only record an end; with expiry off nothing ends.
            return (int) $wpdb->get_var( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
                $wpdb->prepare("SELECT COALESCE(SUM(minutes),0) FROM {$table} WHERE user_id = %d AND kind <> 'expiry'", $user_id) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is an internal constant, never user input
            );
        }
        return (int) $wpdb->get_var( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
            $wpdb->prepare("SELECT COALESCE(SUM(minutes),0) FROM {$table} WHERE user_id = %d", $user_id) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is an internal constant, never user input
        );
    }

    /**
     * The customers a subscription's hours were credited to, from the ledger.
     * More than one when the shop changed the subscription's customer: each
     * keeps their own until it ends.
     *
     * @return int[]
     */
    public static function subscription_users(int $subscription_id): array
    {
        // (Also one that has only minutes moved to it: move_subscription().)
        global $wpdb;
        $table = $wpdb->prefix . 'supportivo_time_entries';
        if ($subscription_id <= 0 || !self::table_has_column($table, 'subscription_id')) {
            return [];
        }
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
        return array_map('intval', (array) $wpdb->get_col($wpdb->prepare("SELECT DISTINCT user_id FROM {$table} WHERE subscription_id = %d AND (minutes > 0 OR kind = 'subscription_moved') AND user_id > 0", $subscription_id)));
    }

    /**
     * Credits of subscriptions that have neither ended nor been kept in the
     * ledger since, one row per subscription and customer, by subscription
     * id after $after. 'history': the newest credit is of 1.0.4 or earlier.
     *
     * @return array<int, array{sub:int, user:int, history:bool}>
     */
    public static function credited_subscriptions(int $after, int $limit): array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'supportivo_time_entries';
        if (!self::table_has_column($table, 'from_history')) {
            return [];
        }
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
        $rows = $wpdb->get_results($wpdb->prepare("SELECT subscription_id, user_id, MAX(CASE WHEN (minutes > 0 OR kind = 'subscription_moved') AND from_history = 0 THEN id ELSE 0 END) AS own, MAX(CASE WHEN minutes > 0 OR kind = 'subscription_moved' THEN id ELSE 0 END) AS credit FROM {$table} WHERE subscription_id > %d AND user_id > 0 GROUP BY subscription_id, user_id HAVING credit > MAX(CASE WHEN kind IN ('subscription_end', 'subscription_kept') THEN id ELSE 0 END) ORDER BY subscription_id, user_id LIMIT %d", $after, $limit));
        $out  = [];
        foreach ((array) $rows as $row) {
            $out[] = ['sub' => (int) $row->subscription_id, 'user' => (int) $row->user_id, 'history' => (int) $row->own < (int) $row->credit];
        }
        return $out;
    }

    /**
     * Records that the minutes a customer has left of an ended subscription
     * stay until they are used, as the shop set it then (0 minutes: it
     * changes no balance). A later change of the setting does not end them.
     */
    public static function keep_subscription(int $user_id, int $subscription_id): void
    {
        if ($user_id <= 0 || self::subscription_kept($user_id, $subscription_id) || self::subscription_remaining($user_id, $subscription_id) <= 0) {
            return;
        }
        self::insert_entry($user_id, 0, 'subscription', null, 'Subscription hours kept', null, [
            'kind'            => 'subscription_kept',
            'subscription_id' => $subscription_id,
            'actor_id'        => 0,
        ]);
    }

    /** Whether the minutes a customer has of a subscription were kept at its end, with no credit since. */
    public static function subscription_kept(int $user_id, int $subscription_id): bool
    {
        $kept = false;
        foreach (self::ledger_rows($user_id) as $row) {
            if ($subscription_id <= 0 || (int) ($row['subscription_id'] ?? 0) !== $subscription_id) {
                continue;
            }
            if (($row['kind'] ?? '') === 'subscription_kept') {
                $kept = true;
            } elseif ((int) $row['minutes'] > 0) {
                $kept = false;
            }
        }
        return $kept;
    }

    /** A subscription that runs again: what was kept at its end follows the shop's setting at the next one. */
    public static function forget_kept_subscription(int $subscription_id): void
    {
        global $wpdb;
        $table = $wpdb->prefix . 'supportivo_time_entries';
        if ($subscription_id > 0 && self::table_has_column($table, 'kind')) {
            $wpdb->delete($table, ['subscription_id' => $subscription_id, 'kind' => 'subscription_kept', 'minutes' => 0]);
        }
    }

    /**
     * Whose hours an order credited, from the ledger (0: none found). Not
     * always the order's customer now: the shop may have changed it since,
     * and a refund takes the hours from who got them.
     */
    public static function order_owner(int $order_id): int
    {
        global $wpdb;
        $table = $wpdb->prefix . 'supportivo_time_entries';
        if ($order_id <= 0 || !self::table_has_column($table, 'order_id')) {
            return 0;
        }
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
        return (int) $wpdb->get_var($wpdb->prepare("SELECT user_id FROM {$table} WHERE order_id = %d AND minutes > 0 AND user_id > 0 ORDER BY id DESC LIMIT 1", $order_id));
    }

    /**
     * Minutes still left from one subscription's credits (not ended), the
     * most a reset or the end of that subscription can take back. Hours
     * bought separately never count here.
     */
    public static function subscription_remaining(int $user_id, int $subscription_id): int
    {
        if ($subscription_id <= 0) {
            return 0;
        }
        $expiry = self::expiration_enabled();
        $now    = current_time('mysql');
        $state  = self::lots_from_entries(self::ledger_rows($user_id), $expiry);
        $left   = 0;
        foreach ($state['lots'] as $lot) {
            if ($lot['sub'] === $subscription_id && ($lot['end'] === null || $lot['end'] > $now)) {
                $left += $lot['left'];
            }
        }
        return $left;
    }

    /**
     * Minutes still left (not used, ended or taken back) of what one order
     * credited: what a refund of that order can still take back. With a
     * subscription, only what the order credited to that one.
     */
    public static function order_remaining(int $user_id, int $order_id, ?int $subscription_id = null): int
    {
        if ($order_id <= 0) {
            return 0;
        }
        $expiry = self::expiration_enabled();
        $now    = current_time('mysql');
        $left   = 0;
        foreach (self::lots_from_entries(self::ledger_rows($user_id), $expiry)['lots'] as $lot) {
            if ((int) $lot['order'] === $order_id && ($subscription_id === null || self::lot_of($lot, $subscription_id)) && ($lot['end'] === null || $lot['end'] > $now)) {
                $left += $lot['left'];
            }
        }
        return $left;
    }

    /**
     * Subscription credits written before 1.0.5 name their subscription only
     * in the note: writes it on the row, so a renewal reset, the end of the
     * subscription or a refund finds them (the statistics fill-in does the
     * same, later).
     */
    public static function link_subscription_history(int $user_id): void
    {
        global $wpdb;
        $table = $wpdb->prefix . 'supportivo_time_entries';
        if (!self::table_has_column($table, 'from_history')) {
            return;
        }
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
        $rows = $wpdb->get_results($wpdb->prepare("SELECT id, note FROM {$table} WHERE user_id = %d AND source = 'subscription' AND minutes > 0 AND subscription_id = 0", $user_id));
        foreach ((array) $rows as $row) {
            if (preg_match('/^Subscription (?:activated|renewal) #(\d+)/', (string) $row->note, $m)) {
                $wpdb->update($table, ['subscription_id' => (int) $m[1], 'from_history' => 1], ['id' => (int) $row->id]);
            }
        }
    }

    /**
     * Writes an order on the ledger rows found to be its credits from before
     * 1.0.5 (their own only, or rows without an order).
     *
     * @param int[] $ids
     */
    public static function link_order_history(array $ids, int $order_id): void
    {
        global $wpdb;
        $table = $wpdb->prefix . 'supportivo_time_entries';
        if ($order_id <= 0 || !self::table_has_column($table, 'from_history')) {
            return;
        }
        foreach ($ids as $id) {
            $wpdb->update($table, ['order_id' => $order_id, 'from_history' => 1], ['id' => (int) $id, 'order_id' => 0]);
        }
    }

    /**
     * The credit 1.0.4 or earlier wrote for one order of a subscription: the
     * row of that subscription without an order, of the same sort (first
     * credit or renewal), nearest to the time the order was paid, within two
     * days. Writes the order on it.
     *
     * @return int|null the minutes it gave (null: no such row)
     */
    public static function link_subscription_order(int $user_id, int $subscription_id, int $order_id, bool $renewal, int $paid): ?int
    {
        global $wpdb;
        $table = $wpdb->prefix . 'supportivo_time_entries';
        if ($subscription_id <= 0 || $order_id <= 0 || !self::table_has_column($table, 'from_history')) {
            return null;
        }
        self::link_subscription_history($user_id);
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
        $rows = $wpdb->get_results($wpdb->prepare("SELECT id, minutes, note, created_at FROM {$table} WHERE user_id = %d AND source = 'subscription' AND minutes > 0 AND subscription_id = %d AND order_id = 0", $user_id, $subscription_id));
        $at   = strtotime((string) wp_date('Y-m-d H:i:s', $paid)); // the rows' times are local
        $best = null;
        foreach ((array) $rows as $row) {
            if ((strpos((string) $row->note, 'Subscription renewal') === 0) !== $renewal) {
                continue;
            }
            $far = abs(strtotime((string) $row->created_at) - $at);
            if ($far <= 2 * DAY_IN_SECONDS && ($best === null || $far < $best[0])) {
                $best = [$far, (int) $row->id, (int) $row->minutes];
            }
        }
        if ($best === null) {
            return null;
        }
        self::link_order_history([$best[1]], $order_id);
        return $best[2];
    }

    /** What is left of a subscription's credits that name no order (written before 1.0.5). */
    public static function history_remaining(int $user_id, int $subscription_id): int
    {
        self::link_subscription_history($user_id);
        $left = 0;
        foreach (self::lots_from_entries(self::ledger_rows($user_id), self::expiration_enabled())['lots'] as $lot) {
            if ($subscription_id > 0 && self::lot_of($lot, $subscription_id) && $lot['order'] === 0) {
                $left += $lot['left'];
            }
        }
        return $left;
    }

    /**
     * Whether another order credited one of these subscriptions, for any customer, after the given order first did.
     *
     * @param int[] $subscription_ids
     */
    public static function credited_after(array $subscription_ids, int $order_id): bool
    {
        global $wpdb;
        $table = $wpdb->prefix . 'supportivo_time_entries';
        $ids   = implode(',', array_filter(array_map('absint', $subscription_ids)));
        if ($ids === '' || !self::table_has_column($table, 'order_id')) {
            return false;
        }
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, the ids are integers
        $rows = $wpdb->get_col("SELECT order_id FROM {$table} WHERE subscription_id IN ({$ids}) AND minutes > 0 ORDER BY id ASC");
        $seen = false;
        foreach ((array) $rows as $order) {
            if ((int) $order === $order_id) {
                $seen = true;
            } elseif ($seen) {
                return true;
            }
        }
        return false;
    }

    /**
     * The orders made after the given one that credited this subscription, for any customer.
     *
     * @return int[]
     */
    public static function newer_credits(int $subscription_id, int $order_id): array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'supportivo_time_entries';
        if ($subscription_id <= 0 || !self::table_has_column($table, 'order_id')) {
            return [];
        }
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
        return array_map('intval', (array) $wpdb->get_col($wpdb->prepare("SELECT DISTINCT order_id FROM {$table} WHERE subscription_id = %d AND minutes > 0 AND order_id > %d", $subscription_id, $order_id)));
    }

    /**
     * What is left of each subscription's credits, and until when it can be
     * used as the ledger has it now (see lots_from_entries()).
     *
     * @return array<int, array<int, ?string>> subscription id => the dates of its credits with minutes left
     */
    public static function subscription_periods(int $user_id): array
    {
        $out = [];
        foreach (self::lots_from_entries(self::ledger_rows($user_id), self::expiration_enabled())['lots'] as $lot) {
            if ($lot['sub'] > 0 && $lot['left'] > 0) {
                $out[$lot['sub']][] = $lot['use'];
            }
        }
        return $out;
    }

    /**
     * Records until when a subscription's minutes can be used (null: until
     * they are used up). 0 minutes: it changes no balance, only which
     * minutes are used first from now on.
     */
    public static function record_subscription_period(int $user_id, int $subscription_id, ?string $until): bool
    {
        global $wpdb;
        if ($user_id <= 0 || $subscription_id <= 0 || !self::table_has_column($wpdb->prefix . 'supportivo_time_entries', 'kind')) {
            return false;
        }
        return self::insert_entry($user_id, 0, 'subscription', null, 'Subscription period', $until, [
            'kind'            => 'subscription_period',
            'subscription_id' => $subscription_id,
            'actor_id'        => 0,
        ]);
    }

    /**
     * The minutes a customer got from one subscription belong to another one
     * from now on (see lots_from_entries()). 0 minutes: it changes no
     * balance. Nothing is written when there are none, or they moved before.
     *
     * @return bool false: not written (database)
     */
    public static function move_subscription(int $user_id, int $from, int $to): bool
    {
        global $wpdb;
        if ($user_id <= 0 || $from <= 0 || $to <= 0 || $from === $to || !self::table_has_column($wpdb->prefix . 'supportivo_time_entries', 'from_history')) {
            return true;
        }
        self::link_subscription_history($user_id); // credits of 1.0.4
        if (!in_array($from, array_column(self::lots_from_entries(self::ledger_rows($user_id), self::expiration_enabled())['lots'], 'sub'), true)) {
            return true;
        }
        return self::insert_entry($user_id, 0, 'subscription', null, 'Subscription hours moved', null, [
            'kind'            => 'subscription_moved',
            'subscription_id' => $to,
            'ref_id'          => $from,
            'actor_id'        => 0,
        ]);
    }

    /**
     * The subscriptions the minutes an order credited to one subscription
     * have been in, the present one last (only itself, unless they moved).
     *
     * @return int[]
     */
    public static function order_subscription_path(int $user_id, int $order_id, int $subscription_id): array
    {
        foreach (self::order_lots($user_id, $order_id) as $lot) {
            if (self::lot_of($lot, $subscription_id)) {
                return array_values(array_unique(array_merge([$subscription_id], $lot['was'], [$lot['sub']])));
            }
        }
        // Credited before 1.0.5: the rows name no order.
        $path = [$subscription_id];
        foreach (self::ledger_rows($user_id) as $row) {
            if (($row['kind'] ?? '') === 'subscription_moved' && (int) ($row['ref_id'] ?? 0) === end($path) && (int) $row['subscription_id'] > 0) {
                $path[] = (int) $row['subscription_id'];
            }
        }
        return $path;
    }

    /** The lots (lots_from_entries()) of what one order credited, oldest first. */
    public static function order_lots(int $user_id, int $order_id): array
    {
        if ($order_id <= 0) {
            return [];
        }
        return array_values(array_filter(self::lots_from_entries(self::ledger_rows($user_id), self::expiration_enabled())['lots'], static function ($lot) use ($order_id) {
            return $lot['order'] === $order_id;
        }));
    }

    /**
     * SQL that leaves out rows that only record something ("expiry",
     * "subscription_period", "subscription_kept", "subscription_moved"): they are
     * for statistics, not for the history lists or totals. '' before the
     * 1.0.5 columns exist. $alias: a table alias with its dot ("te.").
     */
    public static function visible_rows_sql(string $alias = ''): string
    {
        global $wpdb;
        return self::table_has_column($wpdb->prefix . 'supportivo_time_entries', 'kind') ? " AND {$alias}kind NOT IN ('expiry', 'subscription_period', 'subscription_kept', 'subscription_moved')" : '';
    }

    /**
     * SQL for the minutes a row used: deductions only, not the hours taken
     * back by a subscription reset or end, a refund, or an end of hours.
     */
    public static function used_minutes_sql(string $alias = ''): string
    {
        global $wpdb;
        $not_usage = "{$alias}source IN ('subscription', 'woocommerce_revoked')";
        if (self::table_has_column($wpdb->prefix . 'supportivo_time_entries', 'kind')) {
            $not_usage .= " OR {$alias}kind IN ('subscription_reset', 'subscription_end', 'refund_removal', 'expiry')";
        }
        return "CASE WHEN {$alias}minutes < 0 AND NOT ({$not_usage}) THEN ABS({$alias}minutes) ELSE 0 END";
    }

    /**
     * The kind of a ledger row written before 1.0.5 (or without one), from
     * its source and note.
     */
    public static function kind_from_source(string $source, int $minutes, string $note = ''): string
    {
        switch ($source) {
            case 'woocommerce':
                return 'package_purchase';
            case 'woocommerce_revoked':
                return 'refund_removal';
            case 'admin_adjustment':
            case 'manual':
            case 'admin_test':
                return 'admin_adjustment';
            case 'ticket_deduction':
                return 'ticket_charge';
            case 'subscription':
                if ($minutes < 0) {
                    return 'subscription_reset';
                }
                return strpos($note, 'Subscription renewal') === 0 ? 'subscription_renewal' : 'subscription_credit';
            case 'expiry':
                return 'expiry';
            default:
                return $minutes < 0 && in_array($note, ['Balance reset to zero', 'Balance reset'], true) ? 'admin_adjustment' : 'other';
        }
    }

    public static function add_minutes(
        int $user_id,
        int $minutes,
        string $source,
        ?int $ticket_id = null,
        string $note = '',
        ?string $expires_at = null,
        array $meta = []
    ): bool {

        if ($minutes <= 0) return false;

        $ok = self::insert_entry($user_id, $minutes, $source, $ticket_id, $note, $expires_at, $meta);

        if ($ok) {
            Supportivo_Debug::log(
                'Support hours credited',
                [
                    'user_id'    => $user_id,
                    'minutes'    => $minutes,
                    'source'     => $source,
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

    /** Minutes the last deduct_minutes() call really took (0 when it took none), set under the user lock. */
    public static $last_deducted = 0;

    public static function deduct_minutes(
        int $user_id,
        int $minutes,
        int $ticket_id,
        string $note = '',
        string $source = 'ticket_deduction',
        ?string $expires_at = null,
        array $meta = []
    ): bool {

        $minutes = abs($minutes);
        self::$last_deducted = 0;

        // $expires_at: a deduction that cancels an expiring credit (an order
        // revoke) ends with it, so after that date neither counts.
        return self::with_user_lock($user_id, function () use ($user_id, $minutes, $ticket_id, $note, $source, $expires_at, $meta) {
            if (!in_array($meta['kind'] ?? '', ['subscription_reset', 'subscription_end'], true)) {
                /**
                 * Before hours are used or taken back, under the user's
                 * hours lock: Premium records here until when subscription
                 * minutes can be used, so those that end first go first.
                 */
                do_action('supportivo_before_hours_deduction', $user_id);
            }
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
            $ok     = self::insert_entry($user_id, -$deduct, $source, $ticket_id, $note, $expires_at, $meta);
            self::$last_deducted = $ok ? $deduct : 0;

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
    public static function with_user_lock(int $user_id, callable $fn)
    {
        return self::with_lock('supportivo_hours_' . $user_id, $fn);
    }

    /** Whether this request already holds a lock that is not this user's: theirs must wait (one lock at a time). */
    public static function other_lock_held(int $user_id): bool
    {
        return (bool) array_diff_key(self::$held_locks, ['supportivo_hours_' . $user_id => true]);
    }

    /** Names of the locks this request holds (with_lock() is re-entrant). */
    protected static $held_locks = [];

    /**
     * Runs $fn while holding a MySQL named lock (5 s wait), so a check and
     * the write that follows it cannot interleave with the same work in
     * another request (double-submit, two tabs, a gateway webhook and the
     * return page). false when the lock cannot be had.
     *
     * Every hours operation takes the lock of the user whose hours change
     * (with_user_lock), and a call for a lock this request already holds
     * just runs: one lock at a time, because before MySQL 5.7 (MariaDB
     * 10.0.2) taking a second named lock silently releases the first.
     */
    public static function with_lock(string $lock_name, callable $fn)
    {
        global $wpdb;

        if (isset(self::$held_locks[$lock_name])) {
            return $fn();
        }

        $got_lock = (bool) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock_name));

        if (!$got_lock) {
            Supportivo_Debug::log(
                'Support hours: could not acquire lock (timed out)',
                ['lock' => $lock_name],
                'error',
                'support-hours'
            );
            return false;
        }

        self::$held_locks[$lock_name] = true;
        try {
            return $fn();
        } finally {
            unset(self::$held_locks[$lock_name]);
            $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock_name));
        }
    }

    public static function parse_entry_display(object $entry): array
    {
        $source_labels = [
            'woocommerce'      => __('WooCommerce', 'supportivo-ticketing-helpdesk'),
            'woocommerce_revoked' => __('WooCommerce', 'supportivo-ticketing-helpdesk'),
            'admin_adjustment' => __('Admin', 'supportivo-ticketing-helpdesk'),
            'manual'           => __('Manual', 'supportivo-ticketing-helpdesk'),
            'ticket_deduction' => __('Ticket', 'supportivo-ticketing-helpdesk'),
            'subscription'     => __('Subscription', 'supportivo-ticketing-helpdesk'),
            'subscription_credit'  => __('Subscription', 'supportivo-ticketing-helpdesk'),
            'subscription_renewal' => __('Subscription', 'supportivo-ticketing-helpdesk'),
            'subscription_reset'   => __('Subscription', 'supportivo-ticketing-helpdesk'),
            'subscription_end'     => __('Subscription', 'supportivo-ticketing-helpdesk'),
            'expiry'           => __('Expiry', 'supportivo-ticketing-helpdesk'),
            'expiry_test'      => __('Test', 'supportivo-ticketing-helpdesk'),
            'admin_test'       => __('Test', 'supportivo-ticketing-helpdesk'),
            'system'           => __('System', 'supportivo-ticketing-helpdesk'),
        ];

        $description_labels = [
            'Admin credit'          => __('Credits added by admin', 'supportivo-ticketing-helpdesk'),
            'Admin deduction'       => __('Hours deducted by admin', 'supportivo-ticketing-helpdesk'),
            'Ticket closed'         => __('Used on ticket', 'supportivo-ticketing-helpdesk'),
            'Hours logged'          => __('Used on ticket', 'supportivo-ticketing-helpdesk'),
            'Balance reset to zero' => __('Balance reset', 'supportivo-ticketing-helpdesk'),
            'Balance reset'         => __('Balance reset', 'supportivo-ticketing-helpdesk'),
            'Renewal reset'         => __('Renewal reset', 'supportivo-ticketing-helpdesk'),
            'Subscription ended'    => __('Subscription ended', 'supportivo-ticketing-helpdesk'),
            'Hours expired'         => __('Hours expired', 'supportivo-ticketing-helpdesk'),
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
                /* translators: %s: subscription number */
                __('Subscription activated #%s', 'supportivo-ticketing-helpdesk'),
                $subscription_id
            );
        } elseif (strpos($raw_note, 'Subscription renewal #') === 0) {
            $subscription_id = trim(str_replace('Subscription renewal #', '', $raw_note));
            $description = sprintf(
                /* translators: %s: subscription number */
                __('Subscription renewal #%s', 'supportivo-ticketing-helpdesk'),
                $subscription_id
            );
        } elseif (preg_match('/^Order #(\S+) partially refunded$/', $raw_note, $m)) {
            /* translators: %s: order number */
            $description = sprintf(__('Order #%s partially refunded', 'supportivo-ticketing-helpdesk'), $m[1]);
        } elseif (strpos($raw_note, 'Order #') === 0) {
            $order_id = trim(substr($raw_note, strlen('Order #')));
            $status   = '';
            // "Order #123 refunded": a revoke, with the order's status key.
            if (preg_match('/^(\S+) ([a-z][a-z0-9_-]*)$/', $order_id, $m) && function_exists('wc_get_order_statuses') && isset(wc_get_order_statuses()['wc-' . $m[2]])) {
                [$order_id, $status] = [$m[1], wc_get_order_status_name($m[2])];
            }
            $description = $status !== ''
                /* translators: 1: order number, 2: order status (cancelled, refunded) */
                ? sprintf(__('Order #%1$s %2$s', 'supportivo-ticketing-helpdesk'), $order_id, $status)
                /* translators: %s: order number */
                : sprintf(__('Order #%s', 'supportivo-ticketing-helpdesk'), $order_id);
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

            return self::insert_entry($user_id, -$balance, $source, null, $note ?: 'Balance reset to zero', null, ['kind' => 'admin_adjustment']);
        });
    }

    /**
     * Records that hours of a credit ($ref_id) reached their end unused. A
     * record only: the balance already leaves ended hours out.
     */
    public static function record_expiry(int $user_id, int $minutes, int $ref_id, int $subscription_id = 0, int $order_id = 0): bool
    {
        if ($minutes <= 0) {
            return false;
        }
        return self::insert_entry($user_id, -$minutes, 'expiry', null, 'Hours expired', null, [
            'kind'            => 'expiry',
            'ref_id'          => $ref_id,
            'subscription_id' => $subscription_id,
            'order_id'        => $order_id,
            'actor_id'        => 0,
        ]);
    }

    /** Writes one hours movement (see record_expiry() and the public callers). */
    protected static function insert_entry(
        int $user_id,
        int $minutes,
        string $source,
        ?int $ticket_id,
        string $note,
        ?string $expires_at = null,
        array $meta = []
    ): bool {

        global $wpdb;

        $table = $wpdb->prefix . 'supportivo_time_entries';

        $row = [
            'user_id'    => $user_id,
            'ticket_id'  => $ticket_id ?? 0,
            'minutes'    => $minutes,
            'source'     => $source,
            'note'       => $note ?: '',
            'created_at' => current_time('mysql'),
            'expires_at' => $expires_at,
            'expired'    => 0,
        ];

        $ledger_v2 = self::table_has_column($table, 'from_history');
        if ($ledger_v2) {
            // What the movement is, what it came from, what was paid, the
            // balance after it, who made it (0 = the system) and when (UTC).
            $kind = isset($meta['kind']) ? sanitize_key((string) $meta['kind']) : self::kind_from_source($source, $minutes, $note);
            $row += [
                'kind'            => substr($kind, 0, 32),
                'order_id'        => absint($meta['order_id'] ?? 0),
                'subscription_id' => absint($meta['subscription_id'] ?? 0),
                'ref_id'          => absint($meta['ref_id'] ?? 0),
                'amount'          => isset($meta['amount']) && is_numeric($meta['amount']) ? (string) round((float) $meta['amount'], 4) : null,
                'currency'        => isset($meta['currency']) ? strtoupper(substr((string) preg_replace('/[^A-Za-z]/', '', (string) $meta['currency']), 0, 3)) : '',
                'balance_after'   => null,
                'actor_id'        => absint(array_key_exists('actor_id', $meta) ? $meta['actor_id'] : get_current_user_id()),
                'created_utc'     => current_time('mysql', true),
                'from_history'    => 0,
            ];
        }

        // A null value is left out, so the column keeps NULL.
        $insert = function (array $row) use ($wpdb, $table) {
            return (bool) $wpdb->insert($table, array_filter($row, static function ($v) { return $v !== null; }));
        };

        // The balance after this movement, read under the user's hours lock
        // (every path that changes hours already holds it; a held lock is
        // reused). Recording never stops the change: if the lock cannot be
        // had, the movement is written without that balance.
        $ran   = false;
        $write = function () use (&$ran, &$row, $insert, $ledger_v2, $user_id, $minutes) {
            $ran = true;
            if ($ledger_v2) {
                try {
                    $before               = self::raw_balance($user_id);
                    $row['balance_after'] = max(0, $row['kind'] === 'expiry' ? $before : $before + $minutes);
                } catch (\Throwable $e) {
                    $row['balance_after'] = null;
                }
            }
            return $insert($row);
        };
        $ok = self::with_lock('supportivo_hours_' . $user_id, $write);
        if (!$ran) {
            $ok = $insert($row);
        }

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

    public static function table_has_column(string $table, string $col): bool
    {
        global $wpdb;
        static $cache = [];

        $key = $table . '::' . $col;
        if (isset($cache[$key])) return (bool) $cache[$key];

        $exists = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$table} LIKE %s", $col)); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
        $cache[$key] = !empty($exists);
        return (bool) $cache[$key];
    }
}
