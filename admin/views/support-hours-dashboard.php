<?php
defined('ABSPATH') || exit;

if (!current_user_can('manage_options')) {
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static string, no dynamic input
    wp_die(__('You do not have permission to access this page.', 'supportivo-ticketing-helpdesk'));
}

$year   = isset($_GET['year'])  ? absint($_GET['year'])  : (int) current_time('Y');
$month  = isset($_GET['month']) ? absint($_GET['month']) : (int) current_time('m');
$page   = isset($_GET['paged']) ? max(1, absint($_GET['paged'])) : 1;
$search = isset($_GET['s'])     ? sanitize_text_field(wp_unslash($_GET['s'])) : '';

$per_page    = 30;
$overview    = Supportivo_Support_Hours_Report::get_monthly_overview($year, $month, $page, $per_page, $search);
$rows        = $overview['rows'];
$total_users = (int) $overview['total_users'];
$total_pages = $per_page > 0 ? (int) ceil($total_users / $per_page) : 1;

$base_url = admin_url('admin.php?page=supportivo-support-hours');
$qs = ['year' => $year, 'month' => $month];
if ($search !== '') $qs['s'] = $search;

// Computed from the whole matching month (all users, not just this page) —
// see Supportivo_Support_Hours_Report::get_monthly_overview()'s 'kpi' key.
$kpi_credited = (int) ($overview['kpi']['credited_minutes'] ?? 0);
$kpi_used     = (int) ($overview['kpi']['used_minutes'] ?? 0);
$kpi_net      = (int) ($overview['kpi']['net_minutes'] ?? 0);

$users = get_users([
    'orderby' => 'display_name',
    'order'   => 'ASC',
    'fields'  => ['ID', 'display_name', 'user_email'],
]);

$month_name = date_i18n('F Y', mktime(0, 0, 0, $month, 1, $year));
?>

