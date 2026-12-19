<?php
defined('ABSPATH') || exit;

class Supportivo_Permissions {

    public static function is_staff(?int $user_id = null): bool {
        $user_id = $user_id ?: get_current_user_id();
        $user    = $user_id ? get_userdata($user_id) : false;

        if (!$user) {
            return false;
        }

        // Whoever can manage the site is staff, as in can_view_all(): also a
        // role other than "administrator" with manage_options, and a
        // multisite super admin with no role on this site.
        if (user_can($user_id, 'manage_options')) {
            return true;
        }

        if (empty($user->roles)) {
            return false;
        }

        // Supportivo support agents (Supportivo_Staff::ROLE) always count as
        // staff, independent of the configurable supportivo_staff_roles list
        // below — same fix as Supportivo_Tickets::can_view_all().
        if (user_can($user_id, 'supportivo_agent')) {
            return true;
        }

        $allowed = get_option(
            'supportivo_staff_roles',
            ['administrator']
        );

        return (bool) array_intersect($user->roles, $allowed);
    }
}