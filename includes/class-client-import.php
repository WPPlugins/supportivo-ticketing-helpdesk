<?php
defined('ABSPATH') || exit;

/**
 * Clients > Import clients: give portal access to many people at once,
 * from existing WordPress users or from a CSV file (checked first, then
 * imported). Same rules as Invite Client: the name gives first name, last
 * name and display name; an existing account only gets the client role
 * (its company and VAT number are filled only where empty); nothing is
 * emailed unless the administrator asks for it.
 */
class Supportivo_Client_Import
{
    /** Largest CSV file read, and most rows. */
    const MAX_BYTES = 1048576;
    const MAX_ROWS  = 1000;

    const COLUMNS = ['name', 'email', 'username', 'company', 'vat_number', 'hours'];

    public static function init(): void
    {
        add_action('admin_post_supportivo_import_clients_check', [__CLASS__, 'handle_check']);
        add_action('admin_post_supportivo_import_clients', [__CLASS__, 'handle_import']);
    }

    protected static function page_url(array $args = []): string
    {
        return add_query_arg(array_merge(['page' => 'supportivo-clients', 'view' => 'import'], $args), admin_url('admin.php'));
    }

    protected static function key(string $token): string
    {
        return 'supportivo_client_import_' . get_current_user_id() . '_' . $token;
    }

    /** The checked rows of a CSV upload, kept for 30 minutes for the person who sent it. */
    public static function stored(string $token): ?array
    {
        if (!preg_match('/^[a-z0-9]{20}$/', $token)) {
            return null;
        }
        $rows = get_transient(self::key($token));
        return is_array($rows) ? $rows : null;
    }

