<?php
defined('ABSPATH') || exit;

$priority_labels = [
    'low'    => __('Low', 'supportivo-ticketing-helpdesk'),
    'normal' => __('Normal', 'supportivo-ticketing-helpdesk'),
    'medium' => __('Medium', 'supportivo-ticketing-helpdesk'),
    'high'   => __('High', 'supportivo-ticketing-helpdesk'),
    'urgent' => __('Urgent', 'supportivo-ticketing-helpdesk'),
];

?>


<div class="sidebar-card">
    <h3 class="sidebar-title"><?php esc_html_e('Ticket Details', 'supportivo-ticketing-helpdesk'); ?></h3>

    <div class="detail-row">
        <span class="detail-label"><?php esc_html_e('Status', 'supportivo-ticketing-helpdesk'); ?></span>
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
    </div>

    <div class="detail-divider"></div>

    <div class="detail-row">
        <span class="detail-label"><?php esc_html_e('Priority', 'supportivo-ticketing-helpdesk'); ?></span>
        <span class="priority-badge-full priority-<?php echo esc_attr(strtolower($sla_priority)); ?>">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="10" />
                <line x1="12" y1="8" x2="12" y2="12" />
                <line x1="12" y1="16" x2="12.01" y2="16" />
            </svg>
            <?php echo esc_html(Supportivo_Labels::priority($sla_priority)); ?>
        </span>
    </div>

    <?php if (!empty($breadcrumb)): ?>
        <div class="detail-divider"></div>
        <div class="detail-row">
            <span class="detail-label"><?php esc_html_e('Category', 'supportivo-ticketing-helpdesk'); ?></span>
            <div class="category-info">
                <span class="category-main"><?php echo esc_html($breadcrumb[0] ?? __('N/A', 'supportivo-ticketing-helpdesk')); ?></span>
                <?php if (isset($breadcrumb[1])): ?>
                    <span class="category-sub"><?php echo esc_html(implode(' → ', array_slice($breadcrumb, 1))); ?></span>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($assigned_user): ?>
        <div class="detail-divider"></div>
        <div class="detail-row">
            <span class="detail-label"><?php esc_html_e('Assigned To', 'supportivo-ticketing-helpdesk'); ?></span>
            <div class="assigned-user">
                <?php echo get_avatar($assigned_user->ID, 28, '', '', ['class' => 'assigned-avatar']); ?>
                <span class="assigned-name"><?php echo esc_html($assigned_user->display_name); ?></span>
            </div>
        </div>
    <?php endif; ?>

    <div class="detail-divider"></div>

    <div class="detail-row">
        <span class="detail-label"><?php esc_html_e('Last Updated', 'supportivo-ticketing-helpdesk'); ?></span>
        <span class="detail-value"><?php printf(esc_html__('%s ago', 'supportivo-ticketing-helpdesk'), esc_html(human_time_diff(strtotime($ticket->updated_at ?? $ticket->created_at), current_time('timestamp')))); ?></span>
    </div>
</div>