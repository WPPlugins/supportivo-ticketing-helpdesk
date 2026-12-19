<?php
defined('ABSPATH') || exit;

/**
 * "Choose from My Files" window of the new ticket form. Printed once in the
 * page footer (not inside the form), so it works with a theme's own copy of
 * tickets/list/new.php too; supportivo-ui.js adds the button there when the
 * theme's copy has none.
 */
?>
<div id="supportivo-attachments-modal" class="supportivo-modal supportivo-modal-picker" role="dialog" aria-modal="true" aria-labelledby="supportivo-picker-title">
    <div class="supportivo-modal-inner">
        <div class="modal-header">
            <h3 id="supportivo-picker-title"><?php esc_html_e('Choose from My Files', 'supportivo-ticketing-helpdesk'); ?></h3>
            <button type="button" class="modal-close" aria-label="<?php esc_attr_e('Close', 'supportivo-ticketing-helpdesk'); ?>">
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M18 6 6 18"></path>
                    <path d="M6 6 18 18"></path>
                </svg>
            </button>
        </div>
        <div class="modal-body">
            <div class="tab-content active" data-tab-content="library">
                <div class="files-scroll-area">
                    <div class="files-grid" id="supportivo-user-files" data-loaded="0">
                        <div class="supportivo-loading"><?php esc_html_e('Loading files…', 'supportivo-ticketing-helpdesk'); ?></div>
                    </div>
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
