<?php
defined('ABSPATH') || exit;

class Supportivo_Clients
{
    const ROLE = 'supportivo_client';

    public static function init()
    {
        self::register_role();

        add_action('admin_post_supportivo_invite_client', [__CLASS__, 'handle_invite']);
        add_action('admin_post_supportivo_save_client_details', [__CLASS__, 'handle_save_details']);
        add_action('wp_ajax_supportivo_suggest_username', [__CLASS__, 'ajax_suggest_username']);

        add_filter('login_redirect', [__CLASS__, 'redirect_client_after_login'], 10, 3);
    }

    /* =====================================================
     * NAME AND USERNAME OF A NEW CLIENT
     * ===================================================== */

    /** First word and the rest: [first name, last name]. */
    public static function split_name(string $name): array
    {
        $parts = preg_split('/\s+/u', trim($name), 2);
        return [(string) ($parts[0] ?? ''), (string) ($parts[1] ?? '')];
    }

    /**
     * Latin letters for a name, Greek included (ELOT 743, simplified):
     * "Γιώργος Παπαδόπουλος" gives "Giorgos Papadopoulos".
     */
    public static function to_latin(string $text): string
    {
        $pairs = [
            'ου' => 'ou', 'Ου' => 'Ou', 'ΟΥ' => 'OU', 'ού' => 'ou', 'Ού' => 'Ou',
            'γγ' => 'ng', 'γχ' => 'nch', 'γξ' => 'nx', 'μπ' => 'mp', 'Μπ' => 'B', 'ντ' => 'nt', 'Ντ' => 'D', 'γκ' => 'gk', 'Γκ' => 'G',
            'θ' => 'th', 'Θ' => 'Th', 'χ' => 'ch', 'Χ' => 'Ch', 'ψ' => 'ps', 'Ψ' => 'Ps',
        ];
        $single = [
            'α' => 'a', 'ά' => 'a', 'β' => 'v', 'γ' => 'g', 'δ' => 'd', 'ε' => 'e', 'έ' => 'e', 'ζ' => 'z',
            'η' => 'i', 'ή' => 'i', 'ι' => 'i', 'ί' => 'i', 'ϊ' => 'i', 'ΐ' => 'i', 'κ' => 'k', 'λ' => 'l',
            'μ' => 'm', 'ν' => 'n', 'ξ' => 'x', 'ο' => 'o', 'ό' => 'o', 'π' => 'p', 'ρ' => 'r', 'σ' => 's',
            'ς' => 's', 'τ' => 't', 'υ' => 'y', 'ύ' => 'y', 'ϋ' => 'y', 'ΰ' => 'y', 'φ' => 'f', 'ω' => 'o', 'ώ' => 'o',
            'Α' => 'A', 'Ά' => 'A', 'Β' => 'V', 'Γ' => 'G', 'Δ' => 'D', 'Ε' => 'E', 'Έ' => 'E', 'Ζ' => 'Z',
            'Η' => 'I', 'Ή' => 'I', 'Ι' => 'I', 'Ί' => 'I', 'Ϊ' => 'I', 'Κ' => 'K', 'Λ' => 'L', 'Μ' => 'M',
            'Ν' => 'N', 'Ξ' => 'X', 'Ο' => 'O', 'Ό' => 'O', 'Π' => 'P', 'Ρ' => 'R', 'Σ' => 'S', 'Τ' => 'T',
            'Υ' => 'Y', 'Ύ' => 'Y', 'Ϋ' => 'Y', 'Φ' => 'F', 'Ω' => 'O', 'Ώ' => 'O',
        ];
        // αυ, ευ, ηυ: "f" before a voiceless sound (θ κ ξ π σ τ φ χ ψ, or the end), else "v".
        $text = preg_replace_callback('/([αεηΑΕΗάέή])([υύ])(?=([θκξπσςτφχψΘΚΞΠΣΤΦΧΨ]|$|[^\p{Greek}]))?/u', static function ($m) {
            $vowels = ['α' => 'a', 'ά' => 'a', 'ε' => 'e', 'έ' => 'e', 'η' => 'i', 'ή' => 'i', 'Α' => 'A', 'Ε' => 'E', 'Η' => 'I'];
            return $vowels[$m[1]] . (isset($m[3]) ? 'f' : 'v');
        }, $text);
        $text = strtr($text, $pairs);
        $text = strtr($text, $single);
        return function_exists('remove_accents') ? remove_accents($text) : $text;
    }

