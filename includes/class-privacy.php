<?php
defined('ABSPATH') || exit;

/**
 * Supportivo in WordPress's personal data tools (Tools > Export / Erase
 * Personal Data).
 *
 * Export: the person's Supportivo profile data (company, VAT number, email
 * choice, avatar, domains), their tickets (with the ticket fields), the
 * messages they wrote, the list of files they uploaded, and their support
 * hours history.
 *
 * Erase: deletes the files they uploaded and the profile data Supportivo
 * keeps, and replaces their identifiers (email, name, username, company,
 * VAT number, domains) in ticket titles, messages, ticket fields and hours
 * notes with a placeholder. The tickets stay as history for the admin. The
 * support hours stay linked to the account while it exists (its balance and
 * history stay right); they are unlinked when the account is deleted.
 * The WordPress account itself (its name and email) is WordPress's, not
 * Supportivo's: it is not changed here.
 */
class Supportivo_Privacy
{
    const PAGE = 50;

    public static function init(): void
    {
        add_filter('wp_privacy_personal_data_exporters', [__CLASS__, 'register_exporters']);
        add_filter('wp_privacy_personal_data_erasers', [__CLASS__, 'register_erasers']);
    }

    public static function register_exporters($exporters)
    {
        $exporters['supportivo-profile'] = ['exporter_friendly_name' => __('Supportivo profile', 'supportivo-ticketing-helpdesk'), 'callback' => [__CLASS__, 'export_profile']];
        $exporters['supportivo-tickets'] = ['exporter_friendly_name' => __('Supportivo tickets', 'supportivo-ticketing-helpdesk'), 'callback' => [__CLASS__, 'export_tickets']];
        $exporters['supportivo-messages'] = ['exporter_friendly_name' => __('Supportivo messages', 'supportivo-ticketing-helpdesk'), 'callback' => [__CLASS__, 'export_messages']];
        $exporters['supportivo-files'] = ['exporter_friendly_name' => __('Supportivo files', 'supportivo-ticketing-helpdesk'), 'callback' => [__CLASS__, 'export_files']];
        $exporters['supportivo-hours'] = ['exporter_friendly_name' => __('Supportivo support hours', 'supportivo-ticketing-helpdesk'), 'callback' => [__CLASS__, 'export_hours']];
        $exporters['supportivo-signins'] = ['exporter_friendly_name' => __('Supportivo sign-in records', 'supportivo-ticketing-helpdesk'), 'callback' => [__CLASS__, 'export_signins']];
        $exporters['supportivo-requests'] = ['exporter_friendly_name' => __('Supportivo requests waiting for confirmation', 'supportivo-ticketing-helpdesk'), 'callback' => [__CLASS__, 'export_requests']];
        return $exporters;
    }

    public static function register_erasers($erasers)
    {
        // Files first, then the texts, then the profile (the texts still
        // need the profile values to find them).
        $erasers = ['supportivo-files' => ['eraser_friendly_name' => __('Supportivo files', 'supportivo-ticketing-helpdesk'), 'callback' => [__CLASS__, 'erase_files']]]
            + ['supportivo-texts' => ['eraser_friendly_name' => __('Supportivo tickets and messages', 'supportivo-ticketing-helpdesk'), 'callback' => [__CLASS__, 'erase_texts']]]
            + $erasers;
        $erasers['supportivo-profile'] = ['eraser_friendly_name' => __('Supportivo profile', 'supportivo-ticketing-helpdesk'), 'callback' => [__CLASS__, 'erase_profile']];
        $erasers['supportivo-requests'] = ['eraser_friendly_name' => __('Supportivo requests waiting for confirmation', 'supportivo-ticketing-helpdesk'), 'callback' => [__CLASS__, 'erase_requests']];
        return $erasers;
    }

    /* ------------------------------------------------------------------
     * Helpers
     * ---------------------------------------------------------------- */

    protected static function user($email): ?WP_User
    {
        $user = get_user_by('email', (string) $email);
        return $user instanceof WP_User ? $user : null;
    }

    protected static function t(string $name): string
    {
        global $wpdb;
        return $wpdb->prefix . 'supportivo_' . $name;
    }

