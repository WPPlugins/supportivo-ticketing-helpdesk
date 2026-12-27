<?php
defined('ABSPATH') || exit;

/**
 * Tickets asked for in the chat of the Ushera plugin on the same site (1.0.7).
 *
 * Ushera calls supportivo_create_ticket() in PHP. There is no REST route and no
 * AJAX action for it. A signed-in client's ticket opens at once. Anyone else
 * gets an email with a link: until it is used the request stays in a table of
 * its own, which nothing else in Supportivo reads, and it is deleted after 7
 * days. Who the person is comes only from WordPress' signed-in user, never
 * from what the caller sends. Threats and what stops them:
 * docs/security/THREAT-MODEL.md, "Ushera bridge".
 */
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom tables (their names are internal constants); one-use tokens and counters must not be cached
class Supportivo_Bridge
{
    const VERSION = 1;
    const SOURCE  = 'ushera';

    const SCHEMA     = 1;
    const OPT_SCHEMA = 'supportivo_bridge_schema_version';
    const OPT_CLEAN  = 'supportivo_bridge_checked_at';
    /** On an account made only for a request and not used yet: when it was made. */
    const META_NEW   = 'supportivo_bridge_new_account';
    const ACTION     = 'supportivo_request';
    const DAYS       = 7;

    public static function init(): void
    {
        self::maybe_install();

        add_action('login_form_' . self::ACTION, [__CLASS__, 'screen']);

        // The daily task, and an admin page at most once an hour: also where WP-Cron is off.
        add_action('supportivo_autoclose', [__CLASS__, 'cleanup']);
        add_action('admin_init', [__CLASS__, 'maybe_cleanup']);

        // The account is used: it stays, whatever happens to the request.
        add_action('wp_login', [__CLASS__, 'on_login'], 10, 2);
        add_action('after_password_reset', [__CLASS__, 'account_used']);
        add_action('deleted_user', [__CLASS__, 'forget_user']);
    }

    /* ------------------------------------------------------------------
     * Tables
     * ---------------------------------------------------------------- */

    public static function table(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'supportivo_pending_requests';
    }

    protected static function limits_table(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'supportivo_bridge_limits';
    }

