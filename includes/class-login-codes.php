<?php
defined('ABSPATH') || exit;

/**
 * Login codes by email for portal clients.
 *
 * Two settings, both off by default:
 *  - supportivo_login_code_enabled: a code sent by email at every client login.
 *  - supportivo_login_verify_email: a code sent once, at a client's first login,
 *    to confirm the email address.
 *
 * Only portal clients (supportivo_client, not staff and not administrators),
 * whatever login form they use, as long as it logs in through WordPress
 * (wp_signon / wp-login.php): once the password is right, the login is held
 * back, a 6-digit code is emailed, and the client types it on
 * wp-login.php?action=supportivo_code.
 *
 * The code is single-use, expires in 10 minutes, and is kept only as a hash.
 * 5 wrong codes (within a day, over all logins) end the attempt and hold the
 * account's logins for 15 minutes, then 1, 4 and 24 hours if it happens again.
 * A code can be sent again up to 2 times, a minute apart, and an account gets
 * at most 6 codes an hour until one is used. The screen is
 * reached only after a right password, through an httponly cookie, so it
 * tells nothing about other accounts.
 *
 * Lockout protection: the settings can be turned on only after the
 * administrator sent a test email and opened the link in it. The
 * administrator can also exempt one client (Users > Edit user).
 *
 * Logins that do not go through wp_login (application passwords, XML-RPC)
 * cannot ask for a code: they are closed to the clients that need one (a
 * code at every login, or a first-login email confirmation still to do;
 * staff, administrators and exempted clients keep them), so the emailed
 * code cannot be bypassed.
 */
class Supportivo_Login_Codes
{
    const OPT_CODE    = 'supportivo_login_code_enabled';
    const OPT_VERIFY  = 'supportivo_login_verify_email';
    const OPT_TEST    = 'supportivo_login_mail_test';
    const META_CHAL   = 'supportivo_login_challenge';
    const META_OFF    = 'supportivo_login_code_off';
    const META_OK     = 'supportivo_email_verified';
    const META_LOCK   = 'supportivo_login_locked_until';
    /** Wrong codes of the account, over all its logins and resends ("count:window start"). */
    const META_FAILS  = 'supportivo_login_code_fails';
    /** Codes sent to the account since the last right one ("count:window start"). */
    const META_SENDS  = 'supportivo_login_code_sends';
    /** Locks of the account since the last right code ("count:window start", a week). */
    const META_LOCKS  = 'supportivo_login_code_locks';
    const COOKIE      = 'spv_login_challenge';
    const TTL         = 600;
    const MAX_TRIES   = 5;
    const MAX_SENDS   = 3;
    const RESEND_WAIT = 60;
    /** How long each lock lasts: the first, the second, the third, every later one. */
    const LOCK_TIMES  = [900, 3600, 14400, 86400];
    /** Wrong codes are counted for this long. */
    const FAIL_WINDOW = 86400;
    /** Codes one account can be sent in SEND_WINDOW, over all its logins. */
    const ACCOUNT_SENDS = 6;
    const SEND_WINDOW   = 3600;

    /** Whether the code screen tells that the email could not be sent (no "We sent" line then). */
    protected static $mail_failed = false;

    /** The session token of the login being held back (from set_auth_cookie). */
    protected static $token = '';
    protected static $remember = false;
    protected static $finishing = false;

    public static function init(): void
    {
        add_action('set_auth_cookie', [__CLASS__, 'capture_cookie'], 10, 6);
        // First of all the login is held back, last the code is sent: other
        // code on wp_login may redirect and end the request in between, and
        // the person must then not be signed in with the password alone.
        add_action('wp_login', [__CLASS__, 'hold'], PHP_INT_MIN, 2);
        add_action('wp_login', [__CLASS__, 'on_login'], PHP_INT_MAX, 2);
        add_action('login_form_supportivo_code', [__CLASS__, 'screen']);
        add_action('admin_post_supportivo_login_mail_test', [__CLASS__, 'send_test']);
        add_action('admin_post_supportivo_login_mail_confirm', [__CLASS__, 'confirm_test']);
        // Opened where the administrator is not signed in: sign in, then back.
        add_action('admin_post_nopriv_supportivo_login_mail_confirm', 'auth_redirect');
        add_action('edit_user_profile', [__CLASS__, 'user_field']);
        add_action('edit_user_profile_update', [__CLASS__, 'save_user_field']);
        add_filter('wp_is_application_passwords_available_for_user', [__CLASS__, 'app_passwords_for_user'], 10, 2);
        add_filter('authenticate', [__CLASS__, 'xmlrpc_login'], PHP_INT_MAX, 1);
        add_action('profile_update', [__CLASS__, 'email_changed'], 10, 2);
    }

