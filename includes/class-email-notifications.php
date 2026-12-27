<?php
defined('ABSPATH') || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom tables (no WP_Query/post-type equivalent); data changes on every write, not a caching candidate
class Supportivo_Email_Notifications
{
    /** The language the email being built is written in (send_each()), for its lang attribute. */
    protected static $email_locale = '';

    /** A test ticket of the Ushera bridge is being made: nobody is told. */
    public static $muted = false;

    public static function init(): void
    {
        // Only run if enabled
        if (get_option('supportivo_email_notifications_enabled') !== 'yes') {
            return;
        }

        add_action('supportivo_ticket_created', [__CLASS__, 'on_ticket_created'], 10, 4);
        add_action('supportivo_message_saved',  [__CLASS__, 'on_message_saved'],  10, 4);
        add_action('wp_mail_failed', [__CLASS__, 'log_mail_failure']);
    }

    /**
     * Fired when a new ticket is created.
     * Sends:
     * - Email to client: "Your ticket has been received"
     * - Email to all staff (manage_options users + supportivo_agent role): "New ticket opened"
     */
    public static function on_ticket_created(int $ticket_id, int $user_id, int $message_id = 0, string $source = ''): void
    {
        // Ticket creation fires this hook twice in this codebase: once from
        // Supportivo_Tickets::create_ticket() (before the first message exists,
        // no $message_id), and once from the caller after the message is saved
        // (with $message_id). Only act on the latter to avoid a fatal argument
        // mismatch and a duplicate notification.
        if ($message_id < 1 || self::$muted) {
            return;
        }

        $ticket = Supportivo_Tickets::get_ticket($ticket_id);
        if (!$ticket) return;

        $client = get_userdata($user_id);
        if (!$client) return;

        // Email to client — skipped if the client opted out, but this must
        // never short-circuit the staff notification below: a client muting
        // their own emails has no bearing on whether staff get notified.
        // From the chat (Ushera) the client is not told: they were just told there.
        if ($source !== Supportivo_Bridge::SOURCE && get_user_meta($user_id, 'supportivo_email_opt_out', true) !== 'yes') {
            self::send_each($client->user_email, static function () use ($ticket_id, $ticket, $client) {
                return [
                    /* translators: %d: ticket number */
                    sprintf(__('[Ticket #%d] Your support request has been received', 'supportivo-ticketing-helpdesk'), $ticket_id),
                    self::render_template('new-ticket-client', [
                        'ticket_id'    => $ticket_id,
                        'ticket_title' => $ticket->title,
                        'client_name'  => $client->display_name,
                        'ticket_url'   => self::ticket_url($ticket_id),
                        'site_name'    => get_bloginfo('name'),
                    ]),
                ];
            });
        }

        // Email to all staff (send() mails each address separately)
        $staff_emails = self::get_staff_emails();
        if (!empty($staff_emails)) {
            self::send_each($staff_emails, static function () use ($ticket_id, $ticket, $client) {
                return [
                    /* translators: 1: ticket number, 2: ticket title */
                    sprintf(__('[New Ticket #%1$d] %2$s', 'supportivo-ticketing-helpdesk'), $ticket_id, self::plain_title($ticket)),
                    self::render_template('new-ticket-staff', [
                        'email_for_staff' => true, // the layout's footer: also for a theme's own copy of the template
                        'ticket_id'    => $ticket_id,
                        'ticket_title' => $ticket->title,
                        'client_name'  => $client->display_name,
                        'client_email' => $client->user_email,
                        // The portal's ticket page: agents cannot open wp-admin.
                        'ticket_url'   => self::ticket_url($ticket_id),
                        'site_name'    => get_bloginfo('name'),
                    ]),
                ];
            });
        }
    }

