<?php
defined('ABSPATH') || exit;

/**
 * Boot modules (Woo sync etc.)
 * (Αν έχεις τις κλάσεις ήδη, άφησέ το.)
 */
if (class_exists('Supportivo_Support_Hours_WC')) {
    Supportivo_Support_Hours_WC::init();
}

/**
 * Ensure schema supports signed minutes for debits.
 */
add_action('admin_init', function () {
    if (class_exists('Supportivo_Support_Hours_Report')) {
        Supportivo_Support_Hours_Report::maybe_migrate_schema();
    }
});

/**
 * Ticket creation guard (optional):
 * - hours_enabled OFF => no checks
 * - hours_enabled ON + hours_required ON => block if balance <= 0
 */
add_action('supportivo_before_ticket_create', function ($user_id) {

    if (!Supportivo_Support_Hours::required_to_open()) {
        return;
    }

    $balance = Supportivo_Support_Hours::get_balance_minutes($user_id);

    if ($balance <= 0) {
        $message = __('You need support hours to open a ticket.', 'supportivo-ticketing-helpdesk');

        // This hook fires from both the AJAX ticket-creation handler AND the
        // plain admin-post form fallback (class-post-create-ticket.php) — a
        // raw wp_send_json_error() dump is wrong for the latter, which
        // expects a real HTML error page like every other validation failure
        // in that handler.
        if (wp_doing_ajax()) {
            wp_send_json_error(['message' => $message]);
        }

        wp_die(esc_html($message));
    }
}, 10, 1);