    /**
     * A new email address is not confirmed yet: "Confirm email at first
     * login" asks for it again (portal Profile, wp-admin or any other change).
     */
    public static function email_changed($user_id, $old_user_data): void
    {
        $user = get_userdata((int) $user_id);
        if ($user && is_object($old_user_data) && strtolower((string) $old_user_data->user_email) !== strtolower((string) $user->user_email)) {
            delete_user_meta((int) $user_id, self::META_OK);
        }
    }

    /* ------------------------------------------------------------------
     * Logins that cannot ask for a code
     * ---------------------------------------------------------------- */

    /**
     * Application passwords: closed to clients that need a code at every
     * login, and to clients that have not yet confirmed their email.
     */
    public static function app_passwords_for_user($available, $user)
    {
        if ($available && $user instanceof WP_User && self::purpose($user) !== '') {
            return false;
        }
        return $available;
    }

    /** XML-RPC: refused to the same clients (a code at every login, or an email not yet confirmed). */
    public static function xmlrpc_login($user)
    {
        if (!(defined('XMLRPC_REQUEST') && XMLRPC_REQUEST) || !($user instanceof WP_User)) {
            return $user;
        }
        $purpose = self::purpose($user);
        if ($purpose === '') {
            return $user;
        }
        self::event('login_blocked', (int) $user->ID, ['purpose' => $purpose, 'via' => 'xmlrpc']);
        return new WP_Error('supportivo_login_code_required', __('This account signs in with a code sent by email. Use the login page.', 'supportivo-ticketing-helpdesk'));
    }

    /* ------------------------------------------------------------------
     * Settings
     * ---------------------------------------------------------------- */

    public static function enabled(string $option): bool
    {
        return get_option($option, '0') === '1';
    }

    public static function test_confirmed(): bool
    {
        $test = get_option(self::OPT_TEST, []);
        return is_array($test) && !empty($test['ok']);
    }

    /** register_setting sanitizer: '1' only once the test email was confirmed. */
    public static function sanitize_setting($value): string
    {
        $on = ($value === '1' || $value === 1 || $value === true);
        if ($on && !self::test_confirmed()) {
            add_settings_error('supportivo_settings', 'supportivo_login_codes', __('Send a test email and open the link in it before turning on login codes.', 'supportivo-ticketing-helpdesk'));
            return '0';
        }
        return $on ? '1' : '0';
    }

    /** Settings > "Send test email". */
    public static function send_test(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do this.', 'supportivo-ticketing-helpdesk'), '', ['response' => 403]);
        }
        check_admin_referer('supportivo_login_mail_test');

        $user  = wp_get_current_user();
        $token = wp_generate_password(32, false);
        $link  = add_query_arg(['action' => 'supportivo_login_mail_confirm', 'token' => $token], admin_url('admin-post.php'));
        $test  = get_option(self::OPT_TEST, []);
        $test  = is_array($test) ? $test : [];
        $test['token'] = wp_hash($token);
        $test['sent']  = time();
        $test['to']    = (int) $user->ID;
        update_option(self::OPT_TEST, $test, false);

        $sent = self::mail($user->user_email, function () use ($link) {
            $subject = __('Test email: login codes', 'supportivo-ticketing-helpdesk');
            $content = '<p style="margin:0 0 16px 0;">' . esc_html__('This is a test email from Supportivo. If you are reading it, the site can send login codes by email.', 'supportivo-ticketing-helpdesk') . '</p>'
                . '<p style="margin:0 0 16px 0;">' . esc_html__('Open the link below to confirm that it arrived. Then you can turn on login codes in Settings.', 'supportivo-ticketing-helpdesk') . '</p>'
                . self::button($link, __('Confirm that the email arrived', 'supportivo-ticketing-helpdesk'));
            return [$subject, $content, __('You are receiving this email because a test email was sent from the Supportivo settings.', 'supportivo-ticketing-helpdesk')];
        });

