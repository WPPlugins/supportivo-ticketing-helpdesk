<?php
defined('ABSPATH') || exit;

class Supportivo_Files_Ajax
{
    public static function init()
    {
        add_action('wp_ajax_supportivo_upload_file', [__CLASS__, 'upload']);
        add_action('wp_ajax_supportivo_delete_file', [__CLASS__, 'delete']);
        add_action('wp_ajax_supportivo_upload_ticket_file', [__CLASS__, 'upload_for_ticket']);
        add_action('wp_ajax_supportivo_get_user_files', [__CLASS__, 'get_user_files']);
        add_action('wp_ajax_supportivo_load_user_files', [__CLASS__, 'load_user_files_paginated']);
    }

    public static function upload()
    {
        check_ajax_referer('supportivo_files_nonce', 'nonce');

        if (!is_user_logged_in()) {
            wp_send_json_error(__('Unauthorized', 'supportivo-ticketing-helpdesk'));
        }

        if (empty($_FILES['file']) || empty($_FILES['file']['name'])) {
            wp_send_json_error(__('No file uploaded', 'supportivo-ticketing-helpdesk'));
        }

        try {
            $provider = Supportivo_File_Provider_Manager::get_default();

            $required = [
                'original_name',
                'stored_name',
                'mime_type',
                'file_size',
                'storage_path'
            ];

            $file_ids = [];

            // All or nothing: when one file fails, the ones this request
            // already saved are removed too, so the page shows what was
            // saved and trying again does not store them twice.
            $rollback = static function () use (&$file_ids): void {
                foreach ($file_ids as $saved_id) {
                    Supportivo_Files::delete((int) $saved_id);
                }
                $file_ids = [];
            };

            // One entry per uploaded file, whatever keys the request used
            // (file, file[], file[5]): read only what exists.
            foreach (Supportivo_Files::normalize_uploads($_FILES['file']) as $single) {

                // Αν είναι κενή γραμμή / δεν ανέβηκε κάτι, skip
                if (empty($single['name'])) {
                    continue;
                }

                // Never trust the raw filename or the client-supplied
                // Content-Type header directly — sanitize the filename and
                // re-derive the type from the (sanitized) extension. The
                // provider itself still does the real content-sniffed
                // validation (wp_check_filetype_and_ext + finfo) before
                // accepting the upload.
                $single['name'] = sanitize_file_name($single['name']);
                $filetype = wp_check_filetype($single['name']);
                $single['type'] = $filetype['type'] ?: $single['type'];

                $meta = $provider->upload($single, [
                    'user_id' => get_current_user_id(),
                    'source'  => 'dashboard',
                ]);

                foreach ($required as $key) {
                    if (empty($meta[$key])) {
                        // rollback physical file
                        $provider->delete($meta['storage_path'] ?? '');
                        $rollback();
                        wp_send_json_error(__('File could not be saved.', 'supportivo-ticketing-helpdesk'));
                    }
                }

                $file_id = Supportivo_Files::create([
                    'owner_user_id'  => get_current_user_id(),
                    'uploaded_by'    => get_current_user_id(),
                    'original_name'  => $meta['original_name'],
                    'stored_name'    => $meta['stored_name'],
                    'mime_type'      => $meta['mime_type'],
                    'file_size'      => (int) $meta['file_size'],
                    'storage_driver' => 'local',
                    'storage_path'   => $meta['storage_path'],
                    'visibility'     => 'private',
                ]);

                if (!$file_id) {
                    $provider->delete($meta['storage_path']);
                    $rollback();
                    wp_send_json_error(__('File could not be saved.', 'supportivo-ticketing-helpdesk'));
                }

                Supportivo_Files::link($file_id, 'dashboard', null);

                $file_ids[] = (int) $file_id;
            }

            wp_send_json_success([
                'file_ids' => $file_ids,
            ]);
        } catch (Throwable $e) {
            if (isset($rollback)) {
                $rollback();
            }
            wp_send_json_error(Supportivo_Files::refusal($single['name'] ?? '', $e));
        }
    }

    public static function delete()
    {
        check_ajax_referer('supportivo_files_nonce', 'nonce');

        $file_id = isset($_POST['file_id']) ? absint($_POST['file_id']) : 0;
        if (!$file_id) {
            wp_send_json_error(__('Invalid file', 'supportivo-ticketing-helpdesk'));
        }

        // Only the owner or an administrator deletes a file; a client or an
        // agent who only sees it on a ticket does not.
        $file = Supportivo_Files::get($file_id);
        if (!$file || !Supportivo_Files::user_owns($file, get_current_user_id())) {
            wp_send_json_error(__('File not found', 'supportivo-ticketing-helpdesk'));
        }

        // Removes the links, the stored file and the row.
        if (!Supportivo_Files::delete($file_id)) {
            wp_send_json_error(__('Delete failed', 'supportivo-ticketing-helpdesk'));
        }

        wp_send_json_success();
    }