    /**
     * A free username for a new client: from the name ("giorgos.papadopoulos"),
     * else from the email ("info"), with 2, 3, ... when taken.
     */
    public static function suggest_username(string $name, string $email = ''): string
    {
        $base = strtolower(self::to_latin(trim($name)));
        $base = preg_replace('/[^a-z0-9]+/', '.', $base);
        $base = trim((string) $base, '.');
        if ($base === '' && $email !== '') {
            $base = sanitize_user(strtolower(current(explode('@', $email))), true);
        }
        $base = substr($base !== '' ? $base : 'client', 0, 50);
        $base = rtrim($base, '.');

        $username = $base;
        $suffix   = 1;
        while (username_exists($username)) {
            $suffix++;
            $username = $base . $suffix;
        }
        return $username;
    }

    /** AJAX (admin): the username that would be made from a name or email. */
    public static function ajax_suggest_username()
    {
        if (!current_user_can('manage_options') || !check_ajax_referer('supportivo_invite_client', 'nonce', false)) {
            wp_send_json_error([], 403);
        }
        $name  = isset($_POST['name']) ? sanitize_text_field(wp_unslash($_POST['name'])) : '';
        $email = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        wp_send_json_success(['username' => self::suggest_username($name, $email)]);
    }

    /**
     * Register the Support Client role (no admin capabilities — read only).
     * Same add/migrate pattern as Supportivo_Staff::register_role().
     */
    /**
     * Never called: it only puts the role's name in the translation catalog,
     * where register_role() looks it up.
     */
    private static function role_name_for_catalog(): string
    {
        return __('Support Client', 'supportivo-ticketing-helpdesk');
    }

    public static function register_role()
    {
        // WordPress stores role names verbatim in the database at the moment
        // they're added — they are NOT re-translated dynamically per request
        // the way __() strings are. Roles must therefore be registered with a
        // fixed, untranslated (English) internal label; the *displayed* name
        // is translated separately below, via the same gettext_with_context
        // mechanism translate_user_role() itself uses, so it responds to
        // whatever locale is active on a given request.
        $label = 'Support Client';

        add_filter('gettext_with_context', function ($translation, $text, $context, $domain) use ($label) {
            if ($context === 'User role' && $text === $label) {
                // Look the string up directly in our own domain's catalog —
                // calling translate_with_gettext_context() here instead would
                // re-fire this same 'gettext_with_context' filter and recurse
                // forever. Looked up without the context: the catalog holds the
                // plain entry (see role_name_for_catalog()).
                return get_translations_for_domain('supportivo-ticketing-helpdesk')->translate($label);
            }
            return $translation;
        }, 10, 4);

        $role = get_role(self::ROLE);

        if (!$role) {
            add_role(self::ROLE, $label, [
                'read' => true,
            ]);
            return;
        }

        // Migrate an older display label without touching which users
        // already hold the role — the capability key (self::ROLE) stays
        // the same either way.
        global $wp_roles;
        if (isset($wp_roles->roles[self::ROLE]) && $wp_roles->roles[self::ROLE]['name'] !== $label) {
            remove_role(self::ROLE);
            add_role(self::ROLE, $label, [
                'read' => true,
            ]);
        }
    }