    protected static function table_exists(string $table): bool
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table;
    }

    protected static function done(array $data, bool $done): array
    {
        return ['data' => $data, 'done' => $done];
    }

    /** One export item. $fields: label => value (empty values left out). */
    protected static function item(string $group, string $group_label, string $id, array $fields): array
    {
        $data = [];
        foreach ($fields as $name => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $data[] = ['name' => $name, 'value' => (string) $value];
        }
        return ['group_id' => $group, 'group_label' => $group_label, 'item_id' => $id, 'data' => $data];
    }

    /** The user's ticket ids. */
    protected static function ticket_ids(int $user_id, int $offset = 0, int $limit = 0): array
    {
        global $wpdb;
        $t   = self::t('tickets');
        $sql = $wpdb->prepare("SELECT id FROM {$t} WHERE user_id = %d ORDER BY id", $user_id); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        if ($limit > 0) {
            $sql .= $wpdb->prepare(' LIMIT %d OFFSET %d', $limit, $offset);
        }
        return array_map('intval', (array) $wpdb->get_col($sql)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- prepared above
    }

    /* ------------------------------------------------------------------
     * Export
     * ---------------------------------------------------------------- */

    public static function export_profile($email, $page = 1): array
    {
        $user = self::user($email);
        if (!$user) {
            return self::done([], true);
        }
        global $wpdb;
        $label  = __('Supportivo profile', 'supportivo-ticketing-helpdesk');
        $opt    = get_user_meta($user->ID, 'supportivo_email_opt_out', true);
        $fields = [
            __('Company', 'supportivo-ticketing-helpdesk')    => (string) get_user_meta($user->ID, 'company', true),
            __('VAT Number', 'supportivo-ticketing-helpdesk') => (string) get_user_meta($user->ID, 'dwsup_vat_number', true),
            __('Profile picture', 'supportivo-ticketing-helpdesk') => (string) get_user_meta($user->ID, 'dwsup_avatar_url', true),
            __('Ticket emails', 'supportivo-ticketing-helpdesk') => $opt === 'yes' ? __('Off', 'supportivo-ticketing-helpdesk') : ($opt === 'no' ? __('On', 'supportivo-ticketing-helpdesk') : ''),
        ];
        $items = [self::item('supportivo-profile', $label, 'supportivo-profile-' . $user->ID, $fields)];

        if (self::table_exists(self::t('domains'))) {
            $d = self::t('domains');
            foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT id, domain, created_at FROM {$d} WHERE user_id = %d ORDER BY id", $user->ID)) as $row) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $items[] = self::item('supportivo-domains', __('Supportivo domains', 'supportivo-ticketing-helpdesk'), 'supportivo-domain-' . $row->id, [
                    __('Domain', 'supportivo-ticketing-helpdesk') => $row->domain,
                    __('Added', 'supportivo-ticketing-helpdesk')  => $row->created_at,
                ]);
            }
        }
        return self::done($items[0]['data'] || count($items) > 1 ? $items : [], true);
    }

    public static function export_tickets($email, $page = 1): array
    {
        $user = self::user($email);
        if (!$user) {
            return self::done([], true);
        }
        global $wpdb;
        $page  = max(1, (int) $page);
        $ids   = self::ticket_ids($user->ID, ($page - 1) * self::PAGE, self::PAGE);
        $items = [];
        $t     = self::t('tickets');
        $m     = self::t('ticket_meta');
        foreach ($ids as $id) {
            $ticket = $wpdb->get_row($wpdb->prepare("SELECT id, title, status, created_at, updated_at FROM {$t} WHERE id = %d", $id)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            if (!$ticket) {
                continue;
            }
            $fields = [
                __('Ticket', 'supportivo-ticketing-helpdesk')  => '#' . $ticket->id,
                __('Subject', 'supportivo-ticketing-helpdesk') => esc_html(supportivo_shown_text($ticket->title)), // WordPress prints it as HTML
                __('Status', 'supportivo-ticketing-helpdesk')  => class_exists('Supportivo_Labels') ? Supportivo_Labels::status($ticket->status) : $ticket->status,
                __('Created', 'supportivo-ticketing-helpdesk') => $ticket->created_at,
                __('Updated', 'supportivo-ticketing-helpdesk') => (string) $ticket->updated_at,
            ];
            // The values the person gave with the ticket (domain, category, fields).
            foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT meta_key, meta_value FROM {$m} WHERE ticket_id = %d ORDER BY meta_key", $id)) as $meta) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                if (!self::exported_meta((string) $meta->meta_key)) {
                    continue;
                }
                $value = (string) $meta->meta_value;
                $decoded = json_decode($value, true);
                if (is_array($decoded)) {
                    $value = implode(', ', array_map('strval', array_filter($decoded, 'is_scalar')));
                }
                if (preg_match('/^field_(\d+)$/', (string) $meta->meta_key, $mf)) {
                    /**
                     * The value of a custom ticket field in the export (Premium: a file's name instead of its number).
                     *
                     * @param string $value    As stored.
                     * @param int    $field_id The field's ID.
                     */
                    $value = (string) apply_filters('supportivo_privacy_field_value', $value, (int) $mf[1]);
                }
                // Two fields may have the same label, or a built-in one's: both are exported.
                $label = self::meta_label((string) $meta->meta_key);
                for ($name = $label, $i = 2; isset($fields[$name]); $i++) {
                    $name = $label . ' (' . $i . ')';
                }
                $fields[$name] = esc_html(supportivo_shown_text($value));
            }
            $items[] = self::item('supportivo-tickets', __('Supportivo tickets', 'supportivo-ticketing-helpdesk'), 'supportivo-ticket-' . $ticket->id, $fields);
        }
        return self::done($items, count($ids) < self::PAGE);
    }

    /** A ticket field's own label (Premium fields), else its key. */
    protected static function meta_label(string $key): string
    {
        $labels = [
            'domain'       => __('Domain', 'supportivo-ticketing-helpdesk'),
            'category'     => __('Category', 'supportivo-ticketing-helpdesk'),
            'subcategory'  => __('Subcategory', 'supportivo-ticketing-helpdesk'),
            'request_type' => __('Request type', 'supportivo-ticketing-helpdesk'),
        ];
        if (isset($labels[$key])) {
            return $labels[$key];
        }
        if (preg_match('/^field_(\d+)$/', $key, $m)) {
            /**
             * The label of a custom ticket field (Premium's template fields).
             *
             * @param string $label    Empty when nothing supplies one.
             * @param int    $field_id The field's ID.
             */
            $label = (string) apply_filters('supportivo_privacy_field_label', '', (int) $m[1]);
            if ($label !== '') {
                return $label;
            }
        }
        return $key;
    }

    /**
     * Whether a ticket value is text the person wrote, so that their details
     * are searched in it: the domain and the custom fields to write in. Every
     * other one (ids, counts, dates, priority, categories, a chosen option, a
     * file's number) is left as it is, also when it equals a detail: a client
     * called "360" or "Low" must not change it.
     */
    protected static function personal_meta(string $key, string $value): bool
    {
        if ($key === 'domain') {
            return true;
        }
        if (!preg_match('/^(?:field_(\d+)|fields.*|cf_.*)$/', $key, $m)) {
            return false;
        }
        /**
         * Whether a custom ticket field is one to write in (Premium answers
         * from the field's type). Null when not known, as for a field deleted
         * since: then a value that is only a short number is not touched.
         *
         * @param bool|null $is_text
         * @param int       $field_id The field's ID.
         */
        $is_text = isset($m[1]) ? apply_filters('supportivo_privacy_field_is_text', null, (int) $m[1]) : null;
        // (A long number may be a phone or VAT number; a file's number is not that long.)
        return is_bool($is_text) ? $is_text : (!is_numeric($value) || strlen((string) preg_replace('/\D/', '', $value)) >= 7);
    }

    /** Ticket meta the person gave (not internal markers). */
    protected static function exported_meta(string $key): bool
    {
        if (in_array($key, ['domain', 'category', 'subcategory', 'request_type'], true)) {
            return true;
        }
        return strpos($key, 'field_') === 0 || strpos($key, 'fields') === 0 || strpos($key, 'cf_') === 0;
    }

    public static function export_messages($email, $page = 1): array
    {
        $user = self::user($email);
        if (!$user) {
            return self::done([], true);
        }
        global $wpdb;
        $page = max(1, (int) $page);
        $m    = self::t('messages');
        $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT id, ticket_id, message, created_at FROM {$m} WHERE user_id = %d ORDER BY id LIMIT %d OFFSET %d", $user->ID, self::PAGE, ($page - 1) * self::PAGE)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $items = [];
        foreach ($rows as $row) {
            $items[] = self::item('supportivo-messages', __('Supportivo messages', 'supportivo-ticketing-helpdesk'), 'supportivo-message-' . $row->id, [
                __('Ticket', 'supportivo-ticketing-helpdesk')  => '#' . $row->ticket_id,
                __('Date', 'supportivo-ticketing-helpdesk')    => $row->created_at,
                __('Message', 'supportivo-ticketing-helpdesk') => esc_html(supportivo_shown_text(wp_strip_all_tags((string) $row->message))),
            ]);
        }
        return self::done($items, count($rows) < self::PAGE);
    }

    public static function export_files($email, $page = 1): array
    {
        $user = self::user($email);
        if (!$user || !self::table_exists(self::t('files'))) {
            return self::done([], true);
        }
        global $wpdb;
        $page = max(1, (int) $page);
        $f    = self::t('files');
        $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT id, original_name, mime_type, file_size, created_at FROM {$f} WHERE uploaded_by = %d OR owner_user_id = %d ORDER BY id LIMIT %d OFFSET %d", $user->ID, $user->ID, self::PAGE, ($page - 1) * self::PAGE)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $items = [];
        foreach ($rows as $row) {
            $items[] = self::item('supportivo-files', __('Supportivo files', 'supportivo-ticketing-helpdesk'), 'supportivo-file-' . $row->id, [
                __('File name', 'supportivo-ticketing-helpdesk') => $row->original_name,
                __('Type', 'supportivo-ticketing-helpdesk')      => $row->mime_type,
                __('Size', 'supportivo-ticketing-helpdesk')      => size_format((int) $row->file_size),
                __('Uploaded', 'supportivo-ticketing-helpdesk')  => $row->created_at,
            ]);
        }
        return self::done($items, count($rows) < self::PAGE);
    }

    public static function export_hours($email, $page = 1): array
    {
        $user = self::user($email);
        if (!$user || !self::table_exists(self::t('time_entries'))) {
            return self::done([], true);
        }
        global $wpdb;
        $page = max(1, (int) $page);
        $l    = self::t('time_entries');
        $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT * FROM {$l} WHERE user_id = %d ORDER BY id LIMIT %d OFFSET %d", $user->ID, self::PAGE, ($page - 1) * self::PAGE)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $items = [];
        foreach ($rows as $row) {
            $shown = Supportivo_Support_Hours::parse_entry_display($row);
            $items[] = self::item('supportivo-hours', __('Supportivo support hours', 'supportivo-ticketing-helpdesk'), 'supportivo-hours-' . $row->id, [
                __('Date', 'supportivo-ticketing-helpdesk')    => $row->created_at,
                __('Minutes', 'supportivo-ticketing-helpdesk') => (string) (int) $row->minutes,
                __('Type', 'supportivo-ticketing-helpdesk')    => (string) ($shown['source_label'] ?? ''),
                __('Description', 'supportivo-ticketing-helpdesk') => (string) ($shown['description'] ?? ''),
                __('Ticket', 'supportivo-ticketing-helpdesk')  => !empty($row->ticket_id) ? '#' . $row->ticket_id : '',
                __('Order', 'supportivo-ticketing-helpdesk')   => !empty($row->order_id) ? '#' . $row->order_id : '',
                __('Note', 'supportivo-ticketing-helpdesk')    => (string) ($row->note ?? '') !== (string) ($shown['description'] ?? '') ? (string) ($row->note ?? '') : '',
                __('Expires', 'supportivo-ticketing-helpdesk') => (string) ($row->expires_at ?? ''),
            ]);
        }
        return self::done($items, count($rows) < self::PAGE);
    }

    /**
     * The person's sign-in records (login codes, email confirmation): what
     * happened and when. They hold no IP address or email.
     */
    public static function export_signins($email, $page = 1): array
    {
        $user = self::user($email);
        if (!$user || !self::table_exists(self::t('events'))) {
            return self::done([], true);
        }
        global $wpdb;
        $page   = max(1, (int) $page);
        $e      = self::t('events');
        $labels = [
            'login_code_sent'   => __('Login code sent by email', 'supportivo-ticketing-helpdesk'),
            'login_code_failed' => __('Wrong or expired login code', 'supportivo-ticketing-helpdesk'),
            'login_locked'      => __('Sign-in locked after wrong codes', 'supportivo-ticketing-helpdesk'),
            'login_blocked'     => __('Sign-in refused (account locked, or a way of signing in without the code)', 'supportivo-ticketing-helpdesk'),
            'login_success'     => __('Signed in with a login code', 'supportivo-ticketing-helpdesk'),
            'email_verified'    => __('Email address confirmed', 'supportivo-ticketing-helpdesk'),
        ];
        $in   = implode(',', array_fill(0, count($labels), '%s'));
        $args = array_merge([$user->ID], array_keys($labels), [self::PAGE, ($page - 1) * self::PAGE]);
        $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT id, event_type, created_at FROM {$e} WHERE client_id = %d AND event_type IN ({$in}) ORDER BY id LIMIT %d OFFSET %d", $args)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name internal; placeholders built from a fixed list
        $items = [];
        foreach ($rows as $row) {
            $items[] = self::item('supportivo-signins', __('Supportivo sign-in records', 'supportivo-ticketing-helpdesk'), 'supportivo-signin-' . $row->id, [
                __('Date', 'supportivo-ticketing-helpdesk')  => $row->created_at,
                __('Event', 'supportivo-ticketing-helpdesk') => $labels[$row->event_type] ?? (string) $row->event_type,
            ]);
        }
        return self::done($items, count($rows) < self::PAGE);
    }

    /** Requests from the chat (Ushera) that were not confirmed yet: found by the address itself. */
    public static function export_requests($email, $page = 1): array
    {
        $label = __('Supportivo requests waiting for confirmation', 'supportivo-ticketing-helpdesk');
        $items = [];
        foreach (Supportivo_Bridge::requests_of((string) $email) as $row) {
            $items[] = self::item('supportivo-requests', $label, 'supportivo-request-' . $row->id, [
                __('Title', 'supportivo-ticketing-helpdesk')   => str_replace('&lt;', '<', $row->subject),
                __('Message', 'supportivo-ticketing-helpdesk') => str_replace('&lt;', '<', $row->message),
                __('Date', 'supportivo-ticketing-helpdesk')    => $row->created_at,
            ]);
        }
        return self::done($items, true);
    }

    public static function erase_requests($email, $page = 1): array
    {
        return self::erased(Supportivo_Bridge::erase_requests_of((string) $email), 0, [], true);
    }

    /* ------------------------------------------------------------------
     * Erase
     * ---------------------------------------------------------------- */

    protected static function erased(int $removed, int $retained, array $messages, bool $done): array
    {
        return ['items_removed' => $removed > 0, 'items_retained' => $retained > 0, 'messages' => $messages, 'done' => $done];
    }

    /** The files the person uploaded: deleted (file and record). */
    public static function erase_files($email, $page = 1): array
    {
        $user = self::user($email);
        if (!$user || !self::table_exists(self::t('files'))) {
            return self::erased(0, 0, [], true);
        }
        if (user_can($user, 'manage_options') || (class_exists('Supportivo_Permissions') && Supportivo_Permissions::is_staff((int) $user->ID))) {
            // Files the support team posted belong to the clients' tickets:
            // erasing a team member does not take them from the clients.
            global $wpdb;
            $f      = self::t('files');
            $posted = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$f} WHERE uploaded_by = %d", $user->ID)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name internal
            if (!$posted) {
                return self::erased(0, 0, [], true);
            }
            return self::erased(0, $posted, [__('Files posted in tickets by a member of the support team are kept: they are part of the clients\' tickets.', 'supportivo-ticketing-helpdesk')], true);
        }
        global $wpdb;
        $f    = self::t('files');
        // Deleted rows leave the list; those that could not be deleted stay
        // in it, so each page goes on after the last file of the one before.
        $key   = 'supportivo_erase_files_' . (int) $user->ID;
        $after = (int) $page > 1 ? (int) get_transient($key) : 0;
        $rows  = (array) $wpdb->get_results($wpdb->prepare("SELECT * FROM {$f} WHERE uploaded_by = %d AND id > %d ORDER BY id LIMIT %d", $user->ID, $after, self::PAGE)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $removed = 0;
        $failed  = 0;
        foreach ($rows as $file) {
            $after = (int) $file->id;
            $error = '';
            try {
                $gone = Supportivo_File_Provider_Manager::get((string) $file->storage_driver)->delete((string) $file->storage_path);
            } catch (\Throwable $e) {
                $gone  = false;
                $error = $e->getMessage();
            }
            if (!$gone) {
                // Still in the storage: its record stays too, so that the
                // erasure can be run again for it.
                Supportivo_Debug::log('Personal data erase: file not deleted from storage', ['file_id' => (int) $file->id, 'error' => $error], 'warning', 'privacy');
                $failed++;
                continue;
            }
            Supportivo_Files::unlink_all((int) $file->id);
            if ($wpdb->delete($f, ['id' => (int) $file->id], ['%d'])) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                $removed++;
            } else {
                $failed++;
            }
        }
        $messages = $failed ? [__('Some Supportivo files could not be deleted. Please try again.', 'supportivo-ticketing-helpdesk')] : [];
        $done     = count($rows) < self::PAGE;
        $done ? delete_transient($key) : set_transient($key, $after, HOUR_IN_SECONDS);
        return self::erased($removed, $failed, $messages, $done);
    }

    /**
     * The person's identifiers, longest first: emails, names, username,
     * company, VAT number, domains. Values of under 3 characters are left
     * out (a short name would match inside other words' places).
     */
    const ERASE_AGAIN = '_supportivo_erase_again'; // user meta, see erase_texts()

    public static function identifiers(WP_User $user, string $email = ''): array
    {
        global $wpdb;
        $values = [
            $email, $user->user_email, $user->user_login, $user->display_name, $user->first_name, $user->last_name,
            trim($user->first_name . ' ' . $user->last_name), trim($user->last_name . ' ' . $user->first_name),
            (string) get_user_meta($user->ID, 'company', true), (string) get_user_meta($user->ID, 'dwsup_vat_number', true),
            (string) get_user_meta($user->ID, 'billing_phone', true),
        ];
        if (self::table_exists(self::t('domains'))) {
            $d = self::t('domains');
            $values = array_merge($values, (array) $wpdb->get_col($wpdb->prepare("SELECT domain FROM {$d} WHERE user_id = %d", $user->ID))); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        }
        // Those of an erasure that could not save every text: by now the
        // profile may not have them any more.
        $again  = get_user_meta($user->ID, self::ERASE_AGAIN, true);
        $values = array_merge($values, is_array($again) ? (array) ($again['ids'] ?? []) : []);
        // WordPress keeps a name with "&" as "&amp;".
        $values = array_map(static function ($v) { return wp_specialchars_decode((string) $v, ENT_QUOTES); }, $values);
        $values = array_values(array_unique(array_filter(array_map('trim', array_map('strval', $values)), function ($v) {
            return function_exists('mb_strlen') ? mb_strlen($v) >= 3 : strlen($v) >= 3;
        })));
        usort($values, function ($a, $b) {
            return strlen($b) - strlen($a);
        });
        return $values;
    }

    /** Set by anonymize_text(): the last text could not be read (not valid UTF-8). */
    protected static $unreadable = false;

    /** $text with every identifier replaced (whole words, any case). */
    public static function anonymize_text(string $text, array $identifiers): string
    {
        self::$unreadable = false;
        // A text that is not valid UTF-8 cannot be searched: it is kept as
        // it is, never blanked, and the eraser tells the administrator.
        if ($text !== '' && preg_match('//u', $text) !== 1) {
            self::$unreadable = true;
            return $text;
        }
        foreach ($identifiers as $value) {
            // An identifier that is not valid UTF-8 itself (an old Latin-1
            // value in the profile) cannot be searched for: skipped, the
            // others are still replaced.
            if (preg_match('//u', (string) $value) !== 1) {
                continue;
            }
            $is_email    = strpos($value, '@') !== false;
            if (self::is_small_number((string) $value)) {
                continue; // "360" in a text is nearly always something else
            }
            $placeholder = $is_email ? wp_privacy_anonymize_data('email', $value) : wp_privacy_anonymize_data('text', $value);
            // Also as a ticket text keeps it ("<"), as 1.0.4 and WordPress do
            // ("&amp;"), and as it is written in a link: maria%40example.com,
            // Maria%20Papas, Maria+Papas.
            $value = (string) $value;
            $forms = array_map(static function ($form) {
                return preg_quote($form, '/');
            }, array_unique([$value, str_replace('<', '&lt;', $value), htmlspecialchars($value, ENT_QUOTES, 'UTF-8'), rawurlencode($value), urlencode($value), str_replace('@', '%40', $value)]));
            // A dot before is allowed, so a domain is also found in
            // www.example.com or shop.example.com; and an encoded sign
            // (%20Maria), not an encoded letter (a part of a longer word).
            // "#123" is the number of an order or a ticket; a phone number
            // may have its country's code.
            $number = ctype_digit($value);
            $before = '(?:(?<![\p{L}\p{N}_@' . ($number ? '#' : '') . '-])|(?<=%[0-7][0-9A-Fa-f])(?<!%40|%2D|%5F))' . ($number ? '(?:(?:\+|%2B|00)\d{1,3}[ .-]?)?' : '');
            $new = preg_replace('/' . $before . '(?:' . implode('|', $forms) . ')(?![\p{L}\p{N}_@-]|%40|%2D|%5F|%[89A-Fa-f][0-9A-Fa-f])/iu', $placeholder, $text);
            if (!is_string($new)) {
                // null: a PCRE limit on this identifier; the others are
                // still replaced.
                continue;
            }
            $text = $new;
        }
        return $text;
    }

    /** A name, username or company that is only a short number: not searched in texts. (Phone and VAT numbers are longer.) */
    protected static function is_small_number(string $value): bool
    {
        return ctype_digit($value) && strlen($value) < 7;
    }

    /**
     * Writes a text with the person's details replaced, cut to what its column
     * holds ("[deleted]" may be longer than the name). 1 when it was written,
     * 0 when not, and then noted in $failed.
     */
    protected static function write_text(string $table, string $column, string $new, array $where, array &$failed, string $place): int
    {
        global $wpdb;
        if ($column === 'title' && mb_strlen($new) > 255) {
            $new = (string) preg_replace('/&[a-z]{0,2}$/', '', mb_substr($new, 0, 255)); // no half "&lt;"
        } elseif ($column === 'message' && strlen($new) > 65535) {
            for ($new = substr($new, 0, 65535); $new !== '' && preg_match('//u', $new) !== 1;) {
                $new = substr($new, 0, -1); // no half character
            }
        }
        if ($wpdb->update($table, [$column => $new], $where) === false) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $failed[] = $place;
            return 0;
        }
        return 1;
    }

    /** anonymize_text(), noting in $unreadable where a text could not be read. */
    protected static function anonymize_or_note(string $text, array $identifiers, array &$unreadable, string $where): string
    {
        $new = self::anonymize_text($text, $identifiers);
        if (self::$unreadable) {
            $unreadable[] = $where;
        }
        return $new;
    }

    /**
     * Ticket titles, all messages and ticket fields of the person's tickets,
     * the person's messages in other tickets, and the notes of their hours:
     * the identifiers are replaced. The rows stay (history for the admin).
     */
    public static function erase_texts($email, $page = 1): array
    {
        $user = self::user($email);
        if (!$user) {
            return self::erased(0, 0, [], true);
        }
        global $wpdb;
        $ids  = self::identifiers($user, (string) $email);
        $page = max(1, (int) $page);
        $t = self::t('tickets');
        $m = self::t('messages');
        $meta = self::t('ticket_meta');
        $changed = 0;
        $unreadable = [];
        $failed = [];
        $again  = get_user_meta($user->ID, self::ERASE_AGAIN, true);
        $again  = is_array($again) && $page > 1 ? $again : ['ids' => is_array($again) ? (array) ($again['ids'] ?? []) : [], 'failed' => false];

        $tickets = self::ticket_ids($user->ID, ($page - 1) * self::PAGE, self::PAGE);
        foreach ($tickets as $ticket_id) {
            $title = (string) $wpdb->get_var($wpdb->prepare("SELECT title FROM {$t} WHERE id = %d", $ticket_id)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            /* translators: %d: ticket ID */
            $new   = self::anonymize_or_note($title, $ids, $unreadable, sprintf(__('title of ticket #%d', 'supportivo-ticketing-helpdesk'), $ticket_id));
            if ($new !== $title) {
                /* translators: %d: ticket ID */
                $changed += self::write_text($t, 'title', $new, ['id' => $ticket_id], $failed, sprintf(__('title of ticket #%d', 'supportivo-ticketing-helpdesk'), $ticket_id));
            }
            foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT id, message FROM {$m} WHERE ticket_id = %d", $ticket_id)) as $row) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                /* translators: 1: message ID, 2: ticket ID */
                $new = self::anonymize_or_note((string) $row->message, $ids, $unreadable, sprintf(__('message #%1$d in ticket #%2$d', 'supportivo-ticketing-helpdesk'), (int) $row->id, $ticket_id));
                if ($new !== (string) $row->message) {
                    /* translators: 1: message ID, 2: ticket ID */
                    $changed += self::write_text($m, 'message', $new, ['id' => (int) $row->id], $failed, sprintf(__('message #%1$d in ticket #%2$d', 'supportivo-ticketing-helpdesk'), (int) $row->id, $ticket_id));
                }
            }
            foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT meta_key, meta_value FROM {$meta} WHERE ticket_id = %d", $ticket_id)) as $row) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $value = (string) $row->meta_value;
                if (!self::personal_meta((string) $row->meta_key, $value)) {
                    continue;
                }
                /* translators: 1: field name, 2: ticket ID */
                $new   = $row->meta_key === 'domain' && $value !== '' ? wp_privacy_anonymize_data('text', $value) : self::anonymize_or_note($value, $ids, $unreadable, sprintf(__('field "%1$s" of ticket #%2$d', 'supportivo-ticketing-helpdesk'), (string) $row->meta_key, $ticket_id));
                if ($new !== $value) {
                    /* translators: 1: field name, 2: ticket ID */
                    $changed += self::write_text($meta, 'meta_value', $new, ['ticket_id' => $ticket_id, 'meta_key' => $row->meta_key], $failed, sprintf(__('field "%1$s" of ticket #%2$d', 'supportivo-ticketing-helpdesk'), (string) $row->meta_key, $ticket_id)); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one ticket's row
                }
            }
        }

        $done = count($tickets) < self::PAGE;
        if ($done) {
            // The person's messages in tickets that are not theirs, and hours notes.
            foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT m.id, m.ticket_id, m.message FROM {$m} m JOIN {$t} t ON t.id = m.ticket_id WHERE m.user_id = %d AND t.user_id <> %d", $user->ID, $user->ID)) as $row) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                /* translators: 1: message ID, 2: ticket ID */
                $new = self::anonymize_or_note((string) $row->message, $ids, $unreadable, sprintf(__('message #%1$d in ticket #%2$d', 'supportivo-ticketing-helpdesk'), (int) $row->id, (int) $row->ticket_id));
                if ($new !== (string) $row->message) {
                    /* translators: 1: message ID, 2: ticket ID */
                    $changed += self::write_text($m, 'message', $new, ['id' => (int) $row->id], $failed, sprintf(__('message #%1$d in ticket #%2$d', 'supportivo-ticketing-helpdesk'), (int) $row->id, (int) $row->ticket_id));
                }
            }
            $l = self::t('time_entries');
            if (self::table_exists($l)) {
                foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT id, source, note FROM {$l} WHERE user_id = %d AND note IS NOT NULL AND note <> ''", $user->ID)) as $row) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    // Only what the team typed: the shop's own notes (an order, a
                    // subscription, a plan's name) are read again by the history.
                    $prefix = preg_match('/^[a-z_]+ \| /', (string) $row->note, $m1) ? $m1[0] : ''; // "source | note" of old versions
                    $typed  = substr((string) $row->note, strlen($prefix));
                    if (!in_array((string) $row->source, ['', 'manual', 'admin_adjustment', 'ticket_deduction'], true) || preg_match('/^(?:Order|Subscription \w+) #\S+(?: x\d+| (?:partially )?refunded| cancelled| failed)?$|^(?:Admin credit|Admin deduction|Ticket closed|Hours logged|Balance reset to zero|Balance reset|Renewal reset)$/', $typed)) {
                        continue;
                    }
                    /* translators: %d: hours history entry ID */
                    $new = $prefix . self::anonymize_or_note($typed, $ids, $unreadable, sprintf(__('support hours note #%d', 'supportivo-ticketing-helpdesk'), (int) $row->id));
                    if ($new !== (string) $row->note) {
                        /* translators: %d: hours history entry ID */
                        $changed += self::write_text($l, 'note', $new, ['id' => (int) $row->id], $failed, sprintf(__('support hours note #%d', 'supportivo-ticketing-helpdesk'), (int) $row->id));
                    }
                }
            }
        }

        if ($done) {
            self::erase_logs($user, $ids, $failed);
        }
        // Texts not saved: what to look for is kept for the next erasure,
        // because the profile is erased after this. Gone when one saves all.
        if ($failed || $again['ids']) {
            $again = ['ids' => $ids, 'failed' => $failed || $again['failed']];
            if ($done && !$again['failed']) {
                delete_user_meta($user->ID, self::ERASE_AGAIN);
            } else {
                update_user_meta($user->ID, self::ERASE_AGAIN, wp_slash($again));
            }
        }

        $messages = [];
        if ($done && self::ticket_ids($user->ID)) {
            $messages[] = __('Supportivo keeps the tickets as history for the site, with this person\'s details replaced in their texts.', 'supportivo-ticketing-helpdesk');
        }
        if ($unreadable) {
            $shown = array_slice($unreadable, 0, 20);
            $list  = esc_html(implode(', ', $shown)) . (count($unreadable) > count($shown) ? ', …' : '');
            $messages[] = sprintf(
                /* translators: 1: number of texts, 2: where they are (for example: message #12 in ticket #3) */
                _n(
                    'Supportivo could not replace this person\'s details in %1$d text, because it is not valid UTF-8, and left it as it is: %2$s. Please check it by hand.',
                    'Supportivo could not replace this person\'s details in %1$d texts, because they are not valid UTF-8, and left them as they are: %2$s. Please check them by hand.',
                    count($unreadable),
                    'supportivo-ticketing-helpdesk'
                ),
                count($unreadable),
                $list
            );
        }
        if ($failed) {
            $shown      = array_slice($failed, 0, 20);
            /* translators: %s: where the texts are (for example: message #12 in ticket #3) */
            $messages[] = sprintf(__('Supportivo could not save these texts without this person\'s details: %s. Please run the erasure again.', 'supportivo-ticketing-helpdesk'), esc_html(implode(', ', $shown)) . (count($failed) > count($shown) ? ', …' : ''));
        }
        $small = $done ? array_filter($ids, [__CLASS__, 'is_small_number']) : [];
        if ($small && self::ticket_ids($user->ID)) {
            /* translators: %s: a name, username or company that is only a number */
            $messages[] = sprintf(__('This person\'s name, username or company is only a number (%s). Supportivo did not look for it in the texts of their tickets, because it can be any other number there. Please check them by hand.', 'supportivo-ticketing-helpdesk'), esc_html(implode(', ', $small)));
        }
        $retained = ($done && self::ticket_ids($user->ID)) || $unreadable || $failed;
        return self::erased($changed, $retained ? 1 : 0, $messages, $done);
    }

    /** The debug log: earlier versions wrote ticket titles and hours notes in it, and a mail error may name the address. */
    protected static function erase_logs(WP_User $user, array $ids, array &$failed): void
    {
        global $wpdb;
        $table = self::t('logs');
        if (!self::table_exists($table)) {
            return;
        }
        $emails = array_filter($ids, static function ($id) { return strpos($id, '@') !== false; });
        $like   = ['%' . $wpdb->esc_like('"user_id":' . (int) $user->ID) . '%'];
        foreach ($emails as $email) {
            $like[] = '%' . $wpdb->esc_like($email) . '%';
        }
        $where = implode(' OR ', array_fill(0, count($like), 'context LIKE %s'));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $where holds only placeholders
        foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT id, context FROM {$table} WHERE {$where}", $like)) as $row) {
            $new  = self::anonymize_text((string) $row->context, $emails);
            $data = json_decode($new, true);
            if (is_array($data) && (int) ($data['user_id'] ?? 0) === (int) $user->ID && (isset($data['title']) || isset($data['note']))) {
                unset($data['title'], $data['note']);
                $new = (string) wp_json_encode($data);
            }
            if ($new !== (string) $row->context) {
                /* translators: %d: log entry ID */
                self::write_text($table, 'context', $new, ['id' => (int) $row->id], $failed, sprintf(__('log entry #%d', 'supportivo-ticketing-helpdesk'), (int) $row->id));
            }
        }
    }

    /** The profile data Supportivo keeps: company, VAT number, avatar, domains. */
    public static function erase_profile($email, $page = 1): array
    {
        $user = self::user($email);
        if (!$user) {
            return self::erased(0, 0, [], true);
        }
        global $wpdb;
        $removed = 0;
        foreach (['company', 'dwsup_vat_number', 'dwsup_avatar_url'] as $key) {
            if (get_user_meta($user->ID, $key, true) !== '') {
                $removed += delete_user_meta($user->ID, $key) ? 1 : 0;
            }
        }
        $avatar = (string) get_user_meta($user->ID, 'dwsup_avatar_path', true);
        if ($avatar !== '') {
            $uploads = wp_get_upload_dir();
            $real    = realpath($avatar);
            $base    = realpath((string) $uploads['basedir']);
            if ($real && $base && strpos($real, $base . DIRECTORY_SEPARATOR) === 0 && is_file($real)) {
                wp_delete_file($real);
            }
            delete_user_meta($user->ID, 'dwsup_avatar_path');
            $removed++;
        }
        if (self::table_exists(self::t('domains'))) {
            $removed += (int) $wpdb->delete(self::t('domains'), ['user_id' => $user->ID], ['%d']); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
        $messages = [];
        $retained = 0;
        if (get_user_meta($user->ID, 'supportivo_email_opt_out', true) === 'yes') {
            $retained = 1;
            $messages[] = __('Supportivo keeps this person\'s choice not to receive ticket emails, so they are not sent emails again.', 'supportivo-ticketing-helpdesk');
        }
        return self::erased($removed, $retained, $messages, true);
    }
}