    /**
     * Fired when a message is saved (reply by client or staff).
     * Determines who sent it and notifies the other party.
     * - Staff reply → email to client
     * - Client reply → email to all staff
     */
    public static function on_message_saved(int $msg_id, int $ticket_id, int $user_id, string $message): void
    {
        $ticket = Supportivo_Tickets::get_ticket($ticket_id);
        if (!$ticket) return;

        $sender = get_userdata($user_id);
        if (!$sender) return;

        $is_support = apply_filters('supportivo_is_support_agent', user_can($user_id, 'manage_options'), $user_id, $ticket_id);

        // Get ticket owner
        $client = get_userdata($ticket->user_id);
        if (!$client) return;

        // Skip the very first message — that's the ticket description, handled by on_ticket_created
        $message_count = Supportivo_Messages::count_messages_for_ticket($ticket_id);
        if ($message_count <= 1) return;

        if ($is_support) {
            // Staff replied → notify client
            if (get_user_meta($ticket->user_id, 'supportivo_email_opt_out', true) === 'yes') return;

            self::send_each($client->user_email, static function () use ($ticket_id, $ticket, $client, $sender, $message) {
                return [
                    /* translators: %d: ticket number */
                    sprintf(__('[Ticket #%d] New reply from support', 'supportivo-ticketing-helpdesk'), $ticket_id),
                    self::render_template('reply-to-client', [
                        'ticket_id'    => $ticket_id,
                        'ticket_title' => $ticket->title,
                        'client_name'  => $client->display_name,
                        'staff_name'   => $sender->display_name,
                        'message'      => wp_strip_all_tags($message),
                        'ticket_url'   => self::ticket_url($ticket_id),
                        'site_name'    => get_bloginfo('name'),
                    ]),
                ];
            });
        } else {
            // Client replied → notify only the staff already handling this
            // ticket (+ admins), not the whole team. Falls back to everyone
            // if no staff member has replied yet, so nothing gets missed.
            $staff_emails = self::get_participating_staff_emails($ticket_id);
            if (empty($staff_emails)) return;

            self::send_each($staff_emails, static function () use ($ticket_id, $ticket, $client, $message) {
                return [
                    /* translators: 1: ticket number, 2: ticket title */
                    sprintf(__('[Ticket #%1$d] Client replied: %2$s', 'supportivo-ticketing-helpdesk'), $ticket_id, self::plain_title($ticket)),
                    self::render_template('reply-to-staff', [
                        'email_for_staff' => true, // the layout's footer: also for a theme's own copy of the template
                        'ticket_id'    => $ticket_id,
                        'ticket_title' => $ticket->title,
                        'client_name'  => $client->display_name,
                        'client_email' => $client->user_email,
                        'message'      => wp_strip_all_tags($message),
                        // The portal's ticket page: agents cannot open wp-admin.
                        'ticket_url'   => self::ticket_url($ticket_id),
                        'site_name'    => get_bloginfo('name'),
                    ]),
                ];
            });
        }
    }

    /** The title for an email's subject, which is plain text: "<" is stored as "&lt;". */
    protected static function plain_title($ticket): string
    {
        return str_replace('&lt;', '<', (string) $ticket->title);
    }

    /**
     * The ticket's page in the portal (the configured Ticket page; works
     * with plain permalinks too), for the client and for staff.
     */
    protected static function ticket_url(int $ticket_id): string
    {
        $page_id = (int) get_option('supportivo_page_ticket', 0);
        $base    = $page_id ? get_permalink($page_id) : '';

        return add_query_arg('ticket_id', $ticket_id, $base ?: site_url('/ticket/'));
    }

    /**
     * Get all staff email addresses:
     * - All users with manage_options capability
     * - All users with supportivo_agent role
     * Returns unique emails only.
     */
    protected static function get_staff_emails(): array
    {
        $emails = [];

        $admins = get_users(['capability' => 'manage_options', 'fields' => ['user_email']]);
        foreach ($admins as $u) {
            $emails[] = $u->user_email;
        }

        $agents = get_users(['role' => 'supportivo_agent', 'fields' => ['user_email']]);
        foreach ($agents as $u) {
            $emails[] = $u->user_email;
        }

        return array_unique(array_filter($emails));
    }

