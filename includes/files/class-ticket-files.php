<?php
defined('ABSPATH') || exit;

class Supportivo_Ticket_Files {

    public static function init() {
        add_action(
            'supportivo_ticket_attachments',
            [__CLASS__, 'handle'],
            10,
            3
        );
    }

    /**
     * Handle existing + uploaded files on ticket creation
     */
    public static function handle(int $ticket_id, int $message_id, array $files) {

        /**
         * ======================================================
         * LINK EXISTING FILES (from modal)
         * ======================================================
         */
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce already verified by both callers (class-ajax.php create_ticket() and class-post-create-ticket.php handle()) earlier in the same request
        if (!empty($_POST['existing_files'])) {

            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce already verified by both callers (class-ajax.php create_ticket() and class-post-create-ticket.php handle()) earlier in the same request
            foreach ((array) wp_unslash($_POST['existing_files']) as $file_id) {

                $file_id = absint($file_id);
                // Only link files the current user actually owns (or admin) —
                // Supportivo_Files::get() enforces that via user_can_view().
                if (Supportivo_Files::get($file_id, get_current_user_id())) {
                    Supportivo_Files::link($file_id, 'message', $message_id);
                }
            }
        }

        /**
         * ======================================================
         * HANDLE NEW UPLOADS (attachments[])
         * ======================================================
         */
        if (empty($files['attachments'])) {
            return;
        }

        $provider = Supportivo_File_Provider_Manager::get_default();

        foreach ($files['attachments']['tmp_name'] as $index => $tmp) {

            if (empty($tmp)) {
                continue;
            }

            $file = [
                'name'     => $files['attachments']['name'][$index],
                'type'     => $files['attachments']['type'][$index],
                'tmp_name' => $tmp,
                'error'    => $files['attachments']['error'][$index],
                'size'     => $files['attachments']['size'][$index],
            ];

            try {
                $meta = $provider->upload($file, [
                    'user_id' => get_current_user_id(),
                    'source'  => 'ticket',
                ]);

                $file_id = Supportivo_Files::create([
                    'owner_user_id'  => get_current_user_id(),
                    'uploaded_by'    => get_current_user_id(),
                    'original_name'  => $meta['original_name'],
                    'stored_name'    => $meta['stored_name'],
                    'mime_type'      => $meta['mime_type'],
                    'file_size'      => $meta['file_size'],
                    'storage_driver' => 'local',
                    'storage_path'   => $meta['storage_path'],
                ]);

                if ($file_id) {
                    Supportivo_Files::link(
                        $file_id,
                        'message',
                        $message_id
                    );
                }

            } catch (Throwable $e) {
                Supportivo_Debug::log(
                    __('Ticket file upload failed', 'supportivo-ticketing-helpdesk'),
                    ['error' => $e->getMessage()],
                    'error',
                    'files'
                );
            }
        }

        self::handle_field_uploads($ticket_id, $files);
    }

    /**
     * ======================================================
     * DYNAMIC FIELD FILE UPLOADS (field type "image")
     * ======================================================
     * A dynamic field of type "image" renders as
     * <input type="file" name="fields[FIELD_ID]"> (see
     * renderDynamicFields() in assets/js/supportivo.js) — that lands here in
     * $_FILES['fields'][...][FIELD_ID], never in $_POST['fields'][FIELD_ID]
     * (which is what Supportivo_Dynamic_Fields::save() reads for every other
     * field type), so it needs its own upload pass, reusing the same
     * provider/storage path as the attachments[] handling above. The
     * resulting file's permission-checked download URL is stored as the
     * field's meta value — 'field_' . $field_id, matching the meta key
     * Supportivo_Dynamic_Fields::save() already uses for text-type fields —
     * so the ticket view's existing custom-fields renderer
     * (templates/tickets/partials/header-card.php) picks it up and
     * auto-links it with no template changes needed.
     */
    protected static function handle_field_uploads(int $ticket_id, array $files): void {

        if (empty($files['fields']['tmp_name']) || !is_array($files['fields']['tmp_name'])) {
            return;
        }

        $provider = Supportivo_File_Provider_Manager::get_default();

        foreach ($files['fields']['tmp_name'] as $field_id => $tmp) {

            if (empty($tmp)) {
                continue;
            }

            $field_id = absint($field_id);
            if (!$field_id) {
                continue;
            }

            $file = [
                'name'     => $files['fields']['name'][$field_id],
                'type'     => $files['fields']['type'][$field_id],
                'tmp_name' => $tmp,
                'error'    => $files['fields']['error'][$field_id],
                'size'     => $files['fields']['size'][$field_id],
            ];

            try {
                $meta = $provider->upload($file, [
                    'user_id' => get_current_user_id(),
                    'source'  => 'ticket_field',
                ]);

                $file_id = Supportivo_Files::create([
                    'owner_user_id'  => get_current_user_id(),
                    'uploaded_by'    => get_current_user_id(),
                    'original_name'  => $meta['original_name'],
                    'stored_name'    => $meta['stored_name'],
                    'mime_type'      => $meta['mime_type'],
                    'file_size'      => $meta['file_size'],
                    'storage_driver' => 'local',
                    'storage_path'   => $meta['storage_path'],
                ]);

                if ($file_id) {
                    Supportivo_Files::link($file_id, 'ticket_field', $ticket_id);
                    Supportivo_Tickets::set_meta(
                        $ticket_id,
                        'field_' . $field_id,
                        Supportivo_Files::download_url($file_id)
                    );
                }

            } catch (Throwable $e) {
                Supportivo_Debug::log(
                    __('Ticket dynamic field image upload failed', 'supportivo-ticketing-helpdesk'),
                    ['error' => $e->getMessage(), 'field_id' => $field_id],
                    'error',
                    'files'
                );
            }
        }
    }
}