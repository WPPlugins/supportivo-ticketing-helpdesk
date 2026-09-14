<?php
defined('ABSPATH') || exit;

/**
 * @var array $files
 */
?>

<div class="supportivo-files-table-wrapper">

    <?php if (empty($files)): ?>

        <p class="supportivo-empty">
            <?php esc_html_e('No files found.', 'supportivo-ticketing-helpdesk'); ?>
        </p>

    <?php else: ?>

        <div class="supportivo-files-card">

            <div class="supportivo-files-head">
                <div><?php esc_html_e('File name', 'supportivo-ticketing-helpdesk'); ?></div>
                <div><?php esc_html_e('Ticket', 'supportivo-ticketing-helpdesk'); ?></div>
                <div><?php esc_html_e('Uploaded by', 'supportivo-ticketing-helpdesk'); ?></div>
                <div><?php esc_html_e('Size', 'supportivo-ticketing-helpdesk'); ?></div>
                <div><?php esc_html_e('Date', 'supportivo-ticketing-helpdesk'); ?></div>
                <div><?php esc_html_e('Actions', 'supportivo-ticketing-helpdesk'); ?></div>
            </div>

            <?php foreach ($files as $file): ?>
                <?php
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output already escaped in leaf template
                echo Supportivo_Template_Loader::render('files/row.php', compact('file'));
                ?>
            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</div>