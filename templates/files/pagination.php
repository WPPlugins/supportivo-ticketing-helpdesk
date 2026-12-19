<?php
defined('ABSPATH') || exit;

/**
 * @var array $pagination
 */
?>

<div class="supportivo-pagination">

    <?php if ($pagination['has_prev']): ?>
        <a href="<?php echo esc_url($pagination['prev_url']); ?>"><?php esc_html_e('← Previous', 'supportivo-ticketing-helpdesk'); ?></a>
    <?php endif; ?>

    <span>
        <?php
        printf(
            /* translators: 1: current page, 2: number of pages */
            esc_html__('Page %1$d of %2$d', 'supportivo-ticketing-helpdesk'),
            (int) $pagination['current_page'],
            (int) $pagination['total_pages']
        );
        ?>
    </span>

    <?php if ($pagination['has_next']): ?>
        <a href="<?php echo esc_url($pagination['next_url']); ?>"><?php esc_html_e('Next →', 'supportivo-ticketing-helpdesk'); ?></a>
    <?php endif; ?>

</div>