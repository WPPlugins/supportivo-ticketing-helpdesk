<?php
defined('ABSPATH') || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom tables (no WP_Query/post-type equivalent); data changes on every write, not a caching candidate
class Supportivo_Messages
{
    protected static function table()
    {
        global $wpdb;
        return $wpdb->prefix . 'supportivo_messages';
    }

    public static function get_messages_for_ticket($ticket_id, $page = 1, $per_page = 30, $order = 'ASC')
    {
        global $wpdb;

        $ticket_id = absint($ticket_id);
        $page      = max(1, absint($page));
        $per_page  = max(1, (int) apply_filters('supportivo_messages_per_page', $per_page));
        if ($per_page < 1) $per_page = 30;
        $order  = strtoupper($order) === 'DESC' ? 'DESC' : 'ASC';
        $offset = ($page - 1) * $per_page;
        $table  = self::table();

        $rows = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal; $order is forced to ASC/DESC above (never raw user input)
                "SELECT * FROM {$table} WHERE ticket_id = %d ORDER BY created_at {$order}, id {$order} LIMIT %d OFFSET %d",
                $ticket_id,
                $per_page,
                $offset
            )
        );

        if ($wpdb->last_error) {
            Supportivo_Debug::log('Messages query failed', ['ticket_id' => $ticket_id, 'db_error' => $wpdb->last_error], 'error', 'messages');
        }

        return is_array($rows) ? $rows : [];
    }

    public static function count_messages_for_ticket($ticket_id)
    {
        global $wpdb;
        return (int) $wpdb->get_var( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name is an internal constant, never user input
            $wpdb->prepare("SELECT COUNT(*) FROM " . self::table() . " WHERE ticket_id = %d", absint($ticket_id))
        );
    }

    public static function get_messages_before(int $ticket_id, int $limit = 30, ?int $before_id = null)
    {
        global $wpdb;

        $ticket_id = absint($ticket_id);
        $limit     = max(1, absint(apply_filters('supportivo_messages_per_page', $limit)));
        $table     = self::table();

        if ($before_id) {
            $rows = $wpdb->get_results($wpdb->prepare( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is an internal constant, never user input
                "SELECT * FROM {$table} WHERE ticket_id = %d AND id < %d ORDER BY id DESC LIMIT %d",
                $ticket_id,
                $before_id,
                $limit
            ));
        } else {
            $rows = $wpdb->get_results($wpdb->prepare( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is an internal constant, never user input
                "SELECT * FROM {$table} WHERE ticket_id = %d ORDER BY id DESC LIMIT %d",
                $ticket_id,
                $limit
            ));
        }

        return array_reverse($rows ?: []);
    }

    /** More than the database keeps in one message (bytes: a Greek letter is two). */
    public static function too_long($message): bool
    {
        return strlen((string) $message) > 65535;
    }

    public static function too_long_text(): string
    {
        return __('The message is too long. Please shorten it, or attach the text as a file.', 'supportivo-ticketing-helpdesk');
    }

    public static function save_message($ticket_id, $message)
    {
        $ticket_id = absint($ticket_id);
        $message   = trim((string) $message);

        if (!$ticket_id || $message === '') return 0;

        $user_id    = get_current_user_id();
        $is_support = apply_filters('supportivo_is_support_agent', current_user_can('manage_options'), $user_id, $ticket_id);
        if ($is_support || !class_exists('Supportivo_Support_Hours')) {
            return self::save_message_now($ticket_id, $message);
        }

        // A client's reply reopens the ticket. It is checked and saved under
        // the lock staff take to close a ticket with hours (the owner's hours
        // lock), so a reply that was started before the close cannot reopen
        // the closed ticket.
        $owner = Supportivo_Tickets::get_ticket($ticket_id);
        if (!$owner) {
            return 0;
        }
        $id = Supportivo_Support_Hours::with_user_lock((int) $owner->user_id, function () use ($ticket_id, $message, $user_id) {
            $ticket = Supportivo_Tickets::get_ticket($ticket_id);
            if (!$ticket || !Supportivo_Tickets::user_can_reply($ticket, $user_id)) {
                return 0;
            }
            return self::save_message_now($ticket_id, $message, false);
        });

        // Notifications (emails) after the lock, so a slow mail server does
        // not hold up staff closing the ticket.
        if ($id) {
            $change = self::$status_change;
            Supportivo_Tickets::status_change_done($ticket_id, $change[0], $change[1]);
            do_action('supportivo_message_saved', (int) $id, $ticket_id, $user_id, $message);
        }

        return (int) $id;
    }

    /** @var string[] the status before and after the message saved last */
    protected static $status_change = ['', ''];

    protected static function save_message_now($ticket_id, $message, $notify = true)
    {
        global $wpdb;

        $table   = self::table();
        $user_id = get_current_user_id();
        $now     = current_time('mysql');

        $ok = $wpdb->insert(
            $table,
            ['ticket_id' => $ticket_id, 'user_id' => $user_id, 'message' => $message, 'created_at' => $now],
            ['%d', '%d', '%s', '%s']
        );

        if (!$ok) {
            Supportivo_Debug::log(
                'Message insert failed',
                ['ticket_id' => $ticket_id, 'user_id' => $user_id, 'db_error' => $wpdb->last_error],
                'error',
                'messages'
            );
            return 0;
        }

        $msg_id = (int) $wpdb->insert_id;

        // Touch ticket + auto-status
        $old_status = '';
        $new_status = '';
        $first_team = false;
        if (class_exists('Supportivo_Tickets')) {
            $before     = Supportivo_Tickets::get_ticket($ticket_id);
            $old_status = $before ? (string) ($before->status ?? '') : '';
            Supportivo_Tickets::touch($ticket_id);

            if (Supportivo_Tickets::has_col('status')) {
                $is_support = apply_filters('supportivo_is_support_agent', current_user_can('manage_options'), $user_id, $ticket_id);

                global $wpdb;
                $new_status = $is_support ? 'in_progress' : 'open';
                if ($is_support) {
                    $wpdb->update(Supportivo_Tickets::table(), ['status' => 'in_progress'], ['id' => $ticket_id], ['%s'], ['%d']);
                    Supportivo_Tickets::set_meta($ticket_id, 'last_staff_reply_at', $now);
                } else {
                    $wpdb->update(Supportivo_Tickets::table(), ['status' => 'open'], ['id' => $ticket_id], ['%s'], ['%d']);
                    Supportivo_Tickets::set_meta($ticket_id, 'last_client_reply_at', $now);
                }
            }

            Supportivo_Tickets::increment_meta($ticket_id, 'messages_count', 1);

            $is_support = apply_filters('supportivo_is_support_agent', current_user_can('manage_options'), $user_id, $ticket_id);
            if ($is_support && !Supportivo_Tickets::get_meta($ticket_id, 'first_reply_at')) {
                Supportivo_Tickets::set_meta($ticket_id, 'first_reply_at', $now);
                $first_team = true;
            }
        }

        if (class_exists('Supportivo_Events')) {
            Supportivo_Events::ticket_message((int) $ticket_id, $msg_id, (int) $user_id, $old_status, $new_status, $first_team);
        }

        self::$status_change = [$old_status, $new_status];
        if ($notify) {
            if (class_exists('Supportivo_Tickets')) {
                Supportivo_Tickets::status_change_done((int) $ticket_id, $old_status, $new_status);
            }
            do_action('supportivo_message_saved', $msg_id, $ticket_id, $user_id, $message);
        }

        // Only log staff replies (client replies are implicit from ticket status change)
        $is_support = apply_filters('supportivo_is_support_agent', current_user_can('manage_options'), $user_id, $ticket_id);
        if ($is_support) {
            Supportivo_Debug::log(
                'Staff reply sent',
                ['ticket_id' => $ticket_id, 'message_id' => $msg_id, 'user_id' => $user_id],
                'info',
                'messages'
            );
        }

        return $msg_id;
    }
}
