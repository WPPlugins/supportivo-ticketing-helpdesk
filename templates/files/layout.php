<?php
defined('ABSPATH') || exit;

/**
 * Vars from Supportivo_Files_Dashboard_View:
 * $files, $filters, $pagination
 */
?>

<div class="supportivo-wrap supportivo-dashboard-files">

    <?php
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output already escaped in leaf template
    echo Supportivo_Template_Loader::render('files/toolbar.php', ['filters' => $filters]);
    ?>

    <?php
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output already escaped in leaf template
    echo Supportivo_Template_Loader::render('files/modal-upload.php');
    ?>

    <?php
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output already escaped in leaf template
    echo Supportivo_Template_Loader::render('files/table.php', ['files' => $files]);
    ?>

    <?php if ($pagination && $pagination['total_pages'] > 1): ?>
        <?php
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output already escaped in leaf template
        echo Supportivo_Template_Loader::render('files/pagination.php', ['pagination' => $pagination]);
        ?>
    <?php endif; ?>

</div>