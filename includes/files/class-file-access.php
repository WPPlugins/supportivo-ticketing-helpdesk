<?php
defined('ABSPATH') || exit;

/**
 * Supportivo – one way in to a file, for every file link.
 *
 * Both file links of the plugin come here:
 *  - ?supportivo_file_download={id}&_wpnonce=…  (My Files, the client's page in
 *    wp-admin, file and image fields of a ticket);
 *  - ?supportivo_file_preview={id}&_wpnonce=…   (attachments of a ticket and
 *    of its replies, the file picker).
 *
 * The same rules for both:
 *  - not signed in: to the sign-in page, and back to the same link after it
 *    (also through a login code; see Supportivo_Clients::redirect_client_after_login);
 *  - a link that has expired or belongs to another session (signed out and in
 *    again, another user): refused with 403; when the file is this user's to
 *    see, a new link is offered, to be clicked (nothing is sent by itself);
 *  - a file that is not there or not this user's: 403, the same answer for both,
 *    and nothing of the file is sent.
 */
class Supportivo_File_Access
{
    /** The query argument of each link. */
    const ROUTES = [
        'download' => 'supportivo_file_download',
        'preview'  => 'supportivo_file_preview',
    ];

    /** The link to a file for the current user (a new nonce). */
    public static function url(string $route, int $file_id): string
    {
        return add_query_arg([
            self::ROUTES[$route] => $file_id,
            '_wpnonce'           => wp_create_nonce(self::ROUTES[$route] . '_' . $file_id),
        ], site_url('/'));
    }

    /** Whether a URL is one of the file links (for the way back after signing in). */
    public static function is_file_link(string $url): bool
    {
        foreach (self::ROUTES as $arg) {
            if (strpos($url, $arg . '=') !== false) {
                return true;
            }
        }
        return false;
    }

    /**
     * Serves the file of the current request when it is a file link of
     * $route; returns at once otherwise.
     */
    public static function handle(string $route): void
    {
        $arg = self::ROUTES[$route] ?? '';
        if ($arg === '' || empty($_GET[$arg])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce is checked below
            return;
        }

        $file_id = absint($_GET[$arg]); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce is checked below
        if (!$file_id) {
            wp_die(esc_html__('Invalid file', 'supportivo-ticketing-helpdesk'), '', ['response' => 400]);
        }
        $nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';

        // Not signed in: to the sign-in page, back here afterwards (the
        // link's nonce belongs to the signed-in session, so it is checked then).
        if (!is_user_logged_in()) {
            nocache_headers();
            $back = add_query_arg([$arg => $file_id], site_url('/'));
            if ($nonce !== '') {
                $back = add_query_arg('_wpnonce', rawurlencode($nonce), $back);
            }
            wp_safe_redirect(wp_login_url($back));
            exit;
        }

        if ($nonce === '' || !wp_verify_nonce($nonce, $arg . '_' . $file_id)) {
            // Another session's link (another user, or from before signing
            // out and in again), or an old one: refused. When the file is
            // this user's to see, a new link is offered.
            if (Supportivo_Files::get($file_id)) {
                $fresh = self::url($route, $file_id);
                if ($route === 'download') {
                    $text   = __('This download link has expired.', 'supportivo-ticketing-helpdesk');
                    $button = __('Download the file', 'supportivo-ticketing-helpdesk');
                    $title  = __('Download', 'supportivo-ticketing-helpdesk');
                } else {
                    $text   = __('This link to the file has expired.', 'supportivo-ticketing-helpdesk');
                    $button = __('Open the file', 'supportivo-ticketing-helpdesk');
                    $title  = __('Preview', 'supportivo-ticketing-helpdesk');
                }
                nocache_headers();
                wp_die(
                    '<p>' . esc_html($text) . '</p><p><a class="button" href="' . esc_url($fresh) . '">' . esc_html($button) . '</a></p>',
                    esc_html($title),
                    ['response' => 403]
                );
            }
            wp_die(esc_html__('You do not have access to this file.', 'supportivo-ticketing-helpdesk'), '', ['response' => 403]);
        }

        // Permission-aware load.
        $file = Supportivo_Files::get($file_id);
        if (!$file) {
            // Not there, or not this user's (the same answer for both).
            wp_die(esc_html__('You do not have access to this file.', 'supportivo-ticketing-helpdesk'), '', ['response' => 403]);
        }

        try {
            $provider = Supportivo_File_Provider_Manager::get($file->storage_driver);
        } catch (Throwable $e) {
            $provider = null;
        }
        // get() returns null for an unknown driver (e.g. a removed provider).
        if (!$provider) {
            wp_die(esc_html__('Storage provider not found', 'supportivo-ticketing-helpdesk'), '', ['response' => 404]);
        }
        if ($route === 'preview' && !$provider->supports_preview()) {
            wp_die(esc_html__('Preview not supported', 'supportivo-ticketing-helpdesk'), '', ['response' => 415]);
        }

        // A preview: images and PDF are shown in the browser (other providers ignore the flag).
        $provider->stream($file, $route === 'preview');
        exit;
    }
}
