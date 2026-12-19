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
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce already verified by the caller (class-ajax.php create_ticket()) earlier in the same request
        if (!empty($_POST['existing_files'])) {

            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce already verified by the caller (class-ajax.php create_ticket()) earlier in the same request
            foreach ((array) wp_unslash($_POST['existing_files']) as $file_id) {

                $file_id = absint($file_id);
                // Only link files the current user actually owns (or admin) —
                // Supportivo_Files::get_attachable() enforces that.
                if (Supportivo_Files::get_attachable($file_id, get_current_user_id())) {
                    Supportivo_Files::link($file_id, 'message', $message_id);
                }
            }
        }

        /**
         * ======================================================
         * HANDLE NEW UPLOADS (attachments[])
         * ======================================================
         */
        // Field files (image/file fields) do not depend on the attachments input.
        self::handle_field_uploads($ticket_id, $files);

        if (empty($files['attachments'])) {
            return;
        }

        $provider = Supportivo_File_Provider_Manager::get_default();

        foreach (Supportivo_Files::normalize_uploads($files['attachments']) as $file) {

            if (empty($file['name']) || (int) $file['error'] === UPLOAD_ERR_NO_FILE) {
                continue;
            }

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
                } else {
                    Supportivo_Files::discard_stored((string) $meta['storage_path']);
                    Supportivo_Files::refuse($file['name']);
                }

            } catch (Throwable $e) {
                Supportivo_Files::refuse($file['name'], $e);
                Supportivo_Debug::log(
                    'Ticket file upload failed',
                    ['error' => $e->getMessage()],
                    'error',
                    'files'
                );
            }
        }
    }

    /**
     * ======================================================
     * DYNAMIC FIELD FILE UPLOADS (field type "image")
     * ======================================================
     * A dynamic field of type "image" renders as
     * <input type="file" name="fields[FIELD_ID]"> (see
     * renderDynamicFields() in assets/js/supportivo.js) — that lands here in
     * $_FILES['fields'][...][FIELD_ID], never in $_POST['fields'][FIELD_ID]
     * (which is what the dynamic-fields handler reads for every other
     * field type), so it needs its own upload pass, reusing the same
     * provider/storage path as the attachments[] handling above. The
     * resulting file's permission-checked download URL is stored as the
     * field's meta value — 'field_' . $field_id, matching the meta key
     * the dynamic-fields handler already uses for text-type fields —
     * so the ticket view's existing custom-fields renderer
     * (templates/tickets/partials/header-card.php) picks it up and
     * auto-links it with no template changes needed.
     */
    protected static function handle_field_uploads(int $ticket_id, array $files): void {

        if (empty($files['fields']['tmp_name']) || !is_array($files['fields']['tmp_name'])) {
            return;
        }

        // Only the file fields of the ticket's template (premium).
        $allowed = array_map('intval', (array) apply_filters('supportivo_ticket_upload_field_ids', [], $ticket_id));
        if (!$allowed) {
            return;
        }

        $provider = Supportivo_File_Provider_Manager::get_default();

        foreach ($files['fields']['tmp_name'] as $field_id => $tmp) {


            // Only a field id exactly as the form sends it ("fields[12]"): not
            // "5abc" or "012", which would read another key's entries.
            if ((string) absint($field_id) !== (string) $field_id) {
                continue;
            }
            $field_id = absint($field_id);
            if (!$field_id || !in_array($field_id, $allowed, true) || !is_string($tmp)
                || !is_string($files['fields']['name'][$field_id] ?? null) || $files['fields']['name'][$field_id] === ''
                || !isset($files['fields']['name'][$field_id], $files['fields']['type'][$field_id], $files['fields']['error'][$field_id], $files['fields']['size'][$field_id])) {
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
                    // The file's ID, not a download link: a link carries the
                    // uploader's nonce and would not open for anyone else.
                    Supportivo_Tickets::set_meta($ticket_id, 'field_' . $field_id, (int) $file_id);
                } else {
                    Supportivo_Files::discard_stored((string) $meta['storage_path']);
                    Supportivo_Files::refuse($file['name']);
                }

            } catch (Throwable $e) {
                Supportivo_Files::refuse($file['name'], $e);
                Supportivo_Debug::log(
                    'Ticket dynamic field image upload failed',
                    ['error' => $e->getMessage(), 'field_id' => $field_id],
                    'error',
                    'files'
                );
            }
        }
    }
}