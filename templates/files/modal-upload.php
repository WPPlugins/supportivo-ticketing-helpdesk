<?php
defined('ABSPATH') || exit;

/**
 * Upload File Modal
 */

?>

<div id="supportivo-upload-modal" class="files supportivo-modal">
    <div class="supportivo-modal-inner supportivo-upload-modal">

        <button type="button" class="modal-close">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M18 6 6 18"></path>
                <path d="M6 6 18 18"></path>
            </svg>
        </button>

        <h2><?php esc_html_e('Upload file', 'supportivo-ticketing-helpdesk'); ?></h2>
        <p class="modal-subtitle">
            <?php esc_html_e('Select a file to upload to the secure storage.', 'supportivo-ticketing-helpdesk'); ?>
        </p>

        <form id="supportivo-upload-form" enctype="multipart/form-data">

            <input type="file" id="supportivo-upload-input" name="file[]" multiple hidden required>

            <label for="supportivo-upload-input" class="supportivo-dropzone" id="supportivo-dropzone">

                <svg xmlns="http://www.w3.org/2000/svg"
                    width="32" height="32"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2"
                    stroke-linecap="round"
                    stroke-linejoin="round">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                    <polyline points="17 8 12 3 7 8" />
                    <line x1="12" y1="3" x2="12" y2="15" />
                </svg>

                <div class="dropzone-text">
                    <strong><?php esc_html_e('Drop file here', 'supportivo-ticketing-helpdesk'); ?></strong> <?php esc_html_e('or', 'supportivo-ticketing-helpdesk'); ?> <span><?php esc_html_e('browse', 'supportivo-ticketing-helpdesk'); ?></span>
                </div>

                <div class="dropzone-hint">
                    <?php esc_html_e('PNG, JPG, PDF up to 10MB', 'supportivo-ticketing-helpdesk'); ?>
                </div>

            </label>

            <!-- SELECTED FILE (INLINE) -->
            <ul id="supportivo-uploaded-files" class="uploaded-files-list hidden"></ul>

            <input type="hidden" name="action" value="supportivo_upload_file">
            <input type="hidden" name="nonce" value="<?php echo esc_attr(wp_create_nonce('supportivo_files_nonce')); ?>">

            <div class="modal-actions">
                <button type="button" class="button supportivo-modal-close">
                    <?php esc_html_e('Cancel', 'supportivo-ticketing-helpdesk'); ?>
                </button>
                <button type="submit" class="button button-primary">
                    <?php esc_html_e('Start upload', 'supportivo-ticketing-helpdesk'); ?>
                </button>
            </div>

        </form>

    </div>
</div>