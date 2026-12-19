<?php
defined('ABSPATH') || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom tables (no WP_Query/post-type equivalent); data changes on every write, not a caching candidate
class Supportivo_Dashboard_View
{
    public static function build(): array
    {
        $user_id = get_current_user_id();

        // Last 5 tickets
        global $wpdb;
        $table     = $wpdb->prefix . 'supportivo_tickets';
        $order_col = Supportivo_Tickets::has_col('updated_at') ? 'updated_at' : 'created_at';

        // Staff (admins and support agents) see every ticket, as on the Tickets page.
        $view_all = Supportivo_Tickets::can_view_all();
        if ($view_all) {
            $tickets = $wpdb->get_results( // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is internal; no filter to bind
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal; $order_col is whitelisted above (never raw user input)
                "SELECT * FROM {$table} ORDER BY {$order_col} DESC LIMIT 5"
            ) ?: [];
        } else {
            $tickets = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
                $wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal; $order_col is whitelisted above (never raw user input)
                    "SELECT * FROM {$table} WHERE user_id = %d ORDER BY {$order_col} DESC LIMIT 5",
                    $user_id
                )
            ) ?: [];
        }

        // Balance
        $balance_minutes = class_exists('Supportivo_Support_Hours')
            ? Supportivo_Support_Hours::get_balance_minutes($user_id)
            : 0;

        // Open count from last 5
        $open_count = 0;
        foreach ($tickets as $t) {
            if (in_array($t->status, ['open', 'in_progress', 'waiting'], true)) {
                $open_count++;
            }
        }

        return [
            'user_id'         => $user_id,
            'tickets'         => $tickets,
            'balance_minutes' => $balance_minutes,
            'open_count'      => $open_count,
            'view_all'        => $view_all,
            // The Support Hours card shows only while hours are switched on.
            'hours_enabled'   => class_exists('Supportivo_Support_Hours') && Supportivo_Support_Hours::enabled(),
            // Set only where hours can be bought (premium with WooCommerce
            // packages); otherwise the card links to the history only.
            'buy_url'         => (string) apply_filters('supportivo_hours_view_buy_url', null),
        ];
    }
}
