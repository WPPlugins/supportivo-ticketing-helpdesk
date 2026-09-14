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
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output already escaped in leaf template
                echo Supportivo_Template_Loader::render('tickets/partials/reply-form.php', compact('ticket_id'));
            ?>
        </main>

        <aside class="supportivo-sidebar">
            <?php
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output already escaped in leaf template
            echo Supportivo_Template_Loader::render('tickets/sidebar/details.php', compact('ticket', 'sla_priority', 'assigned_user'));
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output already escaped in leaf template
            echo Supportivo_Template_Loader::render('tickets/sidebar/customer.php', compact('user'));
            ?>
        </aside>
    </div>
</div>