    /**
     * ======================================================
     * INVITE CLIENT (admin-only, admin-post handler)
     * ======================================================
     * Calls supportivo_grant_client_access() exclusively — no inline
     * user-creation/role logic here, so any future self-service
     * registration form stays in sync by calling the same function.
     */
    /**
     * The clients for the Clients page: each with name, email, company,
     * hours left (null when Support Hours are off), open tickets and the last
     * activity (newest ticket change or reply of theirs), as a timestamp.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function overview(): array
    {
        global $wpdb;
        // Not the accounts of requests from the chat that nobody confirmed yet.
        $users = array_values(array_filter(get_users(['role' => self::ROLE, 'orderby' => 'display_name']), static function ($u) {
            return !Supportivo_Bridge::is_waiting_account((int) $u->ID);
        }));
        if (!$users) {
            return [];
        }
        $ids = implode(',', array_map('intval', wp_list_pluck($users, 'ID')));
        $t   = $wpdb->prefix . 'supportivo_tickets';
        $m   = $wpdb->prefix . 'supportivo_messages';
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- integer ids only, internal table names, admin screen
        $tickets = $wpdb->get_results("SELECT user_id, SUM(status <> 'closed') AS open_tickets, COUNT(*) AS all_tickets, MAX(COALESCE(updated_at, created_at)) AS last_at FROM {$t} WHERE user_id IN ({$ids}) GROUP BY user_id", OBJECT_K);
        $replies = $wpdb->get_results("SELECT user_id, MAX(created_at) AS last_at FROM {$m} WHERE user_id IN ({$ids}) GROUP BY user_id", OBJECT_K);
        // phpcs:enable
        $hours = class_exists('Supportivo_Support_Hours') && Supportivo_Support_Hours::enabled();
        $rows  = [];
        foreach ($users as $u) {
            $id   = (int) $u->ID;
            $last = max(
                isset($tickets[$id]) && $tickets[$id]->last_at ? (string) $tickets[$id]->last_at : '',
                isset($replies[$id]) && $replies[$id]->last_at ? (string) $replies[$id]->last_at : ''
            );
            $rows[] = [
                'user'         => $u,
                'name'         => $u->display_name !== '' ? $u->display_name : $u->user_login,
                'email'        => $u->user_email,
                'company'      => (string) get_user_meta($id, 'company', true),
                'minutes'      => $hours ? Supportivo_Support_Hours::get_balance_minutes($id) : null,
                'open_tickets' => isset($tickets[$id]) ? (int) $tickets[$id]->open_tickets : 0,
                'all_tickets'  => isset($tickets[$id]) ? (int) $tickets[$id]->all_tickets : 0,
                // Stored in site time: as a timestamp for human_time_diff().
                'last'         => $last !== '' ? (int) strtotime(get_gmt_from_date($last) . ' UTC') : 0,
            ];
        }
        return $rows;
    }

    /** Initials for the round avatar of a name. */
    public static function initials(string $name): string
    {
        $out = '';
        foreach (array_slice((array) preg_split('/\s+/u', trim($name)), 0, 2) as $w) {
            $out .= function_exists('mb_substr') ? mb_substr((string) $w, 0, 1) : substr((string) $w, 0, 1);
        }
        return function_exists('mb_strtoupper') ? mb_strtoupper($out) : strtoupper($out);
    }

    /** The hours a new client starts with. False when they could not be written: also in the log, even with debug logging off. */
    public static function add_starting_hours(int $user_id, int $minutes): bool
    {
        if (Supportivo_Support_Hours::add_minutes($user_id, $minutes, 'admin_adjustment', null, 'Admin credit', apply_filters('supportivo_manual_hours_expires_at', null))) {
            return true;
        }
        Supportivo_Logs::insert('error', 'The starting hours of a new client were not written', ['user_id' => $user_id, 'minutes' => $minutes], 'clients');
        return false;
    }

    /** Tells the administrator, on the next Clients page, whose starting hours were not written. */
    public static function tell_hours_missing(array $emails): void
    {
        set_transient('supportivo_clients_error_' . get_current_user_id(), sprintf(
            /* translators: %s: email addresses of clients */
            __('The starting hours were not written for: %s. The clients were added. Add their hours in Supportivo › Support Hours.', 'supportivo-ticketing-helpdesk'),
            implode(', ', $emails)
        ), 5 * MINUTE_IN_SECONDS);
    }

