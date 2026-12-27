<?php
defined('ABSPATH') || exit;

/** @var array $source at, url, no_hours (Supportivo_Bridge::box(): for the team only) */
?>

<div class="sidebar-card ticket-source">
    <h3 class="sidebar-title"><?php esc_html_e('Source', 'supportivo-ticketing-helpdesk'); ?></h3>

    <div class="ticket-source-box">
        <p><?php
            /* translators: 1: Ushera (the chat plugin), 2: date and time */
            printf(esc_html__('The request was opened from the %1$s chat on %2$s.', 'supportivo-ticketing-helpdesk'), 'Ushera', esc_html($source['at']));
        ?></p>
        <?php if ($source['url'] !== '') : ?>
        <p><a href="<?php echo esc_url($source['url']); ?>"><?php esc_html_e('Open conversation', 'supportivo-ticketing-helpdesk'); ?> <span aria-hidden="true">&rarr;</span></a></p>
        <?php endif; ?>
        <?php if ($source['no_hours']) : ?>
        <p class="ticket-source-hours"><?php esc_html_e('The client had no hours available when the request was opened.', 'supportivo-ticketing-helpdesk'); ?></p>
        <?php endif; ?>
    </div>
</div>
