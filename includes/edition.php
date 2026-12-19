<?php
defined('ABSPATH') || exit;

/**
 * The single place that decides which edition is running.
 *
 * The premium package ships a pro/ folder and the free package does not.
 * The pro/ folder decides through the supportivo_premium_active filter
 * whether its features are switched on.
 */

// Every "Upgrade to PRO" link of the free edition goes here.
define('SUPPORTIVO_UPGRADE_URL', 'https://getsupportivo.com/pricing');

/*
 * Public page where a 30-day trial starts. {plan} becomes the plan slug;
 * ?lang=el|en (the admin's language) is added. The only place this address
 * is set: define SUPPORTIVO_TRIAL_URL in wp-config.php to use another one,
 * or use the supportivo_trial_url filter.
 */
if (!defined('SUPPORTIVO_TRIAL_URL')) {
    define('SUPPORTIVO_TRIAL_URL', 'https://account.codiji.com/trial/supportivo/{plan}');
}

function supportivo_has_pro_package(): bool
{
    static $has_pro = null;

    if ($has_pro === null) {
        $has_pro = is_readable(SUPPORTIVO_PATH . 'pro/bootstrap.php');
    }

    return $has_pro;
}

/**
 * True when the premium package is installed and its features are switched on.
 */
function supportivo_is_pro(): bool
{
    return supportivo_has_pro_package() && (bool) apply_filters('supportivo_premium_active', false);
}

/**
 * A text that the premium package words differently (premium filters
 * supportivo_edition_text from pro/). The free code holds only the free
 * wording, so the free package describes only what it has.
 *
 * @param string $key       Which text: settings_hours_desc, setup_notice, wizard_hours_desc, module_hours_desc.
 * @param string $free_text The free edition's text, already translated.
 */
function supportivo_edition_text(string $key, string $free_text): string
{
    return (string) apply_filters('supportivo_edition_text', $free_text, $key);
}

function supportivo_upgrade_url(): string
{
    return (string) apply_filters('supportivo_upgrade_url', SUPPORTIVO_UPGRADE_URL);
}

/**
 * Address of the trial page for a plan (starter, professional, agency). A
 * plain link: the plugin itself sends nothing anywhere.
 */
function supportivo_trial_url(string $plan = 'starter'): string
{
    $plan = sanitize_key($plan);
    $url  = str_replace('{plan}', $plan !== '' ? $plan : 'starter', (string) SUPPORTIVO_TRIAL_URL);
    $url  = add_query_arg('lang', supportivo_admin_lang(), $url);

    return (string) apply_filters('supportivo_trial_url', $url, $plan);
}

/** The admin's language for links to Codiji pages: el or en. */
function supportivo_admin_lang(): string
{
    $locale = function_exists('get_user_locale') ? (string) get_user_locale() : (string) get_locale();

    return strpos($locale, 'el') === 0 ? 'el' : 'en';
}

/**
 * Print a settings control supplied by pro/, or the upgrade link when absent.
 */
function supportivo_render_pro_field(string $key): void
{
    if (has_action("supportivo_settings_field_{$key}")) {
        do_action("supportivo_settings_field_{$key}");
        return;
    }

    printf(
        '<a href="%s" class="spv-upgrade-btn" target="_blank">%s</a>',
        esc_url(supportivo_upgrade_url()),
        esc_html__('Upgrade to PRO', 'supportivo-ticketing-helpdesk')
    );
}

/**
 * One "Upgrade to PRO" banner for a Settings section, shown on small screens
 * instead of a link on every PRO row (assets/css/admin/mobile.css). Printed
 * only when one of the section's PRO fields is not supplied by Premium.
 */
function supportivo_render_pro_banner(array $keys): void
{
    foreach ($keys as $key) {
        if (!has_action("supportivo_settings_field_{$key}")) {
            printf(
                '<div class="spv-pro-banner"><span>%s</span><a href="%s" target="_blank" rel="noopener noreferrer">%s</a></div>',
                esc_html__('Options marked PRO are in Premium.', 'supportivo-ticketing-helpdesk'),
                esc_url(supportivo_upgrade_url()),
                esc_html__('Upgrade to PRO', 'supportivo-ticketing-helpdesk')
            );
            return;
        }
    }
}

function supportivo_load_pro(): void
{
    if (!supportivo_has_pro_package()) {
        add_action('admin_init', 'supportivo_remember_free_edition');
        return;
    }

    require_once SUPPORTIVO_PATH . 'pro/bootstrap.php';
}

/**
 * Lets a later move to premium know this site ran the free edition.
 */
function supportivo_remember_free_edition(): void
{
    if (get_option('supportivo_last_edition') !== 'free') {
        update_option('supportivo_last_edition', 'free');
    }
}

/**
 * A request value as a string: an array or other non-string (a crafted
 * "field[]=x") counts as empty instead of raising "Array to string conversion".
 *
 * @param mixed $value An already unslashed request value.
 */
function supportivo_request_string($value): string
{
    return is_string($value) ? $value : '';
}

/**
 * Text a person typed in a ticket (title, message, field), kept as typed.
 * WordPress' own sanitize_text_field() deletes every %xx, which breaks links
 * with Greek letters or spaces, and code that looks like a tag. Here each "<"
 * is stored as "&lt;", so the text holds no HTML; it is shown with esc_html().
 *
 * @param mixed $value    An already unslashed request value.
 * @param bool  $one_line A title or a one-line field.
 */
function supportivo_ticket_text($value, bool $one_line = false): string
{
    $text = wp_check_invalid_utf8(is_scalar($value) ? (string) $value : '');
    $text = str_replace('<', '&lt;', $text);
    $text = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text);
    if ($one_line) {
        $text = (string) preg_replace('/[\r\n\t ]+/', ' ', $text);
    }
    return trim($text);
}

/**
 * A stored ticket text (supportivo_ticket_text()) for esc_html(), which leaves
 * an entity such as "&copy;" as it is: here its "&" is written out, so that
 * what the person typed is shown, not the sign it stands for.
 */
function supportivo_shown_text($text): string
{
    return str_replace('&', '&amp;', str_replace('&lt;', '<', (string) $text));
}

/**
 * The URL of a portal page (ticket, tickets, files, dashboard, support-hours,
 * profile, support-hours-packages): the page the installer stored, whose slug
 * may differ (renamed, translated, ticket-2), else the default path.
 */
function supportivo_page_url(string $key, array $args = []): string
{
    $page_id = (int) get_option('supportivo_page_' . str_replace('-', '_', $key), 0);
    $url     = $page_id ? (string) get_permalink($page_id) : '';
    if ($url === '') {
        $url = site_url('/' . $key . '/');
    }
    return $args ? add_query_arg($args, $url) : $url;
}

/** Is the portal's profile page on (Settings, setup wizard)? */
function supportivo_profile_enabled(): bool
{
    return get_option('supportivo_profile_enabled', 'yes') !== 'no';
}

/**
 * Hidden fields for the query arguments of a GET form's action URL. A
 * browser drops the action's own query string on submit, so with Plain
 * permalinks (?page_id=N) the search and filters would leave the page.
 */
function supportivo_form_query_fields(string $url): void
{
    $query = (string) wp_parse_url($url, PHP_URL_QUERY);
    if ($query === '') {
        return;
    }
    wp_parse_str($query, $args);
    foreach ($args as $name => $value) {
        if (is_scalar($value)) {
            echo '<input type="hidden" name="' . esc_attr((string) $name) . '" value="' . esc_attr((string) $value) . '">';
        }
    }
}
