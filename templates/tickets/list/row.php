<?php
defined('ABSPATH') || exit;

/**
 * @var array $ticket
 */

$status_labels = [
    'open'        => __('Open', 'supportivo-ticketing-helpdesk'),
    'in_progress' => __('In Progress', 'supportivo-ticketing-helpdesk'),
    'waiting'     => __('Waiting for client', 'supportivo-ticketing-helpdesk'),
    'resolved'    => __('Resolved', 'supportivo-ticketing-helpdesk'),
    'closed'      => __('Closed', 'supportivo-ticketing-helpdesk'),
];
$priority_labels = [
    'low'    => __('Low', 'supportivo-ticketing-helpdesk'),
    'normal' => __('Normal', 'supportivo-ticketing-helpdesk'),
    'medium' => __('Medium', 'supportivo-ticketing-helpdesk'),
    'high'   => __('High', 'supportivo-ticketing-helpdesk'),
    'urgent' => __('Urgent', 'supportivo-ticketing-helpdesk'),
];
?>

<a class="supportivo-ticket-card"
   href="<?php echo esc_url(supportivo_page_url('ticket', ['ticket_id' => (int) $ticket['id']])); ?>">

    <div class="ticket-main">

        <div class="ticket-top">
            <span class="ticket-code">
                #<?php echo (int) $ticket['id']; ?>
            </span>

            <span class="ticket-status status-<?php echo esc_attr($ticket['status']); ?>">
                <?php echo esc_html(Supportivo_Labels::status($ticket['status'])); ?>
            </span>

            <?php if (!empty($ticket['needs_hours_review'])): ?>
                <span class="ticket-status status-hours-review"
                    title="<?php echo !empty($ticket['opened_without_hours']) ? esc_attr__('The client had no hours available when the request was opened.', 'supportivo-ticketing-helpdesk') : esc_attr__('The client closed this ticket — support hours still need to be logged.', 'supportivo-ticketing-helpdesk'); ?>">
                    <?php esc_html_e('Needs hours review', 'supportivo-ticketing-helpdesk'); ?>
                </span>
            <?php endif; ?>
        </div>

        <div class="ticket-title">
            <?php echo esc_html(supportivo_shown_text($ticket['title'])); ?>
        </div>

        <div class="ticket-meta">

            <span class="meta-item">
                <svg viewBox="0 0 24 24">
                    <rect x="3" y="3" width="7" height="7" />
                    <rect x="14" y="3" width="7" height="7" />
                    <rect x="14" y="14" width="7" height="7" />
                    <rect x="3" y="14" width="7" height="7" />
                </svg>
                <?php echo esc_html($ticket['category']); ?>
            </span>

            <?php if ($ticket['created_at']): ?>
                <span class="meta-item meta-created">
                    <svg viewBox="0 0 24 24">
                        <circle cx="12" cy="12" r="10" />
                        <path d="M12 6v6l4 2" />
                    </svg>
                    <?php /* translators: %s: date */ printf(esc_html__('Created %s', 'supportivo-ticketing-helpdesk'), esc_html(date_i18n('d M, Y', $ticket['created_at']))); ?>
                </span>
            <?php endif; ?>

            <?php if ($ticket['updated_human']): ?>
                <span class="meta-item">
                    <svg viewBox="0 0 24 24">
                        <circle cx="12" cy="12" r="10" />
                        <path d="M12 6v6l4 2" />
                    </svg>
                    <?php /* translators: %s: how long ago, e.g. "3 hours ago" */ printf(esc_html__('Updated %s', 'supportivo-ticketing-helpdesk'), esc_html($ticket['updated_human'])); ?>
                </span>
            <?php endif; ?>

            <?php if ($ticket['messages'] > 0): ?>
                <span class="meta-item meta-messages">
                    <svg viewBox="0 0 24 24">
                        <path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8
                     8.5 8.5 0 0 1-7.6 4.7
                     8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7
                     a8.38 8.38 0 0 1-.9-3.8
                     8.5 8.5 0 0 1 4.7-7.6
                     8.38 8.38 0 0 1 3.8-.9h.5
                     a8.48 8.48 0 0 1 8 8v.5z" />
                    </svg>
                    <?php echo esc_html(number_format_i18n((int) $ticket['messages'])); ?>
                </span>
            <?php endif; ?>

        </div>
    </div>

    <div class="ticket-right">
        <span class="ticket-priority <?php echo esc_attr($ticket['sla_priority']); ?>">
            <?php echo esc_html(Supportivo_Labels::priority($ticket['sla_priority'])); ?>
        </span>

        <span class="ticket-arrow">›</span>
    </div>

</a>