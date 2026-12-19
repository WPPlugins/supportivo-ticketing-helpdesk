<?php
defined('ABSPATH') || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom tables (no WP_Query/post-type equivalent); data changes on every write, not a caching candidate
class Supportivo_Autoclose
{
    /**
     * Tickets with no activity since this moment are closed. last_activity_at
     * is stored in the site's local time (current_time('mysql')), so the limit
     * is computed in the time zone set in Settings > General
     * (wp_timezone()), on the local calendar: "14 days ago" is the same local
     * clock time 14 days back, also across a daylight saving change.
     */
    public static function inactive_limit(int $days, ?DateTimeImmutable $now = null): string
    {
        $now = ($now ?? new DateTimeImmutable('now'))->setTimezone(wp_timezone());

        return $now->modify('-' . max(0, $days) . ' days')->format('Y-m-d H:i:s');
    }


    public static function run()
    {
        global $wpdb;

        $days  = (int) get_option('supportivo_autoclose_days', 14);
        $limit = self::inactive_limit($days);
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

        // The closes below are by the autoclose, not by a person.
        $events = class_exists('Supportivo_Events');
        if ($events) {
            Supportivo_Events::$close_by = 'auto';
        }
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
        if ($events) {
            Supportivo_Events::$close_by = '';
        }
    }
}
