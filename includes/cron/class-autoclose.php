<?php
defined('ABSPATH') || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom tables (no WP_Query/post-type equivalent); data changes on every write, not a caching candidate
class Supportivo_Autoclose
{

    public static function run()
    {
        global $wpdb;

        $days  = (int) get_option('supportivo_autoclose_days', 14);
        $limit = gmdate('Y-m-d H:i:s', strtotime("-{$days} days"));
        $table = $wpdb->prefix . 'supportivo_tickets';

        $tickets = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table names are internal constants, never user input
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names are internal constants, never user input
                "SELECT id FROM {$table} WHERE status != 'closed' AND id IN (SELECT ticket_id FROM {$wpdb->prefix}supportivo_ticket_meta WHERE meta_key = 'last_activity_at' AND meta_value < %s)",
                $limit
            )
        );

        if (empty($tickets)) return;

        Supportivo_Debug::log(
            'Autoclose cron running',
            ['tickets_to_close' => count($tickets), 'inactive_since' => $limit],
            'info',
            'cron'
        );

        foreach ($tickets as $t) {
            // Never bypass the Support Hours business rule: a hard mark_closed()
            // would silently skip hours tracking. Flag for staff review instead,
            // same as the client self-close flow (close_pending_hours_review()).
            $closed = Supportivo_Support_Hours::enabled()
                ? Supportivo_Tickets::close_pending_hours_review($t->id)
                : Supportivo_Tickets::mark_closed($t->id);

            if (!$closed) {
                Supportivo_Debug::log('Autoclose failed for ticket', ['ticket_id' => $t->id], 'error', 'cron');
            }
        }
    }
}
