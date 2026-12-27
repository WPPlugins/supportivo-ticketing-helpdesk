<?php
defined('ABSPATH') || exit;

if (!Supportivo_Tickets::can_view_all()) {
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static string, no dynamic input
    wp_die(__('You do not have permission to access this page.', 'supportivo-ticketing-helpdesk'), '', ['response' => 403]);
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- list filters
$status   = isset($_GET['status'])   ? sanitize_key(wp_unslash($_GET['status']))         : '';
$search   = isset($_GET['s'])        ? supportivo_ticket_text(supportivo_request_string(wp_unslash($_GET['s'])), true) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- supportivo_ticket_text() cleans it, as the titles it is compared with
$client   = isset($_GET['client'])   ? absint($_GET['client'])                            : 0;
$priority = isset($_GET['priority']) ? sanitize_key(wp_unslash($_GET['priority']))       : '';
$category = isset($_GET['category']) ? absint($_GET['category'])                          : 0;
$since    = isset($_GET['since'])    ? sanitize_key(wp_unslash($_GET['since']))          : '';
$source   = isset($_GET['source']) && $_GET['source'] === Supportivo_Bridge::SOURCE ? Supportivo_Bridge::SOURCE : '';
$page     = isset($_GET['paged'])    ? max(1, absint($_GET['paged']))                     : 1;
// phpcs:enable
$per_page = 25;

$args = array_filter([
    'status'   => $status !== 'all' ? $status : '',
    'search'   => $search,
    'client'   => $client,
    'priority' => $priority,
    'category' => $category,
    'since'    => $since,
    'source'   => $source,
]);

// Use admin user_id=0 (filtered internally for manage_options)
$tickets     = Supportivo_Tickets::get_tickets_for_user_filtered(0, $args, $page, $per_page);
$total       = Supportivo_Tickets::count_tickets_for_user_filtered(0, $args);
$total_pages = max(1, (int) ceil($total / $per_page));

$base_url = admin_url('admin.php?page=supportivo-tickets');
// The filters other than status, kept when moving between status tabs and pages.
$keep = array_filter(['s' => $search, 'client' => $client, 'priority' => $priority, 'category' => $category, 'since' => $since, 'source' => $source]);

// Status counts, with the other filters applied.
$counts = [];
foreach (['open', 'in_progress', 'waiting', 'pending', 'resolved', 'closed'] as $st_key) {
    $counts[$st_key] = Supportivo_Tickets::count_tickets_for_user_filtered(0, array_merge($args, ['status' => $st_key]));
}
$counts[''] = Supportivo_Tickets::count_tickets_for_user_filtered(0, array_diff_key($args, ['status' => 1]));
$all_total  = $keep ? Supportivo_Tickets::count_tickets_for_user_filtered(0, []) : $counts[''];

$status_labels = [
    ''            => __('All', 'supportivo-ticketing-helpdesk'),
    'open'        => Supportivo_Labels::status('open'),
    'in_progress' => Supportivo_Labels::status('in_progress'),
    'waiting'     => Supportivo_Labels::status('waiting'),
    'pending'     => Supportivo_Labels::status('pending'),
    'resolved'    => Supportivo_Labels::status('resolved'),
    'closed'      => Supportivo_Labels::status('closed'),
];
$status_tone = ['open' => 'ok', 'in_progress' => '', 'waiting' => 'warn', 'pending' => 'warn', 'resolved' => 'muted', 'closed' => 'muted'];
$priority_tone = ['critical' => 'bad', 'urgent' => 'bad', 'high' => 'warn', 'medium' => '', 'normal' => '', 'low' => 'muted'];

// Filter choices.
$client_ids = Supportivo_Tickets::client_ids_with_tickets();
// The client picked in the link is always in the list (only the latest 500 are).
if ($client && !in_array($client, $client_ids, true)) {
    $client_ids[] = $client;
}
$clients    = $client_ids ? get_users(['include' => $client_ids, 'orderby' => 'display_name', 'fields' => ['ID', 'display_name', 'user_email']]) : [];
$categories = [];
global $wpdb;
$cat_table = $wpdb->prefix . 'supportivo_categories';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- admin screen, schema check
if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $cat_table)) === $cat_table) {
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- admin screen, internal table name
    $categories = $wpdb->get_results("SELECT c.id, c.name, c.level FROM {$cat_table} c WHERE EXISTS (SELECT 1 FROM {$wpdb->prefix}supportivo_ticket_meta m WHERE m.meta_key = 'final_category_id' AND m.meta_value = c.id) ORDER BY c.name");
}
$since_labels = [
    ''      => __('Any date', 'supportivo-ticketing-helpdesk'),
    'today' => __('Today', 'supportivo-ticketing-helpdesk'),
    '7d'    => __('Last 7 days', 'supportivo-ticketing-helpdesk'),
    '30d'   => __('Last 30 days', 'supportivo-ticketing-helpdesk'),
    '90d'   => __('Last 90 days', 'supportivo-ticketing-helpdesk'),
];
$ticket_page_id = (int) get_option('supportivo_page_ticket', 0);
$hours_on       = Supportivo_Support_Hours::enabled();
$has_ushera     = $source !== '' || Supportivo_Tickets::has_source(Supportivo_Bridge::SOURCE);
?>
<div id="spv-tickets-wrap" class="spv-ui">
    <?php
    Supportivo_Admin_UI::header([
        'title'    => __('Tickets', 'supportivo-ticketing-helpdesk'),
        'subtitle' => sprintf(
            /* translators: %s: number of tickets */
            _n('%s ticket in total', '%s tickets in total', (int) $all_total, 'supportivo-ticketing-helpdesk'),
            number_format_i18n((int) $all_total)
        ),
    ]);
    ?>
    <div class="spv-ui-body">
        <div class="spv-ui-card spv-ui-card__body--flush">
            <nav class="spv-ui-tabs spv-ui-tabs--card" aria-label="<?php esc_attr_e('Status', 'supportivo-ticketing-helpdesk'); ?>">
                <?php foreach ($status_labels as $slug => $label) :
                    $cnt = (int) ($counts[$slug] ?? 0);
                    // Supportivo never sets waiting, pending or resolved: their tabs
                    // show only when tickets have them (set by older data or code),
                    // also when the other filters leave none of them.
                    if (in_array($slug, ['waiting', 'pending', 'resolved'], true) && $cnt === 0
                        && ($status !== $slug || !Supportivo_Tickets::count_tickets_for_user_filtered(0, ['status' => $slug]))) {
                        continue;
                    }
                    $url = add_query_arg(array_map('rawurlencode', array_filter(array_merge($keep, ['status' => $slug]))), $base_url);
                    $cur = $status === $slug || ($slug === '' && $status === 'all');
                ?>
                    <a href="<?php echo esc_url($url); ?>" class="<?php echo $cur ? 'is-current' : ''; ?>"<?php echo $cur ? ' aria-current="page"' : ''; ?>>
                        <?php echo esc_html($label); ?> <span class="spv-ui-count"><?php echo esc_html(number_format_i18n($cnt)); ?></span>
                    </a>
                <?php endforeach; ?>
            </nav>

            <form method="get" class="spv-ui-toolbar spv-tickets-filters" role="search">
                <input type="hidden" name="page" value="supportivo-tickets">
                <?php if ($status !== '') : ?><input type="hidden" name="status" value="<?php echo esc_attr($status); ?>"><?php endif; ?>
                <div class="spv-ui-toolbar__grow spv-ui-search">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                    <label class="screen-reader-text" for="spv-tickets-search"><?php esc_html_e('Search tickets', 'supportivo-ticketing-helpdesk'); ?></label>
                    <input type="search" id="spv-tickets-search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="<?php esc_attr_e('Search by title or ticket ID…', 'supportivo-ticketing-helpdesk'); ?>">
                </div>
                <label class="screen-reader-text" for="spv-f-client"><?php esc_html_e('Client', 'supportivo-ticketing-helpdesk'); ?></label>
                <select id="spv-f-client" name="client">
                    <option value=""><?php esc_html_e('All clients', 'supportivo-ticketing-helpdesk'); ?></option>
                    <?php foreach ($clients as $c) : ?>
                        <option value="<?php echo (int) $c->ID; ?>" <?php selected($client, (int) $c->ID); ?>><?php echo esc_html($c->display_name ?: $c->user_email); ?></option>
                    <?php endforeach; ?>
                </select>
                <label class="screen-reader-text" for="spv-f-priority"><?php esc_html_e('Priority', 'supportivo-ticketing-helpdesk'); ?></label>
                <select id="spv-f-priority" name="priority">
                    <option value=""><?php esc_html_e('All priorities', 'supportivo-ticketing-helpdesk'); ?></option>
                    <?php foreach (['critical', 'high', 'medium', 'low'] as $p) : ?>
                        <option value="<?php echo esc_attr($p); ?>" <?php selected($priority, $p); ?>><?php echo esc_html(Supportivo_Labels::priority($p)); ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if ($categories) : ?>
                    <label class="screen-reader-text" for="spv-f-category"><?php esc_html_e('Category', 'supportivo-ticketing-helpdesk'); ?></label>
                    <select id="spv-f-category" name="category">
                        <option value=""><?php esc_html_e('All categories', 'supportivo-ticketing-helpdesk'); ?></option>
                        <?php foreach ($categories as $cat) : ?>
                            <option value="<?php echo (int) $cat->id; ?>" <?php selected($category, (int) $cat->id); ?>><?php echo esc_html($cat->name); ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
                <label class="screen-reader-text" for="spv-f-since"><?php esc_html_e('Updated', 'supportivo-ticketing-helpdesk'); ?></label>
                <select id="spv-f-since" name="since">
                    <?php foreach ($since_labels as $k => $l) : ?>
                        <option value="<?php echo esc_attr($k); ?>" <?php selected($since, $k); ?>><?php echo esc_html($l); ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if ($has_ushera) : // no filter on a site without Ushera ?>
                    <label class="screen-reader-text" for="spv-f-source"><?php esc_html_e('Source', 'supportivo-ticketing-helpdesk'); ?></label>
                    <select id="spv-f-source" name="source"<?php echo $source !== '' ? ' class="is-on"' : ''; ?>>
                        <option value=""><?php esc_html_e('All sources', 'supportivo-ticketing-helpdesk'); ?></option>
                        <option value="<?php echo esc_attr(Supportivo_Bridge::SOURCE); ?>" <?php selected($source, Supportivo_Bridge::SOURCE); ?>><?php echo esc_html(sprintf(/* translators: %s: where the ticket was opened, e.g. Ushera */ __('Source: %s', 'supportivo-ticketing-helpdesk'), 'Ushera')); ?></option>
                    </select>
                <?php endif; ?>
                <button type="submit" class="spv-btn spv-btn-secondary"><?php esc_html_e('Filter', 'supportivo-ticketing-helpdesk'); ?></button>
                <?php if ($keep) : ?>
                    <a class="spv-btn spv-ui-btn--link" href="<?php echo esc_url($status !== '' ? add_query_arg('status', $status, $base_url) : $base_url); ?>"><?php esc_html_e('Clear', 'supportivo-ticketing-helpdesk'); ?></a>
                <?php endif; ?>
            </form>

            <table class="spv-ui-table spv-ui-table--hover">
                <thead>
                    <tr>
                        <th scope="col"><?php esc_html_e('Ticket', 'supportivo-ticketing-helpdesk'); ?></th>
                        <th scope="col"><?php esc_html_e('Client', 'supportivo-ticketing-helpdesk'); ?></th>
                        <th scope="col"><?php esc_html_e('Status', 'supportivo-ticketing-helpdesk'); ?></th>
                        <th scope="col"><?php esc_html_e('Priority', 'supportivo-ticketing-helpdesk'); ?></th>
                        <th scope="col"><?php esc_html_e('Created', 'supportivo-ticketing-helpdesk'); ?></th>
                        <th scope="col"><span class="screen-reader-text"><?php esc_html_e('Actions', 'supportivo-ticketing-helpdesk'); ?></span></th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($tickets)) : ?>
                    <tr><td colspan="6" class="spv-ui-empty"><?php esc_html_e('No tickets found.', 'supportivo-ticketing-helpdesk'); ?></td></tr>
                <?php else : foreach ($tickets as $t) :
                    $st   = $t->status ?? 'open';
                    // Tickets store their priority as sla_priority (set from the
                    // category); "priority" was never written by anything.
                    $pri  = strtolower((string) Supportivo_Tickets::get_meta($t->id, 'sla_priority', '')) ?: 'medium';
                    $cat_id = (int) Supportivo_Tickets::get_meta($t->id, 'final_category_id', 0);
                    $cat_name = '';
                    foreach ($categories as $cat) {
                        if ((int) $cat->id === $cat_id) {
                            $cat_name = $cat->name;
                        }
                    }
                    $user   = get_user_by('id', $t->user_id ?? 0);
                    $uname  = $user ? ($user->display_name ?: $user->user_email) : '—';
                    $view_url = $ticket_page_id ? add_query_arg('ticket_id', $t->id, get_permalink($ticket_page_id)) : '';
                ?>
                    <tr>
                        <td data-label="<?php esc_attr_e('Ticket', 'supportivo-ticketing-helpdesk'); ?>">
                            <strong>#<?php echo (int) $t->id; ?> <?php echo esc_html(supportivo_shown_text($t->title) ?: __('(no title)', 'supportivo-ticketing-helpdesk')); ?></strong>
                            <?php if (Supportivo_Tickets::get_meta($t->id, 'source', '') === Supportivo_Bridge::SOURCE) : ?>
                                <span class="spv-ui-status spv-ui-source"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 12a8 8 0 0 1-8 8H4l1.8-3.2A8 8 0 1 1 21 12Z"/></svg><span class="screen-reader-text"><?php esc_html_e('Source', 'supportivo-ticketing-helpdesk'); ?>: </span>Ushera</span>
                            <?php endif; ?>
                            <?php if ($cat_name !== '') : ?><small class="spv-ui-sub"><?php echo esc_html($cat_name); ?></small><?php endif; ?>
                        </td>
                        <td data-label="<?php esc_attr_e('Client', 'supportivo-ticketing-helpdesk'); ?>">
                            <?php if ($user && $user->has_cap(Supportivo_Clients::ROLE) && current_user_can('manage_options')) : ?>
                                <a href="<?php echo esc_url(admin_url('admin.php?page=supportivo-clients&view=client&user_id=' . (int) $user->ID)); ?>"><?php echo esc_html($uname); ?></a>
                            <?php else : ?>
                                <?php echo esc_html($uname); ?>
                            <?php endif; ?>
                        </td>
                        <td data-label="<?php esc_attr_e('Status', 'supportivo-ticketing-helpdesk'); ?>">
                            <span class="spv-ui-status spv-ui-status--<?php echo esc_attr($status_tone[$st] ?? ''); ?>"><?php echo esc_html(Supportivo_Labels::status($st)); ?></span>
                            <?php // As in the portal: only while Support Hours is on, and only on a closed ticket. ?>
                            <?php if ($st === 'closed' && $hours_on && Supportivo_Tickets::get_meta($t->id, 'hours_pending_review', false)) : ?>
                                <span class="spv-ui-status spv-ui-status--warn" title="<?php esc_attr_e('The client closed this ticket — support hours still need to be logged.', 'supportivo-ticketing-helpdesk'); ?>"><?php esc_html_e('Needs hours review', 'supportivo-ticketing-helpdesk'); ?></span>
                            <?php elseif (Supportivo_Bridge::needs_hours_review($t)) : ?>
                                <span class="spv-ui-status spv-ui-status--warn" title="<?php esc_attr_e('The client had no hours available when the request was opened.', 'supportivo-ticketing-helpdesk'); ?>"><?php esc_html_e('Needs hours review', 'supportivo-ticketing-helpdesk'); ?></span>
                            <?php endif; ?>
                        </td>
                        <td data-label="<?php esc_attr_e('Priority', 'supportivo-ticketing-helpdesk'); ?>">
                            <span class="spv-tickets-pri"><span class="spv-ui-dot spv-ui-dot--<?php echo esc_attr($priority_tone[$pri] ?? 'muted'); ?>" aria-hidden="true"></span> <?php echo esc_html(Supportivo_Labels::priority($pri)); ?></span>
                        </td>
                        <td data-label="<?php esc_attr_e('Created', 'supportivo-ticketing-helpdesk'); ?>"><?php echo $t->created_at ? esc_html(mysql2date(get_option('date_format') . ' ' . get_option('time_format'), $t->created_at)) : '—'; ?></td>
                        <td class="spv-ui-actions">
                            <?php if ($view_url !== '') : ?>
                                <a href="<?php echo esc_url($view_url); ?>" target="_blank" rel="noopener" class="spv-btn spv-btn-secondary spv-btn-sm"><?php esc_html_e('View', 'supportivo-ticketing-helpdesk'); ?><span class="screen-reader-text"> #<?php echo (int) $t->id; ?> <?php esc_html_e('(opens in a new tab)', 'supportivo-ticketing-helpdesk'); ?></span> <span aria-hidden="true">&rarr;</span></a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>

            <?php if ($total_pages > 1) :
                // Encoded: add_query_arg() does not, and "&" or "#" would break the link.
                $qs   = array_map('rawurlencode', array_filter(array_merge($keep, ['status' => (string) $status])));
                $prev = $page > 1            ? add_query_arg(array_merge($qs, ['paged' => $page - 1]), $base_url) : '';
                $next = $page < $total_pages ? add_query_arg(array_merge($qs, ['paged' => $page + 1]), $base_url) : '';
            ?>
                <div class="spv-ui-card__foot">
                    <span class="spv-ui-muted"><?php
                        echo esc_html(
                            /* translators: 1: current page, 2: number of pages */
                            sprintf(__('Page %1$d of %2$d', 'supportivo-ticketing-helpdesk'), (int) $page, (int) $total_pages)
                            . ' — '
                            /* translators: %s: number of tickets */
                            . sprintf(_n('%s ticket', '%s tickets', (int) $total, 'supportivo-ticketing-helpdesk'), number_format_i18n($total))
                        );
                    ?></span>
                    <span style="margin-left:auto;display:flex;gap:8px">
                        <?php if ($prev) : ?><a href="<?php echo esc_url($prev); ?>" class="spv-btn spv-btn-secondary spv-btn-sm"><span aria-hidden="true">&larr;</span> <?php esc_html_e('Prev', 'supportivo-ticketing-helpdesk'); ?></a><?php endif; ?>
                        <?php if ($next) : ?><a href="<?php echo esc_url($next); ?>" class="spv-btn spv-btn-secondary spv-btn-sm"><?php esc_html_e('Next', 'supportivo-ticketing-helpdesk'); ?> <span aria-hidden="true">&rarr;</span></a><?php endif; ?>
                    </span>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
