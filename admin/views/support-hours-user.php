<?php
defined('ABSPATH') || exit;

if (!current_user_can('manage_options')) {
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static string, no dynamic input
    wp_die(__('You do not have permission to access this page.', 'supportivo-ticketing-helpdesk'), '', ['response' => 403]);
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- which client, month and page to show
$user_id = isset($_GET['user_id']) ? absint($_GET['user_id']) : 0;
$year    = isset($_GET['year'])    ? absint($_GET['year'])    : (int) current_time('Y');
$month   = isset($_GET['month'])   ? absint($_GET['month'])   : (int) current_time('m');
$spv_show_expiry = Supportivo_Support_Hours::expiration_enabled();
$page    = isset($_GET['paged'])   ? max(1, absint($_GET['paged'])) : 1;

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static string, no dynamic input
if (!$user_id) wp_die(__('Invalid user.', 'supportivo-ticketing-helpdesk'), '', ['response' => 404]);

$user = get_userdata($user_id);
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static string, no dynamic input
if (!$user) wp_die(__('User not found.', 'supportivo-ticketing-helpdesk'), '', ['response' => 404]);

$per_page    = 50;
$lifetime    = Supportivo_Support_Hours_Report::get_user_lifetime_totals($user_id);
$monthData   = Supportivo_Support_Hours_Report::get_user_monthly_entries($user_id, $year, $month, $page, $per_page);
$entries     = $monthData['entries'];
$total       = (int) $monthData['total'];
$total_pages = $per_page > 0 ? (int) ceil($total / $per_page) : 1;
$balance     = Supportivo_Support_Hours::get_balance_minutes($user_id);
$month_name  = date_i18n('F Y', mktime(0, 0, 0, $month, 1, $year));

$spv_ov_s     = isset($_GET['ov_s']) ? sanitize_text_field(wp_unslash($_GET['ov_s'])) : '';
$spv_ov_paged = isset($_GET['ov_paged']) ? absint($_GET['ov_paged']) : 0;
// phpcs:enable
// Back to the overview as it was left: month, search and page.
$back_url = add_query_arg([
    'page'  => 'supportivo-support-hours',
    'year'  => $year,
    'month' => $month,
    's'     => $spv_ov_s !== '' ? rawurlencode($spv_ov_s) : false,
    'paged' => $spv_ov_paged > 1 ? $spv_ov_paged : false,
], admin_url('admin.php'));

$base_url = add_query_arg([
    'page'     => 'supportivo-support-hours-user',
    'user_id'  => $user_id,
    'year'     => $year,
    'month'    => $month,
    'ov_s'     => $spv_ov_s !== '' ? rawurlencode($spv_ov_s) : false,
    'ov_paged' => $spv_ov_paged > 1 ? $spv_ov_paged : false,
], admin_url('admin.php'));

$name = $user->display_name ?: $user->user_email;
$fmt  = static function (int $m): string { return Supportivo_Support_Hours_Report::format_minutes($m); };
$actions = Supportivo_Admin_UI::button('← ' . __('Support Hours', 'supportivo-ticketing-helpdesk'), $back_url, 'secondary');
if ($user->has_cap(Supportivo_Clients::ROLE)) {
    $actions .= Supportivo_Admin_UI::button(__('Client page', 'supportivo-ticketing-helpdesk'), admin_url('admin.php?page=supportivo-clients&view=client&user_id=' . (int) $user_id), 'secondary');
}
?>
<?php /* Styles/scripts are enqueued via Supportivo_Admin::render_support_hours_user() in includes/class-admin.php */ ?>

<div id="supportivo-su-wrap" class="spv-ui">
    <?php
    Supportivo_Admin_UI::header([
        'title'     => $name,
        'subtitle'  => $user->user_email,
        'actions'   => $actions,
        'crumb'     => __('Support Hours', 'supportivo-ticketing-helpdesk'),
        'crumb_url' => $back_url,
    ]);
    ?>
    <div class="spv-ui-body">
        <div class="spv-ui-stats">
            <div class="spv-ui-stat"><div class="spv-ui-stat__k"><?php esc_html_e('Balance', 'supportivo-ticketing-helpdesk'); ?></div><div class="spv-ui-stat__v<?php echo $balance < 60 ? ' spv-ui-stat__v--bad' : ''; ?>"><?php echo esc_html($fmt($balance)); ?></div></div>
            <div class="spv-ui-stat"><div class="spv-ui-stat__k"><?php esc_html_e('Lifetime Credited', 'supportivo-ticketing-helpdesk'); ?></div><div class="spv-ui-stat__v"><?php echo esc_html($fmt((int) $lifetime['credited_minutes'])); ?></div></div>
            <div class="spv-ui-stat"><div class="spv-ui-stat__k"><?php esc_html_e('Lifetime Used', 'supportivo-ticketing-helpdesk'); ?></div><div class="spv-ui-stat__v"><?php echo esc_html($fmt((int) $lifetime['used_minutes'])); ?></div></div>
        </div>

        <form class="spv-ui-card" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" data-spv-submit-once>
            <div class="spv-ui-card__head"><h2 class="spv-ui-card__title"><?php esc_html_e('Adjust Support Hours', 'supportivo-ticketing-helpdesk'); ?></h2></div>
            <?php wp_nonce_field('supportivo_adjust_hours'); ?>
            <input type="hidden" name="action" value="supportivo_adjust_hours">
            <input type="hidden" name="user_id" value="<?php echo (int) $user_id; ?>">
            <input type="hidden" name="year" value="<?php echo (int) $year; ?>">
            <input type="hidden" name="month" value="<?php echo (int) $month; ?>">
            <input type="hidden" name="ov_s" value="<?php echo esc_attr($spv_ov_s); ?>">
            <input type="hidden" name="ov_paged" value="<?php echo (int) $spv_ov_paged; ?>">
            <div class="spv-ui-card__body <?php echo esc_attr(apply_filters('supportivo_adjust_hours_grid_class', 'spv-adjust-grid')); ?>">
                <div class="spv-field">
                    <label for="spv-adjust-amount"><?php esc_html_e('Time', 'supportivo-ticketing-helpdesk'); ?></label>
                    <input type="text" id="spv-adjust-amount" name="duration_custom" required autocomplete="off" placeholder="1h 30m">
                </div>
                <div class="spv-field">
                    <label for="spv-adjust-direction"><?php esc_html_e('Action', 'supportivo-ticketing-helpdesk'); ?></label>
                    <select name="direction" id="spv-adjust-direction">
                        <option value="add"><?php esc_html_e('Add', 'supportivo-ticketing-helpdesk'); ?></option>
                        <option value="deduct"><?php esc_html_e('Deduct', 'supportivo-ticketing-helpdesk'); ?></option>
                    </select>
                </div>
                <div class="spv-field">
                    <label for="spv-adjust-note"><?php esc_html_e('Note', 'supportivo-ticketing-helpdesk'); ?></label>
                    <input type="text" id="spv-adjust-note" name="note" placeholder="<?php esc_attr_e('Admin adjustment', 'supportivo-ticketing-helpdesk'); ?>">
                </div>
                <?php do_action('supportivo_adjust_hours_fields'); ?>
                <div class="spv-field spv-field--submit">
                    <button type="submit" class="spv-btn"><?php esc_html_e('Apply', 'supportivo-ticketing-helpdesk'); ?></button>
                </div>
            </div>
            <p class="spv-ui-field__help spv-adjust-help"><?php esc_html_e('For example 1h 30m, 45m or 2.', 'supportivo-ticketing-helpdesk'); ?></p>
        </form>

        <div class="spv-ui-card">
            <div class="spv-ui-card__head">
                <div>
                    <h2 class="spv-ui-card__title"><?php echo esc_html($month_name); ?></h2>
                    <p class="spv-ui-card__desc"><?php
                        echo esc_html(sprintf(
                            /* translators: %s: number of log entries */
                            _n('%s entry', '%s entries', (int) $total, 'supportivo-ticketing-helpdesk'),
                            number_format_i18n((int) $total)
                        )); ?></p>
                </div>
                <?php
                $pm = $month === 1 ? 12 : $month - 1;
                $py = $month === 1 ? $year - 1 : $year;
                $nm = $month === 12 ? 1 : $month + 1;
                $ny = $month === 12 ? $year + 1 : $year;
                ?>
                <div class="spv-ui-card__actions">
                    <a class="spv-btn spv-btn-secondary spv-btn-sm" href="<?php echo esc_url(add_query_arg(['year' => $py, 'month' => $pm, 'paged' => false], $base_url)); ?>"><span aria-hidden="true">&larr;</span> <?php echo esc_html(date_i18n('F', mktime(0, 0, 0, $pm, 1, $py))); ?></a>
                    <a class="spv-btn spv-btn-secondary spv-btn-sm" href="<?php echo esc_url(add_query_arg(['year' => $ny, 'month' => $nm, 'paged' => false], $base_url)); ?>"><?php echo esc_html(date_i18n('F', mktime(0, 0, 0, $nm, 1, $ny))); ?> <span aria-hidden="true">&rarr;</span></a>
                </div>
            </div>
            <table class="spv-ui-table">
                <thead>
                    <tr>
                        <th scope="col"><?php esc_html_e('Date', 'supportivo-ticketing-helpdesk'); ?></th>
                        <th scope="col"><?php esc_html_e('Minutes', 'supportivo-ticketing-helpdesk'); ?></th>
                        <th scope="col"><?php esc_html_e('Source', 'supportivo-ticketing-helpdesk'); ?></th>
                        <th scope="col"><?php esc_html_e('Ticket', 'supportivo-ticketing-helpdesk'); ?></th>
                        <th scope="col"><?php esc_html_e('Note', 'supportivo-ticketing-helpdesk'); ?></th>
                        <?php // With Hours Expiry off no credit expires: the dates stored on them do not apply. ?>
                        <?php if ($spv_show_expiry) : ?><th scope="col"><?php esc_html_e('Expires', 'supportivo-ticketing-helpdesk'); ?></th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($entries)) : ?>
                    <tr><td colspan="<?php echo $spv_show_expiry ? 6 : 5; ?>" class="spv-ui-empty"><?php esc_html_e('No entries for this period.', 'supportivo-ticketing-helpdesk'); ?></td></tr>
                <?php else : foreach ($entries as $e) :
                    $mins      = (int) $e['minutes'];
                    $ticket_id = !empty($e['ticket_id']) ? (int) $e['ticket_id'] : 0;
                    $parsed    = Supportivo_Support_Hours::parse_entry_display((object) $e);
                    $is_credit = $mins > 0;
                ?>
                    <tr>
                        <td data-label="<?php esc_attr_e('Date', 'supportivo-ticketing-helpdesk'); ?>"><?php echo esc_html(date_i18n(get_option('date_format') . ', ' . get_option('time_format'), strtotime($e['created_at']))); ?></td>
                        <td data-label="<?php esc_attr_e('Minutes', 'supportivo-ticketing-helpdesk'); ?>"><span class="spv-ui-balance spv-ui-balance--<?php echo $is_credit ? 'ok' : 'low'; ?>"><?php echo ($is_credit ? '+' : '−') . esc_html($fmt(abs($mins))); ?></span></td>
                        <td data-label="<?php esc_attr_e('Source', 'supportivo-ticketing-helpdesk'); ?>"><span class="spv-ui-status"><?php echo esc_html($parsed['source_label']); ?></span></td>
                        <td data-label="<?php esc_attr_e('Ticket', 'supportivo-ticketing-helpdesk'); ?>"><?php
                            // The ticket's page in the portal (the admin list has no single-ticket view).
                            if ($ticket_id) {
                                echo '<a href="' . esc_url(supportivo_page_url('ticket', ['ticket_id' => $ticket_id])) . '">#' . (int) $ticket_id . '</a>';
                            } else {
                                echo '—';
                            }
                        ?></td>
                        <td data-label="<?php esc_attr_e('Note', 'supportivo-ticketing-helpdesk'); ?>"><?php echo esc_html($parsed['description'] !== '' ? $parsed['description'] : '—'); ?></td>
                        <?php if ($spv_show_expiry) : ?>
                            <td data-label="<?php esc_attr_e('Expires', 'supportivo-ticketing-helpdesk'); ?>"><?php echo ($is_credit && !empty($e['expires_at'])) ? esc_html(date_i18n(get_option('date_format'), strtotime($e['expires_at']))) : '—'; ?></td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>

            <?php if ($total_pages > 1) :
                $prev = $page > 1            ? add_query_arg(['paged' => $page - 1], $base_url) : '';
                $next = $page < $total_pages ? add_query_arg(['paged' => $page + 1], $base_url) : '';
            ?>
                <div class="spv-ui-card__foot">
                    <span class="spv-ui-muted"><?php
                        /* translators: 1: current page, 2: number of pages */
                        echo esc_html(sprintf(__('Page %1$d of %2$d', 'supportivo-ticketing-helpdesk'), (int) $page, (int) $total_pages)); ?></span>
                    <span style="margin-left:auto;display:flex;gap:8px">
                        <?php if ($prev) : ?><a href="<?php echo esc_url($prev); ?>" class="spv-btn spv-btn-secondary spv-btn-sm"><span aria-hidden="true">&larr;</span> <?php esc_html_e('Prev', 'supportivo-ticketing-helpdesk'); ?></a><?php endif; ?>
                        <?php if ($next) : ?><a href="<?php echo esc_url($next); ?>" class="spv-btn spv-btn-secondary spv-btn-sm"><?php esc_html_e('Next', 'supportivo-ticketing-helpdesk'); ?> <span aria-hidden="true">&rarr;</span></a><?php endif; ?>
                    </span>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
