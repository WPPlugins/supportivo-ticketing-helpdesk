<?php
defined('ABSPATH') || exit;

class Supportivo_Clients
{
    const ROLE = 'supportivo_client';

    public static function init()
    {
        self::register_role();

        add_action('admin_post_supportivo_invite_client', [__CLASS__, 'handle_invite']);

        add_filter('login_redirect', [__CLASS__, 'redirect_client_after_login'], 10, 3);
    }

    /**
     * Register the Support Client role (no admin capabilities — read only).
     * Same add/migrate pattern as Supportivo_Staff::register_role().
     */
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
                // forever.
                return get_translations_for_domain('supportivo-ticketing-helpdesk')->translate($label, $context);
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
    public static function handle_invite()
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Unauthorized', 'supportivo-ticketing-helpdesk'));
        }

        check_admin_referer('supportivo_invite_client');

        $email = isset($_POST['client_email']) ? sanitize_email(wp_unslash($_POST['client_email'])) : '';
        $name  = isset($_POST['client_name']) ? sanitize_text_field(wp_unslash($_POST['client_name'])) : '';

        $result = supportivo_grant_client_access($email, $name);

        if (is_wp_error($result)) {
            wp_safe_redirect(add_query_arg([
                'page'  => 'supportivo-clients',
                'error' => rawurlencode($result->get_error_message()),
            ], admin_url('admin.php')));
            exit;
        }

        wp_safe_redirect(add_query_arg([
            'page'    => 'supportivo-clients',
            'invited' => (int) $result->ID,
        ], admin_url('admin.php')));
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
function supportivo_grant_client_access(string $email, string $name = '')
{
    $email = sanitize_email($email);

    if (!$email || !is_email($email)) {
        return new WP_Error('supportivo_invalid_email', __('Please enter a valid email address.', 'supportivo-ticketing-helpdesk'));
    }

    $name = sanitize_text_field($name);

    $existing = get_user_by('email', $email);

    if ($existing) {
        $existing->add_role(Supportivo_Clients::ROLE);

        if ($name !== '' && trim($existing->display_name) === '') {
            wp_update_user([
                'ID'           => $existing->ID,
                'display_name' => $name,
            ]);
        }

        $site_name     = get_bloginfo('name');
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

    $base_username = sanitize_user(current(explode('@', $email)), true);
    if ($base_username === '') {
        $base_username = 'client';
    }

    $username = $base_username;
    $suffix   = 1;
    while (username_exists($username)) {
        $suffix++;
        $username = $base_username . $suffix;
    }

    $user_id = wp_insert_user([
        'user_login'   => $username,
        'user_email'   => $email,
        'user_pass'    => wp_generate_password(20, true),
        'display_name' => $name !== '' ? $name : $username,
        'role'         => Supportivo_Clients::ROLE,
    ]);

    if (is_wp_error($user_id)) {
        return $user_id;
    }

    wp_new_user_notification($user_id, null, 'user');

    return get_user_by('id', $user_id);
}
