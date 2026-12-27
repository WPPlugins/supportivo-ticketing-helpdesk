<?php
defined('ABSPATH') || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom tables (no WP_Query/post-type equivalent); read-heavy data that changes on every ticket action, not a caching candidate
class Supportivo_Ticket_View {

    /**
     * Build FULL context for single ticket view
     * This is the SINGLE SOURCE OF TRUTH for templates
     */
    public static function single($ticket): array {

        if (!$ticket || !isset($ticket->id)) {
            return [];
        }

        $ticket_id = (int) $ticket->id;

        /** ----------------------------------------
         * METADATA
         * ------------------------------------- */
        global $wpdb;
        $meta_table = $wpdb->prefix . 'supportivo_ticket_meta';

        $rows = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is an internal constant, never user input
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is an internal constant, never user input
                "SELECT meta_key, meta_value FROM {$meta_table} WHERE ticket_id = %d",
                $ticket_id
            )
        );

        $meta = [];
        foreach ($rows as $row) {
            $meta[$row->meta_key] = $row->meta_value;
        }

        /** ----------------------------------------
         * SLA / PRIORITY
         * ------------------------------------- */
        $sla_priority = $meta['sla_priority'] ?? 'medium';

        /** ----------------------------------------
         * CATEGORY BREADCRUMB
         * ------------------------------------- */
        $breadcrumb = [];

        $category_id = $meta['final_category_id']
            ?? $meta['category_id']
            ?? null;

        $breadcrumb = apply_filters('supportivo_ticket_breadcrumb', $breadcrumb, $category_id);

        /** ----------------------------------------
         * USER
         * ------------------------------------- */
        $user = get_userdata($ticket->user_id);

        /** ----------------------------------------
         * ASSIGNED USER
         * ------------------------------------- */
        $assigned_user = null;
        if (!empty($meta['assigned_to'])) {
            $assigned_user = get_userdata((int) $meta['assigned_to']);
        }

        /** ----------------------------------------
         * MESSAGES
         * ------------------------------------- */
        $per_page = (int) apply_filters('supportivo_messages_per_page', 30);

        $messages = Supportivo_Messages::get_messages_before(
            $ticket_id,
            $per_page,
            null
        );

        $total_messages = Supportivo_Messages::count_messages_for_ticket($ticket_id);

        $has_more = $total_messages > count($messages);

        $first_id = (!empty($messages) && isset($messages[0]->id))
            ? (int) $messages[0]->id
            : 0;

        /** ----------------------------------------
         * CUSTOM FIELDS
         * ------------------------------------- */
        $custom_fields = [];

        $custom_fields = apply_filters('supportivo_ticket_custom_fields', $custom_fields, $meta);

        /** ----------------------------------------
         * FINAL CONTEXT (LOCKED CONTRACT)
         * ------------------------------------- */
        return [
            'ticket'          => $ticket,
            'ticket_id'       => $ticket_id,

            'messages'        => $messages,
            'total_messages' => $total_messages,
            'has_more'        => $has_more,
            'first_id'        => $first_id,

            'breadcrumb'      => $breadcrumb,
            'custom_fields'   => $custom_fields,

            'sla_priority'    => $sla_priority,
            'assigned_user'   => $assigned_user,
            'user'            => $user,

            // The team only; null for everyone else and for tickets of the portal.
            'source'          => Supportivo_Bridge::box($ticket, $meta),

            'show_feedback'   => in_array($ticket->status, ['resolved', 'closed'], true),
        ];
    }
}