<?php
defined('ABSPATH') || exit;
?>

<div class="supportivo-wrap">

    <?php
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output already escaped in leaf template
    echo Supportivo_Template_Loader::render(
        'tickets/list/toolbar.php',
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output already escaped in leaf template
        ['filters' => $filters]
    );
    ?>

    <div id="supportivo-tickets-wrap" class="supportivo-tickets">
        <?php if (empty($tickets)): ?>
            <p class="supportivo-empty"><?php esc_html_e('No tickets found', 'supportivo-ticketing-helpdesk'); ?></p>
        <?php else: ?>
            <?php foreach ($tickets as $ticket): ?>
                <?php
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output already escaped in leaf template
                echo Supportivo_Template_Loader::render(
                    'tickets/list/row.php',
                    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output already escaped in leaf template
                    ['ticket' => $ticket]
                );
                ?>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <?php if ($pagination && $pagination['total_pages'] > 1): ?>
        <?php
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output already escaped in leaf template
        echo Supportivo_Template_Loader::render(
            'tickets/list/pagination.php',
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output already escaped in leaf template
            ['pagination' => $pagination]
        );
        ?>
    <?php endif; ?>

</div>