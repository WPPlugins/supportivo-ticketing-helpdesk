<?php
defined('ABSPATH') || exit;

class Supportivo_Profile_View
{
    /** @var array{updated:bool, errors:string[]}|null Result of the form, once handled. */
    private static $result = null;

    public static function init(): void
    {
        // The form is handled before any output, so its redirects (after a
        // password change) work with every theme, not only block themes.
        add_action('template_redirect', [__CLASS__, 'handle_profile_form'], 5);
        add_action('template_redirect', [__CLASS__, 'handle_erasure_request'], 5);
    }

    /**
     * "Request deletion of my data": a WordPress personal data erasure
     * request for the signed-in user's own email (never another address),
     * with the confirmation email WordPress sends. The site owner sees it in
     * Tools > Erase Personal Data. One open request at a time. The account
     * is not deleted, and its support hours stay (see
     * Supportivo_Events::erase_personal_data()).
     */
    public static function handle_erasure_request(): void
    {
        if (!isset($_POST['supportivo_erasure_nonce']) || !is_user_logged_in() || !supportivo_profile_enabled()) {
            return;
        }
        $user  = wp_get_current_user();
        // Back to the page that shows the profile (wp_get_referer() is empty
        // when the form posts to its own page).
        $page_id = (int) get_queried_object_id();
        $back    = ($page_id ? get_permalink($page_id) : '') ?: (wp_get_referer() ?: home_url('/'));
        $state = 'failed';
        if (wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['supportivo_erasure_nonce'])), 'supportivo_request_erasure_' . $user->ID)
            && current_user_can('read') && is_email($user->user_email)) {
            if (self::erasure_request_open($user->user_email)) {
                $state = 'pending';
            } elseif (function_exists('wp_create_user_request')) {
                $request_id = wp_create_user_request($user->user_email, 'remove_personal_data');
                if (!is_wp_error($request_id) && $request_id) {
                    $sent  = wp_send_user_request($request_id);
                    $state = is_wp_error($sent) ? 'failed' : 'sent';
                } elseif (is_wp_error($request_id) && $request_id->get_error_code() === 'duplicate_request') {
                    $state = 'pending';
                }
            }
        }
        wp_safe_redirect(add_query_arg('spv_erasure', $state, remove_query_arg('spv_erasure', $back)) . '#spv-erasure-title');
        exit;
    }

    /** What templates/profile/erasure.php shows ([] when nobody is signed in). */
    public static function erasure_context(): array
    {
        if (!is_user_logged_in()) {
            return [];
        }
        $user = wp_get_current_user();
        return [
            'user'          => $user,
            'erasure_open'  => self::erasure_request_open((string) $user->user_email),
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks which fixed message to show after the redirect
            'erasure_state' => isset($_GET['spv_erasure']) ? sanitize_key(wp_unslash($_GET['spv_erasure'])) : '',
        ];
    }

    /** An erasure request for this email that is still open (not confirmed yet, or confirmed and not handled). */
    public static function erasure_request_open(string $email): bool
    {
        $open = get_posts([
            'post_type'        => 'user_request',
            'post_name__in'    => ['remove_personal_data'],
            'title'            => $email,
            'post_status'      => ['request-pending', 'request-confirmed'],
            'fields'           => 'ids',
            'numberposts'      => 1,
        ]);
        return !empty($open);
    }

    public static function handle_profile_form(): void
    {
        if (self::$result !== null || !is_user_logged_in() || !isset($_POST['supportivo_profile_nonce']) || !supportivo_profile_enabled()) {
            return;
        }

        self::$result = self::process_profile_form(wp_get_current_user());

        // wp_update_user() clears the cache but not the current user object,
        // whose email and display name would stay the old ones on this page
        // (and be sent back by the next save). Reload it.
        if (!empty(self::$result['updated'])) {
            global $current_user;
            $user_id      = get_current_user_id();
            $current_user = null;
            wp_set_current_user($user_id);
        }
    }

    /** The portal's login page; WordPress's own when none is set (get_permalink(0) would be this very page). */
    protected static function login_url(): string
    {
        $page_id = (int) get_option('supportivo_page_login', 0);
        return ($page_id ? (string) get_permalink($page_id) : '') ?: wp_login_url();
    }

    public static function build(): array
    {
        if (!is_user_logged_in()) {
            if (!headers_sent()) {
                $login_url = self::login_url();
                wp_safe_redirect($login_url);
                exit;
            }

            return ['login_required' => true];
        }

        // Normally already handled on template_redirect; otherwise here.
        self::handle_profile_form();

        $user    = wp_get_current_user();
        $updated = self::$result['updated'] ?? false;
        $errors  = self::$result['errors'] ?? [];


        // Handle avatar upload (separate form/nonce — different encoding)
        $avatar_errors  = [];
        $avatar_updated = false;

        // Nonce validity is checked inside Supportivo_Avatar::handle_upload()
        // itself (check_admin_referer) — this isset() only decides whether
        // the avatar form (vs. the profile-info form on this same page) was
        // the one submitted.
        if (isset($_POST['supportivo_avatar_nonce'])) {
            $result = Supportivo_Avatar::handle_upload($user->ID);

            if ($result['success']) {
                $avatar_updated = true;
            } else {
                $avatar_errors = $result['errors'];
            }
        }

        return [
            'user'           => $user,
            'company'        => get_user_meta($user->ID, 'company', true),
            'vat_number'     => get_user_meta($user->ID, 'dwsup_vat_number', true),
            'updated'        => $updated,
            'errors'         => $errors,
            'avatar_errors'  => $avatar_errors,
            'avatar_updated' => $avatar_updated,
        ];
    }

    /**
     * The display name after a name change. A name WordPress offers from
     * the account (username, nickname, first, last, "first last",
     * "last first") follows the new name in the same form; the username
     * becomes the full name. A display name the user or the admin typed
     * otherwise is kept.
     */
    public static function display_name_after(WP_User $user, string $first, string $last): string
    {
        $current = trim((string) $user->display_name);
        $of      = static function (string $f, string $l): array {
            return [
                'full'     => trim($f . ' ' . $l),
                'reversed' => trim($l . ' ' . $f),
                'first'    => $f,
                'last'     => $l,
            ];
        };
        $old = $of(trim((string) $user->first_name), trim((string) $user->last_name));
        $new = $of(trim($first), trim($last));
        if ($new['full'] === '') {
            return $current !== '' ? $current : (string) $user->user_login;
        }
        foreach (['full', 'reversed', 'first', 'last'] as $form) {
            if ($old[$form] !== '' && $current === $old[$form]) {
                return $new[$form] !== '' ? $new[$form] : $new['full'];
            }
        }
        if ($current === '' || $current === (string) $user->user_login || $current === (string) $user->nickname || $current === (string) $user->user_email) {
            return $new['full'];
        }
        return $current;
    }

    /**
     * Saves the profile form (info, email, optional password change).
     *
     * @return array{updated:bool, errors:string[]}
     */
    private static function process_profile_form(WP_User $user): array
    {
        $updated = false;
        $errors  = [];

        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['supportivo_profile_nonce'] ?? '')), 'supportivo_update_profile')) {
            return ['updated' => false, 'errors' => [__('Security check failed. Please try again.', 'supportivo-ticketing-helpdesk')]];
        }

        $first_name = sanitize_text_field(wp_unslash($_POST['first_name'] ?? ''));
        $last_name  = sanitize_text_field(wp_unslash($_POST['last_name'] ?? ''));
        $company    = sanitize_text_field(wp_unslash($_POST['company'] ?? ''));
        $email      = sanitize_email(supportivo_request_string(wp_unslash($_POST['email'] ?? '')));
        $vat_number = sanitize_text_field(wp_unslash($_POST['vat_number'] ?? ''));

        if (empty($email)) {
            $errors[] = __('Email address is required.', 'supportivo-ticketing-helpdesk');
        } elseif ($email !== $user->user_email) {
            // Check email not taken by another user
            $existing = get_user_by('email', $email);
            if ($existing && $existing->ID !== $user->ID) {
                $errors[] = __('This email address is already in use.', 'supportivo-ticketing-helpdesk');
            }
        }

        // VAT Number is optional — only validate format when provided.
        if ($vat_number !== '' && !preg_match('/^[A-Za-z0-9]{1,15}$/', $vat_number)) {
            $errors[] = __('VAT Number must contain only letters and numbers (max 15 characters).', 'supportivo-ticketing-helpdesk');
        }

        // Password change is optional: it happens when a new password was
        // typed. Changing the email or the password needs the current
        // password, so an open session alone cannot take over the account.
        $current_password = supportivo_request_string(wp_unslash($_POST['current_password'] ?? ''));
        $new_password     = supportivo_request_string(wp_unslash($_POST['new_password'] ?? ''));
        $confirm_password = supportivo_request_string(wp_unslash($_POST['confirm_password'] ?? ''));

        $password_change_requested = ($new_password !== '' || $confirm_password !== '');
        $email_change_requested    = ($email !== '' && strtolower($email) !== strtolower($user->user_email));

        if (($password_change_requested || $email_change_requested) && empty($errors)) {
            if ($current_password === '') {
                $errors[] = $email_change_requested && !$password_change_requested
                    ? __('Enter your current password to change your email address.', 'supportivo-ticketing-helpdesk')
                    : __('Current password is incorrect.', 'supportivo-ticketing-helpdesk');
            } elseif (!wp_check_password($current_password, $user->user_pass, $user->ID)) {
                $errors[] = __('Current password is incorrect.', 'supportivo-ticketing-helpdesk');
            }
        }

        if ($password_change_requested && empty($errors)) {
            if ($new_password !== $confirm_password) {
                $errors[] = __('New password and confirmation do not match.', 'supportivo-ticketing-helpdesk');
            } elseif (strlen($new_password) < 8) {
                $errors[] = __('New password must be at least 8 characters long.', 'supportivo-ticketing-helpdesk');
            }
        }

        if (empty($errors)) {
            // wp_update_user() returns WP_Error on failure (e.g. the
            // user_email column's UNIQUE constraint rejecting a genuine
            // race with another request that grabbed the same email
            // between our pre-check above and this write) — the return
            // value must be checked, not assumed to have succeeded.
            $update_result = wp_update_user([
                'ID'           => $user->ID,
                'user_email'   => $email,
                'first_name'   => $first_name,
                'last_name'    => $last_name,
                'display_name' => self::display_name_after($user, $first_name, $last_name),
            ]);

            if (is_wp_error($update_result)) {
                $errors[] = $update_result->get_error_message();
            } else {
                update_user_meta($user->ID, 'company', $company);
                // Only when the form showed the choice; a theme's older copy
                // of the form (without the marker) always shows it.
                if (isset($_POST['email_opt_out_shown']) || !isset($_POST['supportivo_profile_v2'])) {
                    update_user_meta($user->ID, 'supportivo_email_opt_out', isset($_POST['email_opt_out']) ? 'yes' : 'no');
                }

                if ($vat_number !== '') {
                    update_user_meta($user->ID, 'dwsup_vat_number', $vat_number);
                } else {
                    delete_user_meta($user->ID, 'dwsup_vat_number');
                }

                if ($password_change_requested) {
                    wp_set_password($new_password, $user->ID);

                    // Force re-login: wp_set_password() already destroys
                    // all of the user's session tokens server-side, but
                    // the current request/browser still holds a valid
                    // auth cookie until we explicitly clear it and send
                    // them back to the login page.
                    wp_logout();

                    $login_url = self::login_url();
                    wp_safe_redirect(add_query_arg('password-changed', '1', $login_url));
                    exit;
                }

                $updated = true;
            }
        }

        return ['updated' => $updated, 'errors' => $errors];
    }
}