    public static function handle_invite()
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Unauthorized', 'supportivo-ticketing-helpdesk'), '', ['response' => 403]);
        }

        check_admin_referer('supportivo_invite_client');

        $email = isset($_POST['client_email']) ? sanitize_email(supportivo_request_string(wp_unslash($_POST['client_email']))) : '';
        $name     = isset($_POST['client_name']) ? sanitize_text_field(wp_unslash($_POST['client_name'])) : '';
        $username = isset($_POST['client_username']) ? sanitize_text_field(wp_unslash($_POST['client_username'])) : '';

        $company = isset($_POST['client_company']) ? sanitize_text_field(wp_unslash($_POST['client_company'])) : '';
        $vat     = isset($_POST['client_vat']) ? sanitize_text_field(wp_unslash($_POST['client_vat'])) : '';
        $hours   = isset($_POST['client_hours']) ? sanitize_text_field(wp_unslash($_POST['client_hours'])) : '';
        // Form sent from the 1.0.5 page: the invitation email only when ticked.
        $notify  = !isset($_POST['client_notify_sent']) || !empty($_POST['client_notify']);

        $minutes = class_exists('Supportivo_Support_Hours') ? Supportivo_Support_Hours::parse_duration($hours) : 0;
        $result  = null;
        $written = true;
        if ($vat !== '' && !preg_match('/^[A-Za-z0-9]{1,15}$/', $vat)) {
            $result = new WP_Error('supportivo_vat_number_invalid', __('VAT Number must contain only letters and numbers (max 15 characters).', 'supportivo-ticketing-helpdesk'));
        } elseif ($minutes === null) {
            $result = new WP_Error('supportivo_hours_invalid', __('The starting hours could not be read. Write them like 5h 30m.', 'supportivo-ticketing-helpdesk'));
        }

        if ($result === null) {
            $existed = $email !== '' && get_user_by('email', $email);
            $result  = supportivo_grant_client_access($email, $name, [
                'username'     => $username,
                'require_name' => true,
                'notify'       => $notify,
            ]);
            if (!is_wp_error($result)) {
                // Company and VAT number: written for a new account, and for an
                // existing one only where it has none (nothing of theirs changes).
                foreach (['company' => $company, 'dwsup_vat_number' => $vat] as $key => $value) {
                    if ($value !== '' && (!$existed || (string) get_user_meta($result->ID, $key, true) === '')) {
                        update_user_meta($result->ID, $key, $value);
                    }
                }
                if ($minutes > 0) {
                    $written = self::add_starting_hours((int) $result->ID, $minutes);
                }
            }
        }

        if (is_wp_error($result)) {
            // The message stays on the server: text in the URL could be
            // made up by anyone who sends the administrator a link.
            set_transient('supportivo_clients_error_' . get_current_user_id(), $result->get_error_message(), 5 * MINUTE_IN_SECONDS);
            wp_safe_redirect(add_query_arg([
                'page'  => 'supportivo-clients',
                'view'  => 'new',
                'error' => 1,
            ], admin_url('admin.php')));
            exit;
        }

        if (!$written) {
            self::tell_hours_missing([$result->user_email]);
        }
        wp_safe_redirect(add_query_arg([
            'page'    => 'supportivo-clients',
            'invited' => (int) $result->ID,
            'mailed'  => $notify ? 1 : 0,
        ] + ($written ? [] : ['error' => 1]), admin_url('admin.php')));
        exit;
    }

    /**
     * Clients › client › Details: the admin changes the fields the client
     * has on their portal Profile (name, email, company, VAT number, ticket
     * emails). The same user fields and meta as the Profile and the
     * WordPress user page, so each shows what the other saved.
     */
    public static function handle_save_details(): void
    {
        $uid  = isset($_POST['user_id']) ? absint($_POST['user_id']) : 0;
        $user = $uid ? get_userdata($uid) : false;
        if (!$user || !current_user_can('manage_options') || !current_user_can('list_users') || !current_user_can('edit_user', $uid)) {
            wp_die(esc_html__('Unauthorized', 'supportivo-ticketing-helpdesk'), '', ['response' => 403]);
        }
        check_admin_referer('supportivo_save_client_details_' . $uid);
        $back = add_query_arg(['page' => 'supportivo-clients', 'view' => 'client', 'user_id' => $uid, 'tab' => 'details'], admin_url('admin.php'));
        if (!$user->has_cap(self::ROLE)) {
            wp_safe_redirect(remove_query_arg('tab', $back));
            exit;
        }

        $first   = sanitize_text_field(wp_unslash($_POST['first_name'] ?? ''));
        $last    = sanitize_text_field(wp_unslash($_POST['last_name'] ?? ''));
        $email   = sanitize_email(supportivo_request_string(wp_unslash($_POST['email'] ?? '')));
        $company = sanitize_text_field(wp_unslash($_POST['company'] ?? ''));
        $vat     = sanitize_text_field(wp_unslash($_POST['vat_number'] ?? ''));

        $errors = [];
        if ($email === '' || !is_email($email)) {
            $errors[] = __('Please enter a valid email address.', 'supportivo-ticketing-helpdesk');
        } elseif (strtolower($email) !== strtolower($user->user_email)) {
            $other = get_user_by('email', $email);
            if ($other && (int) $other->ID !== $uid) {
                $errors[] = __('This email address is already in use.', 'supportivo-ticketing-helpdesk');
            }
        }
        if ($vat !== '' && !preg_match('/^[A-Za-z0-9]{1,15}$/', $vat)) {
            $errors[] = __('VAT Number must contain only letters and numbers (max 15 characters).', 'supportivo-ticketing-helpdesk');
        }
        if (!$errors) {
            $r = wp_update_user([
                'ID'           => $uid,
                'user_email'   => $email,
                'first_name'   => $first,
                'last_name'    => $last,
                'display_name' => Supportivo_Profile_View::display_name_after($user, $first, $last),
            ]);
            if (is_wp_error($r)) {
                $errors[] = $r->get_error_message();
            }
        }
        if ($errors) {
            // Kept on the server: text in the URL could be made up by anyone
            // who sends the administrator a link.
            set_transient('supportivo_clients_error_' . get_current_user_id(), implode(' ', $errors), 5 * MINUTE_IN_SECONDS);
            // What was typed, so the form shows it again with the error.
            set_transient('supportivo_client_details_sent_' . get_current_user_id() . '_' . $uid, [
                'first_name' => $first,
                'last_name'  => $last,
                'email'      => sanitize_text_field(wp_unslash($_POST['email'] ?? '')),
                'company'    => $company,
                'vat_number' => $vat,
                'opt_out'    => !empty($_POST['email_opt_out']) ? 'yes' : '',
            ], 5 * MINUTE_IN_SECONDS);
            wp_safe_redirect(add_query_arg('error', 1, $back));
            exit;
        }
        update_user_meta($uid, 'company', $company);
        if ($vat === '') {
            delete_user_meta($uid, 'dwsup_vat_number');
        } else {
            update_user_meta($uid, 'dwsup_vat_number', $vat);
        }
        if (isset($_POST['email_opt_out_shown'])) {
            update_user_meta($uid, 'supportivo_email_opt_out', !empty($_POST['email_opt_out']) ? 'yes' : 'no');
        }
        wp_safe_redirect(add_query_arg('saved', 1, $back));
        exit;
    }

    /**
     * ======================================================
     * LOGIN REDIRECT — send portal users to the dashboard
     * ======================================================
     * Only affects WordPress's own /wp-login.php login flow (e.g. a
     * client who bookmarked/used /wp-admin directly) — it has no effect
     * on a theme's own custom login form that calls wp_signon() itself,
     * since that path never fires the 'login_redirect' filter.
     *
     * Gated on supportivo_user_has_portal_access() rather than a blanket
     * "not admin / not agent" check, so it only ever touches accounts
     * that actually hold the supportivo_client capability — every other
     * role (including plain subscribers and WooCommerce customers who
     * were never invited) keeps WordPress's default login behavior
     * untouched.
     */
    public static function redirect_client_after_login($redirect_to, $requested_redirect_to, $user)
    {
        if (!($user instanceof WP_User) || !supportivo_user_has_portal_access($user)) {
            return $redirect_to;
        }

        // Administrators also invited as clients keep landing in wp-admin.
        // (Support agents work in the portal: they have no wp-admin screens.)
        if ($user->has_cap('manage_options')) {
            return $redirect_to;
        }

        // Sent to sign in by a file link: back to that file.
        if (is_string($requested_redirect_to) && $requested_redirect_to !== '' && Supportivo_File_Access::is_file_link($requested_redirect_to)) {
            $back = wp_validate_redirect($requested_redirect_to, '');
            if ($back !== '') {
                return $back;
            }
        }

        $dashboard_id = (int) get_option('supportivo_page_dashboard');
        if (!$dashboard_id) {
            return $redirect_to;
        }

        $dashboard_url = get_permalink($dashboard_id);

        return $dashboard_url ? $dashboard_url : $redirect_to;
    }
}

