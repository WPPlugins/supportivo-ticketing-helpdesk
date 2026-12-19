<?php
defined('ABSPATH') || exit;

$files = Supportivo_Files::get_files_for_ticket($ticket->id);
?>

<div class="supportivo-ticket-files">

    <ul class="supportivo-file-list">
        <?php foreach ($files as $file) : ?>

            <li>
                <?php if (preg_match('#^(image/|application/pdf)#', $file->mime_type)) : ?>
                    <?php // Opens the preview (images and PDF are shown in the browser). ?>
                    <a href="<?php echo esc_url(Supportivo_Files::preview_url($file->id)); ?>"
                       target="_blank" rel="noopener">
                        <?php echo esc_html($file->original_name); ?>
                    </a>
                <?php else : ?>
                    <?php echo esc_html($file->original_name); ?>
                <?php endif; ?>
            </li>

        <?php endforeach; ?>
    </ul>

</div>