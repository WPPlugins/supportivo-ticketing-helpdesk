<?php
defined('ABSPATH') || exit;

class Supportivo_Files_Dashboard_View
{
    public static function build(): array
    {
        if (!is_user_logged_in()) {
            return self::empty();
        }

        $user_id = get_current_user_id();

        // -------------------------
        // Filters (URL)
        // -------------------------
        $filters = [
            'search' => sanitize_text_field(wp_unslash($_GET['q'] ?? '')),
            'month'  => isset($_GET['month']) ? absint($_GET['month']) : null,
            'year'   => isset($_GET['year'])  ? absint($_GET['year'])  : null,
        ];

        // -------------------------
        // Pagination (same logic as tickets)
        // -------------------------
        $paged = Supportivo_Pagination::get_current_page('paged');

        // per-page
        $per_page = (int) Supportivo_Settings::get('files_per_page');
        if ($per_page <= 0) {
            $per_page = (int) apply_filters('supportivo_files_per_page', 20);
        }

        // Fetch
        $result = Supportivo_Files::get_user_files_filtered(
            $user_id,
            $filters,
            $paged,
            $per_page
        );

        $total = (int) ($result['total'] ?? 0);

        // Clamp to the last real page and re-fetch once if a stale/tampered
        // ?paged= is beyond the actual result set — otherwise this silently
        // returns an empty page while the pagination footer still claims
        // "Page N of N".
        $total_pages = $per_page > 0 ? (int) ceil($total / $per_page) : 1;
        if ($paged > max(1, $total_pages)) {
            $paged  = max(1, $total_pages);
            $result = Supportivo_Files::get_user_files_filtered($user_id, $filters, $paged, $per_page);
        }

        $raw_files = $result['files'] ?? [];

        // Normalize
        $files = array_map([__CLASS__, 'normalize_file'], $raw_files);

        // Pagination
        $pagination = null;

        if (class_exists('Supportivo_Pagination')) {

            $extra_args = array_filter([
                'q'     => $filters['search'],
                'month' => $filters['month'],
                'year'  => $filters['year'],
            ]);

            $pagination = Supportivo_Pagination::build([
                'current_page' => $paged,
                'total_items'  => $total,
                'per_page'     => $per_page,
                'base_url'     => get_permalink(),
                'query_arg'    => 'paged',
                'extra_args'   => $extra_args,
            ]);
        }

        // -------------------------
        // Normalize for templates (NO LOGIC IN TEMPLATE)
        // -------------------------
        $files = array_map([__CLASS__, 'normalize_file'], $raw_files);

        return [
            'files'      => $files,
            'total'      => $total,
            'filters'    => $filters,
            'pagination' => $pagination,
        ];
    }

    protected static function normalize_file(object $file): array
    {
        // ----------------------------
        // Ticket link
        // ----------------------------
        $ticket_id = null;
        $links = Supportivo_Files::get_links((int) $file->id);

        // A file reaches a ticket as a ticket attachment, a ticket field image
        // or (the usual way) an attachment of one of its messages.
        if (!empty($links)) {
            foreach ($links as $link) {
                if (in_array($link->object_type, ['ticket', 'ticket_field'], true)) {
                    $ticket_id = (int) $link->object_id;
                } elseif ($link->object_type === 'message') {
                    global $wpdb;
                    $ticket_id = (int) $wpdb->get_var($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; one row
                        "SELECT ticket_id FROM {$wpdb->prefix}supportivo_messages WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is an internal constant
                        (int) $link->object_id
                    ));
                }
                if ($ticket_id) {
                    break;
                }
            }
        }

        // ----------------------------
        // File extension
        // ----------------------------
        $ext = strtoupper((string) pathinfo((string) $file->original_name, PATHINFO_EXTENSION));
        if ($ext === '') {
            $ext = strtoupper((string) strtok((string) $file->mime_type, '/'));
        }

        // ----------------------------
        // Uploaded by
        // ----------------------------
        $uploader = $file->uploaded_by ? get_userdata((int) $file->uploaded_by) : null;
        $uploader_name = $uploader ? $uploader->display_name : __('Unknown', 'supportivo-ticketing-helpdesk');
        if ($uploader && user_can($uploader, 'manage_options')) {
            $uploader_role = __('Admin', 'supportivo-ticketing-helpdesk');
        } elseif ($uploader && apply_filters('supportivo_is_support_agent', false, (int) $uploader->ID, 0)) {
            // Agents, as the ticket messages mark them.
            $uploader_role = __('Support Agent', 'supportivo-ticketing-helpdesk');
        } else {
            $uploader_role = __('User', 'supportivo-ticketing-helpdesk');
        }

        // Initials
        $initials = 'UU';
        if ($uploader && $uploader->display_name) {
            $parts = preg_split('/\s+/', trim($uploader->display_name));
            $first  = mb_substr($parts[0] ?? '', 0, 1);
            $second = mb_substr($parts[1] ?? '', 0, 1);
            $initials = strtoupper($first . $second);
        }

        // ----------------------------
        // Date human
        // ----------------------------
        $date_human = sprintf(
            /* translators: %s: time since then, e.g. 5 mins */
            __('%s ago', 'supportivo-ticketing-helpdesk'),
            human_time_diff(
                strtotime($file->created_at),
                current_time('timestamp')
            )
        );

        return [
            'id'            => (int) $file->id,
            'name'          => (string) $file->original_name,
            'mime'          => (string) $file->mime_type,
            'ext'           => (string) $ext,
            'size_human'    => size_format((int) $file->file_size),
            'date_human'    => $date_human,

            'ticket_id'     => $ticket_id,
            'ticket_label'  => $ticket_id ? '#' . $ticket_id : '—',

            'uploader_name' => (string) $uploader_name,
            'uploader_role' => (string) $uploader_role,
            'initials'      => (string) $initials,

            'download_url'  => Supportivo_Files::download_url((int) $file->id),
        ];
    }

    protected static function empty(): array
    {
        return [
            'files'      => [],
            'total'      => 0,
            'filters'    => [],
            'pagination' => null,
        ];
    }
}
