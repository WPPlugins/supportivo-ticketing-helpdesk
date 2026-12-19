<?php
defined('ABSPATH') || exit;

/**
 * A request for a review on WordPress.org, in the free package only.
 *
 * Shown to administrators, on Supportivo's own admin pages, once the site
 * has had Supportivo for 14 days and has at least one ticket. Each
 * administrator can answer "Not now" (asked again in 30 days) or "Don't ask
 * again"; following the review link counts as an answer too. Never shown
 * when the Premium package is installed.
 *
 * The 14 days count from the first activation of 1.0.5 or later (a site
 * updated from an earlier version starts counting at the update).
 */
class Supportivo_Review_Request
{
    const OPTION_SINCE = 'supportivo_review_since';
    const META         = 'supportivo_review_request';
    const DAYS_AFTER   = 14;
    const SNOOZE_DAYS  = 30;
    const REVIEW_URL   = 'https://wordpress.org/support/plugin/supportivo-ticketing-helpdesk/reviews/#new-post';

    public static function init(): void
    {
        if (supportivo_has_pro_package()) {
            return;
        }
        add_action('admin_init', [__CLASS__, 'start_counting']);
        add_action('admin_notices', [__CLASS__, 'notice']);
        add_action('admin_post_supportivo_review_request', [__CLASS__, 'answer']);
    }

    /** The day the 14 days start (stored once). */
    public static function start_counting(): void
    {
        if (get_option(self::OPTION_SINCE, '') === '') {
            add_option(self::OPTION_SINCE, time(), '', false);
        }
    }

    /** Should this administrator be asked now? */
    public static function due(int $user_id, ?int $now = null): bool
    {
        $now = $now ?? time();
        if (supportivo_has_pro_package() || !user_can($user_id, 'manage_options')) {
            return false;
        }
        $since = (int) get_option(self::OPTION_SINCE, 0);
        if ($since <= 0 || $now - $since < self::DAYS_AFTER * DAY_IN_SECONDS) {
            return false;
        }
        $answer = get_user_meta($user_id, self::META, true);
        if ($answer === 'never') {
            return false;
        }
        if (is_numeric($answer) && (int) $answer > $now) {
            return false; // "Not now": asked again after 30 days
        }
        return self::has_ticket();
    }

    /** At least one ticket on this site. */
    public static function has_ticket(): bool
    {
        global $wpdb;
        $table = $wpdb->prefix . 'supportivo_tickets';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is an internal constant; one row at most
        return (bool) $wpdb->get_var("SELECT 1 FROM {$table} LIMIT 1");
    }

    /** On Supportivo's own admin pages only. */
    protected static function on_supportivo_screen(): bool
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        return $screen && strpos((string) $screen->id, 'supportivo') !== false;
    }

    public static function notice(): void
    {
        if (!self::on_supportivo_screen() || !self::due(get_current_user_id())) {
            return;
        }
        $link = function (string $do): string {
            return wp_nonce_url(add_query_arg(['action' => 'supportivo_review_request', 'do' => $do], admin_url('admin-post.php')), 'supportivo_review_request');
        };
        ?>
        <div class="notice notice-info supportivo-review-request">
            <p>
                <strong><?php esc_html_e('Is Supportivo helping you?', 'supportivo-ticketing-helpdesk'); ?></strong>
                <?php esc_html_e('If so, a short review on WordPress.org helps other people find it. It takes a minute.', 'supportivo-ticketing-helpdesk'); ?>
            </p>
            <p>
                <a class="button button-primary" href="<?php echo esc_url($link('review')); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Leave a review', 'supportivo-ticketing-helpdesk'); ?></a>
                <a class="button" href="<?php echo esc_url($link('later')); ?>"><?php esc_html_e('Not now', 'supportivo-ticketing-helpdesk'); ?></a>
                <a class="button-link" href="<?php echo esc_url($link('never')); ?>"><?php esc_html_e("Don't ask again", 'supportivo-ticketing-helpdesk'); ?></a>
            </p>
        </div>
        <?php
    }

    /** One administrator's answer. */
    public static function answer(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do this.', 'supportivo-ticketing-helpdesk'), '', ['response' => 403]);
        }
        check_admin_referer('supportivo_review_request');

        $do      = isset($_GET['do']) ? sanitize_key(wp_unslash($_GET['do'])) : '';
        $user_id = get_current_user_id();

        if ($do === 'later') {
            update_user_meta($user_id, self::META, time() + self::SNOOZE_DAYS * DAY_IN_SECONDS);
        } elseif ($do === 'never' || $do === 'review') {
            update_user_meta($user_id, self::META, 'never');
        }

        if ($do === 'review') {
            // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- a fixed WordPress.org address
            wp_redirect(self::REVIEW_URL);
            exit;
        }
        wp_safe_redirect(wp_get_referer() ?: admin_url('admin.php?page=supportivo-settings'));
        exit;
    }
}
