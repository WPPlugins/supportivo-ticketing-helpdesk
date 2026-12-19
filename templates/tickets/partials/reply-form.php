<?php
defined('ABSPATH') || exit;

/**
 * Expected variables:
 * @var int $ticket_id
 */
?>

<div class="reply-form-card">
    <form id="supportivo-reply-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" enctype="multipart/form-data" data-spv-submit-once>
        <?php wp_nonce_field('supportivo_post_message', 'security'); ?>
        <input type="hidden" name="action" value="supportivo_send_message">
        <input type="hidden" name="ticket_id" value="<?php echo esc_attr($ticket_id); ?>">

        <textarea
            name="message"
            class="reply-textarea"
            placeholder="<?php esc_attr_e('Write your reply...', 'supportivo-ticketing-helpdesk'); ?>"
            rows="4"
            required></textarea>

        <?php // With file uploads turned off (Settings), no attachment controls: an upload would be refused. ?>
        <?php $supportivo_files_on = (bool) get_option('supportivo_files_enabled'); ?>
        <?php if ($supportivo_files_on) : ?>
        <input
            type="file"
            id="supportivo-upload-input"
            name="attachments[]"
            multiple
            hidden>

        <div id="supportivo-selected-files" class="selected-files" style="display:none">
            <ul class="selected-files-list"></ul>
        </div>
        <?php endif; ?>
        <div class="reply-actions">
            <?php if ($supportivo_files_on) : ?>
            <label class="attach-button" data-open-attachments>
                <svg class="attach-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="m21.44 11.05-9.19 9.19a6 6 0 0 1-8.49-8.49l8.57-8.57A4 4 0 1 1 18 8.84l-8.59 8.57a2 2 0 0 1-2.83-2.83l8.49-8.48" />
                </svg>
                <span><?php esc_html_e('Attach', 'supportivo-ticketing-helpdesk'); ?></span>
            </label>

            <div id="supportivo-attachments-modal" class="supportivo-modal">

                <div class="supportivo-modal-inner">

                    <div class="modal-header">
                        <h3><?php esc_html_e('Attach files', 'supportivo-ticketing-helpdesk'); ?></h3>
                        <button type="button" class="modal-close">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M18 6 6 18"></path>
                                <path d="M6 6 18 18"></path>
                            </svg>
                        </button>
                    </div>

                    <div class="modal-body">

                        <!-- Upload -->
                        <div class="tab-content" data-tab-content="upload">

                            <label for="supportivo-upload-input" class="supportivo-dropzone">

                                <svg xmlns="http://www.w3.org/2000/svg"
                                    width="32" height="32"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="2"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    class="dropzone-icon">
                                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                                    <polyline points="17 8 12 3 7 8" />
                                    <line x1="12" y1="3" x2="12" y2="15" />
                                </svg>

                                <div class="dropzone-text">
                                    <strong><?php esc_html_e('Drop files here', 'supportivo-ticketing-helpdesk'); ?></strong> <?php esc_html_e('or', 'supportivo-ticketing-helpdesk'); ?> <span><?php esc_html_e('browse', 'supportivo-ticketing-helpdesk'); ?></span>
                                </div>

                                <div class="dropzone-hint">
                                    <?php echo esc_html(Supportivo_Files::upload_hint()); ?>
                                </div>

                            </label>

                            <ul id="supportivo-uploaded-files" class="uploaded-files-list"></ul>

                            <div class="supportivo-upload-preview" id="supportivo-upload-preview" style="display:none;">
                                <div class="upload-success" id="supportivo-upload-success"><?php esc_html_e('File added.', 'supportivo-ticketing-helpdesk'); ?></div>
                                <ul class="upload-files-list" id="supportivo-upload-files-list"></ul>
                            </div>

                        </div>

                        <!-- My files -->
                        <div class="tab-content active" data-tab-content="library">

                            <div class="files-scroll-area">
                                <!-- Files list (AJAX replaces this) -->
                                <div
                                    class="files-grid"
                                    id="supportivo-user-files"
                                    data-loaded="0">
                                    <div class="supportivo-loading">
                                        <?php esc_html_e('Loading files…', 'supportivo-ticketing-helpdesk'); ?>
                                    </div>
                                </div>


                                <!-- Pagination (AJAX replaces this too) -->
                                <div class="supportivo-files-pagination" id="supportivo-user-files-pagination"></div>

                            </div>
                        </div>

                    </div>

                    <div class="modal-footer">
                        <button type="button" class="button-primary" id="supportivo-attach-confirm">
                            <?php esc_html_e('Attach selected', 'supportivo-ticketing-helpdesk'); ?>
                        </button>
                    </div>

                </div>
            </div>
            <?php endif; ?>
            <button type="submit" class="send-button">
                <svg class="send-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="m22 2-7 20-4-9-9-4Z" />
                    <path d="M22 2 11 13" />
                </svg>
                <span><?php esc_html_e('Send Reply', 'supportivo-ticketing-helpdesk'); ?></span>
            </button>
        </div>
    </form>
</div>