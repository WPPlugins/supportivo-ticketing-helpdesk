<?php
defined('ABSPATH') || exit;

?>

<div class="supportivo-single-wrapper plugin-layout-width">
    <?php
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output already escaped in leaf template
    echo Supportivo_Template_Loader::render('tickets/partials/header.php', compact('ticket', 'ticket_id', 'sla_priority'));
    ?>
    <div id="supportivo-ticket-print" class="supportivo-layout" data-print-title="<?php echo esc_attr__('Support Ticket', 'supportivo-ticketing-helpdesk'); ?>">
        <main class="supportivo-main">
            <?php
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output already escaped in leaf template
                echo Supportivo_Template_Loader::render('tickets/partials/header-card.php', compact('ticket', 'breadcrumb', 'custom_fields'));
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output already escaped in leaf template
                echo Supportivo_Template_Loader::render('tickets/messages/list.php', compact('messages', 'ticket_id', 'has_more', 'first_id', 'total_messages'));
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output already escaped in leaf template
                echo Supportivo_Template_Loader::render('tickets/partials/files.php', compact('ticket'));
                if (Supportivo_Tickets::user_can_reply($ticket, get_current_user_id())) {
                    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output already escaped in leaf template
                    echo Supportivo_Template_Loader::render('tickets/partials/reply-form.php', compact('ticket_id'));
                } else {
                    echo '<div class="reply-form-card supportivo-ticket-closed-note"><p>' . esc_html__('This ticket is closed. To ask something new, open a new ticket.', 'supportivo-ticketing-helpdesk') . '</p></div>';
                }
            ?>
        </main>

        <aside class="supportivo-sidebar">
            <?php
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output already escaped in leaf template
            echo Supportivo_Template_Loader::render('tickets/sidebar/details.php', compact('ticket', 'sla_priority', 'assigned_user', 'breadcrumb'));
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output already escaped in leaf template
            echo Supportivo_Template_Loader::render('tickets/sidebar/customer.php', compact('user'));
            if (!empty($source)) { // set for the team only
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output already escaped in leaf template
                echo Supportivo_Template_Loader::render('tickets/sidebar/source.php', compact('source'));
            }
            ?>
        </aside>
    </div>
</div>