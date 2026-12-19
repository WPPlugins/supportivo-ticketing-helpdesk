<?php
/**
 * Clients > one client: details, totals, and their tickets, hours and files.
 * Included by clients.php ($spv_base).
 */
defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- which client and tab to show
$spv_uid = isset($_GET['user_id']) ? absint($_GET['user_id']) : 0;
$spv_tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'tickets';
// phpcs:enable
$spv_user = $spv_uid ? get_userdata($spv_uid) : false;
if (!$spv_user || !$spv_user->has_cap(Supportivo_Clients::ROLE)) {
    wp_die(esc_html__('This client was not found.', 'supportivo-ticketing-helpdesk'), '', ['back_link' => true, 'response' => 404]);
}

global $wpdb;
$spv_has_hours = class_exists('Supportivo_Support_Hours') && Supportivo_Support_Hours::enabled();
$spv_name      = $spv_user->display_name !== '' ? $spv_user->display_name : $spv_user->user_login;
$spv_company   = (string) get_user_meta($spv_uid, 'company', true);
$spv_vat       = (string) get_user_meta($spv_uid, 'dwsup_vat_number', true);
// Details form: the saved values, or what was typed when a save failed.
$spv_cd = [
    'first_name' => (string) $spv_user->first_name,
    'last_name'  => (string) $spv_user->last_name,
    'email'      => (string) $spv_user->user_email,
    'company'    => $spv_company,
    'vat_number' => $spv_vat,
    'opt_out'    => (string) get_user_meta($spv_uid, 'supportivo_email_opt_out', true),
];
$spv_cd_key  = 'supportivo_client_details_sent_' . get_current_user_id() . '_' . $spv_uid;
$spv_cd_sent = get_transient($spv_cd_key);
if (is_array($spv_cd_sent)) {
    delete_transient($spv_cd_key);
    if (!empty($error)) {
        $spv_cd = array_merge($spv_cd, array_map('strval', array_intersect_key($spv_cd_sent, $spv_cd)));
    }
}
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- admin screen, internal table names
$spv_tickets = $wpdb->get_results($wpdb->prepare(
    "SELECT id, title, status, created_at, updated_at FROM {$wpdb->prefix}supportivo_tickets WHERE user_id = %d ORDER BY COALESCE(updated_at, created_at) DESC LIMIT 100", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $spv_uid
));
// Counted apart: the list has only the newest 100.
$spv_counts = $wpdb->get_row($wpdb->prepare(
    "SELECT COUNT(*) AS total, COALESCE(SUM(status <> 'closed'), 0) AS open FROM {$wpdb->prefix}supportivo_tickets WHERE user_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $spv_uid
));
// phpcs:enable
$spv_total = $spv_counts ? (int) $spv_counts->total : 0;
$spv_open  = $spv_counts ? (int) $spv_counts->open : 0;
$spv_files = class_exists('Supportivo_Files') ? Supportivo_Files::get_by_user($spv_uid) : [];
$spv_life  = $spv_has_hours ? Supportivo_Support_Hours_Report::get_user_lifetime_totals($spv_uid) : null;
$spv_hours_url = admin_url('admin.php?page=supportivo-support-hours-user&user_id=' . $spv_uid);
$spv_here  = add_query_arg(['view' => 'client', 'user_id' => $spv_uid], $spv_base);
$spv_tabs  = ['tickets' => [__('Tickets', 'supportivo-ticketing-helpdesk'), $spv_total]];
if ($spv_has_hours) {
    $spv_tabs['hours'] = [__('Hours', 'supportivo-ticketing-helpdesk'), null];
}
$spv_tabs['files'] = [__('Files', 'supportivo-ticketing-helpdesk'), count($spv_files)];
$spv_tabs['details'] = [__('Details', 'supportivo-ticketing-helpdesk'), null];
if (!isset($spv_tabs[$spv_tab])) {
    $spv_tab = 'tickets';
}
$spv_status_tone = ['open' => 'ok', 'closed' => 'muted', 'in_progress' => '', 'waiting' => 'warn', 'pending' => 'warn', 'resolved' => 'muted'];
$spv_fmt = static function (int $m): string { return Supportivo_Support_Hours_Report::format_minutes($m); };

