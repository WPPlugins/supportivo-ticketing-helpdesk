<?php
defined('ABSPATH') || exit;

if (!current_user_can('manage_options')) {
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static string, no dynamic input
    wp_die(__('You do not have permission to access this page.', 'supportivo-ticketing-helpdesk'), '', ['response' => 403]);
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- which screen, filter and search to show
$spv_view = isset($_GET['view']) ? sanitize_key(wp_unslash($_GET['view'])) : '';
$spv_base = admin_url('admin.php?page=supportivo-clients');

$error = '';
if (isset($_GET['error']) || isset($_GET['import_error'])) {
    $error_key = 'supportivo_clients_error_' . get_current_user_id();
    $error     = (string) get_transient($error_key);
    delete_transient($error_key);
}

if ($spv_view === 'new') {
    require __DIR__ . '/client-new.php';
    return;
}
if ($spv_view === 'client') {
    require __DIR__ . '/client-single.php';
    return;
}
if ($spv_view === 'import' && file_exists(__DIR__ . '/client-import.php')) {
    require __DIR__ . '/client-import.php';
    return;
}

$invited = isset($_GET['invited']) ? absint($_GET['invited']) : null;
$mailed  = !isset($_GET['mailed']) || $_GET['mailed'] === '1';
$filter  = isset($_GET['filter']) ? sanitize_key(wp_unslash($_GET['filter'])) : '';
$search  = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
// phpcs:enable

$rows      = Supportivo_Clients::overview();
$has_hours = class_exists('Supportivo_Support_Hours') && Supportivo_Support_Hours::enabled();
$low       = 60; // "low on hours": under one hour left
$month_ago = time() - 30 * DAY_IN_SECONDS;

$filters = [
    ''         => [__('All', 'supportivo-ticketing-helpdesk'), static function () { return true; }],
    'low'      => [__('Low on hours', 'supportivo-ticketing-helpdesk'), static function ($r) use ($low) { return $r['minutes'] !== null && $r['minutes'] < $low; }],
    'open'     => [__('With open tickets', 'supportivo-ticketing-helpdesk'), static function ($r) { return $r['open_tickets'] > 0; }],
    'inactive' => [__('No activity for 30 days', 'supportivo-ticketing-helpdesk'), static function ($r) use ($month_ago) { return $r['last'] < $month_ago; }],
];
if (!$has_hours) {
    unset($filters['low']);
}
if (!isset($filters[$filter])) {
    $filter = '';
}
// The numbers on the tabs count what each tab would show, with the search.
if ($search !== '') {
    $needle = function_exists('mb_strtolower') ? mb_strtolower($search) : strtolower($search);
    $rows   = array_filter($rows, static function ($r) use ($needle) {
        $hay = $r['name'] . ' ' . $r['email'] . ' ' . $r['company'] . ' ' . $r['user']->user_login;
        return strpos(function_exists('mb_strtolower') ? mb_strtolower($hay) : strtolower($hay), $needle) !== false;
    });
}
$counts = [];
foreach ($filters as $key => $f) {
    $counts[$key] = count(array_filter($rows, $f[1]));
}
$shown = array_filter($rows, $filters[$filter][1]);
// Sorting: by a column header; with no choice, those closest to zero first
// when filtering on hours, else as the list comes (most recent first).
$sort_keys = $has_hours ? ['name', 'company', 'hours', 'open', 'last'] : ['name', 'company', 'open', 'last'];
$sort      = Supportivo_Admin_UI::sort_args($sort_keys, $filter === 'low' ? 'hours' : '', 'asc');
if ($sort['by'] !== '') {
    $collate = static function ($s) { return function_exists('mb_strtolower') ? mb_strtolower((string) $s) : strtolower((string) $s); };
    usort($shown, static function ($a, $b) use ($sort, $collate) {
        switch ($sort['by']) {
            case 'company':
                // Clients with no company go last either way.
                if (($a['company'] === '') !== ($b['company'] === '')) {
                    return $a['company'] === '' ? 1 : -1;
                }
                $c = strcoll($collate($a['company']), $collate($b['company'])) ?: strcoll($collate($a['name']), $collate($b['name']));
                break;
            case 'hours':
                $c = (int) $a['minutes'] <=> (int) $b['minutes'];
                break;
            case 'open':
                $c = $a['open_tickets'] <=> $b['open_tickets'];
                break;
            case 'last':
                $c = $a['last'] <=> $b['last'];
                break;
            default:
                $c = strcoll($collate($a['name']), $collate($b['name']));
        }
        return $sort['order'] === 'desc' ? -$c : $c;
    });
}
$sort_base = add_query_arg(array_map('rawurlencode', array_filter(['filter' => $filter, 's' => $search])), $spv_base);

$actions = Supportivo_Admin_UI::button(__('Import clients', 'supportivo-ticketing-helpdesk'), add_query_arg('view', 'import', $spv_base), 'secondary')
    . Supportivo_Admin_UI::button('+ ' . __('Invite Client', 'supportivo-ticketing-helpdesk'), add_query_arg('view', 'new', $spv_base));
?>

<div id="spv-clients-wrap" class="spv-ui">

    <?php
    Supportivo_Admin_UI::header([
        'title'    => __('Clients', 'supportivo-ticketing-helpdesk'),
        'subtitle' => __('Everyone with access to your support portal.', 'supportivo-ticketing-helpdesk'),
        'actions'  => $actions,
    ]);
    if ($invited !== null) {
        $invited_user = get_user_by('id', $invited);
        if ($invited_user) {
            Supportivo_Admin_UI::notice('success', sprintf(
                $mailed
                    /* translators: %s: client email address */
                    ? __('%s now has access to the support portal. An email was sent to them.', 'supportivo-ticketing-helpdesk')
                    /* translators: %s: client email address */
                    : __('%s now has access to the support portal. No email was sent.', 'supportivo-ticketing-helpdesk'),
                $invited_user->user_email
            ), '', true);
        } else {
            Supportivo_Admin_UI::notice('success', __('Client invited successfully.', 'supportivo-ticketing-helpdesk'), '', true);
        }
    }
    if ($error !== '') {
        Supportivo_Admin_UI::notice('error', $error, '', true);
    }
    ?>

    <div class="spv-ui-body">
        <nav class="spv-ui-tabs" aria-label="<?php esc_attr_e('Filter clients', 'supportivo-ticketing-helpdesk'); ?>">
            <?php foreach ($filters as $key => $f) : ?>
                <a href="<?php echo esc_url(add_query_arg(array_map('rawurlencode', array_filter(['filter' => $key, 's' => $search])), $spv_base)); ?>" class="<?php echo $key === $filter ? 'is-current' : ''; ?>"<?php echo $key === $filter ? ' aria-current="page"' : ''; ?>>
                    <?php echo esc_html($f[0]); ?> <span class="spv-ui-count"><?php echo esc_html(number_format_i18n($counts[$key])); ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <form method="get" class="spv-ui-toolbar" role="search">
            <input type="hidden" name="page" value="supportivo-clients">
            <?php if ($filter !== '') : ?><input type="hidden" name="filter" value="<?php echo esc_attr($filter); ?>"><?php endif; ?>
            <?php if ($sort['by'] !== '') : ?><input type="hidden" name="orderby" value="<?php echo esc_attr($sort['by']); ?>"><input type="hidden" name="order" value="<?php echo esc_attr($sort['order']); ?>"><?php endif; ?>
            <div class="spv-ui-toolbar__grow spv-ui-search" style="margin:0;max-width:420px">
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                <label class="screen-reader-text" for="spv-clients-search"><?php esc_html_e('Search clients', 'supportivo-ticketing-helpdesk'); ?></label>
                <input type="search" id="spv-clients-search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="<?php esc_attr_e('Search by name, company or email', 'supportivo-ticketing-helpdesk'); ?>">
            </div>
            <button type="submit" class="spv-btn spv-btn-secondary"><?php esc_html_e('Search', 'supportivo-ticketing-helpdesk'); ?></button>
        </form>

        <div class="spv-ui-card spv-ui-card__body--flush">
            <table class="spv-ui-table spv-ui-table--hover spv-clients-table">
                <thead>
                    <tr>
                        <?php
                        // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- sort_th() escapes
                        echo Supportivo_Admin_UI::sort_th(__('Client', 'supportivo-ticketing-helpdesk'), 'name', $sort, $sort_base);
                        echo Supportivo_Admin_UI::sort_th(__('Company', 'supportivo-ticketing-helpdesk'), 'company', $sort, $sort_base);
                        if ($has_hours) {
                            echo Supportivo_Admin_UI::sort_th(__('Hours left', 'supportivo-ticketing-helpdesk'), 'hours', $sort, $sort_base);
                        }
                        echo Supportivo_Admin_UI::sort_th(__('Open tickets', 'supportivo-ticketing-helpdesk'), 'open', $sort, $sort_base);
                        echo Supportivo_Admin_UI::sort_th(__('Last activity', 'supportivo-ticketing-helpdesk'), 'last', $sort, $sort_base);
                        // phpcs:enable
                        ?>
                        <th scope="col"><span class="screen-reader-text"><?php esc_html_e('Actions', 'supportivo-ticketing-helpdesk'); ?></span></th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$shown) : ?>
                    <tr><td colspan="<?php echo $has_hours ? 6 : 5; ?>" class="spv-ui-empty">
                        <?php echo $rows ? esc_html__('No clients match.', 'supportivo-ticketing-helpdesk') : esc_html__('No clients yet. Invite one, or import them.', 'supportivo-ticketing-helpdesk'); ?>
                    </td></tr>
                <?php else : foreach ($shown as $r) :
                    $open_url  = add_query_arg(['view' => 'client', 'user_id' => (int) $r['user']->ID], $spv_base);
                    $hours_url = admin_url('admin.php?page=supportivo-support-hours-user&user_id=' . (int) $r['user']->ID);
                    $tone      = $r['minutes'] === null ? '' : ($r['minutes'] < $low ? 'low' : ($r['minutes'] < 5 * 60 ? 'mid' : 'ok'));
                ?>
                    <tr>
                        <td data-label="<?php esc_attr_e('Client', 'supportivo-ticketing-helpdesk'); ?>">
                            <div class="spv-ui-who">
                                <span class="spv-ui-avatar" aria-hidden="true"><?php echo esc_html(Supportivo_Clients::initials($r['name'])); ?></span>
                                <div>
                                    <a href="<?php echo esc_url($open_url); ?>"><strong><?php echo esc_html($r['name']); ?></strong></a>
                                    <small><?php echo esc_html($r['email']); ?></small>
                                </div>
                            </div>
                        </td>
                        <td data-label="<?php esc_attr_e('Company', 'supportivo-ticketing-helpdesk'); ?>"><?php echo $r['company'] !== '' ? esc_html($r['company']) : '<span class="spv-ui-muted">—</span>'; ?></td>
                        <?php if ($has_hours) : ?>
                            <td data-label="<?php esc_attr_e('Hours left', 'supportivo-ticketing-helpdesk'); ?>"><span class="spv-ui-balance spv-ui-balance--<?php echo esc_attr($tone); ?>"><?php echo esc_html(Supportivo_Support_Hours_Report::format_minutes((int) $r['minutes'])); ?></span></td>
                        <?php endif; ?>
                        <td data-label="<?php esc_attr_e('Open tickets', 'supportivo-ticketing-helpdesk'); ?>"><?php echo esc_html(number_format_i18n($r['open_tickets'])); ?></td>
                        <td data-label="<?php esc_attr_e('Last activity', 'supportivo-ticketing-helpdesk'); ?>"><?php
                            echo $r['last']
                                /* translators: %s: time, e.g. "3 hours" */
                                ? esc_html(sprintf(__('%s ago', 'supportivo-ticketing-helpdesk'), human_time_diff($r['last'])))
                                : esc_html__('None yet', 'supportivo-ticketing-helpdesk');
                        ?></td>
                        <td class="spv-ui-actions">
                            <a class="spv-btn spv-btn-secondary spv-btn-sm" href="<?php echo esc_url($open_url); ?>"><?php echo esc_html_x('Open', 'button: open a page', 'supportivo-ticketing-helpdesk'); ?><span class="screen-reader-text"> <?php echo esc_html($r['name']); ?></span></a>
                            <?php if ($has_hours) : ?>
                                <a class="spv-btn spv-btn-sm spv-ui-btn--link" href="<?php echo esc_url($hours_url); ?>">+ <?php esc_html_e('Hours', 'supportivo-ticketing-helpdesk'); ?><span class="screen-reader-text"> <?php echo esc_html($r['name']); ?></span></a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