<div id="supportivo-sh-wrap">

    <!-- Header -->
    <div class="spv-admin-header">
        <div class="spv-admin-header-left">
            <div class="spv-admin-logo">S</div>
            <div>
                <h1 class="spv-admin-title"><?php esc_html_e('Support Hours', 'supportivo-ticketing-helpdesk'); ?></h1>
                <div class="spv-admin-subtitle">
                    <?php echo esc_html($month_name); ?> &middot; <?php echo (int) $total_users; ?> <?php esc_html_e('active users', 'supportivo-ticketing-helpdesk'); ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Manage User -->
    <form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>">
        <input type="hidden" name="page" value="supportivo-support-hours-user">
        <div class="spv-manage-user-bar">
            <label><?php esc_html_e('Manage user:', 'supportivo-ticketing-helpdesk'); ?></label>
            <select name="user_id" required>
                <option value=""><?php esc_html_e('Select user', 'supportivo-ticketing-helpdesk'); ?></option>
                <?php foreach ($users as $u): ?>
                    <option value="<?php echo (int) $u->ID; ?>">
                        <?php echo esc_html($u->display_name ?: $u->user_email); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="spv-btn spv-btn-primary">
                <?php esc_html_e('Go →', 'supportivo-ticketing-helpdesk'); ?>
            </button>
        </div>
    </form>

    <!-- Filters -->
    <form method="get">
        <input type="hidden" name="page" value="supportivo-support-hours">
        <div class="spv-filters">
            <div class="spv-filter-group">
                <label><?php esc_html_e('Month', 'supportivo-ticketing-helpdesk'); ?></label>
                <select name="month">
                    <?php for ($m = 1; $m <= 12; $m++): ?>
                        <option value="<?php echo (int) $m; ?>" <?php selected($month, $m); ?>>
                            <?php echo esc_html(date_i18n('F', mktime(0, 0, 0, $m, 1))); ?>
                        </option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="spv-filter-group">
                <label><?php esc_html_e('Year', 'supportivo-ticketing-helpdesk'); ?></label>
                <input type="number" name="year" value="<?php echo (int) $year; ?>" min="2020" max="2100">
            </div>
            <div class="spv-filter-group">
                <label><?php esc_html_e('Search', 'supportivo-ticketing-helpdesk'); ?></label>
                <input type="text" name="s" value="<?php echo esc_attr($search); ?>" placeholder="<?php esc_attr_e('Name or email…', 'supportivo-ticketing-helpdesk'); ?>">
            </div>
            <button type="submit" class="spv-btn spv-btn-primary">
                <?php esc_html_e('Filter', 'supportivo-ticketing-helpdesk'); ?>
            </button>
            <?php if ($search || $month !== (int) current_time('m') || $year !== (int) current_time('Y')): ?>
                <a href="<?php echo esc_url($base_url); ?>" class="spv-btn spv-btn-ghost">
                    <?php esc_html_e('Reset', 'supportivo-ticketing-helpdesk'); ?>
                </a>
            <?php endif; ?>
        </div>
    </form>

    <!-- KPI Cards -->
    <div class="spv-kpi-grid">
        <div class="spv-kpi-card credited">
            <div class="spv-kpi-label"><?php esc_html_e('Credited', 'supportivo-ticketing-helpdesk'); ?></div>
            <div class="spv-kpi-value"><?php echo esc_html(Supportivo_Support_Hours_Report::format_minutes($kpi_credited)); ?></div>
        </div>
        <div class="spv-kpi-card used">
            <div class="spv-kpi-label"><?php esc_html_e('Used', 'supportivo-ticketing-helpdesk'); ?></div>
            <div class="spv-kpi-value"><?php echo esc_html(Supportivo_Support_Hours_Report::format_minutes($kpi_used)); ?></div>
        </div>
        <div class="spv-kpi-card">
            <div class="spv-kpi-label"><?php esc_html_e('Net', 'supportivo-ticketing-helpdesk'); ?></div>
            <div class="spv-kpi-value"><?php echo esc_html(Supportivo_Support_Hours_Report::format_minutes($kpi_net)); ?></div>
        </div>
        <div class="spv-kpi-card users">
            <div class="spv-kpi-label"><?php esc_html_e('Active Users', 'supportivo-ticketing-helpdesk'); ?></div>
            <div class="spv-kpi-value"><?php echo (int) $total_users; ?></div>
        </div>
    </div>

    <!-- Table -->
    <div class="spv-table-wrap">
        <table class="spv-table">
            <thead>
                <tr>
                    <th><?php esc_html_e('User', 'supportivo-ticketing-helpdesk'); ?></th>
                    <th><?php esc_html_e('Credited', 'supportivo-ticketing-helpdesk'); ?></th>
                    <th><?php esc_html_e('Used', 'supportivo-ticketing-helpdesk'); ?></th>
                    <th><?php esc_html_e('Net', 'supportivo-ticketing-helpdesk'); ?></th>
                    <th><?php esc_html_e('Balance', 'supportivo-ticketing-helpdesk'); ?></th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="6" style="text-align:center; padding:32px; color:#94a3b8;">
                            <?php esc_html_e('No data for this period.', 'supportivo-ticketing-helpdesk'); ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $r):
                        $uid = (int) $r['user_id'];
                        $bal = (int) $r['balance_minutes'];
                        $details_url = add_query_arg([
                            'page'    => 'supportivo-support-hours-user',
                            'user_id' => $uid,
                            'year'    => $year,
                            'month'   => $month,
                        ], admin_url('admin.php'));
                    ?>
                        <tr>
                            <td>
                                <div class="spv-user-name"><?php echo esc_html($r['display_name'] ?: 'User #' . $uid); ?></div>
                                <div class="spv-user-email"><?php echo esc_html($r['user_email']); ?></div>
                            </td>
                            <td class="spv-min-green">
                                +<?php echo esc_html(Supportivo_Support_Hours_Report::format_minutes((int) $r['credited_minutes'])); ?>
                            </td>
                            <td class="spv-min-red">
                                −<?php echo esc_html(Supportivo_Support_Hours_Report::format_minutes((int) $r['used_minutes'])); ?>
                            </td>
                            <td><?php echo esc_html(Supportivo_Support_Hours_Report::format_minutes((int) $r['net_minutes'])); ?></td>
                            <td>
                                <span class="spv-balance-badge <?php echo $bal <= 60 ? 'low' : ''; ?>">
                                    <?php echo esc_html(Supportivo_Support_Hours_Report::format_minutes($bal)); ?>
                                </span>
                            </td>
                            <td>
                                <a href="<?php echo esc_url($details_url); ?>" class="spv-btn spv-btn-ghost" style="font-size:12px; padding:5px 12px;">
                                    <?php esc_html_e('View →', 'supportivo-ticketing-helpdesk'); ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <?php if ($total_pages > 1): ?>
            <?php
            $prev = $page > 1            ? add_query_arg(array_merge($qs, ['paged' => $page - 1]), $base_url) : '';
            $next = $page < $total_pages ? add_query_arg(array_merge($qs, ['paged' => $page + 1]), $base_url) : '';
            ?>
            <div class="spv-pagination">
                <span><?php printf(esc_html__('Page %d of %d', 'supportivo-ticketing-helpdesk'), (int) $page, (int) $total_pages); ?></span>
                <div class="spv-pagination-links">
                    <?php if ($prev): ?>
                        <a href="<?php echo esc_url($prev); ?>" class="spv-btn spv-btn-ghost" style="padding:5px 12px; font-size:12px;">← <?php esc_html_e('Prev', 'supportivo-ticketing-helpdesk'); ?></a>
                    <?php endif; ?>
                    <?php if ($next): ?>
                        <a href="<?php echo esc_url($next); ?>" class="spv-btn spv-btn-ghost" style="padding:5px 12px; font-size:12px;"><?php esc_html_e('Next', 'supportivo-ticketing-helpdesk'); ?> →</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

</div>