    /**
     * Staff already handling this ticket (anyone who has posted a message on
     * it and counts as support, per the same supportivo_is_support_agent
     * check used everywhere else) + admins. Falls back to the full staff
     * list if no staff member has replied yet.
     */
    protected static function get_participating_staff_emails(int $ticket_id): array
    {
        $emails = [];

        $admins = get_users(['capability' => 'manage_options', 'fields' => ['user_email']]);
        foreach ($admins as $u) {
            $emails[] = $u->user_email;
        }

        global $wpdb;
        $user_ids = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT user_id FROM {$wpdb->prefix}supportivo_messages WHERE ticket_id = %d",
            $ticket_id
        ));

        $has_participating_staff = false;
        foreach ($user_ids as $user_id) {
            $user_id = (int) $user_id;
            if (!$user_id || user_can($user_id, 'manage_options')) continue;

            $is_support = apply_filters('supportivo_is_support_agent', user_can($user_id, 'manage_options'), $user_id, $ticket_id);
            if (!$is_support) continue;

            $user = get_userdata($user_id);
            if ($user) {
                $emails[] = $user->user_email;
                $has_participating_staff = true;
            }
        }

        if (!$has_participating_staff) {
            return self::get_staff_emails();
        }

        return array_unique(array_filter($emails));
    }

    /**
     * Render an email template.
     * Uses the plugin default at: emails/templates/{template}.php unless
     * the supportivo_email_template_file filter returns another file.
     */
    protected static function render_template(string $template, array $vars = []): string
    {
        // Theme override location
        $theme_file = get_stylesheet_directory() . '/supportivo/emails/' . $template . '.php';
        // Plugin default
        $plugin_file = SUPPORTIVO_PATH . 'emails/templates/' . $template . '.php';

        $file = apply_filters('supportivo_email_template_file', $plugin_file, $theme_file);

        if (!file_exists($file)) {
            return '';
        }

        // The layout's lang attribute (a template may also use it).
        $vars += ['email_locale' => self::$email_locale !== '' ? self::$email_locale : determine_locale()];

        extract($vars, EXTR_SKIP);
        ob_start();
        include $file;
        return ob_get_clean();
    }

    /**
     * Builds and sends the email once per address, in the recipient's
     * language: the user's own (Profile > Language) or the site's for an
     * address with no account. Without this every email was written in the
     * language of whoever saved the message (an admin with an English
     * profile on a Greek site mailed the client in English).
     *
     * @param string|string[] $to
     * @param callable        $build Returns [subject, body]; runs in the recipient's locale.
     */
    protected static function send_each($to, callable $build): bool
    {
        // The site's language, also when the request was switched to another.
        $site_locale = is_locale_switched() ? ((string) get_option('WPLANG') ?: 'en_US') : get_locale();
        $sent        = true;

        foreach (array_unique(array_filter((array) $to)) as $address) {
            $user     = get_user_by('email', $address);
            $locale   = $user ? (string) get_user_meta($user->ID, 'locale', true) : '';
            $locale   = $locale !== '' ? $locale : $site_locale;
            // false when the request is already in that language, or when that
            // language is not installed: either way the text is written in the
            // request's language, so the lang attribute says that one.
            $switched = switch_to_locale($locale);
            self::$email_locale = $switched ? $locale : determine_locale();
            try {
                [$subject, $body] = $build();
                $sent = self::send($address, (string) $subject, (string) $body) && $sent;
            } finally {
                self::$email_locale = '';
                if ($switched) {
                    restore_previous_locale();
                }
            }
        }

        return $sent;
    }

    /**
     * Another part of Supportivo (login codes) sends one email in the
     * recipient's language, with the same From and layout handling.
     * $build gets the email's locale and returns [subject, body].
     */
    public static function send_system(string $to, callable $build): bool
    {
        return self::send_each($to, static function () use ($build) {
            return $build(self::$email_locale !== '' ? self::$email_locale : determine_locale());
        });
    }

    /**
     * Send an HTML email via wp_mail().
     * Sets Content-Type to text/html. $to may be a single address or an
     * array of addresses (one message to each, so no recipient sees the others).
     *
     * A fresh SMTP connection is forced before every send. Some SMTP
     * providers (Mailtrap's sandbox included) throttle or reject
     * back-to-back sends on a reused connection, and PHPMailer doesn't
     * close the socket when a send fails mid-transaction — so without
     * this, one failed send silently poisons every send after it in the
     * same request.
     */
    protected static function send($to, string $subject, string $body): bool
    {
        if (empty($to) || empty($body)) return false;

        $headers    = ['Content-Type: text/html; charset=UTF-8'];
        // A sender left empty (or not a valid address) in Settings falls back
        // to the site's; an empty From makes wp_mail() fail every send.
        $from_name  = trim((string) get_option('supportivo_email_from_name', ''));
        $from_email = trim((string) get_option('supportivo_email_from_address', ''));
        if ($from_name === '') {
            $from_name = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
        }
        if (!is_email($from_email)) {
            $from_email = (string) get_option('admin_email');
        }
        // No line breaks or angle brackets inside the header.
        $from_name  = trim(str_replace(["\r", "\n", '<', '>'], ' ', $from_name));
        $headers[]  = 'From: ' . $from_name . ' <' . $from_email . '>';

        // One message per address: staff do not see each other's addresses.
        $sent = true;
        foreach (array_unique(array_filter((array) $to)) as $address) {
            $sent = wp_mail($address, $subject, $body, $headers) && $sent;

            global $phpmailer;
            if ($phpmailer && method_exists($phpmailer, 'smtpClose')) {
                $phpmailer->smtpClose();
            }
        }

        return $sent;
    }

    /**
     * Surface send failures instead of letting them fail silently.
     */
    public static function log_mail_failure(\WP_Error $error): void
    {
        if (class_exists('Supportivo_Debug')) {
            Supportivo_Debug::log(
                'Email notification failed to send',
                ['error' => $error->get_error_message()],
                'error',
                'email-notifications'
            );
        }
    }
}
