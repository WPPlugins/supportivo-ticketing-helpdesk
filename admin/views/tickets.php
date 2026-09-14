<?php
defined('ABSPATH') || exit;

if (!Supportivo_Tickets::can_view_all()) {
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static string, no dynamic input
    wp_die(__('You do not have permission to access this page.', 'supportivo-ticketing-helpdesk'));
}

$status   = isset($_GET['status']) ? sanitize_key(wp_unslash($_GET['status']))             : '';
$search   = isset($_GET['s'])      ? sanitize_text_field(wp_unslash($_GET['s']))           : '';
$page     = isset($_GET['paged'])  ? max(1, absint($_GET['paged']))            : 1;
$per_page = 25;

$args = [];
if ($status && $status !== 'all') $args['status'] = $status;
if ($search) $args['search'] = $search;

// Use admin user_id=0 (filtered internally for manage_options)
$tickets     = Supportivo_Tickets::get_tickets_for_user_filtered(0, $args, $page, $per_page);
$total       = Supportivo_Tickets::count_tickets_for_user_filtered(0, $args);
$total_pages = max(1, (int) ceil($total / $per_page));

$base_url = admin_url('admin.php?page=supportivo-tickets');

// Status counts
global $wpdb;
$tbl    = Supportivo_Tickets::table();
// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- table name is an internal constant, never user input; no filters, nothing to bind; custom table, no WP_Query equivalent
$counts = $wpdb->get_results("SELECT status, COUNT(*) as cnt FROM {$tbl} GROUP BY status", OBJECT_K);