    /**
     * Rows of a CSV text: an array of the six columns. A first row that
     * names the columns (it has "email") sets their order; otherwise the
     * order is name, email, username, company, vat_number, hours.
     *
     * @return array<int, array<string, string>>|WP_Error
     */
    public static function parse(string $text)
    {
        $text = Supportivo_CSV_Text::to_utf8($text);
        if (is_wp_error($text)) {
            return $text;
        }
        if (trim($text) === '') {
            return new WP_Error('empty', __('The file is empty.', 'supportivo-ticketing-helpdesk'));
        }
        $sep = Supportivo_CSV_Text::separator($text);

        $tmp = fopen('php://temp', 'r+'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- in-memory stream
        fwrite($tmp, $text); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- in-memory stream
        rewind($tmp);
        $rows  = [];
        $order = self::COLUMNS;
        $line  = 0;
        while (($cells = fgetcsv($tmp, 0, $sep, '"', '')) !== false) {
            $line++;
            if ($cells === [null] || implode('', array_map('trim', array_map('strval', $cells))) === '') {
                continue; // an empty line
            }
            // A file from a Supportivo export: the apostrophe it put in front of
            // = + - @ is not part of the value.
            $cells = array_map(static function ($c) { return Supportivo_Logs::csv_uncell(trim((string) $c)); }, $cells);
            if ($line === 1) {
                $names = array_map(static function ($c) { return str_replace([' ', '-'], '_', strtolower($c)); }, $cells);
                if (in_array('email', $names, true)) {
                    $order = array_map(static function ($n) { return $n === 'vat' ? 'vat_number' : $n; }, $names);
                    continue;
                }
            }
            if (count($rows) >= self::MAX_ROWS) {
                fclose($tmp); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- in-memory stream
                /* translators: %d: largest number of rows */
                return new WP_Error('too_many', sprintf(__('The file has more than %d rows. Split it into smaller files.', 'supportivo-ticketing-helpdesk'), self::MAX_ROWS));
            }
            $row = array_fill_keys(self::COLUMNS, '');
            foreach ($order as $i => $col) {
                if (in_array($col, self::COLUMNS, true) && isset($cells[$i])) {
                    $row[$col] = $cells[$i];
                }
            }
            $row['line'] = (string) $line;
            $rows[] = $row;
        }
        fclose($tmp); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- in-memory stream
        if (!$rows) {
            return new WP_Error('empty', __('The file has no rows to import.', 'supportivo-ticketing-helpdesk'));
        }
        return $rows;
    }

    /**
     * What importing each row would do: 'new', 'existing' (role added),
     * 'client' (already a client: nothing to do) or 'skip', with a reason,
     * the username a new account would get and the minutes to credit.
     *
     * @param array<int, array<string, string>> $rows
     * @return array<int, array<string, mixed>>
     */
    public static function check(array $rows): array
    {
        $seen  = [];
        $names = []; // usernames given to new accounts in this file
        $out   = [];
        foreach ($rows as $row) {
            $email = sanitize_email($row['email']);
            $name  = sanitize_text_field($row['name']);
            $res   = ['row' => $row, 'email' => $email, 'name' => $name, 'status' => 'skip', 'reason' => '', 'username' => '', 'minutes' => 0];
            $min   = class_exists('Supportivo_Support_Hours') ? Supportivo_Support_Hours::parse_duration($row['hours']) : 0;
            $vat   = sanitize_text_field($row['vat_number']);
            $lower = strtolower($email);

            if ($email === '' || !is_email($email)) {
                $res['reason'] = __('Skipped: invalid email', 'supportivo-ticketing-helpdesk');
            } elseif (isset($seen[$lower])) {
                /* translators: %s: line number in the file */
                $res['reason'] = sprintf(__('Skipped: same email as line %s', 'supportivo-ticketing-helpdesk'), $seen[$lower]);
            } elseif ($min === null) {
                $res['reason'] = __('Skipped: hours could not be read', 'supportivo-ticketing-helpdesk');
            } elseif ($vat !== '' && !preg_match('/^[A-Za-z0-9]{1,15}$/', $vat)) {
                $res['reason'] = __('Skipped: invalid VAT number', 'supportivo-ticketing-helpdesk');
            } else {
                $seen[$lower] = $row['line'];
                $res['minutes'] = (int) $min;
                $user = get_user_by('email', $email);
                if ($user && supportivo_role_refusal($user, 'client') !== '') {
                    /* translators: %s: why the account cannot become a client */
                    $res['reason'] = sprintf(__('Skipped: %s', 'supportivo-ticketing-helpdesk'), supportivo_role_refusal($user, 'client'));
                } elseif ($user) {
                    $res['username'] = $user->user_login;
                    $res['status']   = $user->has_cap(Supportivo_Clients::ROLE) ? 'client' : 'existing';
                } elseif ($name === '') {
                    $res['reason'] = __('Skipped: no name', 'supportivo-ticketing-helpdesk');
                } else {
                    $typed = trim($row['username']);
                    if ($typed !== '') {
                        $clean = sanitize_user($typed, true);
                        if ($clean !== $typed || !validate_username($clean)) {
                            $res['reason'] = __('Skipped: invalid username', 'supportivo-ticketing-helpdesk');
                        } elseif (username_exists($clean) || isset($names[strtolower($clean)])) {
                            $res['reason'] = __('Skipped: username taken', 'supportivo-ticketing-helpdesk');
                        } else {
                            $res['username'] = $clean;
                        }
                    } else {
                        $res['username'] = Supportivo_Clients::suggest_username($name, $email);
                        // Two new people in the file with the same suggested name.
                        $base = $res['username'];
                        $n    = 2;
                        while (isset($names[strtolower($res['username'])]) || username_exists($res['username'])) {
                            $res['username'] = $base . $n++;
                        }
                    }
                    if ($res['reason'] === '') {
                        $names[strtolower($res['username'])] = true;
                        $res['status'] = 'new';
                    }
                }
            }
            $out[] = $res;
        }
        return $out;
    }

    /** A label for a checked row. */
    public static function result_label(array $res): array
    {
        switch ($res['status']) {
            case 'new':
                return [__('New', 'supportivo-ticketing-helpdesk'), 'ok'];
            case 'existing':
                return [__('Existing user: role added', 'supportivo-ticketing-helpdesk'), ''];
            case 'client':
                return (int) ($res['minutes'] ?? 0) > 0
                    ? [__('Already a client: the hours are not added', 'supportivo-ticketing-helpdesk'), 'warn']
                    : [__('Already a client', 'supportivo-ticketing-helpdesk'), 'muted'];
            default:
                return [(string) $res['reason'], 'warn'];
        }
    }

    protected static function guard(string $nonce): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Unauthorized', 'supportivo-ticketing-helpdesk'), '', ['response' => 403]);
        }
        check_admin_referer($nonce);
    }

    /** CSV upload: read, check, keep the result and show it. Nothing is imported yet. */
    public static function handle_check(): void
    {
        self::guard('supportivo_import_clients_check');
        $file = $_FILES['clients_csv'] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked below, read as text only
        $fail = static function (string $code) {
            wp_safe_redirect(self::page_url(['source' => 'csv', 'import_error' => $code]));
            exit;
        };
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
            $fail('no_file');
        }
        if ((int) $file['size'] > self::MAX_BYTES) {
            $fail('too_big');
        }
        if (strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION)) !== 'csv') {
            $fail('not_csv');
        }
        $text = file_get_contents((string) $file['tmp_name']); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the upload's temporary file, read once as text
        if ($text === false) {
            $fail('no_file');
        }
        $rows = self::parse($text);
        if (is_wp_error($rows)) {
            set_transient('supportivo_clients_error_' . get_current_user_id(), $rows->get_error_message(), 5 * MINUTE_IN_SECONDS);
            $fail('parse');
        }
        $token = strtolower(wp_generate_password(20, false, false));
        set_transient(self::key($token), self::check($rows), 30 * MINUTE_IN_SECONDS);
        wp_safe_redirect(self::page_url(['source' => 'csv', 'step' => 'check', 'token' => $token]));
        exit;
    }

    /** Each account takes a moment (its password, its email): a long list must not stop at the server's time limit. */
    public static function more_time(): void
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(60); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- may be switched off by the host
        }
    }

    /** Import: chosen WordPress users, or the chosen rows of a checked CSV. */
    public static function handle_import(): void
    {
        self::guard('supportivo_import_clients');
        $notify = !empty($_POST['notify']);
        $mode   = isset($_POST['mode']) ? sanitize_key(wp_unslash($_POST['mode'])) : '';
        $done   = 0;
        $none   = 0;
        $no_hours = []; // emails of clients whose starting hours were not written

        if ($mode === 'users') {
            $ids = isset($_POST['user_ids']) ? array_map('absint', (array) wp_unslash($_POST['user_ids'])) : [];
            foreach (array_unique(array_filter($ids)) as $id) {
                $user = get_userdata($id);
                if (!$user || supportivo_role_refusal($user, 'client') !== '' || $user->has_cap(Supportivo_Clients::ROLE)) {
                    $none++;
                    continue;
                }
                self::more_time();
                $r = supportivo_grant_client_access($user->user_email, '', ['notify' => $notify]);
                is_wp_error($r) ? $none++ : $done++;
            }
        } elseif ($mode === 'csv') {
            $token = isset($_POST['token']) ? sanitize_key(wp_unslash($_POST['token'])) : '';
            $rows  = self::stored($token);
            if ($rows === null) {
                wp_safe_redirect(self::page_url(['source' => 'csv', 'import_error' => 'expired']));
                exit;
            }
            // The form's last field: without it PHP cut the form short
            // (max_input_vars), and which rows were ticked is not known.
            if (empty($_POST['complete'])) {
                wp_safe_redirect(self::page_url(['source' => 'csv', 'import_error' => 'cut']));
                exit;
            }
            delete_transient(self::key($token));
            // One field with all the numbers (client-import.js), or one per row.
            $pick = isset($_POST['rows_list'])
                ? array_map('absint', wp_parse_id_list(sanitize_text_field(wp_unslash($_POST['rows_list']))))
                : (isset($_POST['rows']) ? array_map('absint', (array) wp_unslash($_POST['rows'])) : []);
            // Checked again now: the site may have changed since the check.
            $fresh = self::check(array_map(static function ($r) { return $r['row']; }, $rows));
            foreach ($fresh as $i => $res) {
                if (!in_array($i, $pick, true)) {
                    continue;
                }
                if (!in_array($res['status'], ['new', 'existing'], true)) {
                    $none++;
                    continue;
                }
                $existed = $res['status'] === 'existing';
                self::more_time();
                $user = supportivo_grant_client_access($res['email'], $res['name'], [
                    'username'     => $existed ? '' : $res['username'],
                    'notify'       => $notify,
                    // Before the email: an import that stops in the middle
                    // leaves no client without their hours.
                    'before_mail'  => static function ($user) use ($res, $existed, &$no_hours) {
                        if ($res['minutes'] > 0 && class_exists('Supportivo_Support_Hours')) {
                            if (!Supportivo_Clients::add_starting_hours((int) $user->ID, (int) $res['minutes'])) {
                                $no_hours[] = $user->user_email;
                            }
                        }
                        foreach (['company' => sanitize_text_field($res['row']['company']), 'dwsup_vat_number' => sanitize_text_field($res['row']['vat_number'])] as $key => $value) {
                            if ($value !== '' && (!$existed || (string) get_user_meta($user->ID, $key, true) === '')) {
                                update_user_meta($user->ID, $key, $value);
                            }
                        }
                    },
                ]);
                if (is_wp_error($user)) {
                    $none++;
                    continue;
                }
                $done++;
            }
        }

        if ($no_hours) {
            Supportivo_Clients::tell_hours_missing($no_hours);
        }
        wp_safe_redirect(self::page_url(['imported' => $done, 'not_imported' => $none, 'mailed' => $notify ? 1 : 0] + ($no_hours ? ['import_error' => 'hours'] : [])));
        exit;
    }
}
