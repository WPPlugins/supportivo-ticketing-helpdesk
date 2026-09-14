<?php
defined('ABSPATH') || exit;

/**
 * @var object $ticket
 * @var array  $breadcrumb
 * @var array  $custom_fields
 */
?>


<div class="ticket-header-card">
    <h1 class="ticket-title"><?php echo esc_html($ticket->title); ?></h1>

    <div class="ticket-meta">
        <?php if (!empty($breadcrumb)): ?>
            <div class="meta-item">
                <svg class="meta-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M20 7h-9M14 17H5M17 17l3-3-3-3M3 7l3-3 3 3" />
                </svg>
                <span class="category-path">
                    <?php echo implode(' → ', array_map('esc_html', $breadcrumb)); ?>
                </span>
            </div>
        <?php endif; ?>
        <div class="meta-item">
            <svg class="meta-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="10" />
                <path d="M12 6v6l4 2" />
            </svg>
            <span><?php
            printf(esc_html__('Created %s', 'supportivo-ticketing-helpdesk'), esc_html(date_i18n('M j, Y', strtotime($ticket->created_at))));
            ?></span>
        </div>
    </div>

    <?php if (!empty($custom_fields)): ?>
        <div class="custom-fields-grid">
            <?php foreach ($custom_fields as $field): ?>
                <div class="custom-field-item">
                    <div class="custom-field-label">
                        <?php echo esc_html($field['label']); ?>
                    </div>
                    <div class="custom-field-value">
                        <?php
                        $value = $field['value'];
                        // Auto-link URLs
                        if (filter_var($value, FILTER_VALIDATE_URL)) {
                            echo '<a href="' . esc_url($value) . '" target="_blank" rel="noopener">';
                            echo esc_html($value);
                            echo '</a>';
                        } else {
                            echo nl2br(esc_html($value));
                        }
                        ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>