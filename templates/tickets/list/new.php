<?php
defined('ABSPATH') || exit;

/**
 * Vars:
 * @var array  $categories   Level 1 categories (objects with ->id, ->name)
 * @var array  $domains      User domains (objects with ->id, ->domain_name)
 * @var string $nonce        Nonce string for supportivo_ticket
 */

$buy_hours_url = apply_filters('supportivo_new_ticket_buy_hours_url', null);

?>

<!-- TRIGGER BUTTON -->
<button class="supportivo-btn supportivo-open-create" type="button">
    <?php esc_html_e('Create Ticket', 'supportivo-ticketing-helpdesk'); ?>
</button>

<!-- MODAL OVERLAY -->
<div class="supportivo-create-overlay" id="supportivo-create-modal">

    <!-- MODAL CONTENT -->
    <div class="supportivo-create-modal" data-supportivo-context="create">

        <h3><?php esc_html_e('Create New Ticket', 'supportivo-ticketing-helpdesk'); ?></h3>

        <!-- NO HOURS STATE (hidden by default, JS toggles it) -->
        <div id="supportivo-create-no-hours" class="supportivo-no-hours" style="display:none;">
            <div class="supportivo-no-hours-box">
                <h4><?php esc_html_e('Support hours required', 'supportivo-ticketing-helpdesk'); ?></h4>
                <p>
                    <?php echo esc_html(apply_filters('supportivo_no_hours_ticket_notice', __("You don't have any remaining support hours to open a new ticket. Please contact your administrator to add support hours to your account.", 'supportivo-ticketing-helpdesk'))); ?>
                </p>

                <div class="supportivo-no-hours-actions">

                    <button type="button" class="supportivo-btn supportivo-btn-secondary" data-close-modal>
                        <?php esc_html_e('Close', 'supportivo-ticketing-helpdesk'); ?>
                    </button>

                    <?php do_action('supportivo_no_hours_actions', $buy_hours_url); ?>

                </div>
            </div>
        </div>

        <!--    NORMAL CREATE FORM -->
        <form id="supportivo-new-ticket-form" class="supportivo-new-ticket-form" method="post">

            <!-- Hidden Fields -->
            <input type="hidden" name="action" value="supportivo_create_ticket">
            <input type="hidden" name="security" value="<?php echo esc_attr($nonce); ?>">

            <?php do_action('supportivo_new_ticket_fields', $categories); ?>

            <!-- Subject -->
            <div class="form-field">
                <label for="subject">
                    <?php esc_html_e('Subject', 'supportivo-ticketing-helpdesk'); ?> <span class="required">*</span>
                </label>
                <input
                    type="text"
                    id="subject"
                    name="subject"
                    maxlength="255"
                    required
                    placeholder="<?php esc_attr_e('Brief description of your issue', 'supportivo-ticketing-helpdesk'); ?>">
            </div>

            <!-- Description -->
            <div class="form-field">
                <label for="description">
                    <?php esc_html_e('Description', 'supportivo-ticketing-helpdesk'); ?> <span class="required">*</span>
                </label>
                <textarea
                    id="description"
                    name="message"
                    rows="6"
                    required
                    placeholder="<?php esc_attr_e('Provide detailed information about your issue', 'supportivo-ticketing-helpdesk'); ?>"></textarea>
            </div>

            <!-- DOMAIN -->
            <?php if (!empty($domains)): ?>
                <div class="form-field">
                    <label for="domain-select">
                        <?php esc_html_e('Domain', 'supportivo-ticketing-helpdesk'); ?>
                    </label>

                    <select id="domain-select" name="domain_id">
                        <option value=""><?php esc_html_e('-- Select Domain --', 'supportivo-ticketing-helpdesk'); ?></option>
                        <?php foreach ($domains as $domain): ?>
                            <option value="<?php echo (int) $domain->id; ?>">
                                <?php echo esc_html($domain->domain_name); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <!-- (Keep your list - JS may target it) -->
            <ul id="supportivo-uploaded-files" class="uploaded-files-list"></ul>

            <!-- Attachments (not shown when file uploads are turned off in Settings) -->
            <?php if (get_option('supportivo_files_enabled')) : ?>
            <div class="form-field">
                <input
                    type="file"
                    id="supportivo-upload-input"
                    name="attachments[]"
                    multiple
                    hidden>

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
                        <strong><?php esc_html_e('Drop files here', 'supportivo-ticketing-helpdesk'); ?></strong>
                        <?php esc_html_e('or', 'supportivo-ticketing-helpdesk'); ?>
                        <span><?php esc_html_e('browse', 'supportivo-ticketing-helpdesk'); ?></span>
                    </div>

                    <div class="dropzone-hint">
                        <?php echo esc_html(Supportivo_Files::upload_hint()); ?>
                    </div>

                </label>

                <?php // Files uploaded before (My Files), as in a reply. ?>
                <button type="button" class="supportivo-btn supportivo-btn-secondary supportivo-pick-files" data-open-attachments>
                    <svg class="attach-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="m21.44 11.05-9.19 9.19a6 6 0 0 1-8.49-8.49l8.57-8.57A4 4 0 1 1 18 8.84l-8.59 8.57a2 2 0 0 1-2.83-2.83l8.49-8.48" />
                    </svg>
                    <span><?php esc_html_e('Choose from My Files', 'supportivo-ticketing-helpdesk'); ?></span>
                </button>

                <div id="supportivo-selected-files" class="selected-files" style="display:none">
                    <ul class="selected-files-list"></ul>
                </div>

            </div>
            <?php endif; ?>

            <!-- (Keep duplicate ONLY if your JS expects two lists.
                 If not needed, remove one later deliberately.) -->
            <ul id="supportivo-uploaded-files" class="uploaded-files-list"></ul>

            <!-- Modal Actions -->
            <div class="supportivo-create-actions">
                <button type="button" class="supportivo-btn supportivo-btn-secondary" data-close-modal>
                    <?php esc_html_e('Cancel', 'supportivo-ticketing-helpdesk'); ?>
                </button>

                <button type="submit" class="supportivo-btn supportivo-btn-primary">
                    <?php esc_html_e('Create Ticket', 'supportivo-ticketing-helpdesk'); ?>
                </button>
            </div>

        </form>

    </div>
</div>