        wp_safe_redirect(add_query_arg('spv_login_test', $sent ? 'sent' : 'failed', admin_url('admin.php?page=supportivo-settings&tab=security')) . '#spv-row-login-codes');
        exit;
    }

    /** The link in the test email. */
    public static function confirm_test(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do this.', 'supportivo-ticketing-helpdesk'), '', ['response' => 403]);
        }
        $token = isset($_GET['token']) ? sanitize_text_field(wp_unslash($_GET['token'])) : '';
        $test  = get_option(self::OPT_TEST, []);
        // Only the administrator it was sent to, within a day: opened by
        // somebody else it would not show that the email arrived.
        $ok    = is_array($test) && !empty($test['token']) && $token !== '' && hash_equals((string) $test['token'], wp_hash($token))
            && (int) ($test['to'] ?? 0) === get_current_user_id() && (int) ($test['sent'] ?? 0) > time() - DAY_IN_SECONDS;
        if ($ok) {
            $test['ok'] = time();
            unset($test['token']);
            update_option(self::OPT_TEST, $test, false);
        }
        wp_safe_redirect(add_query_arg('spv_login_test', $ok ? 'confirmed' : 'invalid', admin_url('admin.php?page=supportivo-settings&tab=security')) . '#spv-row-login-codes');
        exit;
    }

    /* ------------------------------------------------------------------
     * Who and why
     * ---------------------------------------------------------------- */

    /** '2fa', 'verify' or '' (no code needed). */
    public static function purpose(WP_User $user): string
    {
        if (!function_exists('supportivo_user_has_portal_access') || !supportivo_user_has_portal_access($user)) {
            return '';
        }
        // Administrators, staff and accounts with editing or management rights
        // (a Shop manager who is also a client) are never held by the client rules.
        if (supportivo_user_is_privileged($user) || Supportivo_Permissions::is_staff((int) $user->ID)) {
            return '';
        }
        if (get_user_meta($user->ID, self::META_OFF, true) === 'yes') {
            return '';
        }
        if (self::enabled(self::OPT_CODE)) {
            return '2fa';
        }
        if (self::enabled(self::OPT_VERIFY) && !get_user_meta($user->ID, self::META_OK, true)) {
            return 'verify';
        }
        return '';
    }

    /* ------------------------------------------------------------------
     * Login
     * ---------------------------------------------------------------- */

    public static function capture_cookie($cookie, $expire, $expiration, $user_id, $scheme, $token = ''): void
    {
        self::$token    = (string) $token;
        self::$remember = (int) $expire > 0;
    }

    /** The session and cookies of a login that needs a code end before any other code on wp_login runs. */
    public static function hold($user_login, $user = null): void
    {
        $user = $user instanceof WP_User ? $user : get_user_by('login', (string) $user_login);
        if (!self::$finishing && $user && self::purpose($user) !== '') {
            self::end_session((int) $user->ID);
        }
    }

    public static function on_login($user_login, $user = null): void
    {
        if (self::$finishing) {
            return;
        }
        $user = $user instanceof WP_User ? $user : get_user_by('login', (string) $user_login);
        if (!$user) {
            return;
        }
        $purpose = self::purpose($user);
        if ($purpose === '') {
            return;
        }

        // Hold the login back: no cookie, no session.
        self::end_session((int) $user->ID);

        $locked = (int) get_user_meta($user->ID, self::META_LOCK, true);
        if ($locked > time()) {
            self::event('login_blocked', (int) $user->ID, ['purpose' => $purpose]);
            self::to_screen('locked', $locked - time());
        }
        if ($locked) {
            // The lock is over: five new tries (the next lock is longer).
            delete_user_meta($user->ID, self::META_LOCK);
            delete_user_meta($user->ID, self::META_FAILS);
        }
        $wait = self::count_send((int) $user->ID);
        if ($wait > 0) {
            self::event('login_blocked', (int) $user->ID, ['purpose' => $purpose, 'via' => 'sends']);
            self::to_screen('sends', $wait);
        }

        $redirect = isset($_REQUEST['redirect_to']) ? wp_validate_redirect(esc_url_raw(wp_unslash($_REQUEST['redirect_to'])), '') : ''; // phpcs:ignore WordPress.Security.NonceVerification -- the login form's own field, checked by wp_validate_redirect
        // WooCommerce's login form (My account, checkout) goes back to its own address.
        // Not while WooCommerce is off: the same fields are then an ordinary sign-in.
        $wc = isset($_POST['woocommerce-login-nonce']) && function_exists('wc_get_raw_referer') && function_exists('wc_get_page_permalink'); // phpcs:ignore WordPress.Security.NonceVerification -- WooCommerce checked its nonce before signing in
        if ($wc) {
            $redirect = isset($_POST['redirect']) ? wp_validate_redirect(esc_url_raw(wp_unslash($_POST['redirect'])), '') : ''; // phpcs:ignore WordPress.Security.NonceVerification -- as above
            $redirect = $redirect !== '' ? $redirect : (string) (wc_get_raw_referer() ?: wc_get_page_permalink('myaccount'));
        }
        $token    = wp_generate_password(32, false);
        $challenge = [
            'wc'       => $wc,
            't'        => wp_hash($token),
            'purpose'  => $purpose,
            'remember' => self::$remember,
            'redirect' => $redirect,
            'tries'    => 0,
            'sends'    => 0,
        ];
        $sent = self::new_code((int) $user->ID, $challenge, $token);
        self::set_cookie((int) $user->ID . '.' . $token);
        // The screen says when the email could not be sent (a new one can be asked for there).
        self::to_screen($sent ? '' : 'mailfailed');
    }

    protected static function end_session(int $user_id): void
    {
        if (self::$token !== '') {
            WP_Session_Tokens::get_instance($user_id)->destroy(self::$token);
        }
        wp_clear_auth_cookie();
        wp_set_current_user(0);
    }

    /**
     * The code screen's address: always wp-login.php, where its action runs.
     * wp_login_url() may be a login page of the site's own, which has none.
     */
    protected static function screen_url(): string
    {
        return add_query_arg('action', 'supportivo_code', site_url('wp-login.php', 'login'));
    }

    /** "Too many wrong codes", with how long to wait. */
    protected static function locked_text(int $seconds): string
    {
        /* translators: %s: how long, e.g. "15 minutes" */
        return sprintf(__('Too many wrong codes. Please wait %s and sign in again.', 'supportivo-ticketing-helpdesk'), self::wait_text($seconds));
    }

    /** "Too many codes", with how long to wait. */
    protected static function sends_text(int $seconds, bool $can_type): string
    {
        if (!$can_type) {
            /* translators: %s: how long, e.g. "40 minutes" */
            return sprintf(__('Too many codes were sent to this account. Please wait %s and sign in again.', 'supportivo-ticketing-helpdesk'), self::wait_text($seconds));
        }
        /* translators: %s: how long, e.g. "40 minutes" */
        return sprintf(__('Too many codes were sent to this account. Use the newest one, or wait %s and sign in again.', 'supportivo-ticketing-helpdesk'), self::wait_text($seconds));
    }

    /** Rounded up to the minute, so that the wait is never told shorter than it is. */
    protected static function wait_text(int $seconds): string
    {
        $seconds = max(1, (int) ceil($seconds / 60)) * 60;
        if ($seconds > HOUR_IN_SECONDS) {
            $seconds = (int) ceil($seconds / HOUR_IN_SECONDS) * HOUR_IN_SECONDS;
        }
        return human_time_diff(0, $seconds);
    }

    protected static function to_screen(string $state, int $wait = 0): void
    {
        $url = add_query_arg(array_filter(['spv_state' => $state, 'spv_wait' => $wait]), self::screen_url());
        if (wp_doing_ajax()) {
            // The same words as the code screen it leads to.
            if ($state === 'locked') {
                $message = self::locked_text($wait);
            } elseif ($state === 'sends') {
                $message = self::sends_text($wait, self::open_code(self::current()));
            } elseif ($state === 'mailfailed') {
                $message = __('We could not send the email with your code. Please try "Send me a new code" in a minute, or contact the site if it keeps failing.', 'supportivo-ticketing-helpdesk');
            } else {
                $message = __('Check your email for a login code.', 'supportivo-ticketing-helpdesk');
            }
            wp_send_json(['success' => false, 'data' => ['redirect' => $url, 'message' => $message]]);
        }
        wp_safe_redirect($url);
        exit;
    }

    protected static function set_cookie(string $value): void
    {
        $secure = is_ssl();
        setcookie(self::COOKIE, $value, ['expires' => time() + self::TTL + 300, 'path' => COOKIEPATH, 'domain' => COOKIE_DOMAIN, 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax']);
        if (COOKIEPATH !== SITECOOKIEPATH) {
            setcookie(self::COOKIE, $value, ['expires' => time() + self::TTL + 300, 'path' => SITECOOKIEPATH, 'domain' => COOKIE_DOMAIN, 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax']);
        }
        $_COOKIE[self::COOKIE] = $value;
    }

    protected static function clear_cookie(): void
    {
        setcookie(self::COOKIE, '', ['expires' => time() - YEAR_IN_SECONDS, 'path' => COOKIEPATH, 'domain' => COOKIE_DOMAIN]);
        setcookie(self::COOKIE, '', ['expires' => time() - YEAR_IN_SECONDS, 'path' => SITECOOKIEPATH, 'domain' => COOKIE_DOMAIN]);
        unset($_COOKIE[self::COOKIE]);
    }

    /** [user, challenge, token] from the cookie, or null. */
    protected static function current(): ?array
    {
        $raw = isset($_COOKIE[self::COOKIE]) ? sanitize_text_field(wp_unslash($_COOKIE[self::COOKIE])) : '';
        if (!preg_match('/^(\d+)\.([A-Za-z0-9]{32})$/', $raw, $m)) {
            return null;
        }
        $user = get_userdata((int) $m[1]);
        $chal = $user ? get_user_meta($user->ID, self::META_CHAL, true) : null;
        if (!$user || !is_array($chal) || empty($chal['t']) || !hash_equals((string) $chal['t'], wp_hash($m[2]))) {
            return null;
        }
        return [$user, $chal, $m[2]];
    }

    /** Whether this browser's login has a code that can still be typed. */
    protected static function open_code(?array $cur): bool
    {
        return $cur && time() <= (int) $cur[1]['exp'] && (int) get_user_meta($cur[0]->ID, self::META_LOCK, true) <= time();
    }

    /** A fresh code: stored as a hash, emailed. */
    protected static function new_code(int $user_id, array $chal, string $token): bool
    {
        $code          = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $chal['c']     = self::code_hash($code, $token);
        $chal['exp']   = time() + self::TTL;
        $chal['tries'] = 0;
        $chal['sends'] = (int) ($chal['sends'] ?? 0) + 1;
        $chal['last']  = time();
        update_user_meta($user_id, self::META_CHAL, $chal);

        $user = get_userdata($user_id);
        $sent = self::mail($user->user_email, function () use ($code, $chal) {
            $site    = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
            /* translators: %s: site name */
            $subject = sprintf(__('Your login code for %s', 'supportivo-ticketing-helpdesk'), $site);
            $intro   = $chal['purpose'] === 'verify'
                ? __('Enter this code to confirm your email address and sign in to the support portal.', 'supportivo-ticketing-helpdesk')
                : __('Enter this code to sign in to the support portal.', 'supportivo-ticketing-helpdesk');
            $content = '<p style="margin:0 0 16px 0;">' . esc_html($intro) . '</p>'
                . '<p style="margin:0 0 16px 0; font-size:32px; line-height:1.2; font-weight:bold; letter-spacing:6px; color:#0f172a; font-family:Menlo, Consolas, monospace;">' . esc_html($code) . '</p>'
                . '<p style="margin:0 0 8px 0;">' . esc_html__('The code works once and expires in 10 minutes.', 'supportivo-ticketing-helpdesk') . '</p>'
                . '<p style="margin:0; color:#64748b; font-size:13px;">' . esc_html__('If you did not try to sign in, you can ignore this email. Someone may know your password: change it from your profile.', 'supportivo-ticketing-helpdesk') . '</p>';
            return [$subject, $content, __('You are receiving this email because someone signed in to your support portal account.', 'supportivo-ticketing-helpdesk')];
        });

        self::event('login_code_sent', $user_id, ['purpose' => $chal['purpose'], 'send' => $chal['sends'], 'mail' => $sent]);
        return $sent;
    }

    protected static function code_hash(string $code, string $token): string
    {
        return hash_hmac('sha256', $code, wp_salt('auth') . $token);
    }

    /* ------------------------------------------------------------------
     * The code screen (wp-login.php?action=supportivo_code)
     * ---------------------------------------------------------------- */

    public static function screen(): void
    {
        $state = isset($_GET['spv_state']) ? sanitize_key(wp_unslash($_GET['spv_state'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- a display state only
        $error = '';
        $info  = '';
        $cur   = self::current();

        if ($state === 'locked' || $state === 'sends') {
            $wait = isset($_GET['spv_wait']) ? min(DAY_IN_SECONDS, absint($_GET['spv_wait'])) : self::LOCK_TIMES[0]; // phpcs:ignore WordPress.Security.NonceVerification -- a number to display only
            // This browser may still have the login of the newest code open.
            $open = $state === 'sends' && self::open_code($cur);
            if (!$open || $_SERVER['REQUEST_METHOD'] !== 'POST') {
                self::render('', $state === 'locked' ? self::locked_text($wait) : self::sends_text($wait, $open), $open);
            }
        }
        $mail_failed = __('We could not send the email with your code. Please try "Send me a new code" in a minute, or contact the site if it keeps failing.', 'supportivo-ticketing-helpdesk');
        if ($state === 'mailfailed' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
            $error             = $mail_failed;
            self::$mail_failed = true;
        }
        if (!$cur) {
            self::render('', __('This login has ended. Please sign in again.', 'supportivo-ticketing-helpdesk'), false);
        }
        [$user, $chal, $token] = $cur;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            check_admin_referer('supportivo_login_code', 'spv_code_nonce');
            $do = isset($_POST['spv_do']) ? sanitize_key(wp_unslash($_POST['spv_do'])) : 'verify';

            $locked = (int) get_user_meta($user->ID, self::META_LOCK, true);
            if ($do === 'resend' && $locked > time()) {
                // Locked by wrong codes of another login: no new code either.
                self::refuse_locked($user, $chal, $locked - time());
            }
            if ($do === 'resend') {
                if ((int) $chal['sends'] >= self::MAX_SENDS) {
                    $error = __('No more codes can be sent for this login. Please sign in again later.', 'supportivo-ticketing-helpdesk');
                } elseif (time() - (int) $chal['last'] < self::RESEND_WAIT) {
                    $error = __('Please wait a minute before asking for a new code.', 'supportivo-ticketing-helpdesk');
                } elseif (($wait = self::count_send((int) $user->ID)) > 0) {
                    $error = self::sends_text($wait, time() <= (int) $chal['exp']);
                } else {
                    if (self::new_code((int) $user->ID, $chal, $token)) {
                        $info = __('We sent you a new code. Only the newest code works.', 'supportivo-ticketing-helpdesk');
                    } else {
                        $error             = $mail_failed;
                        self::$mail_failed = true;
                    }
                }
            } else {
                $code = isset($_POST['spv_code']) ? preg_replace('/\D/', '', sanitize_text_field(wp_unslash($_POST['spv_code']))) : '';
                if (time() > (int) $chal['exp']) {
                    $error = __('This code has expired. Ask for a new code.', 'supportivo-ticketing-helpdesk');
                    self::event('login_code_failed', (int) $user->ID, ['reason' => 'expired']);
                } elseif ($locked > time()) {
                    // Locked by wrong codes of another login of the same account.
                    self::refuse_locked($user, $chal, $locked - time());
                } elseif (($attempt = self::count_failure((int) $user->ID)) > self::MAX_TRIES) {
                    // Counted before the code is compared: parallel tries past
                    // the limit are refused unread (the 5th wrong one locks).
                    wp_cache_delete($user->ID, 'user_meta');
                    self::refuse_locked($user, $chal, self::lock_if_none((int) $user->ID));
                } elseif ($code !== '' && hash_equals((string) $chal['c'], self::code_hash($code, $token))) {
                    self::finish($user, $chal); // also clears the count
                } else {
                    $chal['tries'] = $attempt;
                    self::event('login_code_failed', (int) $user->ID, ['reason' => 'wrong', 'try' => $chal['tries']]);
                    if ($chal['tries'] >= self::MAX_TRIES) {
                        delete_user_meta($user->ID, self::META_CHAL);
                        $seconds = self::lock((int) $user->ID);
                        self::clear_cookie();
                        self::event('login_locked', (int) $user->ID, ['minutes' => (int) ($seconds / 60)]);
                        self::render('', self::locked_text($seconds), false);
                    }
                    update_user_meta($user->ID, self::META_CHAL, $chal);
                    $error = __('That code is not right. Please check it and try again.', 'supportivo-ticketing-helpdesk');
                }
            }
        }

        self::render($info, $error, true);
    }

    /**
     * One more code attempt for the account (counted before the code is
     * compared; a right code, or the end of a lock, clears it); returns the
     * count in the current day. A resend or a new login does not reset it.
     */
    protected static function count_failure(int $user_id): int
    {
        return self::count_up($user_id, self::META_FAILS, self::FAIL_WINDOW)[0];
    }

    /**
     * One more code to send to the account. 0 when it may be sent, else the
     * seconds until the account can have another one.
     */
    protected static function count_send(int $user_id): int
    {
        [$count, $start] = self::count_up($user_id, self::META_SENDS, self::SEND_WINDOW);
        return $count > self::ACCOUNT_SENDS ? max(1, $start + self::SEND_WINDOW - time()) : 0;
    }

    /** Locks the account's logins, each time for longer; returns the seconds. */
    protected static function lock(int $user_id): int
    {
        $n       = self::count_up($user_id, self::META_LOCKS, WEEK_IN_SECONDS)[0];
        $seconds = self::LOCK_TIMES[min($n, count(self::LOCK_TIMES)) - 1];
        update_user_meta($user_id, self::META_LOCK, time() + $seconds);
        return $seconds;
    }

    /**
     * The seconds left of the account's lock; the shortest one is written
     * only when there is none (the request that should have is gone), never
     * over a longer one that a parallel request just wrote.
     */
    protected static function lock_if_none(int $user_id): int
    {
        add_user_meta($user_id, self::META_LOCK, time() + self::LOCK_TIMES[0], true);
        $until = (int) get_user_meta($user_id, self::META_LOCK, true);
        return max(60, $until - time());
    }

    /** Ends this login because the account is locked. */
    protected static function refuse_locked(WP_User $user, array $chal, int $seconds): void
    {
        delete_user_meta($user->ID, self::META_CHAL);
        self::clear_cookie();
        self::event('login_blocked', (int) $user->ID, ['purpose' => (string) $chal['purpose']]);
        self::render('', self::locked_text($seconds), false);
    }

    /**
     * Adds one to a counter of the account kept as "count:window start"; a
     * window older than $window seconds starts again. The increment is one
     * SQL statement, so parallel requests each count.
     *
     * @return int[] [count, window start]
     */
    protected static function count_up(int $user_id, string $key, int $window): array
    {
        global $wpdb;
        $now = time();
        $wpdb->query($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- atomic counter
            "UPDATE {$wpdb->usermeta} SET meta_value = '0:%d' WHERE user_id = %d AND meta_key = %s AND CAST(SUBSTRING_INDEX(meta_value, ':', -1) AS UNSIGNED) < %d",
            $now, $user_id, $key, $now - $window
        ));
        add_user_meta($user_id, $key, '0:' . $now, true);
        $wpdb->query($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- atomic counter
            "UPDATE {$wpdb->usermeta} SET meta_value = CONCAT(CAST(SUBSTRING_INDEX(meta_value, ':', 1) AS UNSIGNED) + 1, ':', SUBSTRING_INDEX(meta_value, ':', -1)) WHERE user_id = %d AND meta_key = %s",
            $user_id, $key
        ));
        $value = (string) $wpdb->get_var($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read back past the cache
            "SELECT meta_value FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key = %s LIMIT 1",
            $user_id, $key
        ));
        wp_cache_delete($user_id, 'user_meta');
        $parts = explode(':', $value);
        return [(int) $parts[0], (int) ($parts[1] ?? $now)];
    }

    protected static function finish(WP_User $user, array $chal): void
    {
        delete_user_meta($user->ID, self::META_CHAL);
        delete_user_meta($user->ID, self::META_LOCK);
        delete_user_meta($user->ID, self::META_FAILS);
        delete_user_meta($user->ID, self::META_SENDS);
        delete_user_meta($user->ID, self::META_LOCKS);
        self::clear_cookie();
        if (!get_user_meta($user->ID, self::META_OK, true)) {
            update_user_meta($user->ID, self::META_OK, time());
            self::event('email_verified', (int) $user->ID, []);
        }
        self::$finishing = true;
        wp_set_auth_cookie($user->ID, !empty($chal['remember']));
        wp_set_current_user($user->ID);
        self::event('login_success', (int) $user->ID, ['purpose' => (string) $chal['purpose']]);

        $requested = (string) ($chal['redirect'] ?? '');
        if (!empty($chal['wc']) && function_exists('wc_get_page_permalink')) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter, as its login form applies it
            $redirect = (string) apply_filters('woocommerce_login_redirect', remove_query_arg(['wc_error', 'password-reset'], $requested), $user);
            wp_safe_redirect(wp_validate_redirect($redirect, wc_get_page_permalink('myaccount')));
            exit;
        }
        $redirect  = apply_filters('login_redirect', $requested !== '' ? $requested : admin_url(), $requested, $user);
        if ($redirect === admin_url() && !user_can($user, 'read')) {
            $redirect = home_url('/');
        }
        wp_safe_redirect($redirect);
        exit;
    }

    protected static function render(string $info, string $error, bool $form): void
    {
        $errors = new WP_Error();
        if ($error !== '') {
            $errors->add('supportivo_code', $error);
        }
        login_header(__('Login code', 'supportivo-ticketing-helpdesk'), '', $errors);
        if ($info !== '') {
            echo '<p class="message">' . esc_html($info) . '</p>';
        }
        ?>
        <style>
            .spv-code-form .spv-code-input{width:100%;font-size:28px;letter-spacing:8px;text-align:center;padding:10px 8px;font-family:Menlo,Consolas,monospace;box-sizing:border-box}
            .spv-code-form .button-primary{width:100%;float:none;min-height:44px;font-size:16px;margin-top:4px;background:#0f172a;border-color:#0f172a;border-radius:6px}
            .spv-code-form .button-primary:hover,.spv-code-form .button-primary:focus{background:#1e293b;border-color:#1e293b}
            .login form.spv-code-resend{margin-top:8px;padding:0;background:none;border:0;box-shadow:none;text-align:center}
            .spv-code-resend button{background:none;border:0;padding:8px;color:#0f172a;text-decoration:underline;cursor:pointer;font-size:14px;min-height:40px}
            .spv-code-help{margin:0 0 16px;font-size:14px;line-height:1.5}
            @media (max-width:600px){#login{width:auto;max-width:360px;padding:8% 16px 0}.spv-code-form .spv-code-input{font-size:26px}}
        </style>
        <?php if ($form) : ?>
        <form class="spv-code-form" name="spv-code-form" action="<?php echo esc_url(self::screen_url()); ?>" method="post" autocomplete="off">
            <?php if (!self::$mail_failed) : ?>
            <p class="spv-code-help"><?php esc_html_e('We sent a 6-digit code to your email address. Enter it below to sign in. The code expires in 10 minutes.', 'supportivo-ticketing-helpdesk'); ?></p>
            <?php endif; ?>
            <p>
                <label for="spv_code"><?php esc_html_e('Login code', 'supportivo-ticketing-helpdesk'); ?></label>
                <input type="text" name="spv_code" id="spv_code" class="input spv-code-input" inputmode="numeric" pattern="[0-9 ]*" autocomplete="one-time-code" maxlength="7" required autofocus>
            </p>
            <?php wp_nonce_field('supportivo_login_code', 'spv_code_nonce'); ?>
            <input type="hidden" name="spv_do" value="verify">
            <p class="submit"><button type="submit" class="button button-primary button-large"><?php esc_html_e('Sign in', 'supportivo-ticketing-helpdesk'); ?></button></p>
        </form>
        <form class="spv-code-resend" action="<?php echo esc_url(self::screen_url()); ?>" method="post">
            <?php wp_nonce_field('supportivo_login_code', 'spv_code_nonce'); ?>
            <input type="hidden" name="spv_do" value="resend">
            <button type="submit"><?php esc_html_e('Send me a new code', 'supportivo-ticketing-helpdesk'); ?></button>
        </form>
        <?php else : ?>
        <p id="nav"><a href="<?php echo esc_url(wp_login_url()); ?>"><?php esc_html_e('Sign in again', 'supportivo-ticketing-helpdesk'); ?></a></p>
        <?php endif;
        login_footer($form ? 'spv_code' : '');
        exit;
    }

    /* ------------------------------------------------------------------
     * Users > Edit user: exempt one client
     * ---------------------------------------------------------------- */

    public static function user_field($user): void
    {
        if (!($user instanceof WP_User) || !current_user_can('manage_options') || !supportivo_user_has_portal_access($user) || Supportivo_Permissions::is_staff((int) $user->ID)) {
            return;
        }
        $verified = (int) get_user_meta($user->ID, self::META_OK, true);
        ?>
        <h2><?php esc_html_e('Supportivo login codes', 'supportivo-ticketing-helpdesk'); ?></h2>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><?php esc_html_e('Login codes by email', 'supportivo-ticketing-helpdesk'); ?></th>
                <td>
                    <?php wp_nonce_field('supportivo_login_code_user', 'spv_login_code_user_nonce'); ?>
                    <label><input type="checkbox" name="spv_login_code_off" value="1" <?php checked(get_user_meta($user->ID, self::META_OFF, true), 'yes'); ?>> <?php esc_html_e('Do not ask this client for a login code', 'supportivo-ticketing-helpdesk'); ?></label>
                    <p class="description"><?php
                        echo esc_html($verified
                            /* translators: %s: date */
                            ? sprintf(__('Email address confirmed on %s.', 'supportivo-ticketing-helpdesk'), wp_date(get_option('date_format') . ' ' . get_option('time_format'), $verified))
                            : __('Email address not confirmed with a login code yet.', 'supportivo-ticketing-helpdesk'));
                    ?></p>
                </td>
            </tr>
        </table>
        <?php
    }

    public static function save_user_field($user_id): void
    {
        if (!current_user_can('manage_options') || !current_user_can('edit_user', $user_id) || !isset($_POST['spv_login_code_user_nonce'])) {
            return;
        }
        check_admin_referer('supportivo_login_code_user', 'spv_login_code_user_nonce');
        if (!empty($_POST['spv_login_code_off'])) {
            update_user_meta($user_id, self::META_OFF, 'yes');
        } else {
            delete_user_meta($user_id, self::META_OFF);
        }
    }

    /* ------------------------------------------------------------------
     * Helpers
     * ---------------------------------------------------------------- */

    protected static function event(string $type, int $user_id, array $data): void
    {
        if (class_exists('Supportivo_Events')) {
            Supportivo_Events::record($type, ['client_id' => $user_id, 'actor_id' => $user_id], $data);
        }
    }

    protected static function button(string $url, string $label): string
    {
        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td style="border-radius:6px; background-color:#0f172a; text-align:center;">'
            . '<a href="' . esc_url($url) . '" style="display:block; padding:14px 20px; color:#ffffff; font-weight:bold; text-decoration:none; font-size:15px;">' . esc_html($label) . '</a>'
            . '</td></tr></table>';
    }

    /** An email in the Supportivo layout (site name on top, "Powered by Supportivo" below). */
    protected static function mail(string $to, callable $build): bool
    {
        return Supportivo_Email_Notifications::send_system($to, function (string $email_locale) use ($build) {
            [$subject, $content, $email_footer] = $build();
            $site_name = get_bloginfo('name');
            ob_start();
            include SUPPORTIVO_PATH . 'emails/layout.php';
            return [$subject, (string) ob_get_clean()];
        });
    }
}
