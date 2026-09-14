<?php
defined('ABSPATH') || exit;

add_action('wp_ajax_supportivo_ticket_action', function () {

    check_ajax_referer('supportivo_ticket_action', 'nonce');

    $ticket_id = absint($_POST['ticket_id'] ?? 0);
    $action    = sanitize_key($_POST['ticket_action'] ?? '');

    if (!$ticket_id || !in_array($action, ['close', 'log-hours'], true)) {
        wp_send_json_error(['message' => 'Invalid action']);
    }

    $ticket = Supportivo_Tickets::get_ticket($ticket_id);
    if (!$ticket) {
        wp_send_json_error(['message' => 'Ticket not found.']);
    }

    $user_id  = get_current_user_id();
    $is_staff = Supportivo_Permissions::is_staff();
    $is_owner = ((int) $ticket->user_id === (int) $user_id);

    if ($action === 'log-hours') {
        // Logging hours on an already-closed ticket is a staff-only
        // follow-up action — never available to the client who owns it.
        if (!$is_staff) {
            Supportivo_Debug::log('log-hours — unauthorized', ['ticket_id' => $ticket_id, 'user_id' => $user_id], 'warning', 'tickets');
            wp_send_json_error(['message' => 'Not allowed']);
        }

        $minutes = absint($_POST['minutes'] ?? 0);
        $note    = sanitize_text_field(wp_unslash($_POST['note'] ?? ''));

        $ok = Supportivo_Tickets::log_pending_hours($ticket_id, $minutes, $note ?: 'Hours logged');

        if (!$ok) {
            wp_send_json_error(['message' => 'Failed to log hours']);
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
        wp_send_json_error(['message' => 'Not allowed']);
    }

    if (!Supportivo_Support_Hours::enabled()) {
        // Support Hours isn't in play at all — close outright, same for
        // staff and the ticket owner.
        $ok = Supportivo_Tickets::mark_closed($ticket_id);
    } elseif ($is_staff) {
        // Staff already know the time spent — ask for it now, same as before.
        $minutes = absint($_POST['minutes'] ?? 0);
        $note    = sanitize_text_field(wp_unslash($_POST['note'] ?? ''));
        $ok = Supportivo_Tickets::close_with_hours($ticket_id, $minutes, $note ?: 'Ticket closed');
    } else {
        // The client is closing their own ticket — never ask them to
        // estimate time spent, that's not theirs to judge. Close it
        // immediately and flag it for staff to log the hours afterward.
        $ok = Supportivo_Tickets::close_pending_hours_review($ticket_id);
    }

    if (!$ok) {
        wp_send_json_error(['message' => 'Failed to close ticket']);
    }

    wp_send_json_success(['ticket_id' => $ticket_id, 'status' => 'closed']);
});
