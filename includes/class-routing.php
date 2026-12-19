<?php
defined('ABSPATH') || exit;

class Supportivo_Routing
{

    public static function init()
    {

        add_filter('redirect_canonical', [__CLASS__, 'disable_tickets_canonical']);

        // Dashboard routes
        add_action('init', [__CLASS__, 'register_routes']);
        add_filter('query_vars', [__CLASS__, 'register_query_vars']);

        // File preview route
        add_action('init', [__CLASS__, 'register_file_preview']);
    }

    /**
     * Register dashboard routes
     */
    public static function register_routes()
    {

        // /dashboard/files
        add_rewrite_rule(
            '^dashboard/files/?$',
            'index.php?supportivo_dashboard=files',
            'top'
        );
    }

    /**
     * Register query vars
     */
    public static function register_query_vars($vars)
    {
        $vars[] = 'supportivo_dashboard';
        return $vars;
    }

    /**
     * Prevent WP from forcing /page/X/ on Supportivo pagination
     */
    public static function disable_tickets_canonical($redirect_url)
    {
        // Αν δεν υπάρχει paged, δεν μας νοιάζει
        if (!isset($_GET['paged'])) {
            return $redirect_url;
        }

        // Πιάσε το request path
        // A malformed URI has no path (null): treat it as empty.
        $request = trim((string) wp_parse_url(sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'] ?? '')), PHP_URL_PATH), '/');

        // Supportivo pages που ΔΕΝ πρέπει να canonical-άρουν
        $blocked = [
            'tickets',
            'files',
            'client-support-dashboard/tickets',
            'client-support-dashboard/files',
        ];

        foreach ($blocked as $path) {
            if (str_starts_with($request, $path)) {

                if (class_exists('Supportivo_Debug')) {
                    Supportivo_Debug::log(
                        'Canonical redirect disabled (Supportivo)',
                        [
                            'request'  => $request,
                            'paged'    => (int) $_GET['paged'],
                            'redirect' => $redirect_url,
                        ],
                        'info',
                        'routing'
                    );
                }

                return false; // Stop canonical
            }
        }

        return $redirect_url;
    }

    /**
     * File preview links (?supportivo_file_preview=…): served by the one
     * file handler, with the same rules as downloads (Supportivo_File_Access).
     */
    public static function register_file_preview()
    {
        Supportivo_File_Access::handle('preview');
    }
}
