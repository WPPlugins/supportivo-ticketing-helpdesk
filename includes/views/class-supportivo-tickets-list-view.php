<?php
defined('ABSPATH') || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom tables (no WP_Query/post-type equivalent); data changes on every write, not a caching candidate
class Supportivo_Tickets_List_View
{

    public static function build(): array
    {

        $current_user = get_current_user_id();
        $is_staff     = Supportivo_Permissions::is_staff();

        $filters = [
            'search' => supportivo_ticket_text(supportivo_request_string(wp_unslash($_GET['q'] ?? '')), true), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- supportivo_ticket_text() cleans it, as the titles it is compared with
            'status' => sanitize_key(wp_unslash($_GET['status'] ?? 'all')),
        ];

        $paged = 1;

        if (get_query_var('paged')) {
            $paged = (int) get_query_var('paged');
        } elseif (get_query_var('page')) {
            $paged = (int) get_query_var('page');
        } elseif (isset($_GET['paged'])) {
            $paged = (int) $_GET['paged'];
        }

        $paged = max(1, $paged);

        $per_page = (int) apply_filters('supportivo_tickets_per_page', 20);
        if ($per_page <= 0) {
            $per_page = 20;
        }

        $total = Supportivo_Tickets::count_tickets_for_user_filtered(
            $current_user,
            $filters
        );

        // Clamp to the last real page — a stale/tampered ?paged= beyond the
        // actual result set would otherwise silently query an empty page
        // while the pagination footer still claims "Page N of N".
        $total_pages = $per_page > 0 ? (int) ceil($total / $per_page) : 1;
        $paged       = min($paged, max(1, $total_pages));

        $raw_tickets = Supportivo_Tickets::get_tickets_for_user_filtered(
            $current_user,
            $filters,
            $paged,
            $per_page
        );

        $tickets = array_map(
            fn($ticket) => self::normalize_ticket($ticket, $is_staff),
            $raw_tickets
        );

        $pagination = Supportivo_Pagination::build([
            'current_page' => $paged,
            'total_items'  => $total,
            'per_page'     => $per_page,
            'base_url'     => get_permalink(),
            'query_arg'    => 'paged',
            'extra_args'   => [
                'q'      => $filters['search'],
                'status' => $filters['status'],
            ],
        ]);

        return [
            'tickets'    => $tickets,
            'filters'    => $filters,
            'pagination' => $pagination,
            'paged'      => $paged,
            'per_page'   => $per_page,
            'total'      => $total,
            'max_width'  => absint(Supportivo_Settings::get('max_width')),
        ];
    }

    /**
     * Normalize ONE ticket for templates (NO LOGIC in row.php)
     */
    public static function normalize_ticket($ticket, bool $is_staff): array
    {
        $ticket_id = (int) $ticket->id;

        // category
        $category = __('General', 'supportivo-ticketing-helpdesk');
        $category_id = (int) Supportivo_Tickets::get_meta($ticket_id, 'category_id');

        // Categories come with Premium, which names them through this filter;
        // without it every ticket is "General".
        if ($category_id) {
            /** The stored name of a ticket's category, or '' when it has none. */
            $name = (string) apply_filters('supportivo_ticket_category_name', '', $category_id);
            if ($name !== '') {
                $category = $name;
            }
        }

        // sla
        $sla_priority = Supportivo_Tickets::get_meta($ticket_id, 'sla_priority') ?: 'medium';

        // dates
        $created_at = !empty($ticket->created_at)
            ? strtotime($ticket->created_at)
            : null;

        $updated_at = null;
        if (
            Supportivo_Tickets::has_col('updated_at')
            && isset($ticket->updated_at)
            && $ticket->updated_at
        ) {
            $updated_at = strtotime($ticket->updated_at);
        }

        $updated_human = null;
        if ($updated_at && $created_at && $updated_at > $created_at) {
            $updated_human = sprintf(/* translators: %s: time since then, e.g. 5 mins */ __('%s ago', 'supportivo-ticketing-helpdesk'), human_time_diff($updated_at, current_time('timestamp')));
        }

        // messages
        $message_count = class_exists('Supportivo_Messages')
            ? (int) Supportivo_Messages::count_messages_for_ticket($ticket_id)
            : 0;

        // Staff-only "needs hours review" flag — never shown to the client
        // who owns the ticket, only to staff/admin viewing the list.
        // Only while Support Hours is on (the flag stays and returns with it).
        $needs_hours_review = $is_staff
            && $ticket->status === 'closed'
            && Supportivo_Support_Hours::enabled()
            && Supportivo_Tickets::get_meta($ticket_id, 'hours_pending_review', false);
        // Open, from the chat (Ushera), by a client without hours.
        $no_hours = $is_staff && Supportivo_Bridge::needs_hours_review($ticket);

        return [
            'id'                  => $ticket_id,
            'title'               => $ticket->title,
            'status'              => $ticket->status,
            'category'            => $category,
            'sla_priority'        => $sla_priority,
            'created_at'          => $created_at,
            'updated_human'       => $updated_human,
            'messages'            => $message_count,
            'needs_hours_review'  => $needs_hours_review || $no_hours,
            'opened_without_hours' => $no_hours,
        ];
    }
}