$spv_actions = Supportivo_Admin_UI::button('← ' . __('Clients', 'supportivo-ticketing-helpdesk'), $spv_base, 'secondary');
if ($spv_has_hours) {
    $spv_actions .= Supportivo_Admin_UI::button('+ ' . __('Add hours', 'supportivo-ticketing-helpdesk'), $spv_hours_url);
}
// Messages after a save on the Details tab (shown under the header).
$spv_notices = [];
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- messages after a save
if ($spv_tab === 'details' && !empty($_GET['saved'])) {
    $spv_notices[] = ['type' => 'success', 'text' => __('Client details saved. The client sees them on their Profile.', 'supportivo-ticketing-helpdesk'), 'dismissible' => true];
}
// clients.php has read the message of a save that failed ($error).
if (!empty($error)) {
    $spv_notices[] = ['type' => 'error', 'text' => (string) $error];
}
// phpcs:enable
?>
<div id="spv-clients-wrap" class="spv-ui spv-client-page">
    <?php
    Supportivo_Admin_UI::header([
        'title'     => $spv_name,
        'subtitle'  => trim(($spv_company !== '' ? $spv_company . ' · ' : '') . $spv_user->user_email),
        'actions'   => $spv_actions,
        'crumb'     => __('Clients', 'supportivo-ticketing-helpdesk'),
        'crumb_url' => $spv_base,
        'notices'   => $spv_notices,
    ]);
    ?>
    <div class="spv-ui-body spv-client-layout">
        <aside class="spv-ui-card spv-client-details">
            <div class="spv-ui-card__head">
                <h2 class="spv-ui-card__title"><?php esc_html_e('Details', 'supportivo-ticketing-helpdesk'); ?></h2>
                <div class="spv-ui-card__actions"><a class="spv-btn spv-btn-secondary spv-btn-sm" href="<?php echo esc_url(add_query_arg('tab', 'details', $spv_here)); ?>"><?php esc_html_e('Edit', 'supportivo-ticketing-helpdesk'); ?></a></div>
            </div>
            <dl class="spv-ui-dl">
                <div><dt><?php esc_html_e('Name', 'supportivo-ticketing-helpdesk'); ?></dt><dd><?php echo esc_html(trim($spv_user->first_name . ' ' . $spv_user->last_name) ?: $spv_name); ?></dd></div>
                <div><dt><?php esc_html_e('Username', 'supportivo-ticketing-helpdesk'); ?></dt><dd><?php echo esc_html($spv_user->user_login); ?></dd></div>
                <div><dt><?php esc_html_e('Email', 'supportivo-ticketing-helpdesk'); ?></dt><dd><?php echo esc_html($spv_user->user_email); ?></dd></div>
                <div><dt><?php esc_html_e('Company', 'supportivo-ticketing-helpdesk'); ?></dt><dd><?php echo esc_html($spv_company !== '' ? $spv_company : '—'); ?></dd></div>
                <div><dt><?php esc_html_e('VAT Number', 'supportivo-ticketing-helpdesk'); ?></dt><dd><?php echo esc_html($spv_vat !== '' ? $spv_vat : '—'); ?></dd></div>
                <div><dt><?php esc_html_e('Login code by email', 'supportivo-ticketing-helpdesk'); ?></dt><dd><?php
                    echo get_user_meta($spv_uid, 'supportivo_login_code_off', true)
                        ? esc_html__('Not asked of this client', 'supportivo-ticketing-helpdesk')
                        : esc_html__('As in Settings', 'supportivo-ticketing-helpdesk');
                ?></dd></div>
                <div><dt><?php esc_html_e('Client since', 'supportivo-ticketing-helpdesk'); ?></dt><dd><?php echo esc_html(mysql2date(get_option('date_format'), get_date_from_gmt($spv_user->user_registered))); ?></dd></div>
            </dl>
        </aside>

        <div class="spv-client-main">
            <div class="spv-ui-stats">
                <?php if ($spv_life !== null) :
                    $spv_bal = Supportivo_Support_Hours::get_balance_minutes($spv_uid); ?>
                    <div class="spv-ui-stat"><div class="spv-ui-stat__k"><?php esc_html_e('Balance', 'supportivo-ticketing-helpdesk'); ?></div><div class="spv-ui-stat__v<?php echo $spv_bal < 60 ? ' spv-ui-stat__v--bad' : ''; ?>"><?php echo esc_html($spv_fmt($spv_bal)); ?></div></div>
                    <div class="spv-ui-stat"><div class="spv-ui-stat__k"><?php esc_html_e('Lifetime credited', 'supportivo-ticketing-helpdesk'); ?></div><div class="spv-ui-stat__v"><?php echo esc_html($spv_fmt((int) $spv_life['credited_minutes'])); ?></div></div>
                    <div class="spv-ui-stat"><div class="spv-ui-stat__k"><?php esc_html_e('Lifetime used', 'supportivo-ticketing-helpdesk'); ?></div><div class="spv-ui-stat__v"><?php echo esc_html($spv_fmt((int) $spv_life['used_minutes'])); ?></div></div>
                <?php endif; ?>
                <div class="spv-ui-stat"><div class="spv-ui-stat__k"><?php esc_html_e('Open tickets', 'supportivo-ticketing-helpdesk'); ?></div><div class="spv-ui-stat__v"><?php echo esc_html(number_format_i18n($spv_open)); ?></div></div>
            </div>

            <?php Supportivo_Admin_UI::tabs($spv_tabs, $spv_tab, $spv_here, __('Client sections', 'supportivo-ticketing-helpdesk')); ?>

            <div class="spv-ui-card spv-ui-card__body--flush">
            <?php if ($spv_tab === 'details') :
                $spv_mail_on = get_option('supportivo_email_notifications_enabled') === 'yes';
            ?>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="spv-client-details-form" data-spv-form>
                    <?php wp_nonce_field('supportivo_save_client_details_' . $spv_uid); ?>
                    <input type="hidden" name="action" value="supportivo_save_client_details">
                    <input type="hidden" name="user_id" value="<?php echo esc_attr((string) $spv_uid); ?>">
                    <div class="spv-ui-card__body">
                        <p class="spv-ui-card__desc"><?php esc_html_e('The same details the client sees and changes on their Profile in the portal.', 'supportivo-ticketing-helpdesk'); ?></p>
                        <div class="spv-ui-fields">
                            <div class="spv-ui-field">
                                <label for="spv-cd-first"><?php esc_html_e('First Name', 'supportivo-ticketing-helpdesk'); ?></label>
                                <input type="text" id="spv-cd-first" name="first_name" value="<?php echo esc_attr($spv_cd['first_name']); ?>" autocomplete="off">
                            </div>
                            <div class="spv-ui-field">
                                <label for="spv-cd-last"><?php esc_html_e('Last Name', 'supportivo-ticketing-helpdesk'); ?></label>
                                <input type="text" id="spv-cd-last" name="last_name" value="<?php echo esc_attr($spv_cd['last_name']); ?>" autocomplete="off">
                            </div>
                        </div>
                        <div class="spv-ui-fields">
                            <div class="spv-ui-field">
                                <label for="spv-cd-email"><?php esc_html_e('Email', 'supportivo-ticketing-helpdesk'); ?> <span class="spv-ui-required" aria-hidden="true">*</span></label>
                                <input type="email" id="spv-cd-email" name="email" value="<?php echo esc_attr($spv_cd['email']); ?>" required autocomplete="off">
                            </div>
                            <div class="spv-ui-field">
                                <label for="spv-cd-company"><?php esc_html_e('Company', 'supportivo-ticketing-helpdesk'); ?></label>
                                <input type="text" id="spv-cd-company" name="company" value="<?php echo esc_attr($spv_cd['company']); ?>" autocomplete="off">
                            </div>
                            <div class="spv-ui-field">
                                <label for="spv-cd-vat"><?php esc_html_e('VAT Number', 'supportivo-ticketing-helpdesk'); ?></label>
                                <input type="text" id="spv-cd-vat" name="vat_number" value="<?php echo esc_attr($spv_cd['vat_number']); ?>" maxlength="15" pattern="[A-Za-z0-9]{1,15}" autocomplete="off" aria-describedby="spv-cd-vat-help">
                                <p class="spv-ui-field__help" id="spv-cd-vat-help"><?php esc_html_e('Optional. Letters and numbers only, max 15 characters.', 'supportivo-ticketing-helpdesk'); ?></p>
                            </div>
                        </div>
                        <?php if ($spv_mail_on) : ?>
                            <input type="hidden" name="email_opt_out_shown" value="1">
                            <label class="spv-ui-check">
                                <input type="checkbox" name="email_opt_out" value="1" <?php checked($spv_cd['opt_out'], 'yes'); ?>>
                                <?php esc_html_e('No email notifications for this client\'s tickets', 'supportivo-ticketing-helpdesk'); ?>
                            </label>
                        <?php endif; ?>
                        <p class="spv-ui-field__help"><?php
                            printf(
                                /* translators: %s: link to the WordPress user page */
                                esc_html__('Username, password and the other account settings: %s.', 'supportivo-ticketing-helpdesk'),
                                '<a href="' . esc_url(get_edit_user_link($spv_uid)) . '">' . esc_html__('WordPress user page', 'supportivo-ticketing-helpdesk') . '</a>'
                            );
                        ?></p>
                    </div>
                    <div class="spv-ui-card__foot">
                        <button type="submit" class="spv-btn spv-btn-primary"><?php esc_html_e('Save details', 'supportivo-ticketing-helpdesk'); ?></button>
                    </div>
                </form>
            <?php elseif ($spv_tab === 'tickets') : ?>
                <table class="spv-ui-table spv-ui-table--hover">
                    <thead><tr>
                        <th scope="col"><?php esc_html_e('Ticket', 'supportivo-ticketing-helpdesk'); ?></th>
                        <th scope="col"><?php esc_html_e('Status', 'supportivo-ticketing-helpdesk'); ?></th>
                        <th scope="col"><?php esc_html_e('Updated', 'supportivo-ticketing-helpdesk'); ?></th>
                    </tr></thead>
                    <tbody>
                    <?php if (!$spv_tickets) : ?>
                        <tr><td colspan="3" class="spv-ui-empty"><?php esc_html_e('No tickets yet.', 'supportivo-ticketing-helpdesk'); ?></td></tr>
                    <?php else : foreach ($spv_tickets as $spv_t) :
                        $spv_when = (string) ($spv_t->updated_at ?: $spv_t->created_at); ?>
                        <tr>
                            <td data-label="<?php esc_attr_e('Ticket', 'supportivo-ticketing-helpdesk'); ?>"><a href="<?php echo esc_url(supportivo_page_url('ticket', ['ticket_id' => (int) $spv_t->id])); ?>"><strong>#<?php echo (int) $spv_t->id; ?> <?php echo esc_html(supportivo_shown_text($spv_t->title)); ?></strong></a></td>
                            <td data-label="<?php esc_attr_e('Status', 'supportivo-ticketing-helpdesk'); ?>"><span class="spv-ui-status spv-ui-status--<?php echo esc_attr($spv_status_tone[$spv_t->status] ?? ''); ?>"><?php echo esc_html(Supportivo_Labels::status($spv_t->status)); ?></span></td>
                            <td data-label="<?php esc_attr_e('Updated', 'supportivo-ticketing-helpdesk'); ?>"><?php
                                /* translators: %s: time, e.g. "3 hours" */
                                echo esc_html(sprintf(__('%s ago', 'supportivo-ticketing-helpdesk'), human_time_diff((int) strtotime(get_gmt_from_date($spv_when) . ' UTC'))));
                            ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
                <?php if ($spv_total > count((array) $spv_tickets)) : ?>
                    <p class="spv-ui-muted"><?php
                        /* translators: 1: how many are listed, 2: how many there are */
                        echo esc_html(sprintf(__('The %1$s most recent of %2$s tickets are listed.', 'supportivo-ticketing-helpdesk'), number_format_i18n(count((array) $spv_tickets)), number_format_i18n($spv_total))); ?></p>
                <?php endif; ?>
            <?php elseif ($spv_tab === 'hours') :
                // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- admin screen, internal table name; visible_rows_sql() is a fixed SQL fragment with no input
                $spv_entries = $wpdb->get_results($wpdb->prepare(
                    "SELECT * FROM {$wpdb->prefix}supportivo_time_entries WHERE user_id = %d" . Supportivo_Support_Hours::visible_rows_sql() . ' ORDER BY created_at DESC, id DESC LIMIT 20',
                    $spv_uid
                ));
                // phpcs:enable
            ?>
                <table class="spv-ui-table">
                    <thead><tr>
                        <th scope="col"><?php esc_html_e('Date', 'supportivo-ticketing-helpdesk'); ?></th>
                        <th scope="col"><?php esc_html_e('Minutes', 'supportivo-ticketing-helpdesk'); ?></th>
                        <th scope="col"><?php esc_html_e('Source', 'supportivo-ticketing-helpdesk'); ?></th>
                        <th scope="col"><?php esc_html_e('Note', 'supportivo-ticketing-helpdesk'); ?></th>
                    </tr></thead>
                    <tbody>
                    <?php if (!$spv_entries) : ?>
                        <tr><td colspan="4" class="spv-ui-empty"><?php esc_html_e('No support hours yet.', 'supportivo-ticketing-helpdesk'); ?></td></tr>
                    <?php else : foreach ($spv_entries as $spv_e) :
                        $spv_p = Supportivo_Support_Hours::parse_entry_display($spv_e);
                        $spv_m = (int) $spv_e->minutes; ?>
                        <tr>
                            <td data-label="<?php esc_attr_e('Date', 'supportivo-ticketing-helpdesk'); ?>"><?php echo esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($spv_e->created_at))); ?></td>
                            <td data-label="<?php esc_attr_e('Minutes', 'supportivo-ticketing-helpdesk'); ?>"><span class="spv-ui-balance spv-ui-balance--<?php echo $spv_m > 0 ? 'ok' : 'low'; ?>"><?php echo ($spv_m > 0 ? '+' : '−') . esc_html($spv_fmt(abs($spv_m))); ?></span></td>
                            <td data-label="<?php esc_attr_e('Source', 'supportivo-ticketing-helpdesk'); ?>"><?php echo esc_html($spv_p['source_label']); ?></td>
                            <td data-label="<?php esc_attr_e('Note', 'supportivo-ticketing-helpdesk'); ?>"><?php echo esc_html($spv_p['description'] ?? ''); ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
                <div class="spv-ui-card__foot"><a class="spv-btn spv-btn-secondary" href="<?php echo esc_url($spv_hours_url); ?>"><?php esc_html_e('All hours and changes', 'supportivo-ticketing-helpdesk'); ?></a></div>
            <?php else : ?>
                <table class="spv-ui-table">
                    <thead><tr>
                        <th scope="col"><?php esc_html_e('File', 'supportivo-ticketing-helpdesk'); ?></th>
                        <th scope="col"><?php esc_html_e('Size', 'supportivo-ticketing-helpdesk'); ?></th>
                        <th scope="col"><?php esc_html_e('Uploaded', 'supportivo-ticketing-helpdesk'); ?></th>
                    </tr></thead>
                    <tbody>
                    <?php if (!$spv_files) : ?>
                        <tr><td colspan="3" class="spv-ui-empty"><?php esc_html_e('No files yet.', 'supportivo-ticketing-helpdesk'); ?></td></tr>
                    <?php else : foreach ($spv_files as $spv_f) : ?>
                        <tr>
                            <td data-label="<?php esc_attr_e('File', 'supportivo-ticketing-helpdesk'); ?>"><a href="<?php echo esc_url(Supportivo_Files::download_url((int) $spv_f->id)); ?>"><?php echo esc_html((string) $spv_f->original_name); ?></a></td>
                            <td data-label="<?php esc_attr_e('Size', 'supportivo-ticketing-helpdesk'); ?>"><?php echo esc_html(size_format((int) $spv_f->file_size)); ?></td>
                            <td data-label="<?php esc_attr_e('Uploaded', 'supportivo-ticketing-helpdesk'); ?>"><?php echo esc_html(mysql2date(get_option('date_format'), (string) $spv_f->created_at)); ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
            <?php endif; ?>
            </div>
        </div>
    </div>
</div>