/**
 * Central check: does this user have Supportivo portal access?
 *
 * Today this is just the supportivo_client capability. Every place that
 * needs to decide "is this a portal user" — the login_redirect filter
 * above, and any future gating — should call this function instead of
 * an inline role/capability check, so that a later change (e.g. "all
 * WooCommerce customers also get portal access automatically") is a
 * one-line change here rather than a hunt across the codebase.
 */
function supportivo_user_has_portal_access(WP_User $user): bool
{
    return $user->has_cap(Supportivo_Clients::ROLE);
}

/**
 * Who may be given the client or agent role by Supportivo's forms (Invite
 * client, Import clients, New member, Import agents): the one place that
 * decides. Administrators (and super admins on multisite) never; nor
 * accounts that can edit content or manage the shop or users (Shop manager,
 * Editor, Author, ...): they keep their own role and are not mixed with
 * portal accounts. New accounts, Subscribers and Customers can.
 *
 * @param WP_User $user
 * @param string  $as   'client' or 'agent'
 * @return string '' when allowed, else the reason (in the site's language)
 */
function supportivo_role_refusal(WP_User $user, string $as = 'client'): string
{
    $client = $as !== 'agent';
    if (user_can($user, 'manage_options') || (is_multisite() && is_super_admin($user->ID))) {
        return $client
            ? __('This email belongs to an administrator of the site. Administrators cannot become clients.', 'supportivo-ticketing-helpdesk')
            : __('This email belongs to an administrator of the site. Administrators cannot become agents.', 'supportivo-ticketing-helpdesk');
    }
    if (supportivo_user_is_privileged($user)) {
        return $client
            ? __('This email belongs to an account that can edit the site or manage the shop or users (for example a Shop manager or an Editor). Such accounts cannot become clients.', 'supportivo-ticketing-helpdesk')
            : __('This email belongs to an account that can edit the site or manage the shop or users (for example a Shop manager or an Editor). Such accounts cannot become agents.', 'supportivo-ticketing-helpdesk');
    }
    return '';
}