    public static function maybe_install(): void
    {
        if ((int) get_option(self::OPT_SCHEMA, 0) >= self::SCHEMA) {
            return;
        }
        global $wpdb;
        $charset  = $wpdb->get_charset_collate();
        $requests = self::table();
        $limits   = self::limits_table();
        if (!function_exists('dbDelta')) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        }
        // Times are UTC. The token itself is only in the email.
        dbDelta("CREATE TABLE $requests (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            token_hash CHAR(64) NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            email VARCHAR(100) NOT NULL,
            subject VARCHAR(255) NOT NULL,
            message TEXT NOT NULL,
            conversation_url VARCHAR(500) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            expires_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY token_hash (token_hash),
            KEY user_id (user_id),
            KEY email (email),
            KEY expires_at (expires_at)
        ) $charset;");
        dbDelta("CREATE TABLE $limits (
            bucket CHAR(64) NOT NULL,
            hits INT UNSIGNED NOT NULL DEFAULT 0,
            expires_at DATETIME NOT NULL,
            PRIMARY KEY  (bucket),
            KEY expires_at (expires_at)
        ) $charset;");
        foreach ([$requests, $limits] as $table) {
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== $table) {
                return;
            }
        }
        update_option(self::OPT_SCHEMA, self::SCHEMA);
    }

    /* ------------------------------------------------------------------
     * A request
     * ---------------------------------------------------------------- */

    /** See supportivo_create_ticket(). */
    public static function request(array $args)
    {
        if (!apply_filters('supportivo_bridge_enabled', true) || (int) get_option(self::OPT_SCHEMA, 0) < self::SCHEMA) {
            return self::unavailable();
        }

        $request = self::read($args);
        if (is_wp_error($request)) {
            return $request;
        }
        $test = !empty($args['test']);
        self::maybe_cleanup();

        // Who asks: WordPress' signed-in user or nobody. An "email" or
        // "user_id" sent with a signed-in user changes nothing.
        $user = wp_get_current_user();
        if ($user->exists()) {
            $limited = self::limited('user:' . $user->ID);
            if ($limited) {
                return $limited;
            }
            if (self::is_team($user)) {
                return self::team_refusal();
            }
            return self::open_now($user, $request, $test);
        }

        $email = supportivo_request_string($args['email'] ?? '');
        $clean = strtolower((string) sanitize_email($email));
        if ($clean === '' || $clean !== strtolower(trim($email)) || !is_email($clean) || strlen($clean) > 100) {
            return new WP_Error('invalid_input', __('Please enter a valid email address.', 'supportivo-ticketing-helpdesk'), ['field' => 'email']);
        }
        $limited = self::limited('email:' . $clean);
        if ($limited) {
            return $limited;
        }
        return self::hold($clean, supportivo_request_string($args['name'] ?? ''), $request, $test);
    }

    /** The checked subject, message and conversation link, or what is wrong with them. */
    protected static function read(array $args)
    {
        $invalid = static function (string $field, string $text) {
            return new WP_Error('invalid_input', $text, ['field' => $field]);
        };
        if (($args['source'] ?? self::SOURCE) !== self::SOURCE) {
            return $invalid('source', __('This request could not be read.', 'supportivo-ticketing-helpdesk'));
        }

        // The same rules as the portal's new ticket form.
        $subject = supportivo_ticket_text(supportivo_request_string($args['subject'] ?? ''), true);
        $message = supportivo_ticket_text(supportivo_request_string($args['message'] ?? ''));
        if ($subject === '' || $message === '') {
            return $invalid($subject === '' ? 'subject' : 'message', __('Title and description are required.', 'supportivo-ticketing-helpdesk'));
        }
        if (mb_strlen($subject) > 255) {
            return $invalid('subject', __('The title is too long: 255 characters at most.', 'supportivo-ticketing-helpdesk'));
        }
        if (Supportivo_Messages::too_long($message)) {
            return $invalid('message', Supportivo_Messages::too_long_text());
        }

        $url = $args['conversation_url'] ?? '';
        if ($url !== '' && $url !== null) {
            $url = self::own_url($url);
            if ($url === '') {
                return $invalid('conversation_url', __('This request could not be read.', 'supportivo-ticketing-helpdesk'));
            }
        }
        return ['subject' => $subject, 'message' => $message, 'conversation_url' => (string) $url];
    }

    /** The address when it is a page of this site (http or https, same host and port, no user info), else ''. */
    public static function own_url($url): string
    {
        if (!is_string($url) || strlen($url) > 500 || preg_match('/[\x00-\x20\x7F\\\\]/', $url)) {
            return '';
        }
        $origin = static function (string $address): string {
            $p      = wp_parse_url($address);
            $scheme = is_array($p) ? strtolower((string) ($p['scheme'] ?? '')) : '';
            if (!in_array($scheme, ['http', 'https'], true) || empty($p['host']) || isset($p['user']) || isset($p['pass'])) {
                return '';
            }
            $port = (int) ($p['port'] ?? 0);
            return strtolower($p['host']) . ':' . ($port === ($scheme === 'https' ? 443 : 80) ? 0 : $port);
        };
        $from = $origin($url);
        if ($from === '' || !in_array($from, [$origin(home_url('/')), $origin(site_url('/'))], true)) {
            return '';
        }
        return esc_url_raw($url, ['http', 'https']);
    }

    /** A signed-in person: the ticket opens at once. */
    protected static function open_now(WP_User $user, array $request, bool $test)
    {
        if (!supportivo_user_has_portal_access($user)) {
            // A shop customer or subscriber: portal access, as when the team invites them.
            $granted = supportivo_grant_client_access($user->user_email, '', ['notify' => false]);
            if (is_wp_error($granted)) {
                return self::unavailable();
            }
        }
        $opened = self::open_ticket($user, $request, $test);
        return $opened['ticket_id'] ? $opened : self::unavailable();
    }

    /** Nobody is signed in: the request waits for the link of an email. */
    protected static function hold(string $email, string $name, array $request, bool $test)
    {
        // One at a time for each address: WordPress itself would let two
        // requests at the same moment make two accounts with one email.
        $kept = Supportivo_Support_Hours::with_lock('supportivo_bridge_' . md5($email), static function () use ($email, $name, $request) {
            return self::keep($email, $name, $request);
        });
        if (is_wp_error($kept)) {
            return $kept;
        }
        // The email after the lock: a slow mail server holds up nobody else.
        if ($kept && ($test || self::send($kept['user'], $kept['token'], $request['subject']))) {
            // Nothing here about the account or its hours: the caller must not
            // be able to tell a client's address from any other.
            return ['ticket_id' => 0, 'status' => 'pending_confirmation', 'needs_hours' => false];
        }

        // Not saved, or the email could not be sent: nobody could ever confirm it.
        if ($kept) {
            global $wpdb;
            $wpdb->delete(self::table(), ['id' => $kept['id']], ['%d']);
            self::delete_if_unused((int) $kept['user']->ID);
        }
        Supportivo_Debug::log('Bridge request not kept', ['saved' => (bool) $kept], 'error', 'bridge');
        return self::unavailable();
    }

    /** Writes a waiting request, with an account for a new address. Returns id, user and token, an error, or false. */
    protected static function keep(string $email, string $name, array $request)
    {
        global $wpdb;
        $table = self::table();
        $user  = get_user_by('email', $email);
        if ($user && self::is_team($user)) {
            return self::team_refusal();
        }
        $waiting = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE email = %s AND expires_at > %s", $email, self::utc()));
        if ($waiting >= self::limits()['waiting']) {
            return self::rate_limited();
        }

        if (!$user) {
            $user = supportivo_grant_client_access($email, mb_substr($name, 0, 100), [
                'notify'      => false,
                'before_mail' => static function (WP_User $u) {
                    update_user_meta($u->ID, self::META_NEW, time());
                },
            ]);
            if (is_wp_error($user)) {
                return self::unavailable();
            }
        }

        $token = wp_generate_password(40, false);
        $saved = $wpdb->insert($table, $request + [
            'token_hash' => self::hash($token),
            'user_id'    => (int) $user->ID,
            'email'      => $email,
            'created_at' => self::utc(),
            'expires_at' => self::utc(self::DAYS * DAY_IN_SECONDS),
        ]);
        if (!$saved) {
            self::delete_if_unused((int) $user->ID);
            return false;
        }
        return ['id' => (int) $wpdb->insert_id, 'user' => $user, 'token' => $token];
    }

    /**
     * Makes the ticket, as its owner and in the order of the portal's form
     * (Supportivo_Ajax::create_ticket()), without supportivo_before_ticket_create:
     * that hook refuses a client without hours, and a ticket from the chat
     * always opens (the team sees the mark instead).
     */
    protected static function open_ticket(WP_User $user, array $request, bool $test): array
    {
        $before   = get_current_user_id();
        $no_mail  = static function () {
            return true;
        };
        $no_hours = Supportivo_Support_Hours::required_to_open() && Supportivo_Support_Hours::get_balance_minutes((int) $user->ID) <= 0;
        $id       = 0;
        $message  = 0;

        wp_set_current_user((int) $user->ID);
        if ($test) {
            Supportivo_Email_Notifications::$muted = true;
            add_filter('pre_wp_mail', $no_mail, PHP_INT_MAX); // other plugins' emails about the ticket
        }
        try {
            Supportivo_Events::before_ticket_create();
            Supportivo_Events::$ticket_source = self::SOURCE;
            $id = (int) Supportivo_Tickets::create_ticket((int) $user->ID, $request['subject']);
            if ($id) {
                Supportivo_Tickets::set_meta($id, 'source', self::SOURCE);
                if ($request['conversation_url'] !== '') {
                    Supportivo_Tickets::set_meta($id, 'source_url', $request['conversation_url']);
                }
                if ($no_hours) {
                    Supportivo_Tickets::set_meta($id, 'source_no_hours', 1);
                }
                do_action('supportivo_new_ticket_saved', $id, 0, '');
                $message = (int) Supportivo_Messages::save_message($id, $request['message']);
            }
            if ($message) {
                do_action('supportivo_ticket_created', $id, (int) $user->ID, $message, self::SOURCE);
            } else {
                Supportivo_Tickets::discard($id);
                $id = 0;
            }
        } finally {
            Supportivo_Events::creation_ended();
            if ($test) {
                Supportivo_Email_Notifications::$muted = false;
                remove_filter('pre_wp_mail', $no_mail, PHP_INT_MAX);
            }
            wp_set_current_user($before);
        }
        return ['ticket_id' => $id, 'status' => 'open', 'needs_hours' => $no_hours];
    }

    /* ------------------------------------------------------------------
     * Who may not
     * ---------------------------------------------------------------- */

    /** Administrators, agents and accounts that can edit the site or the shop: they never become clients. */
    protected static function is_team(WP_User $user): bool
    {
        return Supportivo_Permissions::is_staff((int) $user->ID) || supportivo_role_refusal($user, 'client') !== '';
    }

    protected static function team_refusal(): WP_Error
    {
        return new WP_Error('staff_email', __('This email address belongs to the team of the site. Please sign in, or use another address.', 'supportivo-ticketing-helpdesk'));
    }

    protected static function rate_limited(): WP_Error
    {
        return new WP_Error('rate_limited', __('Too many requests. Please try again later.', 'supportivo-ticketing-helpdesk'));
    }

    protected static function unavailable(): WP_Error
    {
        return new WP_Error('disabled', __('Tickets cannot be opened from the chat right now.', 'supportivo-ticketing-helpdesk'));
    }

    /* ------------------------------------------------------------------
     * Limits
     * ---------------------------------------------------------------- */

    /** Requests an hour per address and per person, and requests that may wait per email address. */
    protected static function limits(): array
    {
        $default = ['per_ip' => 5, 'per_person' => 5, 'waiting' => 3];
        return array_map('intval', array_merge($default, array_intersect_key((array) apply_filters('supportivo_bridge_limits', $default), $default)));
    }

    /** Counts the request for the visitor's address and for the person. */
    protected static function limited(string $person): ?WP_Error
    {
        $limits = self::limits();
        if (self::hit('ip:' . self::network()) > $limits['per_ip'] || self::hit($person) > $limits['per_person']) {
            return self::rate_limited();
        }
        return null;
    }

    /**
     * One more in the current hour; returns the count. One SQL statement, so
     * parallel requests each count. No answer from the database: refused.
     */
    protected static function hit(string $who): int
    {
        global $wpdb;
        $table = self::limits_table();
        $now   = self::utc();
        $end   = self::utc(HOUR_IN_SECONDS);
        $ok    = $wpdb->query($wpdb->prepare(
            "INSERT INTO {$table} (bucket, hits, expires_at) VALUES (%s, LAST_INSERT_ID(1), %s)
             ON DUPLICATE KEY UPDATE hits = LAST_INSERT_ID(IF(expires_at <= %s, 1, hits + 1)), expires_at = IF(expires_at <= %s, %s, expires_at)",
            self::hash($who), $end, $now, $now, $end
        ));
        return $ok ? max(1, (int) $wpdb->get_var('SELECT LAST_INSERT_ID()')) : PHP_INT_MAX;
    }

    /**
     * The visitor's address for the limit: REMOTE_ADDR only, never a header a
     * visitor can write. IPv6 as its /64 network, IPv4 written as IPv6 as IPv4.
     */
    protected static function network(): string
    {
        $ip  = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        $bin = filter_var($ip, FILTER_VALIDATE_IP) ? (string) inet_pton($ip) : '';
        if (strlen($bin) === 16) {
            $bin = strpos($bin, "\0\0\0\0\0\0\0\0\0\0\xff\xff") === 0 ? substr($bin, 12) : substr($bin, 0, 8);
        }
        return bin2hex($bin);
    }

    protected static function hash(string $value): string
    {
        return hash_hmac('sha256', $value, wp_salt('auth') . 'supportivo_bridge');
    }

    protected static function utc(int $plus = 0): string
    {
        return gmdate('Y-m-d H:i:s', time() + $plus);
    }

    /* ------------------------------------------------------------------
     * The email
     * ---------------------------------------------------------------- */

    protected static function send(WP_User $user, string $token, string $subject): bool
    {
        $new  = (bool) get_user_meta($user->ID, self::META_NEW, true);
        $link = add_query_arg('token', $token, self::screen_url());
        return Supportivo_Email_Notifications::send_system($user->user_email, static function (string $locale) use ($new, $link, $subject) {
            return [
                /* translators: %s: site name */
                sprintf(__('Confirm your request at %s', 'supportivo-ticketing-helpdesk'), wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES)),
                self::email_body($new, $link, $subject, $locale),
            ];
        });
    }

    /** $new: the account was made for this request (the link then asks for a password). */
    public static function email_body(bool $new, string $link, string $subject, string $email_locale = ''): string
    {
        $p     = static function (string $html, string $style = '') {
            return '<p style="margin:0 0 16px 0;' . $style . '">' . $html . '</p>';
        };
        $intro = $new
            ? __('You asked for help in the chat of our site. To open your request, we made you an account in the client portal. Set a password to see it and follow our replies.', 'supportivo-ticketing-helpdesk')
            : __('Someone asked for help in the chat of our site with this email address. Click to open the request in your account.', 'supportivo-ticketing-helpdesk');
        $label = $new ? __('Your request:', 'supportivo-ticketing-helpdesk') : __('The request:', 'supportivo-ticketing-helpdesk');
        $button = $new ? __('Set password and confirm', 'supportivo-ticketing-helpdesk') : __('Confirm request', 'supportivo-ticketing-helpdesk');

        $content = $p(esc_html__('Hello,', 'supportivo-ticketing-helpdesk'))
            . $p(esc_html($intro))
            . '<table role="presentation" cellpadding="0" cellspacing="0" class="spv-email-btn" style="margin:0 0 20px 0;"><tr><td style="border-radius:6px; background-color:#0f172a;">'
            . '<a href="' . esc_url($link) . '" style="display:inline-block; padding:12px 24px; color:#ffffff; font-weight:bold; text-decoration:none; font-size:15px;">' . esc_html($button) . '</a></td></tr></table>'
            /* translators: %s: the subject of the request, shown in quotation marks */
            . $p('<strong>' . esc_html($label) . '</strong> ' . esc_html(sprintf(__('“%s”', 'supportivo-ticketing-helpdesk'), supportivo_shown_text($subject))), ' overflow-wrap:anywhere;')
            . $p(esc_html__('If you did not ask for this, ignore this email. The request is deleted in 7 days.', 'supportivo-ticketing-helpdesk'), ' color:#64748b; font-size:13px;');

        $site_name    = get_bloginfo('name');
        $email_footer = false; // only "Powered by": nobody has a ticket yet
        ob_start();
        include SUPPORTIVO_PATH . 'emails/layout.php';
        return (string) ob_get_clean();
    }

    /* ------------------------------------------------------------------
     * The link
     * ---------------------------------------------------------------- */

    protected static function screen_url(): string
    {
        return add_query_arg('action', self::ACTION, site_url('wp-login.php', 'login'));
    }

    /** The waiting request of a token, or null. */
    protected static function waiting(string $token): ?object
    {
        global $wpdb;
        if (!preg_match('/^[A-Za-z0-9]{40}$/', $token)) {
            return null;
        }
        $table = self::table();
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE token_hash = %s AND expires_at > %s", self::hash($token), self::utc())) ?: null;
    }

    /**
     * Opens the ticket of a token, once.
     *
     * @return array{result:string, ticket_id:int, user_id:int, new:bool} result: 'open', 'invalid' (unknown, used, expired
     *               or not allowed any more: all the same to the visitor) or 'failed' (the link still works)
     */
    public static function confirm(string $token): array
    {
        global $wpdb;
        $none = ['result' => 'invalid', 'ticket_id' => 0, 'user_id' => 0, 'new' => false];
        $row  = self::waiting($token);
        // Taken by one statement: of two clicks at once only one goes on.
        if (!$row || $wpdb->delete(self::table(), ['id' => (int) $row->id, 'token_hash' => $row->token_hash], ['%d', '%s']) !== 1) {
            return $none;
        }
        $user = get_userdata((int) $row->user_id);
        // The account may have changed since: another address, or now one of the team.
        if (!$user || strtolower($user->user_email) !== $row->email || self::is_team($user)) {
            return $none;
        }

        $new     = (bool) get_user_meta($user->ID, self::META_NEW, true);
        $granted = supportivo_grant_client_access($user->user_email, '', ['notify' => false]);
        $opened  = is_wp_error($granted) ? ['ticket_id' => 0] : self::open_ticket($user, [
            'subject'          => $row->subject,
            'message'          => $row->message,
            'conversation_url' => self::own_url($row->conversation_url),
        ], false);
        if (!$opened['ticket_id']) {
            $wpdb->insert(self::table(), (array) $row);
            if ($new) {
                update_user_meta($user->ID, self::META_NEW, time());
            }
            return ['result' => 'failed'] + $none;
        }
        self::account_used($user);
        return ['result' => 'open', 'ticket_id' => $opened['ticket_id'], 'user_id' => (int) $user->ID, 'new' => $new];
    }

    /**
     * wp-login.php?action=supportivo_request. Opening the link only shows a
     * button: mail scanners open links by themselves. It signs nobody in and
     * shows nothing of the request.
     */
    public static function screen(): void
    {
        // phpcs:disable WordPress.Security.NonceVerification -- the token of the email is the permission; whoever has it may confirm
        $post  = isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST';
        $token = $post ? ($_POST['token'] ?? '') : ($_GET['token'] ?? ''); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- next line
        $token = sanitize_text_field(supportivo_request_string(wp_unslash($token)));
        // phpcs:enable WordPress.Security.NonceVerification
        $title = __('Confirm your request', 'supportivo-ticketing-helpdesk');
        $gone  = __('This link does not work any more. It was already used, or 7 days have passed.', 'supportivo-ticketing-helpdesk');

        if (!$post) {
            $row = self::waiting($token);
            if (!$row) {
                self::render($title, $gone, true);
            }
            $text = get_user_meta((int) $row->user_id, self::META_NEW, true)
                ? __('Press the button to open your request. Then set a password for your account.', 'supportivo-ticketing-helpdesk')
                : __('Press the button to open your request.', 'supportivo-ticketing-helpdesk');
            self::render($title, $text, false, $token);
        }

        $done = self::confirm($token);
        if ($done['result'] === 'failed') {
            self::render($title, __('Your request could not be opened. Please try again.', 'supportivo-ticketing-helpdesk'), true, $token);
        }
        if ($done['result'] !== 'open') {
            self::render($title, $gone, true);
        }
        $user = get_userdata($done['user_id']);
        $key  = $done['new'] ? get_password_reset_key($user) : '';
        if (is_string($key) && $key !== '') {
            // WordPress' own "set your password" page, with its own key.
            wp_safe_redirect(site_url('wp-login.php?action=rp&key=' . $key . '&login=' . rawurlencode($user->user_login), 'login'));
            exit;
        }
        self::render(__('Your request is open', 'supportivo-ticketing-helpdesk'), __('Your request is open. Sign in to see it and follow our replies.', 'supportivo-ticketing-helpdesk'), false, '', supportivo_page_url('ticket', ['ticket_id' => $done['ticket_id']]));
    }

    protected static function render(string $title, string $text, bool $error, string $token = '', string $ticket_url = ''): void
    {
        // Its form would open this page again without the token.
        add_filter('login_display_language_dropdown', '__return_false');
        login_header($title, '', $error ? new WP_Error('supportivo_request', esc_html($text)) : null);
        ?>
        <style>
            #login form.spv-request-form p{margin:0 0 16px;font-size:14px;line-height:1.5}
            .spv-request-form .button-primary{width:100%;float:none;min-height:44px;font-size:16px;line-height:1.4;text-align:center;background:#0f172a;border-color:#0f172a;border-radius:6px;display:flex;align-items:center;justify-content:center}
            .spv-request-form .button-primary:hover,.spv-request-form .button-primary:focus{background:#1e293b;border-color:#1e293b}
            @media (max-width:600px){#login{width:auto;max-width:360px;padding:8% 16px 0}}
        </style>
        <?php if ($token !== '') : ?>
        <form class="spv-request-form" action="<?php echo esc_url(self::screen_url()); ?>" method="post">
            <?php if (!$error) : ?><p><?php echo esc_html($text); ?></p><?php endif; ?>
            <input type="hidden" name="token" value="<?php echo esc_attr($token); ?>">
            <button type="submit" class="button button-primary button-large"><?php esc_html_e('Confirm request', 'supportivo-ticketing-helpdesk'); ?></button>
        </form>
        <?php elseif ($ticket_url !== '') : ?>
        <form class="spv-request-form" action="<?php echo esc_url($ticket_url); ?>" method="get">
            <p><?php echo esc_html($text); ?></p>
            <a class="button button-primary button-large" href="<?php echo esc_url($ticket_url); ?>"><?php esc_html_e('View request', 'supportivo-ticketing-helpdesk'); ?></a>
        </form>
        <?php else : ?>
        <p id="nav"><a href="<?php echo esc_url(wp_login_url()); ?>"><?php esc_html_e('Sign in', 'supportivo-ticketing-helpdesk'); ?></a></p>
        <?php endif;
        login_footer();
        exit;
    }

    /* ------------------------------------------------------------------
     * Clean-up
     * ---------------------------------------------------------------- */

    public static function maybe_cleanup(): void
    {
        if ((int) get_option(self::OPT_CLEAN, 0) <= time() - HOUR_IN_SECONDS) {
            self::cleanup();
        }
    }

    /** Deletes the requests whose 7 days are over, with the accounts made only for them and never used. */
    public static function cleanup(): void
    {
        global $wpdb;
        if ((int) get_option(self::OPT_SCHEMA, 0) < self::SCHEMA) {
            return;
        }
        update_option(self::OPT_CLEAN, time());
        $table  = self::table();
        $limits = self::limits_table();
        $now    = self::utc();
        $users  = $wpdb->get_col($wpdb->prepare("SELECT DISTINCT user_id FROM {$table} WHERE expires_at <= %s", $now));
        $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE expires_at <= %s", $now));
        $wpdb->query($wpdb->prepare("DELETE FROM {$limits} WHERE expires_at <= %s", $now));
        // Also accounts whose request is gone in another way (erased, or the server stopped half way).
        $left = get_users([
            'fields'       => 'ID',
            'number'       => 100,
            'meta_key'     => self::META_NEW, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- at most once an hour
            'meta_value'   => time() - self::DAYS * DAY_IN_SECONDS, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- as above
            'meta_compare' => '<',
            'meta_type'    => 'UNSIGNED',
        ]);
        foreach (array_unique(array_map('intval', array_merge($users, $left))) as $id) {
            self::delete_if_unused($id);
        }
    }

    /** Only an account made here, that nobody used and nobody gave anything to. */
    protected static function delete_if_unused(int $user_id): void
    {
        global $wpdb;
        $user = get_userdata($user_id);
        if (!$user || !get_user_meta($user_id, self::META_NEW, true) || array_values($user->roles) !== [Supportivo_Clients::ROLE]
            || get_user_meta($user_id, 'session_tokens', true)) {
            return;
        }
        foreach ([self::table(), $wpdb->prefix . 'supportivo_tickets', $wpdb->prefix . 'supportivo_time_entries'] as $table) {
            if ($wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$table} WHERE user_id = %d LIMIT 1", $user_id))) {
                return;
            }
        }
        if ($wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$wpdb->posts} WHERE post_author = %d LIMIT 1", $user_id))
            || (function_exists('wc_get_orders') && wc_get_orders(['customer_id' => $user_id, 'limit' => 1, 'return' => 'ids']))) {
            return;
        }
        require_once ABSPATH . 'wp-admin/includes/user.php';
        wp_delete_user($user_id);
    }

    public static function on_login($login, $user = null): void
    {
        self::account_used($user instanceof WP_User ? $user : get_user_by('login', (string) $login));
    }

    /** @param WP_User|false $user */
    public static function account_used($user): void
    {
        if ($user instanceof WP_User) {
            delete_user_meta($user->ID, self::META_NEW);
        }
    }

    /** The account still waits for its first request to be confirmed: not a client of the site yet. */
    public static function is_waiting_account(int $user_id): bool
    {
        return (bool) get_user_meta($user_id, self::META_NEW, true);
    }

    public static function forget_user($user_id): void
    {
        global $wpdb;
        if ((int) get_option(self::OPT_SCHEMA, 0) >= self::SCHEMA) {
            $wpdb->delete(self::table(), ['user_id' => (int) $user_id], ['%d']);
        }
    }

    /* ------------------------------------------------------------------
     * Personal data
     * ---------------------------------------------------------------- */

    /** The waiting requests of an email address, for WordPress' export. */
    public static function requests_of(string $email): array
    {
        global $wpdb;
        $table = self::table();
        return (int) get_option(self::OPT_SCHEMA, 0) < self::SCHEMA ? [] : (array) $wpdb->get_results($wpdb->prepare("SELECT id, subject, message, created_at FROM {$table} WHERE email = %s ORDER BY id", strtolower($email)));
    }

    public static function erase_requests_of(string $email): int
    {
        global $wpdb;
        return (int) get_option(self::OPT_SCHEMA, 0) < self::SCHEMA ? 0 : (int) $wpdb->delete(self::table(), ['email' => strtolower($email)], ['%s']);
    }

    /* ------------------------------------------------------------------
     * What the team sees
     * ---------------------------------------------------------------- */

    /** An open ticket from the chat, of a client who had no hours: "Needs hours review". */
    public static function needs_hours_review($ticket): bool
    {
        return $ticket->status !== 'closed' && Supportivo_Support_Hours::enabled() && (bool) Supportivo_Tickets::get_meta((int) $ticket->id, 'source_no_hours', false);
    }

    /** What the "Source" box of a ticket shows, for the team only; null for no box. */
    public static function box($ticket, array $meta): ?array
    {
        if (($meta['source'] ?? '') !== self::SOURCE || !Supportivo_Tickets::can_view_all()) {
            return null;
        }
        return [
            'at'       => mysql2date(get_option('date_format') . ' ' . get_option('time_format'), $ticket->created_at),
            'url'      => self::own_url($meta['source_url'] ?? ''),
            'no_hours' => !empty($meta['source_no_hours']),
        ];
    }
}

/** The version of the bridge: raised when supportivo_create_ticket() changes for its callers. */
function supportivo_bridge_version(): int
{
    return Supportivo_Bridge::VERSION;
}

/**
 * Asks for a ticket in the name of the person of this request. For plugins on
 * the same site (Ushera), on the server only, after "init".
 *
 * @param array $args {
 *     @type string $subject          Required, one line, 255 characters at most.
 *     @type string $message          Required, plain text.
 *     @type string $email            Required when nobody is signed in, else ignored.
 *     @type string $name             Optional, for a new account.
 *     @type string $source           'ushera'.
 *     @type string $conversation_url Optional, a page of this same site. For the team only.
 *     @type bool   $test             No email is sent.
 * }
 * @return array|WP_Error ticket_id (int, 0 while waiting), status ('open' or 'pending_confirmation'), needs_hours (bool).
 *                        Errors: invalid_input, staff_email, rate_limited, disabled.
 */
function supportivo_create_ticket(array $args)
{
    return Supportivo_Bridge::request($args);
}
