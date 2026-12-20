<?php
defined('ABSPATH') || exit;

if (!current_user_can('manage_options')) {
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static string, no dynamic input
    wp_die(__('You do not have permission to access this page.', 'supportivo-ticketing-helpdesk'), '', ['response' => 403]);
}

/*
 * Settings, in tabs. Each tab is its own form; the tabs of one option group
 * send the list of options they show (spv_fields[]) and only those are saved
 * (Supportivo_Settings::only_this_tab()). Option names and values are the
 * same as before.
 */

$spv_tabs = [
    'general'  => __('General', 'supportivo-ticketing-helpdesk'),
    'tickets'  => __('Tickets and files', 'supportivo-ticketing-helpdesk'),
    'hours'    => __('Support hours', 'supportivo-ticketing-helpdesk'),
    'email'    => __('Email', 'supportivo-ticketing-helpdesk'),
    'security' => __('Login security', 'supportivo-ticketing-helpdesk'),
    'data'     => __('Data and privacy', 'supportivo-ticketing-helpdesk'),
    'advanced' => __('Advanced', 'supportivo-ticketing-helpdesk'),
];
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which tab to show
$spv_tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'general';
if (!isset($spv_tabs[$spv_tab])) {
    $spv_tab = 'general';
}
$spv_base = admin_url('admin.php?page=supportivo-settings');

// The switch and the settings row are the shared ones (Supportivo_Admin_UI).
$spv_switch = [Supportivo_Admin_UI::class, 'toggle'];
$spv_row    = [Supportivo_Admin_UI::class, 'row'];

/** The control of a Premium field: Premium's own, or a PRO link in the free edition. */
$spv_pro_control = function (string $key): string {
    if (!has_action("supportivo_settings_field_{$key}")) {
        return ''; // free edition: the PRO badge on the row and one banner per tab
    }
    ob_start();
    supportivo_render_pro_field($key);
    return (string) ob_get_clean();
};

/** One PRO banner per tab, when the tab has a field Premium does not supply. */
$spv_pro_banner = function (array $keys) {
    foreach ($keys as $key) {
        if (!has_action("supportivo_settings_field_{$key}")) {
            ?>
            <div class="spv-ui-pro">
                <div class="spv-ui-pro__text"><strong><?php esc_html_e('Options marked PRO are in Premium.', 'supportivo-ticketing-helpdesk'); ?></strong></div>
                <a class="spv-btn" href="<?php echo esc_url(supportivo_upgrade_url()); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Upgrade to PRO', 'supportivo-ticketing-helpdesk'); ?></a>
            </div>
            <?php
            return;
        }
    }
};

/** Opens a tab's form. $fields: the options it saves. */
$spv_open = function (string $tab, string $group, array $fields, string $title, string $desc) use ($spv_tab, $spv_base) {
    ?>
    <section class="spv-ui-panel" id="spv-tab-<?php echo esc_attr($tab); ?>" data-spv-tab="<?php echo esc_attr($tab); ?>"<?php echo $tab === $spv_tab ? '' : ' hidden'; ?> aria-labelledby="spv-tab-title-<?php echo esc_attr($tab); ?>">
    <form method="post" action="options.php" class="spv-ui-card" data-spv-form>
        <?php settings_fields($group); ?>
        <input type="hidden" name="_wp_http_referer" value="<?php echo esc_attr(wp_make_link_relative(add_query_arg('tab', $tab, $spv_base))); ?>">
        <?php foreach ($fields as $field) : ?>
            <input type="hidden" name="spv_fields[]" value="<?php echo esc_attr($field); ?>">
        <?php endforeach; ?>
        <div class="spv-ui-card__head">
            <div>
                <h2 class="spv-ui-card__title" id="spv-tab-title-<?php echo esc_attr($tab); ?>"><?php echo esc_html($title); ?></h2>
                <?php if ($desc !== '') : ?><p class="spv-ui-card__desc"><?php echo esc_html($desc); ?></p><?php endif; ?>
            </div>
        </div>
        <div class="spv-ui-card__body">
    <?php
};
$spv_close = function (bool $save = true) {
    ?>
        </div>
        <?php if ($save) : ?>
        <div class="spv-ui-card__foot spv-ui-savebar">
            <button type="submit" class="spv-btn"><?php esc_html_e('Save changes', 'supportivo-ticketing-helpdesk'); ?></button>
            <span class="spv-ui-savebar__dirty" data-spv-dirty hidden><?php esc_html_e('You have unsaved changes.', 'supportivo-ticketing-helpdesk'); ?></span>
        </div>
        <?php endif; ?>
    </form>
    </section>
    <?php
};

