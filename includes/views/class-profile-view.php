<?php
defined('ABSPATH') || exit;

class Supportivo_Profile_View
{
    public static function build(): array
    {
        if (!is_user_logged_in()) {
            $login_url = get_permalink(get_option('supportivo_page_login', 0)) ?: wp_login_url();
            wp_safe_redirect($login_url);
            exit;
        }

        $user    = wp_get_current_user();
        $updated = false;
        $errors  = [];

        // Handle profile info + optional password change (single unified form)
        if (
            isset($_POST['supportivo_profile_nonce']) &&
            wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['supportivo_profile_nonce'])), 'supportivo_update_profile')
        ) {
            $first_name = sanitize_text_field(wp_unslash($_POST['first_name'] ?? ''));
            $last_name  = sanitize_text_field(wp_unslash($_POST['last_name'] ?? ''));
            $company    = sanitize_text_field(wp_unslash($_POST['company'] ?? ''));
            $email      = sanitize_email(wp_unslash($_POST['email'] ?? ''));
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

            // Password change is optional: the fields only get validated
            // (and applied) when at least one of the three was filled in.
            // Leave all three empty to update profile info only.
            $current_password = (string) wp_unslash($_POST['current_password'] ?? '');
            $new_password     = (string) wp_unslash($_POST['new_password'] ?? '');
            $confirm_password = (string) wp_unslash($_POST['confirm_password'] ?? '');

            $password_change_requested = ($current_password !== '' || $new_password !== '' || $confirm_password !== '');

            if ($password_change_requested) {
                if (!wp_check_password($current_password, $user->user_pass, $user->ID)) {
                    $errors[] = __('Current password is incorrect.', 'supportivo-ticketing-helpdesk');
                } elseif ($new_password !== $confirm_password) {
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
                    'ID'         => $user->ID,
                    'user_email' => $email,
                    'first_name' => $first_name,
                    'last_name'  => $last_name,
                ]);

                if (is_wp_error($update_result)) {
                    $errors[] = $update_result->get_error_message();
                } else {
                    update_user_meta($user->ID, 'company', $company);
                    update_user_meta($user->ID, 'supportivo_email_opt_out', isset($_POST['email_opt_out']) ? 'yes' : 'no');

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

                        $login_url = get_permalink(get_option('supportivo_page_login', 0)) ?: wp_login_url();
                        wp_safe_redirect(add_query_arg('password-changed', '1', $login_url));
                        exit;
                    }

                    $user    = wp_get_current_user(); // refresh
                    $updated = true;
                }
            }
        }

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
}
