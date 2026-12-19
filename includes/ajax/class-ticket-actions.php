<?php
defined('ABSPATH') || exit;

// The most minutes one entry may log (one week). A typo such as 60000
// instead of 60 would otherwise use up a client's whole balance.
if (!defined('SUPPORTIVO_MAX_LOGGED_MINUTES')) {
    define('SUPPORTIVO_MAX_LOGGED_MINUTES', 7 * 24 * 60);
}

add_action('wp_ajax_supportivo_ticket_action', function () {

    check_ajax_referer('supportivo_ticket_action', 'nonce');

    $ticket_id = absint($_POST['ticket_id'] ?? 0);
    $action    = sanitize_key($_POST['ticket_action'] ?? '');

    if (!$ticket_id || !in_array($action, ['close', 'log-hours'], true)) {
        wp_send_json_error(['message' => __('Invalid action', 'supportivo-ticketing-helpdesk')]);
    }

    $ticket = Supportivo_Tickets::get_ticket($ticket_id);
    if (!$ticket) {
        wp_send_json_error(['message' => __('Ticket not found.', 'supportivo-ticketing-helpdesk')]);
    }

    $user_id  = get_current_user_id();
    $is_staff = Supportivo_Permissions::is_staff();
    $is_owner = ((int) $ticket->user_id === (int) $user_id);

    if ($action === 'log-hours') {
        // Logging hours on an already-closed ticket is a staff-only
        // follow-up action — never available to the client who owns it.
        if (!$is_staff) {
            Supportivo_Debug::log('log-hours — unauthorized', ['ticket_id' => $ticket_id, 'user_id' => $user_id], 'warning', 'tickets');
            wp_send_json_error(['message' => __('Not allowed', 'supportivo-ticketing-helpdesk')]);
        }

        // No hours are logged while Support Hours is off (the button is hidden then too).
        if (!Supportivo_Support_Hours::enabled()) {
            wp_send_json_error(['message' => __('Support Hours is turned off.', 'supportivo-ticketing-helpdesk')]);
        }

        $minutes = absint($_POST['minutes'] ?? 0);
        $note    = sanitize_text_field(wp_unslash($_POST['note'] ?? ''));

        if ($minutes > SUPPORTIVO_MAX_LOGGED_MINUTES) {
            wp_send_json_error(['message' => __('Please enter valid minutes.', 'supportivo-ticketing-helpdesk')]);
        }

        $ok = Supportivo_Tickets::log_pending_hours($ticket_id, $minutes, $note ?: 'Hours logged');

        if (!$ok) {
            wp_send_json_error(['message' => __('Failed to log hours', 'supportivo-ticketing-helpdesk')]);
        }

        wp_send_json_success(['ticket_id' => $ticket_id]);
    }

    // action === 'close'
    // Administrators, Supportivo support agents, and the ticket's own owner
    // can all close it — same fix as Supportivo_Tickets::can_view_all() and
    // Supportivo_Permissions::is_staff().
    $can_close = apply_filters(
        'supportivo_user_can_close_ticket',
        $is_staff || $is_owner,
        $user_id,
        $ticket_id
    );

    if (!$can_close) {
        Supportivo_Debug::log('close ticket — unauthorized', ['ticket_id' => $ticket_id, 'user_id' => $user_id], 'warning', 'tickets');
        wp_send_json_error(['message' => __('Not allowed', 'supportivo-ticketing-helpdesk')]);
    }

    if (!Supportivo_Support_Hours::enabled()) {
        // Support Hours isn't in play at all — close outright, same for
        // staff and the ticket owner.
        // A second click, or an old tab: closed already, its times stay.
        $ok = ($ticket->status ?? '') === 'closed' || Supportivo_Tickets::mark_closed($ticket_id);
    } elseif ($is_staff) {
        // Staff already know the time spent — ask for it now, same as before.
        $minutes = absint($_POST['minutes'] ?? 0);
        $note    = sanitize_text_field(wp_unslash($_POST['note'] ?? ''));
        if ($minutes > SUPPORTIVO_MAX_LOGGED_MINUTES) {
            wp_send_json_error(['message' => __('Please enter valid minutes.', 'supportivo-ticketing-helpdesk')]);
        }
        $ok = Supportivo_Tickets::close_with_hours($ticket_id, $minutes, $note ?: 'Ticket closed');
    } else {
        // The client is closing their own ticket — never ask them to
        // estimate time spent, that's not theirs to judge. Close it
        // immediately and flag it for staff to log the hours afterward.
        $ok = Supportivo_Tickets::close_pending_hours_review($ticket_id);
    }

    if (!$ok) {
        wp_send_json_error(['message' => __('Failed to close ticket', 'supportivo-ticketing-helpdesk')]);
    }

    wp_send_json_success(['ticket_id' => $ticket_id, 'status' => 'closed']);
});