// Login codes (Login security tab).
$spv_login_test  = get_option(Supportivo_Login_Codes::OPT_TEST, []);
$spv_login_ready = Supportivo_Login_Codes::test_confirmed();
$spv_login_state = isset($_GET['spv_login_test']) ? sanitize_key(wp_unslash($_GET['spv_login_test'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- a display state only
$spv_login_notes = [
    'sent'      => __('Test email sent. Open the link in it to confirm that it arrived.', 'supportivo-ticketing-helpdesk'),
    'failed'    => __('The test email could not be sent. Check the site\'s email settings and try again.', 'supportivo-ticketing-helpdesk'),
    'confirmed' => __('The test email arrived. You can now turn on login codes.', 'supportivo-ticketing-helpdesk'),
    'invalid'   => __('This confirmation link is not valid any more. Send a new test email.', 'supportivo-ticketing-helpdesk'),
];
$spv_login_switch = function (string $option) use ($spv_switch, $spv_login_ready) {
    $on = get_option($option, '0') === '1';
    // Until the test email is confirmed the switch is locked and the stored value is kept.
    return $spv_switch($option, $on, ['hidden' => $spv_login_ready ? '0' : ($on ? '1' : '0'), 'disabled' => !$spv_login_ready]);
};

// Rows per tab, for the counts in the side navigation.
$spv_counts = [
    'general'  => 5,
    'tickets'  => 7,
    // Rows added by the Premium code (subscription settings) are counted too.
    'hours'    => 5 + max(0, (int) apply_filters('supportivo_settings_hours_extra_rows', 0)),
    'email'    => 3,
    'security' => 3,
    'data'     => 1,
    'advanced' => 3,
];

$spv_actions = '';
if (!supportivo_is_pro()) {
    $spv_actions .= '<a href="' . esc_url(supportivo_trial_url()) . '" class="spv-btn spv-btn-secondary spv-trial-btn" target="_blank" rel="noopener noreferrer">'
        . esc_html__('Start 30-day trial', 'supportivo-ticketing-helpdesk')
        . '<span class="screen-reader-text"> ' . esc_html__('(opens in a new tab)', 'supportivo-ticketing-helpdesk') . '</span></a>';
}
?>
<div id="spv-settings-wrap" class="spv-ui">

    <?php
    Supportivo_Admin_UI::header([
        'title'    => __('Settings', 'supportivo-ticketing-helpdesk'),
        'subtitle' => __('Configure your Supportivo portal', 'supportivo-ticketing-helpdesk'),
        'actions'  => $spv_actions,
    ]);
    settings_errors();
    if (isset($spv_login_notes[$spv_login_state])) {
        Supportivo_Admin_UI::notice(in_array($spv_login_state, ['failed', 'invalid'], true) ? 'error' : 'success', $spv_login_notes[$spv_login_state]);
    }
    ?>

    <div class="spv-ui-body spv-ui-split">
        <div class="spv-ui-side">
            <div class="spv-ui-search" role="search">
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                <label class="screen-reader-text" for="spv-settings-search"><?php esc_html_e('Search settings', 'supportivo-ticketing-helpdesk'); ?></label>
                <input type="search" id="spv-settings-search" placeholder="<?php esc_attr_e('Search settings…', 'supportivo-ticketing-helpdesk'); ?>" autocomplete="off" aria-controls="spv-settings-results">
                <div class="spv-ui-search__results" id="spv-settings-results" hidden></div>
            </div>
            <nav class="spv-ui-snav" aria-label="<?php esc_attr_e('Settings sections', 'supportivo-ticketing-helpdesk'); ?>">
            <?php foreach ($spv_tabs as $spv_key => $spv_name) : ?>
                <a href="<?php echo esc_url(add_query_arg('tab', $spv_key, $spv_base)); ?>" data-spv-tab-link="<?php echo esc_attr($spv_key); ?>" class="<?php echo $spv_key === $spv_tab ? 'is-current' : ''; ?>"<?php echo $spv_key === $spv_tab ? ' aria-current="page"' : ''; ?>>
                    <span><?php echo esc_html($spv_name); ?></span>
                    <span class="spv-ui-snav__count"><?php echo esc_html(number_format_i18n($spv_counts[$spv_key])); ?></span>
                </a>
            <?php endforeach; ?>
            </nav>
        </div>

        <div class="spv-ui-panels">

            <?php /* ── General ── */ ?>
            <?php $spv_open('general', 'supportivo_settings_general', ['supportivo_ui_enabled', 'supportivo_profile_enabled', 'supportivo_staff_enabled', 'supportivo_settings'], $spv_tabs['general'], __('Look of the portal, profile page and staff.', 'supportivo-ticketing-helpdesk')); ?>
                <?php $spv_pro_banner(['staff_enabled']); ?>
                <?php
                $spv_row('ui', __('Enable Default UI', 'supportivo-ticketing-helpdesk'), [__('Show the built-in plugin styling. Disable if you are using a custom theme.', 'supportivo-ticketing-helpdesk')], $spv_switch('supportivo_ui_enabled', (string) get_option('supportivo_ui_enabled', '1') === '1'), ['switch' => true, 'label_id' => 'supportivo_ui_enabled']);
                $spv_row('profile', __('Profile Page', 'supportivo-ticketing-helpdesk'), [__('Allow clients to view and edit their profile from the portal.', 'supportivo-ticketing-helpdesk')], $spv_switch('supportivo_profile_enabled', get_option('supportivo_profile_enabled', 'yes') === 'yes'), ['switch' => true, 'label_id' => 'supportivo_profile_enabled']);
                $spv_row('staff', __('Staff Management', 'supportivo-ticketing-helpdesk'), [__('Enable the Staff page to manage support agents, import and export staff.', 'supportivo-ticketing-helpdesk')], $spv_pro_control('staff_enabled'), ['switch' => true, 'pro' => !supportivo_is_pro(), 'label_id' => 'supportivo_staff_enabled']);
                $spv_row('max-width', __('Frontend Max Width', 'supportivo-ticketing-helpdesk'), [__('Portal page container width. Default: 1280px.', 'supportivo-ticketing-helpdesk')],
                    '<input type="number" class="spv-ui-input--xs" id="spv-max-width" min="900" max="1920" step="10" required name="supportivo_settings[max_width]" value="' . esc_attr(Supportivo_Settings::get('max_width')) . '" aria-labelledby="spv-l-max-width"> <span class="spv-ui-unit">px</span>');
                $spv_row('wizard', __('Setup Wizard', 'supportivo-ticketing-helpdesk'), [__('Run the setup steps again. Your existing tickets, templates and categories are not deleted: the wizard only adds to them.', 'supportivo-ticketing-helpdesk')],
                    '<a class="spv-btn spv-btn-secondary" href="' . esc_url(admin_url('admin.php?page=supportivo-setup&force=1')) . '" onclick="return confirm(\'' . esc_js(__('Re-run the Setup Wizard? Your existing tickets, templates and categories will not be deleted — the wizard only adds to them.', 'supportivo-ticketing-helpdesk')) . '\');">' . esc_html__('Re-run Setup Wizard', 'supportivo-ticketing-helpdesk') . '</a>');
                ?>
            <?php $spv_close(); ?>

            <?php /* ── Tickets and files ── */ ?>
            <?php $spv_open('tickets', 'supportivo_settings_general', ['supportivo_autoclose_days', 'supportivo_settings', 'supportivo_files_enabled', 'supportivo_files_max_size_mb', 'supportivo_files_allowed_exts'], $spv_tabs['tickets'], __('Closing inactive tickets, list sizes and file uploads.', 'supportivo-ticketing-helpdesk')); ?>
                <?php
                $spv_row('autoclose', __('Auto-close Inactive Tickets', 'supportivo-ticketing-helpdesk'), [__('Tickets with no activity for this many days are closed automatically. The minimum is 1 day: 0 or an empty field does not turn it off. If you do not want tickets to close, set a large number, for example 3650.', 'supportivo-ticketing-helpdesk')],
                    '<input type="number" class="spv-ui-input--xs" min="1" required name="supportivo_autoclose_days" value="' . esc_attr(get_option('supportivo_autoclose_days', 14)) . '" aria-labelledby="spv-l-autoclose"> <span class="spv-ui-unit">' . esc_html__('days', 'supportivo-ticketing-helpdesk') . '</span>');
                $spv_row('tickets-per-page', __('Tickets per Page', 'supportivo-ticketing-helpdesk'), [],
                    '<input type="number" class="spv-ui-input--xs" min="1" max="200" required name="supportivo_settings[tickets_per_page]" value="' . esc_attr(Supportivo_Settings::get('tickets_per_page')) . '" aria-labelledby="spv-l-tickets-per-page">');
                $spv_row('messages-per-page', __('Messages per Page', 'supportivo-ticketing-helpdesk'), [],
                    '<input type="number" class="spv-ui-input--xs" min="1" max="200" required name="supportivo_settings[messages_per_page]" value="' . esc_attr(Supportivo_Settings::get('messages_per_page')) . '" aria-labelledby="spv-l-messages-per-page">');
                $spv_row('files', __('Enable File Uploads', 'supportivo-ticketing-helpdesk'), [__('Allow users to attach files to tickets and in the dashboard.', 'supportivo-ticketing-helpdesk')], $spv_switch('supportivo_files_enabled', (string) get_option('supportivo_files_enabled') === '1'), ['switch' => true, 'label_id' => 'supportivo_files_enabled']);
                $spv_row('max-size', __('Max File Size', 'supportivo-ticketing-helpdesk'), [__('Maximum upload size per file.', 'supportivo-ticketing-helpdesk')],
                    '<input type="number" class="spv-ui-input--xs" min="1" max="' . max(200, (int) get_option('supportivo_files_max_size_mb', 20)) . '" required name="supportivo_files_max_size_mb" value="' . esc_attr(get_option('supportivo_files_max_size_mb', 20)) . '" aria-labelledby="spv-l-max-size"> <span class="spv-ui-unit">MB</span>');
                $spv_row('exts', __('Allowed File Types', 'supportivo-ticketing-helpdesk'), [__('Comma-separated extensions, e.g. png,jpg,pdf,zip', 'supportivo-ticketing-helpdesk')],
                    '<input type="text" class="spv-ui-input--md" name="supportivo_files_allowed_exts" value="' . esc_attr(get_option('supportivo_files_allowed_exts', 'png,jpg,jpeg,pdf,zip')) . '" aria-labelledby="spv-l-exts">', ['label_id' => 'exts']);
                $spv_row('files-per-page', __('Files per Page', 'supportivo-ticketing-helpdesk'), [],
                    '<input type="number" class="spv-ui-input--xs" min="1" max="200" required name="supportivo_settings[files_per_page]" value="' . esc_attr(Supportivo_Settings::get('files_per_page')) . '" aria-labelledby="spv-l-files-per-page">');
                ?>
            <?php $spv_close(); ?>

            <?php /* ── Support hours (with WooCommerce packages and subscriptions) ── */ ?>
            <?php $spv_open('hours', 'supportivo_support_hours', ['supportivo_hours_enabled', 'supportivo_hours_required', 'supportivo_hours_expiration', 'supportivo_hours_expire_months', 'supportivo_woocommerce_enabled', 'supportivo_sub_trial_hours', 'supportivo_sub_end_behavior'], $spv_tabs['hours'], supportivo_edition_text('settings_hours_desc', __('Time-based retainer settings', 'supportivo-ticketing-helpdesk'))); ?>
                <?php $spv_pro_banner(['hours_expiration', 'woocommerce_enabled']); ?>
                <?php
                $spv_row('hours', __('Enable Support Hours', 'supportivo-ticketing-helpdesk'), [__('Activates the time-based support system.', 'supportivo-ticketing-helpdesk')], $spv_switch('supportivo_hours_enabled', (string) get_option('supportivo_hours_enabled') === '1'), ['switch' => true, 'label_id' => 'supportivo_hours_enabled']);
                $spv_row('hours-required', __('Require hours to open ticket', 'supportivo-ticketing-helpdesk'), [__('Users cannot submit tickets without available hours.', 'supportivo-ticketing-helpdesk')], $spv_switch('supportivo_hours_required', (string) get_option('supportivo_hours_required') === '1'), ['switch' => true, 'label_id' => 'supportivo_hours_required']);
                $spv_row('expiry', __('Enable Hours Expiry', 'supportivo-ticketing-helpdesk'), [
                    __('Hours bought with a one-off plan or package expire when that plan says (after a year, after a number of days, or never). Hours you add by hand expire on the date you pick (one year if left blank).', 'supportivo-ticketing-helpdesk'),
                    __('Subscription hours do not expire this way: they follow the subscription. When this is off, no hours expire.', 'supportivo-ticketing-helpdesk'),
                ], $spv_pro_control('hours_expiration'), ['switch' => true, 'pro' => !supportivo_is_pro(), 'label_id' => 'supportivo_hours_expiration']);
                $spv_row('expiry-months', __('Default expiry for new plans', 'supportivo-ticketing-helpdesk'), [__('How long the hours of a new one-off plan last, unless you change it on the plan. Plans you already have keep their own setting.', 'supportivo-ticketing-helpdesk')], $spv_pro_control('hours_expire_months'), ['pro' => !supportivo_is_pro(), 'label_id' => 'supportivo_hours_expire_months']);
                $spv_row('woocommerce', __('WooCommerce Support Packages', 'supportivo-ticketing-helpdesk'), [__('Sell support hours as WooCommerce products. Requires WooCommerce.', 'supportivo-ticketing-helpdesk')], $spv_pro_control('woocommerce_enabled'), ['switch' => true, 'pro' => !supportivo_is_pro(), 'label_id' => 'supportivo_woocommerce_enabled']);
                do_action('supportivo_settings_woocommerce_rows');
                ?>
            <?php $spv_close(); ?>

            <?php /* ── Email ── */ ?>
            <?php $spv_open('email', 'supportivo_settings_general', ['supportivo_email_notifications_enabled', 'supportivo_email_from_name', 'supportivo_email_from_address'], $spv_tabs['email'], __('Notification emails to clients and staff.', 'supportivo-ticketing-helpdesk')); ?>
                <div class="spv-ui-notice spv-ui-notice--info" style="margin:0 0 6px !important;">
                    <p><?php
                        printf(
                            /* translators: 1: WP Mail SMTP link, 2: FluentSMTP link */
                            wp_kses(
                                /* translators: 1: an SMTP plugin name, 2: another SMTP plugin name */
                                __('For reliable email delivery, we recommend using a dedicated SMTP plugin such as %1$s or %2$s.', 'supportivo-ticketing-helpdesk'),
                                ['a' => ['href' => [], 'target' => [], 'rel' => []]]
                            ),
                            '<a href="https://wordpress.org/plugins/wp-mail-smtp/" target="_blank" rel="noopener noreferrer">WP Mail SMTP</a>',
                            '<a href="https://wordpress.org/plugins/fluent-smtp/" target="_blank" rel="noopener noreferrer">FluentSMTP</a>'
                        );
                    ?></p>
                </div>
                <?php
                $spv_row('notifications', __('Email Notifications', 'supportivo-ticketing-helpdesk'), [__('Send automatic email alerts to clients and staff when tickets are updated.', 'supportivo-ticketing-helpdesk')], $spv_switch('supportivo_email_notifications_enabled', get_option('supportivo_email_notifications_enabled', 'no') === 'yes'), ['switch' => true, 'label_id' => 'supportivo_email_notifications_enabled']);
                $spv_row('from-name', __('From Name', 'supportivo-ticketing-helpdesk'), [__('The name that appears in the From field of notification emails.', 'supportivo-ticketing-helpdesk')],
                    '<input type="text" class="spv-ui-input--md" name="supportivo_email_from_name" value="' . esc_attr(get_option('supportivo_email_from_name', get_bloginfo('name'))) . '" aria-labelledby="spv-l-from-name">');
                $spv_row('from-email', __('From Email', 'supportivo-ticketing-helpdesk'), [__('The email address used as the sender. Make sure this matches your SMTP configuration.', 'supportivo-ticketing-helpdesk')],
                    '<input type="email" class="spv-ui-input--md" name="supportivo_email_from_address" value="' . esc_attr(get_option('supportivo_email_from_address', get_option('admin_email'))) . '" aria-labelledby="spv-l-from-email">');
                ?>
            <?php $spv_close(); ?>

            <?php /* ── Login security ── */ ?>
            <?php $spv_open('security', 'supportivo_settings_general', [Supportivo_Login_Codes::OPT_CODE, Supportivo_Login_Codes::OPT_VERIFY], $spv_tabs['security'], __('Codes by email for clients of the portal. Administrators and support agents are never asked.', 'supportivo-ticketing-helpdesk')); ?>
                <?php
                $spv_test_help = [$spv_login_ready
                    /* translators: %s: date */
                    ? sprintf(__('Confirmed on %s. Login codes can be turned on.', 'supportivo-ticketing-helpdesk'), wp_date(get_option('date_format'), (int) ($spv_login_test['ok'] ?? 0)))
                    /* translators: %s: email address */
                    : sprintf(__('Before turning on login codes, send a test email to %s and open the link in it. This makes sure clients will receive their codes.', 'supportivo-ticketing-helpdesk'), wp_get_current_user()->user_email)];
                $spv_row('login-codes', __('Test email for login codes', 'supportivo-ticketing-helpdesk'), $spv_test_help,
                    '<a class="spv-btn spv-btn-secondary" href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=supportivo_login_mail_test'), 'supportivo_login_mail_test')) . '">' . esc_html__('Send test email', 'supportivo-ticketing-helpdesk') . '</a>');
                $spv_row('login-code', __('Login code by email', 'supportivo-ticketing-helpdesk'), [
                    __('At every login, clients also enter a 6-digit code sent to their email. Administrators and support agents are never asked. You can exempt one client from Users > Edit user.', 'supportivo-ticketing-helpdesk'),
                    __('While this is on, those clients cannot sign in with application passwords or XML-RPC, which cannot ask for the code.', 'supportivo-ticketing-helpdesk'),
                ], $spv_login_switch(Supportivo_Login_Codes::OPT_CODE), ['switch' => true, 'label_id' => sanitize_key(Supportivo_Login_Codes::OPT_CODE)]);
                $spv_row('login-verify', __('Confirm email at first login', 'supportivo-ticketing-helpdesk'), [
                    __('The first time a client logs in, they enter a code sent to their email, to confirm the address. Only once per client.', 'supportivo-ticketing-helpdesk'),
                    __('Until they confirm it, those clients cannot sign in with application passwords or XML-RPC, which cannot ask for the code.', 'supportivo-ticketing-helpdesk'),
                ], $spv_login_switch(Supportivo_Login_Codes::OPT_VERIFY), ['switch' => true, 'label_id' => sanitize_key(Supportivo_Login_Codes::OPT_VERIFY)]);
                ?>
            <?php $spv_close(); ?>

            <?php /* ── Data and privacy ── */ ?>
            <?php $spv_open('data', 'supportivo_settings_general', ['supportivo_delete_data_on_uninstall'], $spv_tabs['data'], __('What happens to Supportivo\'s data when the plugin is deleted.', 'supportivo-ticketing-helpdesk')); ?>
                <?php
                $spv_row('uninstall', __('Delete all data when the plugin is deleted', 'supportivo-ticketing-helpdesk'), [
                    __('When on, deleting Supportivo from the Plugins page removes all its data on this site: tickets, replies, uploaded files, support hours, statistics, settings, its user roles and its scheduled tasks. The portal pages go to the trash. When off, everything is kept for a reinstall. With both the free and the Premium edition installed, the data is deleted only when the last one is deleted.', 'supportivo-ticketing-helpdesk'),
                    'warn' => __('This cannot be undone.', 'supportivo-ticketing-helpdesk'),
                ], $spv_switch('supportivo_delete_data_on_uninstall', get_option('supportivo_delete_data_on_uninstall', '0') === '1'), ['switch' => true, 'label_id' => 'supportivo_delete_data_on_uninstall']);
                ?>
            <?php $spv_close(); ?>

            <?php /* ── Advanced ── */ ?>
            <?php $spv_open('advanced', 'supportivo_settings_general', ['supportivo_debug_enabled', 'supportivo_debug_level', 'supportivo_log_retention_days'], $spv_tabs['advanced'], __('Logging, for troubleshooting.', 'supportivo-ticketing-helpdesk')); ?>
                <?php
                $spv_row('debug', __('Enable Debug Logging', 'supportivo-ticketing-helpdesk'), [__('Write detailed events to the Logs page.', 'supportivo-ticketing-helpdesk')], $spv_switch('supportivo_debug_enabled', (string) get_option('supportivo_debug_enabled') === '1'), ['switch' => true, 'label_id' => 'supportivo_debug_enabled']);
                $spv_level = get_option('supportivo_debug_level');
                $spv_row('debug-level', __('Debug Level', 'supportivo-ticketing-helpdesk'), [__('Minimum severity to log.', 'supportivo-ticketing-helpdesk')],
                    '<select name="supportivo_debug_level" aria-labelledby="spv-l-debug-level">'
                    . '<option value="error"' . selected('error', $spv_level, false) . '>' . esc_html__('Errors only', 'supportivo-ticketing-helpdesk') . '</option>'
                    . '<option value="warning"' . selected('warning', $spv_level, false) . '>' . esc_html__('Warnings + Errors', 'supportivo-ticketing-helpdesk') . '</option>'
                    . '<option value="info"' . selected('info', $spv_level, false) . '>' . esc_html__('Info + above', 'supportivo-ticketing-helpdesk') . '</option>'
                    . '</select>');
                $spv_row('retention', __('Log Retention', 'supportivo-ticketing-helpdesk'), [__('Delete logs older than N days automatically.', 'supportivo-ticketing-helpdesk')],
                    '<input type="number" class="spv-ui-input--xs" min="1" required name="supportivo_log_retention_days" value="' . esc_attr(get_option('supportivo_log_retention_days', 30)) . '" aria-labelledby="spv-l-retention"> <span class="spv-ui-unit">' . esc_html__('days', 'supportivo-ticketing-helpdesk') . '</span>');
                ?>
            <?php $spv_close(); ?>

            <?php do_action('supportivo_settings_cards'); ?>
        </div>
    </div>
</div>
