<?php

defined( 'ABSPATH' ) || exit;
class Supportivo_Staff {
    const ROLE = 'supportivo_agent';

    public static function init() {
        self::register_role();
    }

    /**
     * Register the Support Agent role (no admin capabilities — read only).
     */
    public static function register_role() {
        // The role only grants 'read' (no manage_options), so callers that
        // gate "is this a staff reply" on current_user_can('manage_options')
        // alone never recognize a pure agent. This filter is the extension
        // point class-messages.php and class-email-notifications.php already
        // call — just nothing hooked it before.
        add_filter(
            'supportivo_is_support_agent',
            function ( $is_support, $user_id ) {
                return $is_support || user_can( $user_id, self::ROLE );
            },
            10,
            2
        );
        // WordPress stores role names verbatim in the database at the moment
        // they're added — they are NOT re-translated dynamically per request
        // the way __() strings are. Roles must therefore be registered with a
        // fixed, untranslated (English) internal label; the *displayed* name
        // is translated separately below, via the same gettext_with_context
        // mechanism translate_user_role() itself uses, so it responds to
        // whatever locale is active on a given request.
        $label = 'Support Agent';
        add_filter(
            'gettext_with_context',
            function (
                $translation,
                $text,
                $context,
                $domain
            ) use($label) {
                if ( $context === 'User role' && $text === $label ) {
                    // Look the string up directly in our own domain's catalog —
                    // calling translate_with_gettext_context() here instead would
                    // re-fire this same 'gettext_with_context' filter and recurse
                    // forever.
                    return get_translations_for_domain( 'supportivo-ticketing-helpdesk' )->translate( $label, $context );
                }
                return $translation;
            },
            10,
            4
        );
        $role = get_role( self::ROLE );
        if ( !$role ) {
            add_role( self::ROLE, $label, [
                'read' => true,
            ] );
            return;
        }
        // Migrate an older display label (e.g. "Support Agent" / "Πράκτορας
        // Υποστήριξης") without touching which users already hold the role —
        // the capability key (self::ROLE) stays the same either way.
        global $wp_roles;
        if ( isset( $wp_roles->roles[self::ROLE] ) && $wp_roles->roles[self::ROLE]['name'] !== $label ) {
            remove_role( self::ROLE );
            add_role( self::ROLE, $label, [
                'read' => true,
            ] );
        }
    }

    /**
     * ======================================================
     * IMPORT AGENTS (CSV)
     * ======================================================
     */
    public static function handle_import() {
    }

    /**
     * Validate uploaded CSV — extension AND mime type.
     */
    protected static function validate_csv_upload( $file ) {
        $errors = [];
        return $errors;
    }

    /**
     * ======================================================
     * EXPORT AGENTS (CSV)
     * ======================================================
     */
    public static function handle_export() {
    }

    /**
     * ======================================================
     * REMOVE AGENT (role only — does NOT delete the WP user)
     * ======================================================
     */
    public static function handle_remove() {
    }

}