    public static function upload_for_ticket()
    {
        check_ajax_referer('supportivo_files_nonce', 'nonce');

        $ticket_id = absint($_POST['ticket_id'] ?? 0);
        if (!$ticket_id) {
            wp_send_json_error(__('Invalid ticket', 'supportivo-ticketing-helpdesk'));
        }

        $ticket = Supportivo_Tickets::get_ticket($ticket_id);
        if (!Supportivo_Tickets::user_can_view($ticket, get_current_user_id())) {
            wp_send_json_error(__('No permission', 'supportivo-ticketing-helpdesk'));
        }

        // Same rule as replies: a closed ticket takes no new files from a client.
        if (!Supportivo_Tickets::user_can_reply($ticket, get_current_user_id())) {
            wp_send_json_error(__('This ticket is closed. To ask something new, open a new ticket.', 'supportivo-ticketing-helpdesk'));
        }

        if (empty($_FILES['file'])) {
            wp_send_json_error(__('No file uploaded', 'supportivo-ticketing-helpdesk'));
        }

        // Never trust the raw filename or the client-supplied Content-Type
        // header directly — see upload() above for the same treatment.
        $file = $_FILES['file'];
        // One file only: a field sent as file[] has arrays here.
        if (!is_string($file['name'] ?? null) || !is_string($file['tmp_name'] ?? null)) {
            wp_send_json_error(__('No file uploaded', 'supportivo-ticketing-helpdesk'));
        }
        $file['name'] = sanitize_file_name($file['name']);
        $filetype = wp_check_filetype($file['name']);
        $file['type'] = $filetype['type'] ?: $file['type'];

        try {
            $provider = Supportivo_File_Provider_Manager::get_default();

            $meta = $provider->upload($file, [
                'ticket_id' => $ticket_id,
                'source'    => 'ticket',
            ]);

            $file_id = Supportivo_Files::create([
                'owner_user_id' => get_current_user_id(),
                'uploaded_by'   => get_current_user_id(),
                'original_name' => $meta['original_name'],
                'stored_name'   => $meta['stored_name'],
                'mime_type'     => $meta['mime_type'],
                'file_size'     => $meta['file_size'],
                'storage_driver' => 'local',
                'storage_path'  => $meta['storage_path'],
            ]);

            if (!$file_id) {
                Supportivo_Files::discard_stored((string) $meta['storage_path']);
                wp_send_json_error(__('File could not be saved.', 'supportivo-ticketing-helpdesk'));
            }

            Supportivo_Files::attach_to_ticket($file_id, $ticket_id);

            wp_send_json_success();
        } catch (Throwable $e) {
            wp_send_json_error(Supportivo_Files::refusal($file['name'], $e));
        }
    }

    public static function get_user_files()
    {
        if (!is_user_logged_in()) {
            wp_send_json_error(__('Unauthorized', 'supportivo-ticketing-helpdesk'));
        }

        check_ajax_referer('supportivo_files_nonce', 'nonce');

        $user_id = get_current_user_id();

        $files = Supportivo_Files::get_by_user($user_id);

        $data = [];

        foreach ($files as $file) {
            $data[] = [
                'id'            => (int) $file->id,
                'name'          => $file->original_name,
                'size'          => size_format((int) $file->file_size),
                'mime'          => $file->mime_type,
                'preview_url'   => Supportivo_Files::preview_url($file->id),
            ];
        }

        wp_send_json_success($data);
    }

    // New method for paginated loading of user files
    public static function load_user_files_paginated()
    {
        check_ajax_referer('supportivo_files_nonce', 'nonce');

        if (!is_user_logged_in()) {
            wp_send_json_error(__('Unauthorized', 'supportivo-ticketing-helpdesk'), 403);
        }

        $user_id  = get_current_user_id();
        $page     = max(1, absint($_POST['page'] ?? 1));
        $per_page = 10;

        // DB-level LIMIT/OFFSET — do not load every file the user has just
        // to slice one page of it in PHP.
        $result = Supportivo_Files::get_user_files_filtered($user_id, [], $page, $per_page);
        $files  = $result['files'];
        $total  = $result['total'];

        ob_start();

        if (empty($files)) {
            echo '<p class="empty">' . esc_html__('No files yet', 'supportivo-ticketing-helpdesk') . '</p>';
        } else {
            foreach ($files as $file) { ?>
                <div class="file-item" data-file-id="<?php echo (int) $file->id; ?>">
                    <strong><?php echo esc_html($file->original_name); ?></strong>
                    <small><?php echo esc_html(size_format((int) $file->file_size)); ?></small>
                </div>
<?php }
        }

        $files_html = ob_get_clean();

        // Pagination build
        $pagination = Supportivo_Pagination::build([
            'current_page' => $page,
            'total_items'  => $total,
            'per_page'     => $per_page,
            'base_url'     => '#',
            'query_arg'    => 'paged',
        ]);

        ob_start();

        if ($pagination['total_pages'] > 1) {
            echo '<div class="supportivo-pagination">';
            for ($i = 1; $i <= $pagination['total_pages']; $i++) {
                printf(
                    '<a href="?paged=%d" class="%s">%d</a>',
                    (int) $i,
                    esc_attr($i === $page ? 'active' : ''),
                    (int) $i
                );
            }
            echo '</div>';
        }

        $pagination_html = ob_get_clean();

        wp_send_json_success([
            'html'       => $files_html,
            'pagination' => $pagination_html,
            'total'      => $total,
            'per_page'   => $per_page,
            'page'       => $page,
        ]);
    }
}
