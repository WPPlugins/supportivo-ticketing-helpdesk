<?php
defined('ABSPATH') || exit;

/**
 * Expected:
 * $file (normalized array)
 */
?>

<div class="supportivo-file-row" data-file-id="<?php echo esc_attr($file['id']); ?>">

    <div class="file-col file-name">
        <div class="file-icon">
            <?php echo esc_html($file['ext']); ?>
        </div>

        <div class="file-meta">
            <strong><?php echo esc_html($file['name']); ?></strong>
            <span><?php echo esc_html($file['mime']); ?></span>
        </div>
    </div>

    <div class="file-col">
        <?php echo esc_html($file['ticket_label']); ?>
    </div>

    <div class="file-col file-user">
        <div class="avatar"><?php echo esc_html($file['initials']); ?></div>
        <div>
            <strong><?php echo esc_html($file['uploader_name']); ?></strong>
            <span><?php echo esc_html($file['uploader_role']); ?></span>
        </div>
    </div>

    <div class="file-col">
        <?php echo esc_html($file['size_human']); ?>
    </div>

    <div class="file-col">
        <?php echo esc_html($file['date_human']); ?>
    </div>

    <div class="file-col file-actions">
        <a href="<?php echo esc_url($file['download_url']); ?>"
            class="file-action-download"
            aria-label="<?php esc_attr_e('Download file', 'supportivo-ticketing-helpdesk'); ?>">

            <svg xmlns="http://www.w3.org/2000/svg"
                width="18" height="18"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
                stroke-linejoin="round"
                aria-hidden="true">
                <path d="M12 3v12"></path>
                <path d="m7 10 5 5 5-5"></path>
                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
            </svg>
        </a>

        <button type="button"
            class="file-action-delete supportivo-delete"
            data-file-id="<?php echo esc_attr($file['id']); ?>"
            aria-label="<?php esc_attr_e('Delete file', 'supportivo-ticketing-helpdesk'); ?>">

            <svg xmlns="http://www.w3.org/2000/svg"
                width="18" height="18"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
                stroke-linejoin="round"
                aria-hidden="true">
                <path d="M3 6h18"></path>
                <path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                <path d="M10 11v6"></path>
                <path d="M14 11v6"></path>
                <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"></path>
            </svg>
        </button>
    </div>

</div>