/** An account with rights to edit content, the shop or users (or an administrator). */
function supportivo_user_is_privileged(WP_User $user): bool
{
    if (is_multisite() && is_super_admin($user->ID)) {
        return true;
    }
    foreach (['manage_options', 'edit_posts', 'manage_woocommerce', 'edit_users', 'list_users', 'promote_users', 'create_users'] as $cap) {
        if (user_can($user, $cap)) {
            return true;
        }
    }
    return false;
}

/**
 * Grant (or extend) Supportivo client portal access for a given email.
 *
 * - Email belongs to an existing WP user: adds the supportivo_client role
 *   on top of whatever roles that account already has (e.g. a WooCommerce
 *   'customer' role is left in place, on purpose, so future order-linking
 *   can rely on the same user ID). Sends a "you now have portal access"
 *   notice — NOT a new password/setup link, since the account and its
 *   existing password already work.
 * - No user with that email exists: creates one via wp_insert_user() with
 *   an explicit 'role' => supportivo_client (this NEVER falls back to
 *   get_option('default_role'), so it can't be widened by an unrelated
 *   site-wide registration setting). Then sends WordPress's own
 *   wp_new_user_notification() — the standard "set your password" email,
 *   not a custom registration flow.
 *
 * This is the single source of truth for "how someone becomes a
 * supportivo_client" — Supportivo_Clients::handle_invite() (admin-only
 * invite form) calls this exclusively, and any future self-service
 * registration form should call it too, rather than duplicating either
 * branch inline.
 *
 * @return WP_User|WP_Error
 */
