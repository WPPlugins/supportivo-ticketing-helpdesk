<?php
defined('ABSPATH') || exit;

/** @var array $messages */
/** @var int $ticket_id */
?>

<div class="conversation-section">
    <h2 class="section-title">
        <svg class="section-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z" />
        </svg>
        <?php
        /* translators: %s: number of messages in the conversation */
        printf(esc_html__('Conversation (%s)', 'supportivo-ticketing-helpdesk'), esc_html(number_format_i18n((int) $total_messages)));
        ?>
    </h2>

    <?php if ($has_more): ?>
        <button
            id="supportivo-load-previous"
            type="button"
            data-ticket="<?php echo esc_attr($ticket_id); ?>"
            data-first-id="<?php echo esc_attr($first_id); ?>"
            class="load-more-messages">
            <?php esc_html_e('Load Previous Messages', 'supportivo-ticketing-helpdesk'); ?>
        </button>
    <?php endif; ?>

    <div class="messages-list" id="supportivo-messages-list">
        <?php
        // The message cards; the "Load Previous Messages" request renders the same file.
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output already escaped in leaf template
        echo Supportivo_Template_Loader::render('tickets/messages/items.php', ['messages' => $messages]);
        ?>
    </div>
</div>