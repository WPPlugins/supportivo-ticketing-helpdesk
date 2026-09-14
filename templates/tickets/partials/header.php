<?php
defined('ABSPATH') || exit;

/** @var object $ticket */
/** @var int $ticket_id */

$priority_labels = [
    'low'    => __('Low', 'supportivo-ticketing-helpdesk'),
    'normal' => __('Normal', 'supportivo-ticketing-helpdesk'),
    'medium' => __('Medium', 'supportivo-ticketing-helpdesk'),
    'high'   => __('High', 'supportivo-ticketing-helpdesk'),
    'urgent' => __('Urgent', 'supportivo-ticketing-helpdesk'),
];
?>

<header class="supportivo-header">
    <div class="supportivo-header-content">
        <div class="supportivo-header-left">
            <a href="<?php echo esc_url(site_url('/tickets')); ?>" class="back-button">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M19 12H5M12 19l-7-7 7-7" />
                </svg>
            </a>
            <span class="ticket-id">#<?php echo (int) $ticket_id; ?></span>
            <span class="status-badge-full status-<?php echo esc_attr($ticket->status); ?>">
                <?php if ($ticket->status === 'open'): ?>
                    <?php esc_html_e('Open', 'supportivo-ticketing-helpdesk'); ?>

                <?php elseif ($ticket->status === 'in_progress'): ?>
                    <?php esc_html_e('Staff replied', 'supportivo-ticketing-helpdesk'); ?>

                <?php elseif ($ticket->status === 'waiting'): ?>
                    <?php esc_html_e('Waiting for client', 'supportivo-ticketing-helpdesk'); ?>

                <?php elseif ($ticket->status === 'closed'): ?>
                    <?php esc_html_e('Closed', 'supportivo-ticketing-helpdesk'); ?>

                <?php endif; ?>
            </span>
            <span class="priority-badge priority-<?php echo esc_attr(strtolower($sla_priority)); ?>">
                <?php
                $priority_map = [
                    'critical' => __('Critical Priority', 'supportivo-ticketing-helpdesk'),
                    'high'     => __('High Priority', 'supportivo-ticketing-helpdesk'),
                    'medium'   => __('Medium Priority', 'supportivo-ticketing-helpdesk'),
                    'low'      => __('Low Priority', 'supportivo-ticketing-helpdesk'),
                    'normal'   => __('Normal', 'supportivo-ticketing-helpdesk'),
                    'urgent'   => __('Urgent', 'supportivo-ticketing-helpdesk'),
                ];
                $priority_key = strtolower($sla_priority);
                echo esc_html($priority_map[$priority_key] ?? ucfirst($priority_key));
                ?>
            </span>
        </div>
        <div class="supportivo-header-right">
            <button class="icon-button" title="<?php esc_attr_e('Copy link', 'supportivo-ticketing-helpdesk'); ?>" onclick="copyTicketLink()">
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="9" y="9" width="13" height="13" rx="2" ry="2" />
                    <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1" />
                </svg>
            </button>
            <button class="icon-button" title="<?php esc_attr_e('Print ticket', 'supportivo-ticketing-helpdesk'); ?>">
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
                    <path d="M6 9V3a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v6"></path>
                    <rect x="6" y="14" width="12" height="8" rx="1"></rect>
                </svg>
            </button>

            <div class="ticket-actions">

                <button class="icon-button" id="supportivo-ticket-actions">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="12" r="1" />
                        <circle cx="12" cy="5" r="1" />
                        <circle cx="12" cy="19" r="1" />
                    </svg>
                </button>

                <div class="ticket-actions-dropdown" id="supportivo-ticket-actions-menu">

                    <?php
                    $is_staff = Supportivo_Permissions::is_staff();
                    $is_owner = ((int) $ticket->user_id === get_current_user_id());
                    $needs_hours_review = ($ticket->status === 'closed')
                        && Supportivo_Tickets::get_meta($ticket_id, 'hours_pending_review', false);
                    ?>

                    <?php if (($is_staff || $is_owner) && $ticket->status !== 'closed') : ?>

                        <!-- Staff and the ticket's own owner can both close it directly.
                             When Support Hours is enabled, the JS asks staff for minutes
                             spent; the owner is never asked to estimate their own time. -->
                        <button data-action="close" class="danger">
                            <?php esc_html_e('Close ticket', 'supportivo-ticketing-helpdesk'); ?>
                        </button>

                    <?php endif; ?>

                    <?php if ($is_staff && $needs_hours_review) : ?>

                        <!-- Shown when the client closed this ticket themselves and the
                             actual time spent still hasn't been logged. -->
                        <button data-action="log-hours">
                            <?php esc_html_e('Log support hours', 'supportivo-ticketing-helpdesk'); ?>
                        </button>

                    <?php endif; ?>

                </div>
            </div>
        </div>
    </div>
</header>