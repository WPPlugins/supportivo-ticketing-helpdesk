<?php
defined('ABSPATH') || exit;

if (!current_user_can('manage_options')) {
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static string, no dynamic input
    wp_die(__('You do not have permission to access this page.', 'supportivo-ticketing-helpdesk'), '', ['response' => 403]);
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- which month, page and search to show
$year   = isset($_GET['year'])  ? absint($_GET['year'])  : (int) current_time('Y');
$month  = isset($_GET['month']) ? absint($_GET['month']) : (int) current_time('m');
$page   = isset($_GET['paged']) ? max(1, absint($_GET['paged'])) : 1;
$search = isset($_GET['s'])     ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
$added  = isset($_GET['added'])  ? absint($_GET['added'])  : 0;
$added_min = isset($_GET['added_min']) ? absint($_GET['added_min']) : 0;
// phpcs:enable

$per_page    = 30;
$overview    = Supportivo_Support_Hours_Report::get_monthly_overview($year, $month, $page, $per_page, $search);
$rows        = $overview['rows'];
$total_users = (int) $overview['total_users'];
$total_pages = $per_page > 0 ? (int) ceil($total_users / $per_page) : 1;

$base_url = admin_url('admin.php?page=supportivo-support-hours');
$qs = ['year' => $year, 'month' => $month];
// Encoded: add_query_arg() does not, and "&" or "#" would break the page links.
if ($search !== '') $qs['s'] = rawurlencode($search);

// Computed from the whole matching month (all users, not just this page) —
// see Supportivo_Support_Hours_Report::get_monthly_overview()'s 'kpi' key.
$kpi_credited = (int) ($overview['kpi']['credited_minutes'] ?? 0);
$kpi_used     = (int) ($overview['kpi']['used_minutes'] ?? 0);
$kpi_net      = (int) ($overview['kpi']['net_minutes'] ?? 0);

$month_name = date_i18n('F Y', mktime(0, 0, 0, $month, 1, $year));

// Every client's balance, for the totals and the "near zero" list.
$clients     = Supportivo_Clients::overview();
$low         = 60; // under one hour left
$all_left    = 0;
$near        = [];
foreach ($clients as $c) {
    if ($c['minutes'] === null) {
        continue; // Support Hours off: no balances to count
    }
    $all_left += max(0, (int) $c['minutes']);
    if ((int) $c['minutes'] < $low) {
        $near[] = $c;
    }
}
usort($near, static function ($a, $b) { return (int) $a['minutes'] <=> (int) $b['minutes']; });
$near_shown = array_slice($near, 0, 10);
$fmt = static function (int $m): string { return Supportivo_Support_Hours_Report::format_minutes($m); };
$is_now = $month === (int) current_time('m') && $year === (int) current_time('Y');
?>

<div id="supportivo-sh-wrap" class="spv-ui">
    <?php
    Supportivo_Admin_UI::header([
        'title'    => __('Support Hours', 'supportivo-ticketing-helpdesk'),
        'subtitle' => __('Balances, credits and usage of every client.', 'supportivo-ticketing-helpdesk'),
    ]);
    if ($added) {
        $added_user = get_userdata($added);
        if ($added_user) {
            Supportivo_Admin_UI::notice('success', sprintf(
                /* translators: 1: time, e.g. "1h 00m", 2: client name, 3: new balance */
                __('%1$s added to %2$s. Hours left: %3$s.', 'supportivo-ticketing-helpdesk'),
                $fmt($added_min),
                $added_user->display_name ?: $added_user->user_email,
                $fmt(Supportivo_Support_Hours::get_balance_minutes($added))
            ), '', true);
        }
    }
    if (isset($_GET['hours_error'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a flag to show a message
        Supportivo_Admin_UI::notice('error', __('The hours could not be read. Write them like 2h 30m.', 'supportivo-ticketing-helpdesk'), '', true);
    }
    ?>
    <div class="spv-ui-body">
        <div class="spv-ui-stats">
            <div class="spv-ui-stat"><div class="spv-ui-stat__k"><?php esc_html_e('Hours left, all clients', 'supportivo-ticketing-helpdesk'); ?></div><div class="spv-ui-stat__v"><?php echo esc_html($fmt($all_left)); ?></div></div>
            <div class="spv-ui-stat"><div class="spv-ui-stat__k"><?php
                /* translators: %s: month and year */
                echo esc_html(sprintf(__('Credited in %s', 'supportivo-ticketing-helpdesk'), $month_name)); ?></div><div class="spv-ui-stat__v"><?php echo esc_html($fmt($kpi_credited)); ?></div></div>
            <div class="spv-ui-stat"><div class="spv-ui-stat__k"><?php
                /* translators: %s: month and year */
                echo esc_html(sprintf(__('Used in %s', 'supportivo-ticketing-helpdesk'), $month_name)); ?></div><div class="spv-ui-stat__v"><?php echo esc_html($fmt($kpi_used)); ?></div></div>
            <div class="spv-ui-stat"><div class="spv-ui-stat__k"><?php esc_html_e('Clients under 1 hour', 'supportivo-ticketing-helpdesk'); ?></div><div class="spv-ui-stat__v<?php echo $near ? ' spv-ui-stat__v--bad' : ''; ?>"><?php echo esc_html(number_format_i18n(count($near))); ?></div></div>
        </div>

        <?php if ($near_shown) : ?>
        <div class="spv-ui-card spv-sh-near">
            <div class="spv-ui-card__head">
                <div>
                    <h2 class="spv-ui-card__title"><?php esc_html_e('Near zero', 'supportivo-ticketing-helpdesk'); ?></h2>
                    <p class="spv-ui-card__desc"><?php
                        echo esc_html(count($near) > count($near_shown)
                            /* translators: 1: clients shown, 2: all clients under one hour */
                            ? sprintf(__('Under 1 hour left. The %1$d lowest of %2$d.', 'supportivo-ticketing-helpdesk'), count($near_shown), count($near))
                            : __('Under 1 hour left.', 'supportivo-ticketing-helpdesk'));
                    ?></p>
                </div>
            </div>
            <table class="spv-ui-table">
                <tbody>
                <?php foreach ($near_shown as $c) : $uid = (int) $c['user']->ID; ?>
                    <tr>
                        <td data-label="<?php esc_attr_e('Client', 'supportivo-ticketing-helpdesk'); ?>">
                            <strong><?php echo esc_html($c['name']); ?></strong>
                            <?php if ($c['company'] !== '') : ?><span class="spv-ui-muted"> <?php echo esc_html($c['company']); ?></span><?php endif; ?>
                        </td>
                        <td data-label="<?php esc_attr_e('Hours left', 'supportivo-ticketing-helpdesk'); ?>"><span class="spv-ui-balance spv-ui-balance--low"><?php echo esc_html($fmt((int) $c['minutes'])); ?></span></td>
                        <td class="spv-ui-actions">
                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="spv-sh-quick" data-spv-submit-once>
                                <?php wp_nonce_field('supportivo_adjust_hours'); ?>
                                <input type="hidden" name="action" value="supportivo_adjust_hours">
                                <input type="hidden" name="direction" value="add">
                                <input type="hidden" name="return" value="overview">
                                <input type="hidden" name="user_id" value="<?php echo (int) $uid; ?>">
                                <?php // Enter in the box presses the first button of the form: this one, so the typed hours are added, not +30m. ?>
                                <button type="submit" class="screen-reader-text" tabindex="-1" aria-hidden="true"><?php esc_html_e('Add', 'supportivo-ticketing-helpdesk'); ?></button>
                                <button type="submit" name="duration" value="30m" class="spv-btn spv-btn-secondary spv-btn-sm">+30m<span class="screen-reader-text"> <?php echo esc_html($c['name']); ?></span></button>
                                <button type="submit" name="duration" value="1h" class="spv-btn spv-btn-secondary spv-btn-sm">+1h<span class="screen-reader-text"> <?php echo esc_html($c['name']); ?></span></button>
                                <label class="screen-reader-text" for="spv-sh-q-<?php echo (int) $uid; ?>"><?php
                                    /* translators: %s: client name */
                                    echo esc_html(sprintf(__('Hours to add for %s', 'supportivo-ticketing-helpdesk'), $c['name'])); ?></label>
                                <input type="text" id="spv-sh-q-<?php echo (int) $uid; ?>" name="duration_custom" placeholder="2h 30m" autocomplete="off">
                                <button type="submit" class="spv-btn spv-btn-sm"><?php esc_html_e('Add', 'supportivo-ticketing-helpdesk'); ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <div class="spv-ui-card">
            <div class="spv-ui-card__head">
                <div>
                    <h2 class="spv-ui-card__title"><?php echo esc_html($month_name); ?></h2>
                    <p class="spv-ui-card__desc"><?php
                        echo esc_html(sprintf(
                            /* translators: %s: number of users with support hours activity this month */
                            _n('%s active user', '%s active users', (int) $total_users, 'supportivo-ticketing-helpdesk'),
                            number_format_i18n((int) $total_users)
                        )); ?></p>
                </div>
                <form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>" class="spv-sh-find">
                    <input type="hidden" name="page" value="supportivo-support-hours-user">
                    <?php // The month on screen, as the rows' links keep it, and the overview's search and page for the way back. ?>
                    <input type="hidden" name="year" value="<?php echo (int) $year; ?>">
                    <input type="hidden" name="month" value="<?php echo (int) $month; ?>">
                    <?php if ($search !== '') : ?><input type="hidden" name="ov_s" value="<?php echo esc_attr($search); ?>"><?php endif; ?>
                    <?php if ($page > 1) : ?><input type="hidden" name="ov_paged" value="<?php echo (int) $page; ?>"><?php endif; ?>
                    <label for="spv-manage-user-q" class="screen-reader-text"><?php esc_html_e('Find a client', 'supportivo-ticketing-helpdesk'); ?></label>
                    <?php // A search field, not a list of every user: the matches come from the server (20 at most). ?>
                    <div class="spv-user-search">
                        <input type="search" id="spv-manage-user-q" autocomplete="off" role="combobox"
                               aria-autocomplete="list" aria-expanded="false" aria-controls="spv-manage-user-results"
                               placeholder="<?php esc_attr_e('Find a client…', 'supportivo-ticketing-helpdesk'); ?>">
                        <input type="hidden" name="user_id" id="spv-manage-user-id" value="">
                        <ul id="spv-manage-user-results" class="spv-user-results" role="listbox" hidden></ul>
                    </div>
                    <button type="submit" class="spv-btn spv-btn-secondary"><?php echo esc_html_x('Open', 'button: open a page', 'supportivo-ticketing-helpdesk'); ?></button>
                    <span class="spv-user-search-msg" aria-live="polite"></span>
                </form>
            </div>

            <form method="get" class="spv-ui-toolbar spv-sh-month">
                <input type="hidden" name="page" value="supportivo-support-hours">
                <label class="screen-reader-text" for="spv-sh-m"><?php esc_html_e('Month', 'supportivo-ticketing-helpdesk'); ?></label>
                <select name="month" id="spv-sh-m">
                    <?php for ($m = 1; $m <= 12; $m++) : ?>
                        <option value="<?php echo (int) $m; ?>" <?php selected($month, $m); ?>><?php echo esc_html(date_i18n('F', mktime(0, 0, 0, $m, 1))); ?></option>
                    <?php endfor; ?>
                </select>
                <label class="screen-reader-text" for="spv-sh-y"><?php esc_html_e('Year', 'supportivo-ticketing-helpdesk'); ?></label>
                <input type="number" id="spv-sh-y" name="year" value="<?php echo (int) $year; ?>" min="2020" max="2100">
                <div class="spv-ui-toolbar__grow spv-ui-search" style="margin:0">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                    <label class="screen-reader-text" for="spv-sh-s"><?php esc_html_e('Search', 'supportivo-ticketing-helpdesk'); ?></label>
                    <input type="search" id="spv-sh-s" name="s" value="<?php echo esc_attr($search); ?>" placeholder="<?php esc_attr_e('Name or email…', 'supportivo-ticketing-helpdesk'); ?>">
                </div>
                <button type="submit" class="spv-btn spv-btn-secondary"><?php esc_html_e('Filter', 'supportivo-ticketing-helpdesk'); ?></button>
                <?php if ($search !== '' || !$is_now) : ?>
                    <a href="<?php echo esc_url($base_url); ?>" class="spv-btn spv-ui-btn--link"><?php esc_html_e('Reset', 'supportivo-ticketing-helpdesk'); ?></a>
                <?php endif; ?>
            </form>

            <table class="spv-ui-table spv-ui-table--hover">
                <thead>
                    <tr>
                        <th scope="col"><?php esc_html_e('Client', 'supportivo-ticketing-helpdesk'); ?></th>
                        <th scope="col"><?php esc_html_e('Credited', 'supportivo-ticketing-helpdesk'); ?></th>
                        <th scope="col"><?php esc_html_e('Used', 'supportivo-ticketing-helpdesk'); ?></th>
                        <th scope="col"><?php esc_html_e('Net', 'supportivo-ticketing-helpdesk'); ?></th>
                        <th scope="col"><?php esc_html_e('Hours left', 'supportivo-ticketing-helpdesk'); ?></th>
                        <th scope="col"><span class="screen-reader-text"><?php esc_html_e('Actions', 'supportivo-ticketing-helpdesk'); ?></span></th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($rows)) : ?>
                    <tr><td colspan="6" class="spv-ui-empty"><?php esc_html_e('No data for this period.', 'supportivo-ticketing-helpdesk'); ?></td></tr>
                <?php else : foreach ($rows as $r) :
                    $uid = (int) $r['user_id'];
                    $bal = (int) $r['balance_minutes'];
                    $details_url = add_query_arg([
                        'page'     => 'supportivo-support-hours-user',
                        'user_id'  => $uid,
                        'year'     => $year,
                        'month'    => $month,
                        // The overview's search and page, for the way back
                        // (the user page has its own "paged").
                        'ov_s'     => $search !== '' ? rawurlencode($search) : false,
                        'ov_paged' => $page > 1 ? $page : false,
                    ], admin_url('admin.php'));
                    /* translators: %d: user ID, shown when the user has no display name */
                    $name = $r['display_name'] ?: sprintf(__('User #%d', 'supportivo-ticketing-helpdesk'), $uid);
                ?>
                    <tr>
                        <td data-label="<?php esc_attr_e('Client', 'supportivo-ticketing-helpdesk'); ?>">
                            <div class="spv-ui-who">
                                <span class="spv-ui-avatar" aria-hidden="true"><?php echo esc_html(Supportivo_Clients::initials($name)); ?></span>
                                <div><strong><?php echo esc_html($name); ?></strong><small><?php echo esc_html($r['user_email']); ?></small></div>
                            </div>
                        </td>
                        <td data-label="<?php esc_attr_e('Credited', 'supportivo-ticketing-helpdesk'); ?>" class="spv-sh-plus">+<?php echo esc_html($fmt((int) $r['credited_minutes'])); ?></td>
                        <td data-label="<?php esc_attr_e('Used', 'supportivo-ticketing-helpdesk'); ?>" class="spv-sh-minus">−<?php echo esc_html($fmt((int) $r['used_minutes'])); ?></td>
                        <td data-label="<?php esc_attr_e('Net', 'supportivo-ticketing-helpdesk'); ?>"><?php echo esc_html($fmt((int) $r['net_minutes'])); ?></td>
                        <td data-label="<?php esc_attr_e('Hours left', 'supportivo-ticketing-helpdesk'); ?>"><span class="spv-ui-balance spv-ui-balance--<?php echo $bal < $low ? 'low' : ($bal < 5 * 60 ? 'mid' : 'ok'); ?>"><?php echo esc_html($fmt($bal)); ?></span></td>
                        <td class="spv-ui-actions"><a href="<?php echo esc_url($details_url); ?>" class="spv-btn spv-btn-secondary spv-btn-sm"><?php esc_html_e('Adjust', 'supportivo-ticketing-helpdesk'); ?><span class="screen-reader-text"> <?php echo esc_html($name); ?></span></a></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>

            <?php if ($total_pages > 1) :
                $prev = $page > 1            ? add_query_arg(array_merge($qs, ['paged' => $page - 1]), $base_url) : '';
                $next = $page < $total_pages ? add_query_arg(array_merge($qs, ['paged' => $page + 1]), $base_url) : '';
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