$status_labels = [
    ''            => __('All', 'supportivo-ticketing-helpdesk'),
    'open'        => Supportivo_Labels::status('open'),
    'in_progress' => Supportivo_Labels::status('in_progress'),
    'waiting'     => Supportivo_Labels::status('waiting'),
    'pending'     => Supportivo_Labels::status('pending'),
    'resolved'    => Supportivo_Labels::status('resolved'),
    'closed'      => Supportivo_Labels::status('closed'),
];
$status_colors = [
    'open'        => ['bg' => '#eff6ff', 'color' => '#2563eb', 'border' => '#bfdbfe'],
    'in_progress' => ['bg' => '#eff6ff', 'color' => '#2563eb', 'border' => '#bfdbfe'],
    'waiting'     => ['bg' => '#fffbeb', 'color' => '#d97706', 'border' => '#fde68a'],
    'pending'     => ['bg' => '#fffbeb', 'color' => '#d97706', 'border' => '#fde68a'],
    'resolved'    => ['bg' => '#f0fdf4', 'color' => '#16a34a', 'border' => '#bbf7d0'],
    'closed'      => ['bg' => '#f0fdf4', 'color' => '#16a34a', 'border' => '#bbf7d0'],
];
$priority_colors = [
    'critical' => '#dc2626',
    'high'     => '#ea580c',
    'medium'   => '#d97706',
    'low'      => '#16a34a',
];
?>
<div id="spv-tickets-wrap">

    <!-- Header -->
    <div class="spv-admin-header">
        <div class="spv-admin-header-left">
            <div class="spv-admin-logo">S</div>
            <div>
                <h1 class="spv-admin-title"><?php esc_html_e('Tickets', 'supportivo-ticketing-helpdesk'); ?></h1>
                <div class="spv-admin-subtitle">
                    <?php printf(esc_html__('%s total tickets', 'supportivo-ticketing-helpdesk'), esc_html(number_format((int)($counts['open']->cnt ?? 0) + (int)($counts['pending']->cnt ?? 0) + (int)($counts['closed']->cnt ?? 0)))); ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Status Tabs -->
    <div class="spv-tabs">
        <?php foreach ($status_labels as $slug => $label):
            $cnt = $slug === '' ? array_sum(array_column((array)$counts, 'cnt')) : (int)($counts[$slug]->cnt ?? 0);
            $url = $slug ? add_query_arg(['status' => $slug, 'page' => 'supportivo-tickets'], admin_url('admin.php'))
                : $base_url;
        ?>
            <a href="<?php echo esc_url($url); ?>"
                class="spv-tab <?php echo ($status === $slug) ? 'active' : ''; ?>">
                <?php echo esc_html($label); ?>
                <span class="spv-tab-count"><?php echo (int)$cnt; ?></span>
            </a>
        <?php endforeach; ?>
    </div>

    <!-- Search -->
    <form method="get">
        <input type="hidden" name="page" value="supportivo-tickets">
        <?php if ($status): ?><input type="hidden" name="status" value="<?php echo esc_attr($status); ?>"><?php endif; ?>
        <div class="spv-search-row">
            <input type="text" name="s" class="spv-search-input"
                placeholder="<?php esc_attr_e('Search by title or ticket ID…', 'supportivo-ticketing-helpdesk'); ?>"
                value="<?php echo esc_attr($search); ?>">
            <button type="submit" class="spv-btn spv-btn-primary"><?php esc_html_e('Search', 'supportivo-ticketing-helpdesk'); ?></button>
            <?php if ($search): ?>
                <a href="<?php echo esc_url($status ? add_query_arg(['page' => 'supportivo-tickets', 'status' => $status], admin_url('admin.php')) : $base_url); ?>"
                    class="spv-btn spv-btn-ghost"><?php esc_html_e('Clear', 'supportivo-ticketing-helpdesk'); ?></a>
            <?php endif; ?>
        </div>
    </form>

    <!-- Table -->
    <div class="spv-table-wrap">
        <table class="spv-table">
            <thead>
                <tr>
                    <th width="60">#</th>
                    <th><?php esc_html_e('Ticket', 'supportivo-ticketing-helpdesk'); ?></th>
                    <th><?php esc_html_e('Client', 'supportivo-ticketing-helpdesk'); ?></th>
                    <th width="100"><?php esc_html_e('Status', 'supportivo-ticketing-helpdesk'); ?></th>
                    <th width="90"><?php esc_html_e('Priority', 'supportivo-ticketing-helpdesk'); ?></th>
                    <th width="140"><?php esc_html_e('Created', 'supportivo-ticketing-helpdesk'); ?></th>
                    <th width="90"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($tickets)): ?>
                    <tr>
                        <td colspan="7">
                            <div class="spv-empty-state">
                                <div class="spv-empty-text"><?php esc_html_e('No tickets found.', 'supportivo-ticketing-helpdesk'); ?></div>
                            </div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($tickets as $t):
                        $st   = $t->status ?? 'open';
                        $clr  = $status_colors[$st] ?? $status_colors['open'];
                        $pri  = Supportivo_Tickets::get_meta($t->id, 'priority', 'medium');
                        $pcol = $priority_colors[$pri] ?? '#94a3b8';

                        $user = get_user_by('id', $t->user_id ?? 0);
                        $uname = $user ? ($user->display_name ?: $user->user_email) : '—';
                        $uemail = $user ? $user->user_email : '';

                        // Link to frontend single ticket if page exists
                        $ticket_page_id = (int) get_option('supportivo_page_ticket', 0);
                        $view_url = $ticket_page_id
                            ? add_query_arg('ticket_id', $t->id, get_permalink($ticket_page_id))
                            : '#';
                    ?>
                        <tr>
                            <td class="spv-ticket-id">#<?php echo (int)$t->id; ?></td>
                            <td>
                                <div class="spv-ticket-title"><?php echo esc_html($t->title ?? __('(no title)', 'supportivo-ticketing-helpdesk')); ?></div>
                                <?php if (!empty($t->created_at)): ?>
                                    <div class="spv-ticket-meta"><?php echo esc_html(wp_date('M j Y', strtotime($t->created_at))); ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="spv-user-cell">
                                    <div class="name"><?php echo esc_html($uname); ?></div>
                                    <?php if ($uemail): ?><div class="email"><?php echo esc_html($uemail); ?></div><?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <span class="spv-status-badge"
                                    style="background:<?php echo esc_attr($clr['bg']); ?>;color:<?php echo esc_attr($clr['color']); ?>;border-color:<?php echo esc_attr($clr['border']); ?>">
                                    <?php echo esc_html(Supportivo_Labels::status($st)); ?>
                                </span>
                                <?php if (Supportivo_Tickets::get_meta($t->id, 'hours_pending_review', false)): ?>
                                    <span class="spv-status-badge"
                                        style="background:#fffbeb;color:#d97706;border-color:#fde68a;margin-top:4px;display:inline-block;"
                                        title="<?php esc_attr_e('The client closed this ticket — support hours still need to be logged.', 'supportivo-ticketing-helpdesk'); ?>">
                                        <?php esc_html_e('Needs hours review', 'supportivo-ticketing-helpdesk'); ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="spv-priority-dot" style="background:<?php echo esc_attr($pcol); ?>"></span>
                                <?php echo esc_html(Supportivo_Labels::priority($pri)); ?>
                            </td>
                            <td class="spv-date">
                                <?php echo $t->created_at ? esc_html(wp_date('M j, Y H:i', strtotime($t->created_at))) : '—'; ?>
                            </td>
                            <td>
                                <?php if ($view_url !== '#'): ?>
                                    <a href="<?php echo esc_url($view_url); ?>" target="_blank"
                                        class="spv-btn spv-btn-ghost spv-btn-sm">
                                        <?php esc_html_e('View →', 'supportivo-ticketing-helpdesk'); ?>
                                    </a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <?php if ($total_pages > 1): ?>
            <?php
            $qs   = array_filter(['status' => $status, 's' => $search]);
            $prev = $page > 1            ? add_query_arg(array_merge($qs, ['paged' => $page - 1, 'page' => 'supportivo-tickets']), admin_url('admin.php')) : '';
            $next = $page < $total_pages ? add_query_arg(array_merge($qs, ['paged' => $page + 1, 'page' => 'supportivo-tickets']), admin_url('admin.php')) : '';
            ?>
            <div class="spv-pagination">
                <span><?php printf(esc_html__('Page %d of %d — %s tickets', 'supportivo-ticketing-helpdesk'), (int) $page, (int) $total_pages, esc_html(number_format($total))); ?></span>
                <div class="spv-pagination-links">
                    <?php if ($prev): ?><a href="<?php echo esc_url($prev); ?>" class="spv-btn spv-btn-ghost spv-btn-sm">← <?php esc_html_e('Prev', 'supportivo-ticketing-helpdesk'); ?></a><?php endif; ?>
                    <?php if ($next): ?><a href="<?php echo esc_url($next); ?>" class="spv-btn spv-btn-ghost spv-btn-sm"><?php esc_html_e('Next', 'supportivo-ticketing-helpdesk'); ?> →</a><?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

</div>