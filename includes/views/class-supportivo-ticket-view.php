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

        if ($category_id && class_exists('Supportivo_Categories')) {
            $visited = [];
            $current = Supportivo_Categories::get($category_id);
            while ($current) {
                // Cycle guard — a corrupted parent_id chain must never hang the request.
                if (isset($visited[$current->id])) break;
                $visited[$current->id] = true;

                array_unshift($breadcrumb, Supportivo_Labels::label($current->name));
                $current = $current->parent_id
                    ? Supportivo_Categories::get($current->parent_id)
                    : null;
            }
        }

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

        if (!empty($meta['template_id']) && class_exists('Supportivo_Template_Fields')) {
            $fields = Supportivo_Template_Fields::get_all([
                'template_id' => (int) $meta['template_id'],
                'per_page'    => 9999,
            ]);

            foreach ($fields as $field) {
                $key = 'field_' . $field->id;
                if (!empty($meta[$key])) {
                    $custom_fields[] = [
                        'label' => Supportivo_Labels::label($field->field_label),
                        'value' => $meta[$key],
                        'type'  => $field->field_type,
                        'key'   => $field->field_key,
                    ];
                }
            }
        }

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

            'show_feedback'   => in_array($ticket->status, ['resolved', 'closed'], true),
        ];
    }
}