function supportivo_grant_client_access(string $email, string $name = '', array $args = [])
{
    $args = wp_parse_args($args, [
        'username'     => '',   // optional; made from the name when empty
        'notify'       => true, // email the client (new account: set a password; existing: access granted)
        'require_name' => false, // a new account needs a name (the admin forms)
        'before_mail'  => null, // callable (WP_User): what the account must have before the email goes out
    ]);
    $email = sanitize_email($email);

    if (!$email || !is_email($email)) {
        return new WP_Error('supportivo_invalid_email', __('Please enter a valid email address.', 'supportivo-ticketing-helpdesk'));
    }

    $name = trim(preg_replace('/\s+/u', ' ', sanitize_text_field($name)));

    $existing = get_user_by('email', $email);

    if ($existing) {
        $refusal = supportivo_role_refusal($existing, 'client');
        if ($refusal !== '') {
            return new WP_Error('supportivo_role_refused', $refusal);
        }
        // An existing account is not changed (name, username stay as they are).
        $existing->add_role(Supportivo_Clients::ROLE);
        // Made for a request from the chat that still waits: now a client in any case.
        Supportivo_Bridge::account_used($existing);

        if ($name !== '' && trim($existing->display_name) === '') {
            wp_update_user([
                'ID'           => $existing->ID,
                'display_name' => $name,
            ]);
        }

        if (is_callable($args['before_mail'])) {
            call_user_func($args['before_mail'], $existing);
        }
        if (!$args['notify']) {
            return $existing;
        }

        // Stored with HTML entities (&amp;): decoded once, as the email layout does.
        $site_name     = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
        $dashboard_id  = (int) get_option('supportivo_page_dashboard');
        $dashboard_url = $dashboard_id ? get_permalink($dashboard_id) : home_url('/');

        $subject = sprintf(
            /* translators: %s: site name */
            __('[%s] You now have access to the support portal', 'supportivo-ticketing-helpdesk'),
            $site_name
        );

        $body = sprintf(
            /* translators: 1: site name, 2: dashboard URL */
            __('Hi,<br><br>You now have access to the %1$s support portal, using your existing account and password.<br><br><a href="%2$s">Go to your dashboard</a>', 'supportivo-ticketing-helpdesk'),
            esc_html($site_name),
            esc_url($dashboard_url)
        );

        wp_mail($email, $subject, $body, ['Content-Type: text/html; charset=UTF-8']);

        return $existing;
    }

    if ($name === '' && $args['require_name']) {
        return new WP_Error('supportivo_name_required', __('Please enter the client\'s name.', 'supportivo-ticketing-helpdesk'));
    }

    $wanted = trim((string) $args['username']);
    if ($wanted !== '') {
        // Chosen by the admin: used as given (valid and free), never changed silently.
        $username = sanitize_user($wanted, true);
        if ($username === '' || $username !== $wanted || !validate_username($username)) {
            return new WP_Error('supportivo_invalid_username', __('The username can only have Latin letters, numbers and the characters . _ - @', 'supportivo-ticketing-helpdesk'));
        }
        if (username_exists($username)) {
            return new WP_Error('supportivo_username_exists', __('This username is already taken. Choose another one or leave it empty.', 'supportivo-ticketing-helpdesk'));
        }
    } else {
        $username = Supportivo_Clients::suggest_username($name, $email);
    }

    [$first, $last] = Supportivo_Clients::split_name($name);

    $user_id = wp_insert_user([
        'user_login'   => $username,
        'user_email'   => $email,
        'user_pass'    => wp_generate_password(20, true),
        'first_name'   => $first,
        'last_name'    => $last,
        'display_name' => $name !== '' ? $name : $username,
        'nickname'     => $name !== '' ? $name : $username,
        'role'         => Supportivo_Clients::ROLE,
    ]);

    if (is_wp_error($user_id)) {
        return $user_id;
    }

    if (is_callable($args['before_mail'])) {
        call_user_func($args['before_mail'], get_user_by('id', $user_id));
    }
    if ($args['notify']) {
        wp_new_user_notification($user_id, null, 'user');
    }

    return get_user_by('id', $user_id);
}
